<?php

/**
 * The three dialogue hooks that keep a scene inside its cast.
 *
 * - dialogue.request.received: the next ordinary line starts or updates the staged scene, routes the line to the
 *   member who opens, and handles "end scene" and "wrap up: ...". A line the scene cannot take safely is skipped.
 * - dialogue.context.sections: on a member's turn, adds the scene rules, keeps the reply to the other member of a
 *   pair, leaves excluded bystanders out of the nearby lists and hides actions in a talk-only scene.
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
use LogicException;
use Throwable;

final class SceneRouting
{
    private const PLAYER_RID = '00000014';
    // Free scenes look up at most this many of the nearest present actors.
    private const FREE_SCAN = 12;
    // Unprompted kinds that wait while a scene with excluded bystanders is active.
    private const PAUSED_KINDS = ['idle', 'core_comment', 'narration', 'director', 'greeting'];

    public function __construct(private readonly PluginContext $context, private readonly SceneStore $store)
    {
    }

    /**
     * Starts, updates or ends the scene on the player's next ordinary line, and routes that line to the opener.
     */
    public function onRequest(DialogueRequestPayload $request): DialogueRequestPayload
    {
        $state = $this->store->read();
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

        // A wrap-up closes its own exchange; the next exchange finds the scene off.
        $active = $state['active'];
        if ($active !== null && is_array($active['closing'] ?? null) && ($active['closing']['chain_id'] ?? '') !== $chain) {
            $state['active'] = $active = null;
            $this->save($state);
            if ($state['pending'] === null) {
                return $request;
            }
        }

        if (($command['command'] ?? null) === 'end') {
            return $this->endFromGame($request, 'Private Conversation scene ended.');
        }
        if (!$ordinary) {
            if ($active !== null && $inputMode === 'continue' && ($active['exclude_player'] ?? true) === true) {
                return $this->refuse($request, $state, 'pcv_player_excluded', 'Private Conversation stopped a continue line that would include the player.');
            }

            return $request;
        }
        $speechMode = $dialogue['speech_mode'] ?? 'normal';
        if (in_array($speechMode, ['whisper', 'close'], true)) {
            return $active === null ? $request
                : $this->refuse($request, $state, 'pcv_special_mode', 'Private Conversation does not take whispered or close lines during a scene.');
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

                    return $this->refuse($request, $state, 'pcv_replacement_refused',
                        "Private Conversation could not start the new scene ({$problem}); the current scene continues.");
                }
                // A first scene stays queued and this line is answered as usual.
                $state['notice'] = ['text' => "Still waiting: {$problem}.", 'at' => $now];
                $this->save($state);
                $this->notify("Private Conversation is still waiting: {$problem}.");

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

                    return $this->refuse($request, $state, 'pcv_scene_not_eligible',
                        "Private Conversation ended the scene after five minutes of failed checks: {$problem}.");
                }

                return $this->refuse($request, $state, 'pcv_scene_not_eligible', "Private Conversation stopped this line: {$problem}.");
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
        $this->save($state);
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
            $keys = array_map(static fn (array $member): string => SceneText::nameKey($member['name']), $scene['members']);
            foreach (['nearbyActors', 'party'] as $section) {
                if (!is_array($turn->sections[$section] ?? null)) {
                    continue;
                }
                $turn = $turn->withSection($section, array_values(array_filter(
                    $turn->sections[$section],
                    static fn (mixed $row): bool => is_array($row) && in_array(SceneText::nameKey((string) ($row['name'] ?? '')), $keys, true)
                )));
            }
        }
        if (($scene['actions'] ?? false) !== true) {
            $names = [];
            foreach (is_array($turn->sections['actions'] ?? null) ? $turn->sections['actions'] : [] as $row) {
                $name = is_array($row) ? ($row['name'] ?? null) : null;
                if (is_string($name) && preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/', $name) === 1) {
                    $names[] = $name;
                }
            }
            if ($names !== []) {
                $turn = $turn->withoutActions(array_slice(array_values(array_unique($names)), 0, 128));
            }
        }

        // A scene turn renews the active timer. Writes are kept to a minute apart unless the round changed.
        $now = time();
        if ($now - (int) ($scene['last_turn_at'] ?? 0) >= 60 || ($scene['spoken'] ?? []) !== ($state['active']['spoken'] ?? [])) {
            $scene['last_turn_at'] = $now;
            $state['active'] = $scene;
            $this->save($state);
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
                    $members[] = ['id' => $npc['characterId'], 'name' => trim((string) $npc['name']) ?: $actor['name'], 'rid' => $actor['rid']];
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
                $kept[] = ['id' => (int) $member['id'], 'name' => (string) $member['name'], 'rid' => $rid,
                    'distance' => $byRid[$rid]['distance'] ?? INF];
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
        $this->context->log(Logger::INFO, 'Scene ended in game.');
        $this->notify($message);

        return $request->skip('pcv_scene_ended');
    }

    /**
     * Drops the line, keeps $state and tells the player why.
     *
     * @param array{pending: ?array, active: ?array, notice: ?array} $state
     */
    private function refuse(DialogueRequestPayload $request, array $state, string $reason, string $message): DialogueRequestPayload
    {
        $state['notice'] = ['text' => $message, 'at' => time()];
        $this->save($state);
        $this->context->log(Logger::INFO, "Line refused ({$reason}).");
        $this->notify($message);

        return $request->skip($reason);
    }

    /**
     * Saves the scene; before a save is loaded there is nothing to save to.
     *
     * @param array{pending: ?array, active: ?array, notice?: ?array} $state
     */
    private function save(array $state): void
    {
        try {
            $this->store->write($state);
        } catch (LogicException) {
            $this->context->log(Logger::WARN, 'Scene not saved: no save is loaded.');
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
