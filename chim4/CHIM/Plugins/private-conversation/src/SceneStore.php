<?php
declare(strict_types=1);

namespace PrivateConversation;

use Chim\Managers\PluginManager\Api\PluginStore;

final class SceneStore
{
    public const KEY = 'pcv_state';
    public const MAX_TRANSCRIPT = 16;
    public const MAX_RECENT_TURNS = 10;
    public const MAX_REQUEST_IDS = 16;

    public function __construct(private readonly PluginStore $store)
    {
    }

    /** @return array<string, mixed> */
    public static function emptyState(): array
    {
        return [
            'phase' => 'off',
            'scene' => null,
            'activeTurn' => null,
            'pendingSolo' => null,
            'transcript' => [],
            'recentTurns' => [],
            'recentRequestIds' => [],
        ];
    }

    /** @return array<string, mixed> */
    public function load(): array
    {
        $raw = $this->store->get(self::KEY, null);
        if (!is_array($raw)) {
            return self::emptyState();
        }
        $phase = $raw['phase'] ?? 'off';
        if (!in_array($phase, ['off', 'armed', 'paused'], true)) {
            $phase = 'off';
        }
        return [
            'phase' => $phase,
            'scene' => is_array($raw['scene'] ?? null) ? $raw['scene'] : null,
            'activeTurn' => is_array($raw['activeTurn'] ?? null) ? $raw['activeTurn'] : null,
            'pendingSolo' => is_array($raw['pendingSolo'] ?? null) ? $raw['pendingSolo'] : null,
            'transcript' => self::trimList($raw['transcript'] ?? [], self::MAX_TRANSCRIPT),
            'recentTurns' => self::trimList($raw['recentTurns'] ?? [], self::MAX_RECENT_TURNS),
            'recentRequestIds' => self::trimStrings($raw['recentRequestIds'] ?? [], self::MAX_REQUEST_IDS),
        ];
    }

    /** @param array<string, mixed> $state */
    public function save(array $state): void
    {
        $normalized = [
            'phase' => in_array($state['phase'] ?? null, ['off', 'armed', 'paused'], true) ? $state['phase'] : 'off',
            'scene' => is_array($state['scene'] ?? null) ? $state['scene'] : null,
            'activeTurn' => is_array($state['activeTurn'] ?? null) ? $state['activeTurn'] : null,
            'pendingSolo' => is_array($state['pendingSolo'] ?? null) ? $state['pendingSolo'] : null,
            'transcript' => self::trimList($state['transcript'] ?? [], self::MAX_TRANSCRIPT),
            'recentTurns' => self::trimList($state['recentTurns'] ?? [], self::MAX_RECENT_TURNS),
            'recentRequestIds' => self::trimStrings($state['recentRequestIds'] ?? [], self::MAX_REQUEST_IDS),
        ];
        $this->store->set(self::KEY, $normalized);
    }

    /** @return array<string, mixed> */
    public function reset(): array
    {
        $state = self::emptyState();
        $this->save($state);
        return $state;
    }

    /** @param array<string, mixed> $state */
    public static function appendTranscript(array &$state, string $speaker, string $listener, string $text): void
    {
        $text = trim($text);
        if ($text === '') {
            return;
        }
        $transcript = is_array($state['transcript'] ?? null) ? array_values($state['transcript']) : [];
        $transcript[] = [
            'speaker' => $speaker,
            'listener' => $listener,
            'text' => mb_strlen($text, 'UTF-8') > 1200 ? mb_substr($text, 0, 1200, 'UTF-8') : $text,
        ];
        $state['transcript'] = self::trimList($transcript, self::MAX_TRANSCRIPT);
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $entry
     */
    public static function appendRecentTurn(array &$state, array $entry): void
    {
        $recent = is_array($state['recentTurns'] ?? null) ? array_values($state['recentTurns']) : [];
        $recent[] = $entry;
        $state['recentTurns'] = self::trimList($recent, self::MAX_RECENT_TURNS);
    }

    /** @param array<string, mixed> $state */
    public static function hasRequestId(array $state, string $requestId): bool
    {
        $ids = $state['recentRequestIds'] ?? [];
        return is_array($ids) && in_array($requestId, $ids, true);
    }

    /** @param array<string, mixed> $state */
    public static function rememberRequestId(array &$state, string $requestId): void
    {
        $requestId = trim($requestId);
        if ($requestId === '' || strlen($requestId) > 64) {
            return;
        }
        $ids = self::trimStrings($state['recentRequestIds'] ?? [], self::MAX_REQUEST_IDS);
        $ids = array_values(array_filter($ids, static fn (string $id): bool => $id !== $requestId));
        $ids[] = $requestId;
        $state['recentRequestIds'] = self::trimStrings($ids, self::MAX_REQUEST_IDS);
    }

    /**
     * @param mixed $items
     * @return list<array<string, mixed>>
     */
    private static function trimList(mixed $items, int $max): array
    {
        if (!is_array($items)) {
            return [];
        }
        $list = array_values(array_filter($items, 'is_array'));
        if (count($list) > $max) {
            $list = array_slice($list, -$max);
        }
        return $list;
    }

    /**
     * @param mixed $items
     * @return list<string>
     */
    private static function trimStrings(mixed $items, int $max): array
    {
        if (!is_array($items)) {
            return [];
        }
        $result = [];
        foreach ($items as $item) {
            if (!is_string($item)) {
                continue;
            }
            $value = trim($item);
            if ($value === '' || strlen($value) > 64) {
                continue;
            }
            if (!in_array($value, $result, true)) {
                $result[] = $value;
            }
        }
        if (count($result) > $max) {
            $result = array_slice($result, -$max);
        }
        return $result;
    }
}
