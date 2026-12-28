<?php
declare(strict_types=1);

namespace PrivateConversation;

use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\PromptMessagesPayload;
use Chim\Managers\PluginManager\Api\TurnKind;
use Closure;
use InvalidArgumentException;
use Throwable;

final class SceneHooks
{
    public const MARKER_PATTERN = '/\[PCV:([0-9a-f]{12})\]\r?\n?/i';

    private const LATE_BUILTIN_ACTIONS = [
        'travel_to',
        'go_through',
        'move_to',
        'pick_up_item',
        'set_pace',
        'take_held_item',
        'attack',
        'brawl',
        'surrender',
        'vampire_feed',
    ];

    /**
     * @param (Closure(string, ?string): bool)|null $ownerVerifier Optional verifier ($chainId, $expectedTurnId) => bool.
     */
    public function __construct(
        private readonly SceneStore $store,
        private readonly ?Closure $ownerVerifier = null,
    ) {
    }

    public function onContextSections(ContextSectionsPayload $payload): ContextSectionsPayload
    {
        if ($payload->turnKind() !== TurnKind::PLUGIN_TURN || $payload->npcCharacterId === null) {
            return $payload;
        }

        try {
            $state = $this->store->load();
            $scene = $state['scene'];
            $activeTurn = $state['activeTurn'];
            if (!is_array($scene) || !is_array($activeTurn)) {
                return $payload;
            }
            if (($activeTurn['speakerId'] ?? null) !== $payload->npcCharacterId) {
                return $payload;
            }
            if ($this->ownerVerifier !== null && $payload->chainId !== null) {
                $expectedTurnId = is_string($activeTurn['turnId'] ?? null) ? $activeTurn['turnId'] : null;
                if (!($this->ownerVerifier)($payload->chainId, $expectedTurnId)) {
                    return $payload;
                }
            }

            $includePlayer = ($scene['includePlayer'] ?? false) === true;
            $bystanders = ($scene['bystanders'] ?? 'exclude') === 'silent' ? 'silent' : 'exclude';
            $allowActions = ($scene['allowActions'] ?? false) === true;

            $filtered = $payload;
            foreach (['history', 'newAcquaintance', 'locationBeforeHistory'] as $section) {
                $filtered = $filtered->withoutSection($section);
            }

            if (!$includePlayer) {
                $filtered = $filtered->withPluginSection('player_state', []);
                foreach (['playerLook', 'playerBackground', 'playerCondition', 'party', 'adventuringParty'] as $section) {
                    $filtered = $filtered->withoutSection($section);
                }
                if (is_array($payload->sections['nearbyItems'] ?? null)) {
                    $items = array_values(array_filter(
                        $payload->sections['nearbyItems'],
                        static fn (mixed $item): bool => !is_array($item) || !($item['looking_at'] ?? false)
                    ));
                    $filtered = $filtered->withSection('nearbyItems', $items);
                }
                if ($bystanders === 'silent') {
                    $filtered = $filtered->withoutSection('nearbyCreatures');
                }
            }

            if ($bystanders === 'exclude') {
                foreach (['nearbyActors', 'nearbyCreatures', 'party', 'adventuringParty'] as $section) {
                    $filtered = $filtered->withoutSection($section);
                }
                $character = $payload->sections['character'] ?? null;
                if (is_array($character) && array_key_exists('in_sight', $character)) {
                    unset($character['in_sight']);
                    $filtered = $filtered->withSection('character', $character);
                }
                if (is_array($filtered->sections['nearbyItems'] ?? null)) {
                    $items = array_values(array_filter(
                        $filtered->sections['nearbyItems'],
                        static fn (mixed $item): bool => !is_array($item) || ($item['type'] ?? null) !== 'NPC_'
                    ));
                    $filtered = $filtered->withSection('nearbyItems', $items);
                }
            }

            if (!$allowActions) {
                $actionNames = [];
                foreach (is_array($payload->sections['actions'] ?? null) ? $payload->sections['actions'] : [] as $action) {
                    if (is_array($action) && is_string($action['name'] ?? null)
                        && preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/', $action['name']) === 1) {
                        $actionNames[] = $action['name'];
                    }
                }
                $actionNames = array_values(array_unique([...$actionNames, ...self::LATE_BUILTIN_ACTIONS]));
                try {
                    $filtered = $filtered->withoutActions($actionNames);
                } catch (InvalidArgumentException) {
                    // Leave prior hides intact if CHIM's 128-name budget is full.
                }
            }

            $participants = [];
            foreach ($scene['actors'] ?? [] as $actor) {
                if (is_array($actor) && is_string($actor['name'] ?? null) && trim($actor['name']) !== '') {
                    $participants[] = trim($actor['name']);
                }
            }
            if ($includePlayer) {
                $participants[] = 'the player';
            }

            $speakerName = (string) ($activeTurn['speakerName'] ?? 'NPC');
            $listenerId = (int) ($activeTurn['listenerId'] ?? 0);
            $listenerName = $listenerId === ContextSectionsPayload::PLAYER
                ? 'the player'
                : (string) ($activeTurn['listenerName'] ?? 'NPC');

            $lines = [];
            self::appendChunked($lines, 'Participants in this private conversation: ', implode(', ', $participants) . '.');
            if (!$includePlayer) {
                $lines[] = 'The player is absent from this exchange; do not address or involve them.';
            }
            self::appendChunked($lines, '', "{$speakerName} is speaking to {$listenerName}.");
            if ($listenerId === ContextSectionsPayload::PLAYER) {
                if ($includePlayer) {
                    $filtered = $filtered->withForcedListener(ContextSectionsPayload::PLAYER);
                }
            } elseif ($listenerId > 0) {
                $filtered = $filtered->withForcedListener($listenerId);
            }

            $lines[] = $bystanders === 'silent'
                ? 'Bystanders may observe silently; they are not participants and must not speak.'
                : 'Bystanders are outside this conversation and must not be addressed.';

            $turnLength = (string) ($scene['turnLength'] ?? 'normal');
            if ($turnLength === 'short') {
                $lines[] = 'Keep your reply brief: one or two sentences.';
            } elseif ($turnLength === 'long') {
                $lines[] = 'Give a fuller reply: four to six sentences.';
            }

            $sceneLines = [];
            $sceneCard = trim((string) ($scene['sceneCard'] ?? ''));
            if ($sceneCard !== '') {
                self::appendChunked($sceneLines, 'Scene direction: ', $sceneCard);
            }

            $transcript = is_array($state['transcript'] ?? null) ? $state['transcript'] : [];
            $budget = max(0, 50 - count($lines) - count($sceneLines) - 1);
            $transcriptLines = [];
            for ($i = count($transcript) - 1; $i >= 0 && $budget > 0; --$i) {
                $entry = $transcript[$i];
                if (!is_array($entry) || !is_string($entry['speaker'] ?? null) || !is_string($entry['text'] ?? null)) {
                    continue;
                }
                $entryLines = [];
                self::appendChunked($entryLines, $entry['speaker'] . ': ', $entry['text']);
                if ($entryLines === [] || count($entryLines) > $budget) {
                    continue;
                }
                array_unshift($transcriptLines, ...$entryLines);
                $budget -= count($entryLines);
            }
            if ($transcriptLines !== []) {
                $lines[] = 'Earlier lines from this private scene, in order:';
                array_push($lines, ...$transcriptLines);
            }
            array_push($lines, ...$sceneLines);

            return $filtered->withPluginSection('pcv_scene', $lines, 'general_instructions');
        } catch (Throwable) {
            return $payload;
        }
    }

    public function onPromptMessages(PromptMessagesPayload $payload): PromptMessagesPayload
    {
        if ($payload->turnKind() !== TurnKind::PLUGIN_TURN) {
            return $payload;
        }

        try {
            $state = $this->store->load();
            $activeTurn = $state['activeTurn'];
            $scene = $state['scene'];
            $activeMarker = is_array($activeTurn) && is_string($activeTurn['marker'] ?? null)
                ? strtolower($activeTurn['marker']) : null;
            $includePlayer = is_array($scene) && ($scene['includePlayer'] ?? false) === true;

            $turnIndex = null;
            $foundMarker = null;
            foreach ($payload->messages as $index => $message) {
                $content = $message['content'] ?? '';
                if (is_string($content) && preg_match(self::MARKER_PATTERN, $content, $match) === 1) {
                    $turnIndex = $index;
                    $foundMarker = strtolower($match[1]);
                    break;
                }
            }
            if ($turnIndex === null || ($activeMarker !== null && $foundMarker !== $activeMarker)) {
                return $payload;
            }

            $messages = [];
            $historyStarted = false;
            foreach ($payload->messages as $index => $message) {
                $content = $message['content'];
                if ($index === $turnIndex) {
                    $content = (string) preg_replace(self::MARKER_PATTERN, '', $content, 1);
                    $content = str_replace(
                        'Review the conversation history to follow the topic and to avoid repeating what was already said.',
                        'Use the Private Conversation scene context below; do not invent omitted history.',
                        $content,
                    );
                    if (!$includePlayer) {
                        $content = self::removeCurrentPlayerAnswer($content);
                    }
                } elseif ($index < $turnIndex && !$includePlayer && !$historyStarted
                    && in_array($message['role'] ?? null, ['system', 'user'], true)) {
                    $content = self::removePlayerContext($content);
                }
                $messages[] = ['role' => $message['role'], 'content' => $content];
                if (self::isHistoryStart($message['content'])) {
                    $historyStarted = true;
                }
            }

            return $payload->withMessages($messages);
        } catch (Throwable) {
            return $payload;
        }
    }

    /** @param list<string> $lines */
    private static function appendChunked(array &$lines, string $prefix, string $text): void
    {
        if (preg_match('//u', $prefix . $text) !== 1) {
            return;
        }
        $chunkBytes = 1800 - strlen($prefix);
        if ($chunkBytes <= 0) {
            return;
        }
        if ($text === '') {
            $lines[] = $prefix;
            return;
        }
        $offset = 0;
        $length = strlen($text);
        while ($offset < $length) {
            $chunk = mb_strcut($text, $offset, $chunkBytes, 'UTF-8');
            if ($chunk === '') {
                break;
            }
            $lines[] = $prefix . $chunk;
            $offset += strlen($chunk);
        }
    }

    private static function removeCurrentPlayerAnswer(string $content): string
    {
        $content = self::removeXmlSection($content, 'speech_to_answer');
        $content = self::removeMarkdownSection($content, 'Speech to answer');
        return (string) preg_replace('~(?m)^Answer this line from [^\r\n]+, not an earlier line of the history\.\s*~u', '', $content);
    }

    private static function removePlayerContext(string $content): string
    {
        $preserved = [];
        foreach (['~<pcv_scene>.*?</pcv_scene>~us', '~(?ms)^## Pcv scene\s*\R.*?(?=^## (?!Pcv scene\b)|\z)~u'] as $pattern) {
            $content = (string) preg_replace_callback($pattern, static function (array $match) use (&$preserved): string {
                $token = "\x1dPCV_SCENE_" . count($preserved) . "\x1d";
                $preserved[$token] = $match[0];
                return $token;
            }, $content);
        }
        foreach (['player_identity', 'player_condition', 'player_background', 'player_state', 'adventuring_party', 'scene_notes'] as $tag) {
            $content = self::removeXmlSection($content, $tag);
        }
        foreach (['Player identity', 'Player condition', 'Player background', 'Player state', 'Adventuring party', 'Scene notes'] as $heading) {
            $content = self::removeMarkdownSection($content, $heading);
        }
        $content = (string) preg_replace('~(?m)^- [^\r\n]*, the person you are answering, looks like this:[^\r\n]*\R?~u', '', $content);
        foreach ($preserved as $token => $original) {
            $content = str_replace($token, $original, $content);
        }
        return $content;
    }

    private static function removeXmlSection(string $content, string $tag): string
    {
        return (string) preg_replace('~<' . preg_quote($tag, '~') . '>.*?</' . preg_quote($tag, '~') . '>\s*~us', '', $content);
    }

    private static function removeMarkdownSection(string $content, string $heading): string
    {
        return (string) preg_replace('~(?ms)^## ' . preg_quote($heading, '~') . '\s*\R.*?(?=^## |\z)~u', '', $content);
    }

    private static function isHistoryStart(string $content): bool
    {
        return preg_match('~\A\s*(?:<conversation_history(?:\s[^>]*)?>|## Conversation history(?:\s|$))~iu', $content) === 1;
    }
}
