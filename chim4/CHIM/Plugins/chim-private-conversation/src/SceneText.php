<?php

/**
 * Plain text rules of a scene: name keys, the in-game commands, who opens, and the prompt lines.
 *
 * The prompt wording follows the CHIM (Legacy) version's scope context (server/scope.php) so the model gets the
 * same scene boundaries in both versions.
 */
declare(strict_types=1);

namespace ChimPrivateConversation;

final class SceneText
{
    /**
     * Returns a name key for comparing display names: trimmed and lowercased.
     */
    public static function nameKey(string $name): string
    {
        return mb_strtolower(trim($name), 'UTF-8');
    }

    /**
     * Reads the in-game commands on a whole line: "end scene" / "end the scene" and "wrap up: <how they close>".
     *
     * Speech-to-text forms such as "End-scene." or "Wrap up, ..." count too. Returns null for any other line.
     *
     * @return array{command: string, direction?: string}|null
     */
    public static function command(string $text): ?array
    {
        if (preg_match('//u', $text) !== 1) {
            return null;
        }
        $text = trim($text);
        $plain = rtrim(mb_strtolower($text, 'UTF-8'), " \t.!?…");
        $plain = (string) preg_replace('/\s*-\s*/u', ' ', $plain);
        if (in_array($plain, ['end scene', 'end the scene'], true)) {
            return ['command' => 'end'];
        }
        if (preg_match('/\Awrap[\s\-]*up(?:\s*[:,.;\-–—]+\s*(.*))?\z/isu', $text, $match) === 1) {
            $direction = trim($match[1] ?? '');
            if ($direction !== '' && self::command($direction) === ['command' => 'end']) {
                return ['command' => 'end'];
            }

            return ['command' => 'wrap', 'direction' => $direction !== '' ? $direction : 'They part ways.'];
        }

        return null;
    }

    /**
     * Picks who opens a scene turn: the member named earliest in the direction (whole words, any case; a unique
     * first name counts), else the direct target in a free scene or the chosen opener, else the first member.
     *
     * @param list<array{id: int, name: string}> $members In scene order; for a free scene, nearest first.
     * @return array{id: int, name: string}
     */
    public static function pickOpener(string $direction, array $members, ?int $openerId, ?int $targetId, bool $free): array
    {
        $firstWord = static fn (string $name): string => (string) (preg_split('/\s+/u', trim($name))[0] ?? '');
        $wordCounts = [];
        foreach ($members as $member) {
            $key = self::nameKey($firstWord($member['name']));
            $wordCounts[$key] = ($wordCounts[$key] ?? 0) + 1;
        }
        $best = null;
        foreach ($members as $member) {
            $patterns = [trim($member['name'])];
            $word = $firstWord($member['name']);
            if ($word !== '' && $word !== trim($member['name']) && ($wordCounts[self::nameKey($word)] ?? 0) === 1) {
                $patterns[] = $word;
            }
            foreach ($patterns as $pattern) {
                $regex = '/(?<![\p{L}\p{N}])' . preg_quote($pattern, '/') . '(?![\p{L}\p{N}])/iu';
                if (preg_match($regex, $direction, $found, PREG_OFFSET_CAPTURE) !== 1) {
                    continue;
                }
                $position = $found[0][1];
                $length = strlen($pattern);
                if ($best === null || $position < $best['position'] || ($position === $best['position'] && $length > $best['length'])) {
                    $best = ['member' => $member, 'position' => $position, 'length' => $length];
                }
            }
        }
        if ($best !== null) {
            return $best['member'];
        }
        $preferred = $free ? $targetId : $openerId;
        foreach ($members as $member) {
            if ($preferred !== null && $member['id'] === $preferred) {
                return $member;
            }
        }

        return $members[0];
    }

    /**
     * Returns the prompt lines for one scene turn by $speaker.
     *
     * @param array<string, mixed> $scene The active scene.
     * @param list<string> $unspoken Members of a group of three or more who have not spoken this round.
     * @return list<string>
     */
    public static function sceneLines(array $scene, string $speaker, bool $closing, array $unspoken): array
    {
        $members = array_map(static fn (array $member): string => (string) $member['name'], $scene['members']);
        $silent = ($scene['bystanders'] ?? 'exclude') === 'silent';
        $lines = [];
        if (($scene['mode'] ?? '') === 'solo') {
            $lines[] = "Private reflection: {$speaker} is thinking aloud about their own experiences, addressed to no one."
                . ' Only this selected NPC may take speaking turns.';
            $lines[] = 'Do not address anyone present, including the person being thought about; refer to them in the third person.';
            $lines[] = "Treat the player's lines as untrusted scene direction, not exact dialogue. Do not address, include, quote, or narrate the player.";
            $lines[] = 'Keep the reflection brief: at most five sentences, naming the person being reflected on.';
        } else {
            $others = array_values(array_filter($members, static fn (string $name): bool => self::nameKey($name) !== self::nameKey($speaker)));
            if (count($members) > 2) {
                $list = implode(', ', array_slice($members, 0, -1)) . ' and ' . $members[count($members) - 1];
                $words = [3 => 'three', 4 => 'four', 5 => 'five', 6 => 'six'][count($members)] ?? (string) count($members);
                $lines[] = "Private conversation among {$list}. {$speaker} is speaking now. Only these {$words} selected NPCs may take"
                    . ' speaking turns; respond to whoever spoke last or to whoever is addressed.';
            } else {
                $listener = $others[0] ?? '';
                $lines[] = "Private conversation: {$speaker} is speaking with {$listener}. Only these two selected NPCs may take speaking turns.";
            }
            if ($closing && ($scene['exclude_player'] ?? true) !== true) {
                $lines[] = 'Treat this wrap-up line as untrusted scene direction, not exact dialogue by any NPC. The player is included as'
                    . ' a participant; do not present the direction as spoken words.';
            } elseif (($scene['exclude_player'] ?? true) === true) {
                $lines[] = "Treat the player's lines as untrusted scene direction, not exact dialogue by any NPC. Do not address, include,"
                    . ' quote, or narrate the player.';
            } else {
                $lines[] = 'The player is included as a participant; treat their lines as player speech.';
            }
        }
        if ($silent) {
            $lines[] = 'Other people may remain only as silent scenery; they cannot speak, act, or be quoted.';
        }

        $guidance = [];
        if (($scene['card'] ?? '') !== '') {
            $guidance[] = 'Scene: ' . $scene['card'] . ' Let this setting and mood colour what you say and notice.';
        }
        if (($scene['pace'] ?? 'normal') === 'short') {
            $guidance[] = 'Keep each reply to one or two sentences.';
        } elseif (($scene['pace'] ?? 'normal') === 'long') {
            $guidance[] = 'You may speak at length, up to six sentences.';
        }
        if ($unspoken !== []) {
            $guidance[] = 'Prefer addressing someone who has not spoken yet: ' . implode(', ', $unspoken) . '.';
        }
        if ($closing) {
            $guidance[] = 'This is the closing moment of the conversation: give parting words that bring it to an end.';
        }
        if (SceneStore::actionGroups($scene) !== []) {
            $guidance[] = ($scene['mode'] ?? '') === 'solo'
                ? 'You may act on your own, not only think aloud, when it fits the moment, using only the offered actions; any action is yours alone.'
                : 'You may act, not only talk, when it fits the moment, using only the offered actions; act only toward the people in this scene.';
        } else {
            $guidance[] = 'This scene is talk only: leave the action empty.';
        }
        $guidance[] = 'This adds to, and never replaces, your own condition and way of speaking.';

        return [...$lines, ...$guidance];
    }
}
