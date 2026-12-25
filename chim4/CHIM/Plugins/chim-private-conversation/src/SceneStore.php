<?php

/**
 * The staged and active scene of the current playthrough, kept in the plugin's saveStore so it follows saves.
 *
 * One document holds two parts: "pending" (armed on the page, waiting for the next ordinary line) and "active"
 * (started by that line). Both expire on real time like the CHIM (Legacy) version: a pending scene after 15
 * minutes, an active one after an hour without a scene turn, a closing one two minutes after its wrap-up line.
 */
declare(strict_types=1);

namespace ChimPrivateConversation;

use Chim\Managers\PluginManager\Api\PluginContext;
use InvalidArgumentException;

final class SceneStore
{
    public const KEY = 'scene';
    public const PENDING_TTL = 900;
    public const ACTIVE_TTL = 3600;
    public const CLOSING_TTL = 120;
    // After this long of consecutive failed eligibility checks, a refused line also ends the scene.
    public const FAILED_CHECK_END = 300;
    public const GROUP_MAX = 4;
    public const FREE_MAX = 6;
    public const CARD_MAX = 300;
    public const MODES = ['pair', 'group', 'free', 'solo'];
    // CHIM (Legacy)'s scene action groups CHIM has actions for. Intimate was SHARMAT's, which is not part of CHIM.
    public const ACTION_GROUPS = ['personal', 'physical'];

    public function __construct(private readonly PluginContext $context)
    {
    }

    /**
     * Returns {pending, active} with expired parts dropped; both null when nothing is staged or no save is loaded.
     *
     * @return array{pending: ?array, active: ?array, notice: ?array}
     */
    public function read(?int $now = null): array
    {
        $now ??= time();
        $stored = $this->context->saveStore()->get(self::KEY, null);
        $state = [
            'pending' => is_array($stored['pending'] ?? null) ? $stored['pending'] : null,
            'active' => is_array($stored['active'] ?? null) ? $stored['active'] : null,
            'notice' => is_array($stored['notice'] ?? null) ? $stored['notice'] : null,
        ];
        if ($state['pending'] !== null && $now - (int) ($state['pending']['armed_at'] ?? 0) > self::PENDING_TTL) {
            $state['pending'] = null;
        }
        $active = $state['active'];
        if ($active !== null) {
            $closing = is_array($active['closing'] ?? null) ? $active['closing'] : null;
            if ($now - (int) ($active['last_turn_at'] ?? 0) > self::ACTIVE_TTL
                || ($closing !== null && $now - (int) ($closing['at'] ?? 0) > self::CLOSING_TTL)) {
                $state['active'] = null;
            }
        }

        return $state;
    }

    /**
     * Saves the document, or deletes it when nothing is left. Throws \LogicException before a save is loaded.
     *
     * @param array{pending: ?array, active: ?array, notice?: ?array} $state
     */
    public function write(array $state): void
    {
        $store = $this->context->saveStore();
        if (($state['pending'] ?? null) === null && ($state['active'] ?? null) === null && ($state['notice'] ?? null) === null) {
            $store->delete(self::KEY);

            return;
        }
        $store->set(self::KEY, [
            'pending' => $state['pending'] ?? null,
            'active' => $state['active'] ?? null,
            'notice' => $state['notice'] ?? null,
        ]);
    }

    /**
     * Checks a form from the page and returns the scene configuration to stage, with its members' names.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws InvalidArgumentException With a message the page shows, when the form does not describe a valid scene.
     */
    public function normalizeConfig(array $input): array
    {
        $mode = $input['mode'] ?? null;
        if (!in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException('Choose Pair, Group, Free Scene or Solo Reflection.');
        }
        $bystanders = $input['bystanders'] ?? 'exclude';
        if (!in_array($bystanders, ['exclude', 'silent'], true)) {
            throw new InvalidArgumentException('Choose how other NPCs are treated.');
        }
        $card = is_string($input['card'] ?? null) ? trim($input['card']) : '';
        if ($card !== '' && (preg_match('//u', $card) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $card) === 1
            || mb_strlen($card, 'UTF-8') > self::CARD_MAX)) {
            throw new InvalidArgumentException('The scene card must be one line of at most ' . self::CARD_MAX . ' characters.');
        }
        $pace = $input['pace'] ?? 'normal';
        if (!in_array($pace, ['short', 'normal', 'long'], true)) {
            throw new InvalidArgumentException('Choose Short, Normal or Long turns.');
        }
        $groups = is_array($input['action_groups'] ?? null) ? array_values($input['action_groups']) : [];
        foreach ($groups as $group) {
            if (!in_array($group, self::ACTION_GROUPS, true)) {
                throw new InvalidArgumentException('Choose Personal or Physical actions, or none.');
            }
        }
        $groups = array_values(array_intersect(self::ACTION_GROUPS, $groups));
        // Solo and Free always leave the player out; Pair and Group let the player take part.
        $excludePlayer = in_array($mode, ['solo', 'free'], true) ? true : (($input['exclude_player'] ?? true) !== false);
        // CHIM's brawl and surrender are always against the player, so they need the player in the scene.
        if (in_array('physical', $groups, true) && $excludePlayer) {
            throw new InvalidArgumentException('Physical actions need the player in the scene: CHIM brawls only with the player.');
        }

        $config = [
            'id' => bin2hex(random_bytes(8)),
            'mode' => $mode,
            'members' => [],
            'opener' => null,
            'free_count' => null,
            'exclude_player' => $excludePlayer,
            'bystanders' => $bystanders,
            'card' => $card,
            'pace' => $mode === 'solo' ? 'normal' : $pace,
            'action_groups' => $groups,
            'armed_at' => time(),
        ];

        if ($mode === 'free') {
            $count = $input['free_count'] ?? self::FREE_MAX;
            if (!is_int($count) || $count < 2 || $count > self::FREE_MAX) {
                throw new InvalidArgumentException('Choose a free scene of 2 to ' . self::FREE_MAX . ' NPCs.');
            }
            $config['free_count'] = $count;

            return $config;
        }

        $ids = is_array($input['actor_ids'] ?? null) ? array_values($input['actor_ids']) : [];
        $ids = array_values(array_filter($ids, static fn (mixed $id): bool => $id !== null && $id !== '' && $id !== 0));
        [$min, $max, $message] = match ($mode) {
            'solo' => [1, 1, 'Choose one Reflecting NPC.'],
            'pair' => [2, 2, 'Choose two different NPCs.'],
            default => [2, self::GROUP_MAX, 'Choose two to four different NPCs.'],
        };
        $characterIds = [];
        foreach ($ids as $id) {
            if (!is_int($id) && !(is_string($id) && preg_match('/\A[1-9][0-9]{0,9}\z/', $id) === 1)) {
                throw new InvalidArgumentException($message);
            }
            $characterIds[] = (int) $id;
        }
        if (count($characterIds) < $min || count($characterIds) > $max || count(array_unique($characterIds)) !== count($characterIds)) {
            throw new InvalidArgumentException($message);
        }

        // The game's rid for each NPC, from the latest nearby report, so the next line can find it without a lookup.
        $rids = [];
        $nearby = $this->context->core()->world()->nearbyActors();
        foreach ([...(is_array($nearby['actors'] ?? null) ? $nearby['actors'] : []), ...$this->context->core()->party()] as $actor) {
            if (is_int($actor['characterId'] ?? null) && is_string($actor['rid'] ?? null) && $actor['rid'] !== '') {
                $rids[$actor['characterId']] ??= strtoupper($actor['rid']);
            }
        }
        $names = [];
        foreach ($characterIds as $characterId) {
            $npc = $this->context->core()->npcs()->get($characterId);
            $name = is_array($npc) ? trim((string) ($npc['name'] ?? '')) : '';
            if ($name === '') {
                throw new InvalidArgumentException('A selected NPC is no longer known to CHIM. Refresh the list.');
            }
            $key = SceneText::nameKey($name);
            if (isset($names[$key])) {
                throw new InvalidArgumentException('Two selected NPCs share the name ' . $name . '; choose NPCs with different names.');
            }
            $names[$key] = true;
            $rid = $rids[$characterId] ?? (is_string($npc['rid'] ?? null) ? strtoupper($npc['rid']) : null);
            $config['members'][] = ['id' => $characterId, 'name' => $name, 'rid' => $rid];
        }

        if ($mode === 'group' || $mode === 'pair') {
            $opener = $input['opener'] ?? 'auto';
            if ($opener !== 'auto' && $opener !== null && $opener !== '') {
                $opener = (int) $opener;
                if (!in_array($opener, $characterIds, true)) {
                    throw new InvalidArgumentException('Who Speaks First must be one of the selected NPCs.');
                }
                $config['opener'] = $opener;
            }
        }

        return $config;
    }

    /**
     * Returns the NPCs the page offers: those the game last saw around the player, then the party.
     *
     * @return array{observed_gamets: ?int, actors: list<array{id: int, name: string, source: string}>}
     */
    public function candidates(): array
    {
        $core = $this->context->core();
        $nearby = $core->world()->nearbyActors();
        $seen = [];
        $actors = [];
        foreach (is_array($nearby['actors'] ?? null) ? $nearby['actors'] : [] as $actor) {
            $id = is_int($actor['characterId'] ?? null) ? $actor['characterId'] : null;
            $name = trim((string) ($actor['name'] ?? ''));
            if ($id === null || $name === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $actors[] = ['id' => $id, 'name' => $name, 'source' => 'nearby'];
        }
        foreach ($core->party() as $member) {
            $id = is_int($member['characterId'] ?? null) ? $member['characterId'] : null;
            $name = trim((string) ($member['name'] ?? ''));
            if ($id === null || $name === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $actors[] = ['id' => $id, 'name' => $name, 'source' => 'party'];
        }

        return ['observed_gamets' => is_int($nearby['gamets'] ?? null) ? $nearby['gamets'] : null, 'actors' => $actors];
    }

    /**
     * Returns a stored scene's action groups; a scene staged before groups existed is talk only.
     *
     * @param array<string, mixed> $scene
     * @return list<string>
     */
    public static function actionGroups(array $scene): array
    {
        return array_values(array_intersect(self::ACTION_GROUPS, is_array($scene['action_groups'] ?? null) ? $scene['action_groups'] : []));
    }

    /**
     * Returns what the page shows about the scene: no character data beyond names and ids.
     *
     * @param array{pending: ?array, active: ?array, notice: ?array} $state
     * @return array<string, mixed>
     */
    public static function visible(array $state, ?int $now = null): array
    {
        $now ??= time();
        $describe = static function (?array $scene, string $clock, int $ttl) use ($now): ?array {
            if ($scene === null) {
                return null;
            }

            return [
                'id' => (string) ($scene['id'] ?? ''),
                'mode' => (string) ($scene['mode'] ?? ''),
                'members' => array_map(
                    static fn (array $member): array => ['id' => (int) $member['id'], 'name' => (string) $member['name']],
                    is_array($scene['members'] ?? null) ? $scene['members'] : []
                ),
                'opener' => $scene['opener'] ?? null,
                'free_count' => $scene['free_count'] ?? null,
                'exclude_player' => ($scene['exclude_player'] ?? true) === true,
                'bystanders' => (string) ($scene['bystanders'] ?? 'exclude'),
                'card' => (string) ($scene['card'] ?? ''),
                'pace' => (string) ($scene['pace'] ?? 'normal'),
                'action_groups' => self::actionGroups($scene),
                'closing' => is_array($scene['closing'] ?? null),
                'failing_since' => $scene['failing_since'] ?? null,
                'last_problem' => $scene['last_problem'] ?? null,
                'expires_in' => max(0, $ttl - ($now - (int) ($scene[$clock] ?? $now))),
            ];
        };
        $active = $describe($state['active'], 'last_turn_at', self::ACTIVE_TTL);
        $pending = $describe($state['pending'], 'armed_at', self::PENDING_TTL);

        return [
            'status' => $active !== null ? ($active['closing'] ? 'closing' : 'active') : ($pending !== null ? 'pending' : 'off'),
            'active' => $active,
            'pending' => $pending,
            'notice' => $state['notice'] ?? null,
        ];
    }
}
