<?php
declare(strict_types=1);

namespace PrivateConversation;

use Chim\Managers\PluginManager\Api\Payload\DialogueReplyCompletedEvent;
use Chim\Managers\PluginManager\Api\Payload\TurnCompletedEvent;
use Chim\Managers\PluginManager\Api\PluginContext;
use Closure;
use Throwable;

final class SceneManager
{
    public const MODE_BOUNDS = [
        'solo' => [1, 1],
        'pair' => [2, 2],
        'group' => [3, 4],
        'free' => [2, 6],
    ];

    public const ACTIVE_TURN_TTL_SECONDS = 150;
    public const SOLO_CLAIM_TTL_SECONDS = 90;

    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock
     * @param array<string, mixed>|null $overrides Optional test callables: playthroughActive, spectatorEnabled, nearbyActors, getNpc.
     */
    public function __construct(
        private readonly PluginContext $context,
        private readonly SceneStore $store,
        private readonly SoloReflector $reflector,
        ?Closure $clock = null,
        private readonly ?array $overrides = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        $playthroughActive = false;
        try {
            $playthroughActive = isset($this->overrides['playthroughActive'])
                ? (bool) ($this->overrides['playthroughActive'])()
                : ($this->context->core()->playthrough() !== null);
        } catch (Throwable) {
            $playthroughActive = false;
        }

        $spectatorEnabled = null;
        try {
            $value = isset($this->overrides['spectatorEnabled'])
                ? ($this->overrides['spectatorEnabled'])()
                : $this->context->core()->config()->get('player.spectator');
            $spectatorEnabled = is_bool($value) ? $value : null;
        } catch (Throwable) {
            $spectatorEnabled = null;
        }

        try {
            $state = $this->store->load();
            if ($this->expireStaleState($state) && $playthroughActive) {
                $this->store->save($state);
            }
        } catch (Throwable) {
            $state = SceneStore::emptyState();
        }

        return [
            'ok' => true,
            'playthroughActive' => $playthroughActive,
            'spectatorEnabled' => $spectatorEnabled,
            'phase' => $state['phase'],
            'scene' => $state['scene'],
            'activeTurn' => $this->publicActiveTurn($state['activeTurn']),
            'pendingSolo' => $state['pendingSolo'],
            'recentTurns' => $state['recentTurns'],
            'transcriptCount' => count($state['transcript']),
        ];
    }

    /** @return array<string, mixed> */
    public function cast(): array
    {
        try {
            $nearby = isset($this->overrides['nearbyActors'])
                ? ($this->overrides['nearbyActors'])()
                : $this->context->core()->world()->nearbyActors();
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'cast_unavailable', 'message' => 'Could not read nearby actors.'];
        }
        if (!is_array($nearby)) {
            return ['ok' => true, 'eventId' => null, 'gamets' => null, 'actors' => []];
        }

        $actors = [];
        foreach ($nearby['actors'] ?? [] as $row) {
            if (!is_array($row) || !is_int($row['characterId'] ?? null) || $row['characterId'] < 1) {
                continue;
            }
            $id = $row['characterId'];
            try {
                $profile = isset($this->overrides['getNpc'])
                    ? ($this->overrides['getNpc'])($id)
                    : $this->context->core()->npcs()->get($id);
            } catch (Throwable) {
                $profile = null;
            }
            if (is_array($profile) && ($profile['isDead'] ?? false) === true) {
                continue;
            }
            $name = is_array($profile) && is_string($profile['name'] ?? null) && trim($profile['name']) !== ''
                ? trim($profile['name'])
                : (is_string($row['name'] ?? null) ? trim($row['name']) : '');
            if ($name === '') {
                continue;
            }
            $actors[] = [
                'characterId' => $id,
                'name' => $name,
                'role' => is_string($row['role'] ?? null) ? $row['role'] : 'present',
            ];
        }

        return [
            'ok' => true,
            'eventId' => $nearby['eventId'] ?? null,
            'gamets' => $nearby['gamets'] ?? null,
            'actors' => $actors,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function arm(array $input): array
    {
        $mode = $input['mode'] ?? null;
        if (!is_string($mode) || !isset(self::MODE_BOUNDS[$mode])) {
            return ['ok' => false, 'error' => 'bad_request', 'message' => 'Choose solo, pair, group, or free mode.'];
        }

        $rawIds = $input['actorIds'] ?? null;
        if (!is_array($rawIds) || !array_is_list($rawIds)) {
            return ['ok' => false, 'error' => 'bad_request', 'message' => 'actorIds must be a list of NPC character IDs.'];
        }
        $actorIds = [];
        foreach ($rawIds as $id) {
            if (!is_int($id) || $id < 1 || in_array($id, $actorIds, true)) {
                return ['ok' => false, 'error' => 'bad_request', 'message' => 'actorIds must be unique positive integers.'];
            }
            $actorIds[] = $id;
        }
        [$min, $max] = self::MODE_BOUNDS[$mode];
        if (count($actorIds) < $min || count($actorIds) > $max) {
            return ['ok' => false, 'error' => 'bad_request', 'message' => "Mode '{$mode}' requires {$min} to {$max} NPCs."];
        }

        $includePlayer = $mode === 'solo' ? false : (($input['includePlayer'] ?? false) === true);
        $bystanders = ($input['bystanders'] ?? 'exclude') === 'silent' ? 'silent' : 'exclude';
        $turnLength = in_array($input['turnLength'] ?? 'normal', ['short', 'normal', 'long'], true)
            ? (string) ($input['turnLength'] ?? 'normal')
            : 'normal';
        $allowActions = ($input['allowActions'] ?? false) === true;

        $sceneCard = trim((string) ($input['sceneCard'] ?? ''));
        if (mb_strlen($sceneCard, 'UTF-8') > 1000) {
            return ['ok' => false, 'error' => 'bad_request', 'message' => 'Scene card must be 1,000 characters or fewer.'];
        }

        $defaultMaxTurns = $mode === 'pair' ? 4 : 1;
        $maxTurns = $input['maxTurns'] ?? $defaultMaxTurns;
        if (!is_int($maxTurns) || $maxTurns < 1 || $maxTurns > 8) {
            $maxTurns = $defaultMaxTurns;
        }
        if ($mode === 'solo') {
            $maxTurns = 1;
        }

        $actors = [];
        foreach ($actorIds as $id) {
            $name = $this->resolveNpcName($id);
            if ($name === null) {
                return ['ok' => false, 'error' => 'bad_request', 'message' => "NPC {$id} is unavailable or dead."];
            }
            $actors[] = ['characterId' => $id, 'name' => $name];
        }

        $state = $this->store->load();
        $state['phase'] = 'armed';
        $state['scene'] = [
            'id' => bin2hex(random_bytes(8)),
            'mode' => $mode,
            'actors' => $actors,
            'includePlayer' => $includePlayer,
            'bystanders' => $bystanders,
            'sceneCard' => $sceneCard,
            'turnLength' => $turnLength,
            'allowActions' => $allowActions,
            'maxTurns' => $maxTurns,
        ];
        $state['activeTurn'] = null;
        $state['pendingSolo'] = null;
        $state['transcript'] = [];

        try {
            $this->store->save($state);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'no_playthrough', 'message' => 'Load a save before arming a scene.'];
        }

        return $this->status();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function send(array $input): array
    {
        $state = $this->store->load();
        $this->expireStaleState($state);

        if ($state['phase'] !== 'armed' || !is_array($state['scene'])) {
            return ['ok' => false, 'error' => 'invalid_state', 'message' => 'Arm a scene before sending a turn.'];
        }
        $text = trim((string) ($input['text'] ?? ''));
        if ($text === '' || mb_strlen($text, 'UTF-8') > 2000) {
            return ['ok' => false, 'error' => 'bad_request', 'message' => 'Enter between 1 and 2,000 characters.'];
        }

        $requestId = null;
        if (is_string($input['requestId'] ?? null)) {
            $candidate = trim($input['requestId']);
            if ($candidate !== '' && strlen($candidate) <= 64) {
                $requestId = $candidate;
            }
        }
        if ($requestId !== null && SceneStore::hasRequestId($state, $requestId)) {
            $status = $this->status();
            $status['duplicate'] = true;
            return $status;
        }

        $scene = $state['scene'];
        if (($scene['mode'] ?? '') === 'solo') {
            return $this->queueSolo($state, $scene, $text, $requestId);
        }

        return $this->startConversationTurn($state, $scene, $input, $text, $requestId);
    }

    /** @return array<string, mixed> */
    public function pause(): array
    {
        $state = $this->store->load();
        if ($state['scene'] === null) {
            return ['ok' => false, 'error' => 'invalid_state', 'message' => 'No scene is staged.'];
        }
        $state['phase'] = 'paused';
        if (is_array($state['activeTurn'])) {
            $state['activeTurn']['autoRemaining'] = 0;
        }
        if (is_array($state['pendingSolo']) && ($state['pendingSolo']['status'] ?? null) === 'pending') {
            $state['pendingSolo']['status'] = 'cancelled';
            $state['pendingSolo']['error'] = 'scene_paused';
        }
        try {
            $this->store->save($state);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'no_playthrough', 'message' => 'No active playthrough.'];
        }
        return $this->status();
    }

    /** @return array<string, mixed> */
    public function resume(): array
    {
        $state = $this->store->load();
        if ($state['scene'] === null || $state['phase'] !== 'paused') {
            return ['ok' => false, 'error' => 'invalid_state', 'message' => 'No paused scene to resume.'];
        }
        $state['phase'] = 'armed';
        try {
            $this->store->save($state);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'no_playthrough', 'message' => 'No active playthrough.'];
        }
        return $this->status();
    }

    /** @return array<string, mixed> */
    public function end(): array
    {
        $state = $this->store->load();
        $state['phase'] = 'off';
        $state['scene'] = null;
        if (is_array($state['activeTurn'])) {
            $state['activeTurn']['autoRemaining'] = 0;
            $state['activeTurn'] = null;
        }
        if (is_array($state['pendingSolo']) && ($state['pendingSolo']['status'] ?? '') !== 'running') {
            $state['pendingSolo'] = null;
        }
        $state['transcript'] = [];
        try {
            $this->store->save($state);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'no_playthrough', 'message' => 'No active playthrough.'];
        }
        return $this->status();
    }

    public function onSaveLoaded(string $playthroughId): void
    {
        if ($playthroughId === '') {
            return;
        }
        try {
            $this->store->reset();
        } catch (Throwable) {
            // No active playthrough or save store unavailable during shutdown/startup.
        }
    }

    public function onPlayerInput(): void
    {
        try {
            $state = $this->store->load();
            if (!is_array($state['activeTurn']) || (int) ($state['activeTurn']['autoRemaining'] ?? 0) <= 0) {
                return;
            }
            $state['activeTurn']['autoRemaining'] = 0;
            $this->updateRecentTurn(
                $state,
                is_string($state['activeTurn']['turnId'] ?? null) ? $state['activeTurn']['turnId'] : null,
                null,
                'stopped_by_player',
            );
            $this->store->save($state);
        } catch (Throwable) {
            // Never interfere with ordinary player dialogue.
        }
    }

    public function onReplyCompleted(DialogueReplyCompletedEvent $event): void
    {
        if ($event->turnId === null) {
            return;
        }
        try {
            $state = $this->store->load();
            $active = $state['activeTurn'];
            $scene = $state['scene'];
            if (!is_array($active) || ($active['turnId'] ?? null) !== $event->turnId) {
                return;
            }

            if (is_string($active['asPlayer'] ?? null) && trim($active['asPlayer']) !== '') {
                SceneStore::appendTranscript($state, 'Player', (string) $active['speakerName'], $active['asPlayer']);
            }
            SceneStore::appendTranscript(
                $state,
                (string) $active['speakerName'],
                (string) $active['listenerName'],
                $event->text,
            );
            $this->updateRecentTurn($state, $event->turnId, 'spoken', null);

            $shouldContinue = $state['phase'] === 'armed'
                && is_array($scene)
                && (int) ($active['autoRemaining'] ?? 0) > 0
                && (int) ($active['listenerId'] ?? 0) > 0;

            if (!$shouldContinue) {
                $state['activeTurn'] = null;
                $this->store->save($state);
                return;
            }

            $nextSpeakerId = (int) $active['listenerId'];
            $nextListener = $this->pickNextListener($scene, $nextSpeakerId, (int) $active['speakerId']);
            if ($nextListener === null) {
                $state['activeTurn'] = null;
                $this->store->save($state);
                return;
            }

            $nextSpeakerName = $this->actorNameInScene($scene, $nextSpeakerId) ?? 'NPC';
            $nextListenerId = $nextListener['characterId'];
            $nextListenerName = $nextListener['name'];
            $marker = bin2hex(random_bytes(6));
            $instruction = "Continue the private conversation with {$nextListenerName}, responding naturally to what {$active['speakerName']} just said.";

            $nextTurn = [
                'turnId' => null,
                'marker' => $marker,
                'sceneId' => (string) $scene['id'],
                'speakerId' => $nextSpeakerId,
                'speakerName' => $nextSpeakerName,
                'listenerId' => $nextListenerId,
                'listenerName' => $nextListenerName,
                'asPlayer' => null,
                'direction' => $instruction,
                'autoRemaining' => max(0, (int) $active['autoRemaining'] - 1),
                'turnNumber' => (int) ($active['turnNumber'] ?? 1) + 1,
                'maxTurns' => (int) ($active['maxTurns'] ?? 1),
                'startedAt' => ($this->clock)(),
            ];
            $state['activeTurn'] = $nextTurn;
            $this->store->save($state);

            try {
                $turnId = $this->context->game()->startTurn(
                    $nextSpeakerId,
                    "[PCV:{$marker}]\n{$instruction}",
                    ['length' => 'full', 'rechat' => false],
                );
                $state['activeTurn']['turnId'] = $turnId;
                SceneStore::appendRecentTurn($state, [
                    'turnId' => $turnId,
                    'mode' => (string) $scene['mode'],
                    'speaker' => $nextSpeakerName,
                    'listener' => $nextListenerName,
                    'status' => 'queued',
                    'reason' => null,
                    'at' => ($this->clock)(),
                ]);
                $this->store->save($state);
            } catch (Throwable $exception) {
                $state['activeTurn'] = null;
                SceneStore::appendRecentTurn($state, [
                    'turnId' => null,
                    'mode' => (string) $scene['mode'],
                    'speaker' => $nextSpeakerName,
                    'listener' => $nextListenerName,
                    'status' => 'failed',
                    'reason' => 'continuation_failed',
                    'at' => ($this->clock)(),
                ]);
                $this->store->save($state);
            }
        } catch (Throwable) {
            // Keep hook failure contained.
        }
    }

    public function onTurnCompleted(TurnCompletedEvent $event): void
    {
        try {
            $state = $this->store->load();
            $changed = $this->updateRecentTurn($state, $event->turnId, $event->status, $event->reason);
            if ($event->status !== TurnCompletedEvent::SPOKEN
                && is_array($state['activeTurn'])
                && ($state['activeTurn']['turnId'] ?? null) === $event->turnId) {
                $state['activeTurn'] = null;
                $changed = true;
            }
            if ($changed) {
                $this->store->save($state);
            }
        } catch (Throwable) {
            // Keep hook failure contained.
        }
    }

    public function pendingSoloUnits(): int
    {
        try {
            $state = $this->store->load();
            $solo = $state['pendingSolo'];
            $scene = $state['scene'];
            return $state['phase'] === 'armed'
                && is_array($scene)
                && is_array($solo)
                && ($solo['status'] ?? null) === 'pending'
                && ($scene['id'] ?? null) === ($solo['sceneId'] ?? null) ? 1 : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    public function processNextSoloUnit(): string
    {
        try {
            $state = $this->store->load();
        } catch (Throwable) {
            return 'unavailable';
        }

        if ($this->expireStaleState($state)) {
            try {
                $this->store->save($state);
            } catch (Throwable) {
                return 'unavailable';
            }
        }

        $solo = $state['pendingSolo'];
        if (!is_array($solo) || ($solo['status'] ?? null) !== 'pending') {
            return 'idle';
        }

        if ($state['phase'] !== 'armed'
            || !is_array($state['scene'])
            || ($state['scene']['id'] ?? null) !== ($solo['sceneId'] ?? null)) {
            $state['pendingSolo']['status'] = 'cancelled';
            $state['pendingSolo']['error'] = 'scene_not_armed';
            try {
                $this->store->save($state);
            } catch (Throwable) {
                return 'unavailable';
            }
            return 'idle';
        }

        $solo['status'] = 'running';
        $solo['claimedAt'] = ($this->clock)();
        $state['pendingSolo'] = $solo;
        try {
            $this->store->save($state);
        } catch (Throwable) {
            return 'unavailable';
        }

        $shouldSpeak = function () use ($solo): bool {
            try {
                $fresh = $this->store->load();
                return $fresh['phase'] === 'armed'
                    && is_array($fresh['scene'])
                    && ($fresh['scene']['id'] ?? null) === ($solo['sceneId'] ?? null)
                    && is_array($fresh['pendingSolo'])
                    && ($fresh['pendingSolo']['id'] ?? null) === ($solo['id'] ?? null)
                    && ($fresh['pendingSolo']['status'] ?? null) === 'running';
            } catch (Throwable) {
                return false;
            }
        };

        $result = $this->reflector->execute($solo, $shouldSpeak);

        try {
            $fresh = $this->store->load();
            if (is_array($fresh['pendingSolo']) && ($fresh['pendingSolo']['id'] ?? null) === ($solo['id'] ?? null)) {
                if ($result['ok'] === true) {
                    $fresh['pendingSolo']['status'] = 'done';
                    $fresh['pendingSolo']['line'] = $result['line'];
                    $fresh['pendingSolo']['error'] = null;
                    if (isset($result['mindPoisoning']) && is_string($result['mindPoisoning'])) {
                        $fresh['pendingSolo']['mindPoisoning'] = $result['mindPoisoning'];
                    }
                    if (is_array($fresh['scene']) && ($fresh['scene']['id'] ?? null) === ($solo['sceneId'] ?? null)) {
                        SceneStore::appendTranscript(
                            $fresh,
                            (string) $solo['speakerName'],
                            (string) $solo['speakerName'],
                            $result['line'],
                        );
                    }
                    SceneStore::appendRecentTurn($fresh, [
                        'turnId' => null,
                        'mode' => 'solo',
                        'speaker' => (string) $solo['speakerName'],
                        'listener' => 'Self',
                        'status' => 'queued',
                        'reason' => null,
                        'line' => $result['line'],
                        'at' => ($this->clock)(),
                    ]);
                } elseif ($result['error'] === 'cancelled') {
                    $fresh['pendingSolo']['status'] = 'cancelled';
                    $fresh['pendingSolo']['error'] = 'cancelled';
                    SceneStore::appendRecentTurn($fresh, [
                        'turnId' => null,
                        'mode' => 'solo',
                        'speaker' => (string) $solo['speakerName'],
                        'listener' => 'Self',
                        'status' => 'cancelled',
                        'reason' => 'cancelled',
                        'at' => ($this->clock)(),
                    ]);
                } else {
                    $fresh['pendingSolo']['status'] = 'failed';
                    $fresh['pendingSolo']['error'] = $result['error'];
                    SceneStore::appendRecentTurn($fresh, [
                        'turnId' => null,
                        'mode' => 'solo',
                        'speaker' => (string) $solo['speakerName'],
                        'listener' => 'Self',
                        'status' => 'failed',
                        'reason' => $result['error'],
                        'at' => ($this->clock)(),
                    ]);
                }
                $this->store->save($fresh);
            }
        } catch (Throwable) {
            return 'unavailable';
        }

        return 'processed';
    }

    public function busy(int $characterId): bool
    {
        if ($characterId < 1) {
            return false;
        }
        try {
            $state = $this->store->load();
            if ($state['phase'] !== 'armed' || !is_array($state['scene'])) {
                return false;
            }
            $inCast = false;
            foreach ($state['scene']['actors'] ?? [] as $actor) {
                if (is_array($actor) && ($actor['characterId'] ?? null) === $characterId) {
                    $inCast = true;
                    break;
                }
            }
            if (!$inCast) {
                return false;
            }
            if (is_array($state['activeTurn'])) {
                return true;
            }
            return is_array($state['pendingSolo'])
                && in_array($state['pendingSolo']['status'] ?? null, ['pending', 'running'], true);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $scene
     * @return array<string, mixed>
     */
    private function queueSolo(array $state, array $scene, string $direction, ?string $requestId = null): array
    {
        $existing = $state['pendingSolo'];
        if (is_array($existing) && in_array($existing['status'] ?? null, ['pending', 'running'], true)) {
            return ['ok' => false, 'error' => 'solo_busy', 'message' => 'A solo reflection is already queued or running.'];
        }
        $actor = $scene['actors'][0] ?? null;
        if (!is_array($actor)) {
            return ['ok' => false, 'error' => 'invalid_state', 'message' => 'No NPC is staged for Solo reflection.'];
        }

        $state['pendingSolo'] = [
            'id' => bin2hex(random_bytes(8)),
            'sceneId' => (string) $scene['id'],
            'speakerId' => (int) $actor['characterId'],
            'speakerName' => (string) $actor['name'],
            'direction' => $direction,
            'sceneCard' => (string) ($scene['sceneCard'] ?? ''),
            'bystanders' => (string) ($scene['bystanders'] ?? 'exclude'),
            'turnLength' => (string) ($scene['turnLength'] ?? 'normal'),
            'status' => 'pending',
            'createdAt' => ($this->clock)(),
            'claimedAt' => null,
            'error' => null,
            'line' => null,
        ];
        if ($requestId !== null) {
            SceneStore::rememberRequestId($state, $requestId);
        }

        try {
            $this->store->save($state);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'no_playthrough', 'message' => 'No active playthrough.'];
        }

        try {
            $this->context->wakeWorker(SoloWorker::NAME);
        } catch (Throwable) {
            // Scheduled 5-second worker is the fallback.
        }

        $status = $this->status();
        $status['queued'] = true;
        return $status;
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $scene
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function startConversationTurn(array $state, array $scene, array $input, string $text, ?string $requestId = null): array
    {
        if (is_array($state['activeTurn'])) {
            return ['ok' => false, 'error' => 'turn_busy', 'message' => 'A conversation turn is already running.'];
        }

        $actors = $scene['actors'] ?? [];
        $speakerId = $input['speakerCharacterId'] ?? ($actors[0]['characterId'] ?? null);
        if (!is_int($speakerId) || $this->actorNameInScene($scene, $speakerId) === null) {
            return ['ok' => false, 'error' => 'bad_request', 'message' => 'Choose a speaker from the staged cast.'];
        }
        $speakerName = (string) $this->actorNameInScene($scene, $speakerId);

        $includePlayer = ($scene['includePlayer'] ?? false) === true;
        $listenerId = $input['listenerCharacterId'] ?? null;
        if ($listenerId === null) {
            if ($includePlayer) {
                $listenerId = 0;
            } else {
                $other = $this->pickNextListener($scene, $speakerId, $speakerId);
                $listenerId = $other['characterId'] ?? null;
            }
        }
        if (!is_int($listenerId) || $listenerId < 0) {
            return ['ok' => false, 'error' => 'bad_request', 'message' => 'Choose a valid listener.'];
        }
        if ($listenerId === 0) {
            if (!$includePlayer) {
                return ['ok' => false, 'error' => 'bad_request', 'message' => 'Enable Include me in the scene to address the player.'];
            }
            $listenerName = 'You';
        } else {
            if ($listenerId === $speakerId) {
                return ['ok' => false, 'error' => 'bad_request', 'message' => 'Speaker and listener must be different NPCs.'];
            }
            $name = $this->actorNameInScene($scene, $listenerId);
            if ($name === null) {
                return ['ok' => false, 'error' => 'bad_request', 'message' => 'Choose a listener from the staged cast.'];
            }
            $listenerName = $name;
        }

        if ($includePlayer) {
            $asPlayer = $text;
            $instruction = "Reply in character to the player's line within this private scene.";
        } else {
            $asPlayer = null;
            $instruction = $text;
        }

        $maxTurns = (int) ($scene['maxTurns'] ?? 1);
        $autoRemaining = $listenerId === 0 ? 0 : max(0, $maxTurns - 1);
        $marker = bin2hex(random_bytes(6));

        $state['activeTurn'] = [
            'turnId' => null,
            'marker' => $marker,
            'sceneId' => (string) $scene['id'],
            'speakerId' => $speakerId,
            'speakerName' => $speakerName,
            'listenerId' => $listenerId,
            'listenerName' => $listenerName,
            'asPlayer' => $asPlayer,
            'direction' => $instruction,
            'autoRemaining' => $autoRemaining,
            'turnNumber' => 1,
            'maxTurns' => $maxTurns,
            'startedAt' => ($this->clock)(),
        ];

        try {
            $this->store->save($state);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'no_playthrough', 'message' => 'No active playthrough.'];
        }

        $options = ['length' => 'full', 'rechat' => false];
        if ($asPlayer !== null) {
            $options['as_player'] = $asPlayer;
        }

        try {
            $turnId = $this->context->game()->startTurn($speakerId, "[PCV:{$marker}]\n{$instruction}", $options);
        } catch (Throwable $exception) {
            $state['activeTurn'] = null;
            SceneStore::appendRecentTurn($state, [
                'turnId' => null,
                'mode' => (string) $scene['mode'],
                'speaker' => $speakerName,
                'listener' => $listenerName,
                'status' => 'failed',
                'reason' => 'start_failed',
                'at' => ($this->clock)(),
            ]);
            try {
                $this->store->save($state);
            } catch (Throwable) {
            }
            return ['ok' => false, 'error' => 'turn_start_failed', 'message' => $exception->getMessage()];
        }

        $state['activeTurn']['turnId'] = $turnId;
        if ($requestId !== null) {
            SceneStore::rememberRequestId($state, $requestId);
        }
        SceneStore::appendRecentTurn($state, [
            'turnId' => $turnId,
            'mode' => (string) $scene['mode'],
            'speaker' => $speakerName,
            'listener' => $listenerName,
            'status' => 'queued',
            'reason' => null,
            'at' => ($this->clock)(),
        ]);
        $this->store->save($state);

        return $this->status();
    }

    /** @param array<string, mixed> $state */
    private function expireStaleState(array &$state): bool
    {
        $now = ($this->clock)();
        $changed = false;

        if (is_array($state['activeTurn'])) {
            $startedAt = (int) ($state['activeTurn']['startedAt'] ?? 0);
            if ($startedAt > 0 && ($now - $startedAt) >= self::ACTIVE_TURN_TTL_SECONDS) {
                $this->updateRecentTurn(
                    $state,
                    is_string($state['activeTurn']['turnId'] ?? null) ? $state['activeTurn']['turnId'] : null,
                    'expired',
                    'timeout',
                );
                $state['activeTurn'] = null;
                $changed = true;
            }
        }

        if (is_array($state['pendingSolo']) && ($state['pendingSolo']['status'] ?? null) === 'running') {
            $claimedAt = (int) ($state['pendingSolo']['claimedAt'] ?? 0);
            if ($claimedAt > 0 && ($now - $claimedAt) >= self::SOLO_CLAIM_TTL_SECONDS) {
                $state['pendingSolo']['status'] = 'failed';
                $state['pendingSolo']['error'] = 'worker_timeout';
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * @param array<string, mixed> $scene
     * @return array{characterId: int, name: string}|null
     */
    private function pickNextListener(array $scene, int $speakerId, int $previousSpeakerId): ?array
    {
        $actors = array_values(array_filter(
            is_array($scene['actors'] ?? null) ? $scene['actors'] : [],
            static fn (mixed $a): bool => is_array($a) && is_int($a['characterId'] ?? null) && is_string($a['name'] ?? null)
        ));
        if (count($actors) < 2) {
            return null;
        }
        if (($scene['mode'] ?? '') === 'pair' || count($actors) === 2) {
            foreach ($actors as $actor) {
                if ($actor['characterId'] !== $speakerId) {
                    return ['characterId' => $actor['characterId'], 'name' => $actor['name']];
                }
            }
            return null;
        }

        $count = count($actors);
        $index = 0;
        foreach ($actors as $i => $actor) {
            if ($actor['characterId'] === $speakerId) {
                $index = $i;
                break;
            }
        }
        for ($step = 1; $step < $count; ++$step) {
            $candidate = $actors[($index + $step) % $count];
            if ($candidate['characterId'] !== $speakerId && $candidate['characterId'] !== $previousSpeakerId) {
                return ['characterId' => $candidate['characterId'], 'name' => $candidate['name']];
            }
        }
        foreach ($actors as $actor) {
            if ($actor['characterId'] !== $speakerId) {
                return ['characterId' => $actor['characterId'], 'name' => $actor['name']];
            }
        }
        return null;
    }

    /** @param array<string, mixed> $scene */
    private function actorNameInScene(array $scene, int $characterId): ?string
    {
        foreach ($scene['actors'] ?? [] as $actor) {
            if (is_array($actor) && ($actor['characterId'] ?? null) === $characterId && is_string($actor['name'] ?? null)) {
                return $actor['name'];
            }
        }
        return null;
    }

    private function resolveNpcName(int $characterId): ?string
    {
        try {
            $npc = isset($this->overrides['getNpc'])
                ? ($this->overrides['getNpc'])($characterId)
                : $this->context->core()->npcs()->get($characterId);
            if (!is_array($npc) || ($npc['isDead'] ?? false) === true) {
                return null;
            }
            $name = is_string($npc['name'] ?? null) ? trim($npc['name']) : '';
            return $name === '' ? null : $name;
        } catch (Throwable) {
            return null;
        }
    }

    /** @param array<string, mixed> $state */
    private function updateRecentTurn(array &$state, ?string $turnId, ?string $status, ?string $reason): bool
    {
        if ($turnId === null) {
            return false;
        }
        foreach ($state['recentTurns'] as &$entry) {
            if (is_array($entry) && ($entry['turnId'] ?? null) === $turnId) {
                $updated = false;
                if ($status !== null && ($entry['status'] ?? null) !== $status) {
                    $entry['status'] = $status;
                    $updated = true;
                }
                if ($reason !== null && ($entry['reason'] ?? null) !== $reason) {
                    $entry['reason'] = $reason;
                    $updated = true;
                }
                return $updated;
            }
        }
        unset($entry);
        return false;
    }

    /**
     * @param array<string, mixed>|null $turn
     * @return array<string, mixed>|null
     */
    private function publicActiveTurn(?array $turn): ?array
    {
        if ($turn === null) {
            return null;
        }
        return [
            'turnId' => $turn['turnId'] ?? null,
            'speakerId' => $turn['speakerId'] ?? null,
            'speakerName' => $turn['speakerName'] ?? null,
            'listenerId' => $turn['listenerId'] ?? null,
            'listenerName' => $turn['listenerName'] ?? null,
            'turnNumber' => $turn['turnNumber'] ?? 1,
            'maxTurns' => $turn['maxTurns'] ?? 1,
            'autoRemaining' => $turn['autoRemaining'] ?? 0,
        ];
    }
}
