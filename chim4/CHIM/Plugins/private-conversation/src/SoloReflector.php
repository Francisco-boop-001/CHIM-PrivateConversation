<?php
declare(strict_types=1);

namespace PrivateConversation;

use Chim\Managers\PluginManager\Api\PluginContext;
use Closure;
use Throwable;

final class SoloReflector
{
    private const MAX_LINE_CHARS = 500;
    private const MAX_PROFILE_CHARS = 2500;
    private const MAX_MEMORY_CHARS = 600;
    private const MAX_SPEECH_CHARS = 400;

    /**
     * @param array<string, mixed>|null $overrides Optional test callables: getNpc, listMemories, recentSpeech, replyLanguage, chat, say, mindPoisoning.
     */
    public function __construct(
        private readonly PluginContext $context,
        private readonly ?array $overrides = null,
    ) {
    }

    /**
     * @param array<string, mixed> $solo
     * @param (Closure(): bool)|null $shouldSpeak
     * @return array{ok: true, line: string, mindPoisoning?: string}|array{ok: false, error: string}
     */
    public function execute(array $solo, ?Closure $shouldSpeak = null): array
    {
        $speakerId = (int) ($solo['speakerId'] ?? 0);
        if ($speakerId < 1) {
            return ['ok' => false, 'error' => 'invalid_speaker'];
        }

        try {
            $npc = isset($this->overrides['getNpc'])
                ? ($this->overrides['getNpc'])($speakerId)
                : $this->context->core()->npcs()->get($speakerId);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'npc_lookup_failed'];
        }
        if (!is_array($npc) || ($npc['isDead'] ?? false) === true || !is_string($npc['name'] ?? null) || trim($npc['name']) === '') {
            return ['ok' => false, 'error' => 'npc_unavailable'];
        }

        try {
            $memories = isset($this->overrides['listMemories'])
                ? ($this->overrides['listMemories'])($speakerId)
                : $this->context->core()->memories()->list($speakerId, ['limit' => 4, 'withEmbedding' => false]);
        } catch (Throwable) {
            $memories = [];
        }

        try {
            $speech = isset($this->overrides['recentSpeech'])
                ? ($this->overrides['recentSpeech'])($speakerId)
                : $this->context->core()->speech()->recent($speakerId, 6);
        } catch (Throwable) {
            $speech = [];
        }

        $language = 'auto';
        try {
            if (isset($this->overrides['replyLanguage'])) {
                $effective = ($this->overrides['replyLanguage'])($speakerId);
                if (is_string($effective) && trim($effective) !== '') {
                    $language = trim($effective);
                }
            } else {
                $setting = $this->context->core()->config()->getFor('npc', $speakerId, 'dialogue.reply_language');
                if (is_array($setting) && is_string($setting['effective'] ?? null) && trim($setting['effective']) !== '') {
                    $language = trim($setting['effective']);
                }
            }
        } catch (Throwable) {
            $language = 'auto';
        }

        $messages = self::buildMessages($npc, $memories, $speech, $solo, $language);
        try {
            $raw = isset($this->overrides['chat'])
                ? ($this->overrides['chat'])($messages)
                : $this->context->llm()->chat($messages, null, ['max_tokens' => 220]);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'llm_failed'];
        }

        $line = self::cleanLine($raw, $npc['name']);
        if ($line === null) {
            return ['ok' => false, 'error' => 'empty_reflection'];
        }

        if ($shouldSpeak !== null && !($shouldSpeak)()) {
            return ['ok' => false, 'error' => 'cancelled'];
        }

        try {
            $sent = isset($this->overrides['say'])
                ? ($this->overrides['say'])($speakerId, $line, ['voice' => true])
                : $this->context->game()->say($speakerId, $line, ['voice' => true]);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'game_say_failed'];
        }
        if ($sent !== true) {
            return ['ok' => false, 'error' => 'game_say_refused'];
        }

        $outcome = ['ok' => true, 'line' => $line];
        try {
            $reflection = isset($this->overrides['mindPoisoning'])
                ? ($this->overrides['mindPoisoning'])()
                : $this->context->service('mind-poisoning', 'reflection');
            if (is_object($reflection) && method_exists($reflection, 'evaluateReflection')) {
                $mpResult = $reflection->evaluateReflection([
                    'version' => 1,
                    'ownerId' => $speakerId,
                    'text' => $line,
                    'direction' => is_string($solo['direction'] ?? null) ? $solo['direction'] : null,
                ]);
                if (is_array($mpResult) && is_string($mpResult['status'] ?? null)) {
                    $outcome['mindPoisoning'] = $mpResult['status'];
                }
            }
        } catch (Throwable) {
            $outcome['mindPoisoning'] = 'unavailable';
        }

        return $outcome;
    }

    /**
     * @param array<string, mixed> $npc
     * @param list<array<string, mixed>> $memories
     * @param list<array<string, mixed>> $speech
     * @param array<string, mixed> $solo
     * @return list<array{role: string, content: string}>
     */
    public static function buildMessages(
        array $npc,
        array $memories,
        array $speech,
        array $solo,
        string $replyLanguage = 'auto',
    ): array {
        $turnLength = (string) ($solo['turnLength'] ?? 'normal');
        $lengthRule = match ($turnLength) {
            'short' => 'Keep it brief: one or two short sentences.',
            'long' => 'Allow a fuller reflection: three to five natural sentences.',
            default => 'Keep it natural: two or three sentences.',
        };
        $bystanders = ($solo['bystanders'] ?? 'exclude') === 'silent'
            ? 'Any nearby bystanders are silent scenery; do not address them.'
            : 'Omit bystander references unless directly relevant to the reflection.';
        $languageRule = strcasecmp($replyLanguage, 'auto') === 0 || $replyLanguage === ''
            ? 'Match the NPC profile and recent speech language naturally.'
            : "Write in language/locale: {$replyLanguage}.";

        $system = "Write a single first-person spoken self-reflection aloud for the selected Skyrim NPC, staying true to their identity and voice. "
            . "The Player is NOT a current dialogue partner: do not address the Player, expect a reply, or narrate new Player actions. "
            . "Grounded historical facts about the Player may be recalled in third person. "
            . "Output only the spoken line (maximum 500 characters), with no speaker prefix, no stage directions, and no quotes around the line. "
            . "{$lengthRule} {$bystanders} {$languageRule}";

        $lines = [];
        $lines[] = 'NPC: ' . trim((string) ($npc['name'] ?? 'NPC'));
        foreach (['bio' => 'Background', 'personality' => 'Personality', 'speechStyle' => 'Speech style'] as $key => $label) {
            $value = self::truncate((string) ($npc[$key] ?? ''), self::MAX_PROFILE_CHARS);
            if ($value !== '') {
                $lines[] = "{$label}: {$value}";
            }
        }

        $memoryLines = [];
        foreach (array_slice($memories, 0, 4) as $memory) {
            if (!is_array($memory)) {
                continue;
            }
            $text = self::truncate((string) ($memory['text'] ?? ''), self::MAX_MEMORY_CHARS);
            if ($text !== '') {
                $memoryLines[] = '- ' . $text;
            }
        }
        if ($memoryLines !== []) {
            $lines[] = "Memories:\n" . implode("\n", $memoryLines);
        }

        $speechLines = [];
        foreach (array_reverse(array_slice($speech, 0, 6)) as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $text = self::truncate((string) ($entry['text'] ?? ''), self::MAX_SPEECH_CHARS);
            if ($text === '') {
                continue;
            }
            $who = is_string($entry['speakerName'] ?? null) && trim($entry['speakerName']) !== ''
                ? trim($entry['speakerName']) : 'Someone';
            $to = is_string($entry['listenerName'] ?? null) && trim($entry['listenerName']) !== ''
                ? ' to ' . trim($entry['listenerName']) : '';
            $speechLines[] = "- {$who}{$to}: {$text}";
        }
        if ($speechLines !== []) {
            $lines[] = "Recent speech:\n" . implode("\n", $speechLines);
        }

        $sceneCard = trim((string) ($solo['sceneCard'] ?? ''));
        if ($sceneCard !== '') {
            $lines[] = 'Scene card: ' . self::truncate($sceneCard, 1000);
        }
        $lines[] = 'Direction: ' . self::truncate((string) ($solo['direction'] ?? ''), 2000);

        return [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => implode("\n\n", $lines)],
        ];
    }

    public static function cleanLine(string $raw, string $speakerName): ?string
    {
        $text = trim($raw);
        if ($text === '') {
            return null;
        }

        // Strip markdown code fences (e.g. ```json ... ```).
        if (preg_match('/\A```(?:json)?\s*\R(.*?)\R?```\z/is', $text, $match) === 1) {
            $text = trim($match[1]);
        }

        // Extract spoken text if the model returned a JSON object.
        if (str_starts_with($text, '{')) {
            $decoded = json_decode($text, true);
            if (is_array($decoded)) {
                foreach (['line', 'text', 'speech'] as $field) {
                    if (is_string($decoded[$field] ?? null)) {
                        $text = $decoded[$field];
                        break;
                    }
                }
            }
        }

        // Collapse whitespace and newlines.
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return null;
        }

        // Strip matching outer quotes.
        foreach ([['"', '"'], ['“', '”'], ["'", "'"]] as [$open, $close]) {
            if (mb_strlen($text, 'UTF-8') >= 2 && str_starts_with($text, $open) && str_ends_with($text, $close)) {
                $text = trim(mb_substr($text, mb_strlen($open, 'UTF-8'), mb_strlen($text, 'UTF-8') - mb_strlen($open, 'UTF-8') - mb_strlen($close, 'UTF-8'), 'UTF-8'));
                break;
            }
        }

        // Strip leading speaker prefix (e.g. "Lydia:" or "Lydia (softly):").
        $labels = array_unique(array_filter([
            trim($speakerName),
            'player',
            'the player',
            'npc',
            'speaker',
            'assistant',
            'narrator',
        ]));
        foreach ($labels as $label) {
            $pattern = '/\A' . preg_quote($label, '/') . '(?:\s+\([^)]{1,60}\))?\s*:\s*/iu';
            $stripped = preg_replace($pattern, '', $text);
            if (is_string($stripped) && $stripped !== $text) {
                $text = trim($stripped);
                break;
            }
        }

        // Strip leading/trailing asterisk stage directions when spoken text remains.
        $text = trim((string) preg_replace('/\A(?:\*[^*]{1,120}\*\s*)+/u', '', $text));
        $text = trim((string) preg_replace('/(?:\s*\*[^*]{1,120}\*)+\z/u', '', $text));
        if ($text === '') {
            return null;
        }

        if (mb_strlen($text, 'UTF-8') > self::MAX_LINE_CHARS) {
            $cut = mb_substr($text, 0, self::MAX_LINE_CHARS, 'UTF-8');
            $sentenceEnd = max(
                mb_strrpos($cut, '.', 0, 'UTF-8') ?: 0,
                mb_strrpos($cut, '!', 0, 'UTF-8') ?: 0,
                mb_strrpos($cut, '?', 0, 'UTF-8') ?: 0,
            );
            if ($sentenceEnd >= 120) {
                $text = trim(mb_substr($cut, 0, $sentenceEnd + 1, 'UTF-8'));
            } else {
                $space = mb_strrpos($cut, ' ', 0, 'UTF-8');
                $text = trim($space !== false && $space >= 120 ? mb_substr($cut, 0, $space, 'UTF-8') : $cut);
            }
        }

        return $text === '' ? null : $text;
    }

    private static function truncate(string $value, int $maxChars): string
    {
        $clean = trim($value);
        if ($clean === '' || mb_strlen($clean, 'UTF-8') <= $maxChars) {
            return $clean;
        }
        return rtrim(mb_substr($clean, 0, $maxChars, 'UTF-8')) . '...';
    }
}
