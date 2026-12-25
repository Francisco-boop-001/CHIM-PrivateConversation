<?php

/**
 * The three dialogue hooks that keep a scene inside its cast.
 *
 * - dialogue.request.received: the next ordinary line starts or updates the staged scene, routes the line to the
 *   member who opens, and handles "end scene" and "wrap up: ...". A line the scene cannot take safely is skipped.
 * - dialogue.context.sections: on a member's turn, adds the scene rules, keeps the reply to the other member of a
 *   pair, leaves excluded bystanders out of the nearby lists and hides every action the scene's groups do not allow.
 * - dialogue.unprompted.decide: Rechat stays among the members (none for Solo or after a wrap-up), and idle lines,
 *   comments, narration, Director moments and greetings wait while bystanders are excluded.
 */
declare(strict_types=1);

namespace ChimPrivateConversation;

use Chim\Lib\Logger;
use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\DialogueRequestPayload;
use Chim\Managers\PluginManager\Api\Payload\UnpromptedDecisionPayload;
use Chim\Managers\PluginManager\Api\PluginContext;
use InvalidArgumentException;
use LogicException;
use Throwable;

final class SceneRouting
{
    private const PLAYER_RID = '00000014';
    // Free scenes look up at most this many of the nearest present actors.
    private const FREE_SCAN = 12;
    // Unprompted kinds that wait while a scene with excluded bystanders is active.
    private const PAUSED_KINDS = ['idle', 'core_comment', 'narration', 'director', 'greeting'];
    // CHIM's actions per scene action group (CHIM (Legacy): Drink, Toast, Consume, TakeASeat, Relax; Brawl, Surrender).
    // None of them takes an actor target: consume, toast and take_seat are the NPC's own, and brawl and surrender
    // are always against the player.
    private const GROUP_ACTIONS = [
        'personal' => ['consume', 'toast', 'take_seat'],
        'physical' => ['brawl', 'surrender'],
    ];
    // CHIM's built-in action names (server ActionsManager), hidden in a scene unless a group allows them. Some join
    // the list only after the hook (movement, combat, held item, Rechat rows); a hidden name leaves it last.
    private const CORE_ACTIONS = [
        'accept_gift', 'add_bounty', 'arrest_player', 'attack', 'brawl', 'cast_known_spell', 'check_inventory',
        'come_closer', 'consume', 'create_task', 'end_conversation', 'end_order', 'equip_gear', 'follow_actor',
        'follow_player', 'forgive_crime', 'give_gold_to', 'give_item_to', 'go_through', 'go_to_sleep', 'hire_carriage',
        'hire_ferry', 'inspect', 'inspect_surroundings', 'make_follower', 'move_to', 'offer_sale', 'open_inventory',
        'pay_bounty', 'perform_song', 'pick_up_item', 'read_book', 'remove_gear', 'rent_room', 'resolve_task',
        'resume_reading', 'return_back_home', 'set_pace', 'sheathe_weapon', 'stop_reading', 'surrender',
        'take_gold_from_player', 'take_held_item', 'take_seat', 'toast', 'training', 'travel_to', 'use_soulgaze',
        'vampire_feed', 'wait_here',
    ];

    public function __construct(
        private readonly PluginContext $context,
        private readonly SceneStore $store,
        private readonly ReflectionHandoff $reflection,
    ) {
    }

    /**
     * Starts, updates or ends the scene on the player's next ordinary line, and routes that line to the opener.
     */
    public function onRequest(DialogueRequestPayload $request): DialogueRequestPayload
    {
        $state = $read = $this->store->read();
        if ($state['pending'] === null && $state['active'] === null) {
            return $request;
        }
        $now = time();
        $input = $request->input;
        $chain = is_string($input['chain_id'] ?? null) ? $input['chain_id'] : '';
        $dialogue = is_array($input['dialogue'] ?? null) ? $input['dialogue'] : [];
        $inputMode = $dialogue['input_mode'] ?? null;
        $ordinary = in_array($inputMode, ['standard', 'voice'], true) && !array_key_exists('compliance', $dialogue);
        $command = $ordinary ? SceneText::command($request->text()) : null;
        // Another plugin dropped this line: no NPC answers it, so the scene does not move. "end scene" still ends it.
        if ($request->skipReason !== null) {
            return ($command['command'] ?? null) === 'end' ? $this->endFromGame($request, 'Private Conversation scene ended.') : $request;
        }
        // The player speaks again, so the last reflection reply is over.
        if (($state['active']['mode'] ?? null) === 'solo') {
            $this->reflection->flush('next_line');
        }

        // A wrap-up closes its own exchange; the next exchange finds the scene off. An "end scene" right after it
        // still ends the scene, so the command never reaches an NPC as dialogue.
        $active = $state['active'];
        if ($active !== null && is_array($active['closing'] ?? null) && ($active['closing']['chain_id'] ?? '') !== $chain) {
            $state['active'] = $active = null;
            if (!$this->save($state, $read)) {
                return $request;
            }
            $read = $state;
            if ($state['pending'] === null && ($command['command'] ?? null) !== 'end') {
                return $request;
            }
        }

        if (($command['command'] ?? null) === 'end') {
            return $this->endFromGame($request, 'Private Conversation scene ended.');
        }
        if (!$ordinary) {
            return $request;
        }
        $speechMode = $dialogue['speech_mode'] ?? 'normal';
        if (in_array($speechMode, ['whisper', 'close'], true)) {
            return $active === null ? $request
                : $this->refuse($request, $state, $read, 'pcv_special_mode', 'Private Conversation does not take whispered or close lines during a scene.');
        }
        // Solo has no closing turn, so "wrap up" ends an active or queued reflection.
        if (($command['command'] ?? null) === 'wrap'
            && (($active['mode'] ?? null) === 'solo' || ($state['pending']['mode'] ?? null) === 'solo')) {
            return $this->endFromGame($request, 'Private Conversation reflection ended.');
        }

        $present = $this->present($request);
        $started = false;
        if ($state['pending'] !== null) {
            [$scene, $problem] = $this->resolve($state['pending'], $present, true);
            if ($scene === null) {
                if ($active !== null) {
                    $state['pending'] = null;

                    return $this->refuse($request, $state, $read, 'pcv_replacement_refused',
                        "Private Conversation could not start the new scene ({$problem}); the current scene continues.");
                }
                // A first scene stays queued and this line is answered as usual.
                $state['notice'] = ['text' => "Still waiting: {$problem}.", 'at' => $now];
                if ($this->save($state, $read)) {
                    $this->notify("Private Conversation is still waiting: {$problem}.");
                }

                return $request;
            }
            $scene += ['activated_at' => $now, 'spoken' => [], 'closing' => null];
            $state['pending'] = null;
            $started = true;
        } else {
            [$scene, $problem] = $this->resolve($active, $present, false);
            if ($scene === null) {
                $active['failing_since'] = is_int($active['failing_since'] ?? null) ? $active['failing_since'] : $now;
                $active['last_problem'] = $problem;
                $state['active'] = $active;
                if ($now - $active['failing_since'] >= SceneStore::FAILED_CHECK_END) {
                    $state['active'] = null;

                    return $this->refuse($request, $state, $read, 'pcv_scene_not_eligible',
                        "Private Conversation ended the scene after five minutes of failed checks: {$problem}.");
                }

                return $this->refuse($request, $state, $read, 'pcv_scene_not_eligible', "Private Conversation stopped this line: {$problem}.");
            }
        }

        $wrap = ($command['command'] ?? null) === 'wrap';
        $direction = $wrap ? $command['direction'] : $request->text();
        $routing = is_array($input['routing'] ?? null) ? $input['routing'] : [];
        $targetRid = ($routing['target_mode'] ?? null) === 'direct' && is_string($routing['listener_rid'] ?? null)
            ? strtoupper($routing['listener_rid']) : null;
        $targetId = null;
        foreach ($scene['members'] as $member) {
            if ($targetRid !== null && $member['rid'] === $targetRid) {
                $targetId = $member['id'];
            }
        }
        $opener = SceneText::pickOpener($direction, $scene['members'], is_int($scene['opener'] ?? null) ? $scene['opener'] : null,
            $targetId, $scene['mode'] === 'free');
        $request = $request->withListener($opener['rid']);
        if ($wrap) {
            // The closing direction replaces "wrap up: ..." so the command itself is never answered.
            $request = $request->withText($direction);
            $scene['closing'] = ['chain_id' => $chain, 'at' => $now];
        }
        $scene['last_turn_at'] = $now;
        $scene['failing_since'] = null;
        $scene['last_problem'] = null;
        $state['active'] = $scene;
        $state['notice'] = null;
        if (!$this->save($state, $read)) {
            // An End, an Arm or a wrap-up was saved since this line was read: it wins; this line still goes to the opener.
            return $request;
        }
        $names = implode(', ', array_column($scene['members'], 'name'));
        $this->context->log(Logger::INFO, ($started ? 'Scene started' : 'Scene line routed') . " ({$scene['mode']}, opener {$opener['id']}, "
            . count($scene['members']) . ' members' . ($wrap ? ', wrap-up' : '') . ').');
        if ($started) {
            $this->notify("Private Conversation started: {$names}.");
        }

        return $request;
    }

    /**
     * Adds the scene rules to a member's prompt and narrows the reply to the scene.
     */
    public function onSections(ContextSectionsPayload $turn): ContextSectionsPayload
    {
        $state = $this->store->read();
        $scene = $state['active'];
        $npcId = $turn->npcCharacterId;
        if ($scene === null || $npcId === null) {
            return $turn;
        }
        $speaker = null;
        foreach ($scene['members'] as $member) {
            if ($member['id'] === $npcId) {
                $speaker = $member;
            }
        }
        if ($speaker === null) {
            return $turn;
        }
        $closing = is_array($scene['closing'] ?? null) && $turn->chainId !== null && $turn->chainId === ($scene['closing']['chain_id'] ?? null)
            && $turn->turnKind() === 'player';

        // Groups of three or more: prefer members who have not spoken this round.
        $unspoken = [];
        $memberIds = array_column($scene['members'], 'id');
        if ($scene['mode'] !== 'solo' && count($memberIds) >= 3) {
            $spoken = array_values(array_intersect(is_array($scene['spoken'] ?? null) ? $scene['spoken'] : [], $memberIds));
            if (array_diff($memberIds, $spoken) === []) {
                $spoken = [];
            }
            foreach ($scene['members'] as $member) {
                if ($member['id'] !== $npcId && !in_array($member['id'], $spoken, true)) {
                    $unspoken[] = $member['name'];
                }
            }
            $spoken[] = $npcId;
            $scene['spoken'] = array_values(array_unique($spoken));
        }

        $turn = $turn->withPluginSection('private_conversation', SceneText::sceneLines($scene, $speaker['name'], $closing, $unspoken),
            'general_instructions');
        if ($scene['mode'] !== 'solo' && count($memberIds) === 2) {
            foreach ($memberIds as $memberId) {
                if ($memberId !== $npcId) {
                    $turn = $turn->withForcedListener($memberId);
                }
            }
        }
        if (($scene['bystanders'] ?? 'exclude') === 'exclude') {
            foreach (['nearbyActors', 'party'] as $section) {
                if (is_array($turn->sections[$section] ?? null)) {
                    $turn = $turn->withSection($section, self::membersOnly($turn->sections[$section], $scene['members']));
                }
            }
        }
        $allowed = [];
        foreach (SceneStore::actionGroups($scene) as $group) {
            $allowed = [...$allowed, ...self::GROUP_ACTIONS[$group]];
        }
        // Hide every action this turn offers, then every built-in one that may join after the hook, but the allowed
        // ones. A turn hides at most 128 names, other plugins' included, so the offered ones go first.
        $names = [];
        foreach (is_array($turn->sections['actions'] ?? null) ? $turn->sections['actions'] : [] as $row) {
            $name = is_array($row) ? ($row['name'] ?? null) : null;
            if (is_string($name) && preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/', $name) === 1) {
                $names[] = $name;
            }
        }
        $hidden = array_values(array_diff(array_unique([...$names, ...self::CORE_ACTIONS]), $allowed, $turn->hiddenActions()));
        $room = max(0, 128 - count($turn->hiddenActions()));
        try {
            $turn = $hidden === [] || $room === 0 ? $turn : $turn->withoutActions(array_slice($hidden, 0, $room));
            if (count($hidden) > $room) {
                $this->context->log(Logger::WARN, 'Scene actions left visible (a turn hides at most 128): '
                    . implode(', ', array_slice($hidden, $room)) . '.');
            }
        } catch (InvalidArgumentException $error) {
            $this->context->log(Logger::ERROR, 'Scene actions not hidden: ' . $error->getMessage());
        }

        // A scene turn renews the active timer. Writes are kept to a minute apart unless the round changed. Only the
        // timer and the round go onto the document as it is now, so an End, an Arm or a wrap-up saved meanwhile stays.
        $now = time();
        if ($now - (int) ($scene['last_turn_at'] ?? 0) >= 60 || ($scene['spoken'] ?? []) !== ($state['active']['spoken'] ?? [])) {
            $fresh = $this->store->read();
            if ($fresh['active'] !== null && ($fresh['active']['id'] ?? null) === ($scene['id'] ?? null)) {
                $fresh['active']['last_turn_at'] = $now;
                $fresh['active']['spoken'] = $scene['spoken'] ?? [];
                $this->save($fresh);
            }
        }

        return $turn;
    }

    /**
     * Keeps Rechat among the members and pauses background talk while bystanders are excluded.
     */
    public function onUnprompted(UnpromptedDecisionPayload $decision): UnpromptedDecisionPayload
    {
        $state = $this->store->read();
        $scene = $state['active'];
        if ($scene === null) {
            return $decision;
        }
        if ($decision->kind === 'rechat') {
            if (is_array($scene['closing'] ?? null)) {
                // Nobody answers the parting line; the scene ends with it.
                $state['active'] = null;
                $this->save($state);
                $this->context->log(Logger::INFO, 'Scene wrapped up.');

                return $decision->skip('pcv_scene_closed');
            }
            if ($scene['mode'] === 'solo') {
                return $decision->skip('pcv_solo_no_rechat');
            }

            return $decision->withCandidates(array_column($scene['members'], 'id'));
        }
        if (in_array($decision->kind, self::PAUSED_KINDS, true) && ($scene['bystanders'] ?? 'exclude') === 'exclude') {
            return $decision->skip('pcv_private_scene');
        }

        return $decision;
    }

    /**
     * Keeps the rows of a nearby or party list that are scene members, at most one per member.
     *
     * Rows carry only a name: nearbyActors rows are {name, distance, ...}, party rows plain names. A member matches
     * by its CHIM name or the name the game gave it on the scene's last line. When a bystander shares a member's name,
     * only the nearest row of that name stays, so the list never shows more people of that name than the scene has.
     *
     * @param list<mixed> $rows
     * @param list<array<string, mixed>> $members
     * @return list<mixed>
     */
    private static function membersOnly(array $rows, array $members): array
    {
        $slots = [];
        foreach ($members as $index => $member) {
            foreach ([$member['name'] ?? '', $member['game_name'] ?? ''] as $name) {
                if (is_string($name) && trim($name) !== '') {
                    $slots[SceneText::nameKey($name)] = $index;
                }
            }
        }
        $ordered = $rows;
        uasort($ordered, static fn (mixed $left, mixed $right): int =>
            (is_array($left) && is_numeric($left['distance'] ?? null) ? (float) $left['distance'] : INF)
            <=> (is_array($right) && is_numeric($right['distance'] ?? null) ? (float) $right['distance'] : INF));
        $keep = [];
        $taken = [];
        foreach ($ordered as $position => $row) {
            $name = is_array($row) ? ($row['name'] ?? null) : $row;
            $slot = is_string($name) ? ($slots[SceneText::nameKey($name)] ?? null) : null;
            if ($slot !== null && !isset($taken[$slot])) {
                $taken[$slot] = true;
                $keep[$position] = true;
            }
        }

        return array_values(array_filter($rows, static fn (mixed $row, int|string $position): bool => isset($keep[$position]),
            ARRAY_FILTER_USE_BOTH));
    }

    /**
     * Returns the NPCs present for this line, nearest first, without the player or creatures.
     *
     * @return list<array{rid: string, name: string, distance: float, managed: bool}>
     */
    private function present(DialogueRequestPayload $request): array
    {
        $raw = [];
        foreach (is_array($request->input['actors']['present'] ?? null) ? $request->input['actors']['present'] : [] as $actor) {
            if (is_array($actor) && is_string($actor['rid'] ?? null)) {
                $raw[strtoupper($actor['rid'])] = $actor;
            }
        }
        $present = [];
        foreach ($request->presentActors() as $actor) {
            if ($actor['rid'] === self::PLAYER_RID) {
                continue;
            }
            $extra = $raw[$actor['rid']] ?? [];
            $present[] = $actor + [
                'distance' => is_numeric($extra['distance'] ?? null) ? (float) $extra['distance'] : INF,
                'managed' => ($extra['managed'] ?? true) !== false,
            ];
        }
        usort($present, static fn (array $left, array $right): int => $left['distance'] <=> $right['distance']);

        return $present;
    }

    /**
     * Checks a scene's cast against the NPCs present for this line.
     *
     * Pair and Solo need every member. Group and Free may drop members while two remain. A pending free scene takes
     * the nearest NPCs CHIM knows, up to its count; duplicate names fail closed. Returns [scene, null] or [null, why].
     *
     * @param array<string, mixed> $scene
     * @param list<array{rid: string, name: string, distance: float, managed: bool}> $present
     * @return array{0: ?array, 1: ?string}
     */
    private function resolve(array $scene, array $present, bool $activating): array
    {
        $nameCounts = [];
        foreach ($present as $actor) {
            $key = SceneText::nameKey($actor['name']);
            $nameCounts[$key] = ($nameCounts[$key] ?? 0) + 1;
        }

        if ($scene['mode'] === 'free' && $activating) {
            $members = [];
            foreach (array_slice($present, 0, self::FREE_SCAN) as $actor) {
                if (count($members) >= (int) $scene['free_count']) {
                    break;
                }
                if (!$actor['managed'] || ($nameCounts[SceneText::nameKey($actor['name'])] ?? 0) !== 1) {
                    continue;
                }
                $npc = $this->context->core()->npcs()->byRid($actor['rid']);
                if (is_array($npc) && is_int($npc['characterId'] ?? null)) {
                    $members[] = ['id' => $npc['characterId'], 'name' => trim((string) $npc['name']) ?: $actor['name'], 'rid' => $actor['rid'],
                        'game_name' => $actor['name']];
                }
            }
            if (count($members) < 2) {
                return [null, 'fewer than two NPCs CHIM knows are nearby'];
            }
            $scene['members'] = $members;

            return [$scene, null];
        }

        $byRid = array_column($present, null, 'rid');
        $kept = [];
        $missing = [];
        foreach ($scene['members'] as $member) {
            $rid = is_string($member['rid'] ?? null) ? strtoupper($member['rid']) : '';
            $here = $rid !== '' && isset($byRid[$rid]);
            if (!$here) {
                // The stored rid may be stale (a placed copy, a new load): accept a present actor of the same name only
                // when CHIM resolves it to this NPC.
                foreach ($present as $actor) {
                    if (SceneText::nameKey($actor['name']) !== SceneText::nameKey($member['name'])) {
                        continue;
                    }
                    $npc = $this->context->core()->npcs()->byRid($actor['rid']);
                    if (($npc['characterId'] ?? null) === $member['id']) {
                        $rid = $actor['rid'];
                        $here = true;
                        break;
                    }
                }
            }
            if ($here) {
                // The game's name for the member on this line, which the turn's nearby lists use.
                $kept[] = ['id' => (int) $member['id'], 'name' => (string) $member['name'], 'rid' => $rid,
                    'game_name' => (string) ($byRid[$rid]['name'] ?? $member['name']), 'distance' => $byRid[$rid]['distance'] ?? INF];
            } else {
                $missing[] = (string) $member['name'];
            }
        }
        if (in_array($scene['mode'], ['pair', 'solo'], true) && $missing !== []) {
            return [null, implode(' and ', $missing) . (count($missing) === 1 ? ' is' : ' are') . ' not nearby'];
        }
        if (count($kept) < ($scene['mode'] === 'solo' ? 1 : 2)) {
            return [null, 'fewer than two scene members are nearby'];
        }
        if ($scene['mode'] === 'free') {
            usort($kept, static fn (array $left, array $right): int => $left['distance'] <=> $right['distance']);
        }
        $scene['members'] = array_map(static fn (array $member): array => array_diff_key($member, ['distance' => true]), $kept);
        if (is_int($scene['opener'] ?? null) && !in_array($scene['opener'], array_column($kept, 'id'), true)) {
            $scene['opener'] = null;
        }

        return [$scene, null];
    }

    /**
     * Ends the staged and active scene from an in-game command; the command line reaches no NPC.
     */
    private function endFromGame(DialogueRequestPayload $request, string $message): DialogueRequestPayload
    {
        $this->save(['pending' => null, 'active' => null, 'notice' => ['text' => 'Ended in game.', 'at' => time()]]);
        $this->reflection->flush('scene_ended');
        $this->context->log(Logger::INFO, 'Scene ended in game.');
        $this->notify($message);

        return $request->skip('pcv_scene_ended');
    }

    /**
     * Drops the line, keeps $state and tells the player why.
     *
     * @param array{pending: ?array, active: ?array, notice: ?array} $state
     * @param array{pending: ?array, active: ?array, notice: ?array} $read The document as this line read it.
     */
    private function refuse(DialogueRequestPayload $request, array $state, array $read, string $reason, string $message): DialogueRequestPayload
    {
        $state['notice'] = ['text' => $message, 'at' => time()];
        $this->save($state, $read);
        $this->context->log(Logger::INFO, "Line refused ({$reason}).");
        $this->notify($message);

        return $request->skip($reason);
    }

    /**
     * Saves the scene and returns whether it did; before a save is loaded there is nothing to save to.
     *
     * With $read (the document as the handler read it), saves only while the staged and active scene and the wrap-up
     * marker are still the ones read, so an End, an Arm or a wrap-up saved by another request meanwhile is kept.
     *
     * @param array{pending: ?array, active: ?array, notice?: ?array} $state
     * @param array{pending: ?array, active: ?array, notice: ?array}|null $read
     */
    private function save(array $state, ?array $read = null): bool
    {
        try {
            if ($read !== null) {
                $now = $this->store->read();
                if (($now['pending']['id'] ?? null) !== ($read['pending']['id'] ?? null)
                    || ($now['active']['id'] ?? null) !== ($read['active']['id'] ?? null)
                    || ($now['active']['closing'] ?? null) !== ($read['active']['closing'] ?? null)) {
                    $this->context->log(Logger::INFO, 'Scene not saved: it changed while this line was handled.');

                    return false;
                }
            }
            $this->store->write($state);

            return true;
        } catch (LogicException) {
            $this->context->log(Logger::WARN, 'Scene not saved: no save is loaded.');

            return false;
        }
    }

    /**
     * Shows one HUD line when the player wants notices.
     */
    private function notify(string $text): void
    {
        if ($this->context->setting('show_notices') !== true) {
            return;
        }
        try {
            // Held one second in chim, so the line the game waits on never waits for the push.
            $this->context->game()->notify(mb_substr($text, 0, 160, 'UTF-8'), ['delay_seconds' => 1]);
        } catch (Throwable $error) {
            $this->context->log(Logger::DEBUG, 'Notice not shown: ' . $error->getMessage());
        }
    }
}
