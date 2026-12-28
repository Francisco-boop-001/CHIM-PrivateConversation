<?php
declare(strict_types=1);

use Chim\Managers\PluginManager\Api\ActionProvider;
use Chim\Managers\PluginManager\Api\Core\CoreService;
use Chim\Managers\PluginManager\Api\GameNotConnectedException;
use Chim\Managers\PluginManager\Api\GameService;
use Chim\Managers\PluginManager\Api\Hooks;
use Chim\Managers\PluginManager\Api\LlmService;
use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\DialogueReplyCompletedEvent;
use Chim\Managers\PluginManager\Api\Payload\PromptMessagesPayload;
use Chim\Managers\PluginManager\Api\Payload\TurnCompletedEvent;
use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Managers\PluginManager\Api\PluginDatabase;
use Chim\Managers\PluginManager\Api\PluginRegistrar;
use Chim\Managers\PluginManager\Api\PluginStore;
use Chim\Managers\PluginManager\Api\SttService;
use Chim\Managers\PluginManager\Api\TtsService;
use Chim\Managers\PluginManager\Api\TurnKind;
use Chim\Managers\PluginManager\Api\VisionService;
use Chim\Managers\PluginManager\Api\WorkerLimits;
use Chim\Managers\PluginManager\Api\WorkerReport;
use Chim\Managers\PluginManager\ManifestReader;
use Chim\Managers\PluginManager\VersionConstraint;
use Chim\Workers\WorkerInterface;
use PHPUnit\Framework\TestCase;
use PrivateConversation\Plugin;
use PrivateConversation\SceneHooks;
use PrivateConversation\SceneManager;
use PrivateConversation\SceneStore;
use PrivateConversation\SoloReflector;
use PrivateConversation\SoloWorker;

$pluginSrc = dirname(__DIR__, 2) . '/chim4/CHIM/Plugins/private-conversation/src';
foreach (['SceneStore.php', 'SoloReflector.php', 'SceneHooks.php', 'SceneManager.php', 'SoloWorker.php', 'Plugin.php'] as $file) {
    require_once $pluginSrc . '/' . $file;
}

final class PrivateConversationTest extends TestCase
{
    private const PLUGIN_DIR = __DIR__ . '/../../chim4/CHIM/Plugins/private-conversation';

    public function testManifestAndPluginRegistrationMatchChim4Contract(): void
    {
        $manifest = (new ManifestReader())->read(self::PLUGIN_DIR);
        self::assertSame('private-conversation', $manifest->id);
        self::assertSame('0.2.0-beta.1', $manifest->version);
        self::assertSame('ingame/index.html', $manifest->ingamePage);
        self::assertSame('index.php', $manifest->page['url'] ?? null);
        self::assertSame(['mind-poisoning' => '^0.2.0-beta.1'], $manifest->suggests);
        $mpConstraint = VersionConstraint::parse($manifest->suggests['mind-poisoning']);
        self::assertTrue($mpConstraint->allows('0.2.0-beta.1'));
        self::assertTrue($mpConstraint->allows('0.2.0'));
        self::assertFalse($mpConstraint->allows('0.3.0'));
        self::assertArrayHasKey(SoloWorker::NAME, $manifest->workerIntervals);

        $context = new TestPluginContext();
        $registrar = new TestPluginRegistrar($context);
        (new Plugin())->register($registrar);

        self::assertSame([
            Hooks::SAVE_LOADED,
            Hooks::DIALOGUE_REQUEST_RECEIVED,
            Hooks::DIALOGUE_CONTEXT_SECTIONS,
            Hooks::DIALOGUE_PROMPT_MESSAGES,
            Hooks::DIALOGUE_REPLY_COMPLETED,
            Hooks::PLUGIN_TURN_COMPLETED,
        ], $registrar->hooks);
        self::assertSame([SoloWorker::NAME], array_keys($registrar->workers));
        self::assertArrayHasKey('availability', $registrar->services);
        self::assertSame([
            'GET status',
            'GET cast',
            'POST arm',
            'POST send',
            'POST submit',
            'POST pause',
            'POST resume',
            'POST end',
        ], array_keys($registrar->routes));
    }

    public function testSoloReflectionEndToEndUsesContextAndSpeaksOnce(): void
    {
        $now = 1000;
        $capturedMessages = null;
        $said = [];

        $context = new TestPluginContext();
        $store = new SceneStore($context->saveStore());
        $reflector = new SoloReflector($context, [
            'getNpc' => static fn (int $id): array => [
                'characterId' => $id,
                'name' => 'Lydia',
                'isDead' => false,
                'bio' => 'Sworn housecarl of Whiterun.',
                'personality' => 'Loyal and wry.',
                'speechStyle' => 'Direct Nordic phrasing.',
            ],
            'listMemories' => static fn (int $id): array => [
                ['text' => 'Carried three dragon bones up the steps.'],
            ],
            'recentSpeech' => static fn (int $id): array => [
                ['speakerName' => 'Aela', 'listenerName' => 'Lydia', 'text' => 'The watch is short tonight.'],
            ],
            'replyLanguage' => static fn (int $id): string => 'en',
            'chat' => static function (array $messages) use (&$capturedMessages): string {
                $capturedMessages = $messages;
                return "```json\n{\"line\": \"  Lydia (quietly): *sighs softly* The watch is thin again tonight.  \"}\n```";
            },
            'say' => static function (int $speakerId, string $line, array $opts) use (&$said): bool {
                $said[] = compact('speakerId', 'line', 'opts');
                return true;
            },
        ]);
        $manager = new SceneManager($context, $store, $reflector, static function () use (&$now): int { return $now; }, [
            'playthroughActive' => static fn (): bool => true,
            'spectatorEnabled' => static fn (): bool => true,
            'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
        ]);
        $worker = new SoloWorker($manager);

        $armed = $manager->arm(['mode' => 'solo', 'actorIds' => [10], 'includePlayer' => true, 'turnLength' => 'short']);
        self::assertTrue($armed['ok']);
        self::assertFalse($armed['scene']['includePlayer']);

        $sent = $manager->send(['text' => 'Reflect on the thin watch.']);
        self::assertTrue($sent['ok']);
        self::assertTrue($sent['queued']);
        self::assertSame([SoloWorker::NAME], $context->wakes);
        self::assertSame(1, $worker->pendingUnits());

        // Second send while pending is refused cleanly.
        $busy = $manager->send(['text' => 'Another thought.']);
        self::assertFalse($busy['ok']);
        self::assertSame('solo_busy', $busy['error']);

        $report = $worker->run(new WorkerLimits(1, 30000));
        self::assertSame(WorkerReport::DONE, $report->status());
        self::assertSame(1, $report->unitsDone);
        self::assertSame(0, $worker->pendingUnits());

        self::assertCount(1, $said);
        self::assertSame(10, $said[0]['speakerId']);
        self::assertSame('The watch is thin again tonight.', $said[0]['line']);
        self::assertSame(['voice' => true], $said[0]['opts']);
        self::assertIsArray($capturedMessages);
        self::assertStringContainsString('Carried three dragon bones', $capturedMessages[1]['content']);
        self::assertStringContainsString('Aela to Lydia: The watch is short tonight.', $capturedMessages[1]['content']);
        self::assertStringContainsString('language/locale: en', $capturedMessages[0]['content']);

        $status = $manager->status();
        self::assertSame('done', $status['pendingSolo']['status']);
        self::assertSame('The watch is thin again tonight.', $status['pendingSolo']['line']);
    }

    public function testSoloCleanLineHandlesRealLlmQuirksAndTruncatesAt500(): void
    {
        self::assertSame('Quiet night in Whiterun.', SoloReflector::cleanLine('  "Quiet night in Whiterun."  ', 'Lydia'));
        self::assertSame('Cold wind.', SoloReflector::cleanLine("```json\n{\"text\":\"Cold wind.\"}\n```", 'Lydia'));
        self::assertSame('Line one. Line two.', SoloReflector::cleanLine("Narrator: Line one.\n\nLine two.", 'Lydia'));
        self::assertSame('Still here.', SoloReflector::cleanLine('*looks at fire* Still here. *shrugs*', 'Lydia'));
        self::assertNull(SoloReflector::cleanLine('*sighs softly*', 'Lydia'));
        self::assertNull(SoloReflector::cleanLine('   ', 'Lydia'));

        $long = str_repeat('The wind howls across the plains. ', 30);
        $cleaned = SoloReflector::cleanLine($long, 'Lydia');
        self::assertNotNull($cleaned);
        self::assertLessThanOrEqual(500, mb_strlen($cleaned, 'UTF-8'));
    }

    public function testStaleSoloWorkerClaimExpiresSoSoloNeverWedges(): void
    {
        $now = 5000;
        $context = new TestPluginContext();
        $store = new SceneStore($context->saveStore());
        $manager = new SceneManager($context, $store, new SoloReflector($context), static function () use (&$now): int { return $now; }, [
            'playthroughActive' => static fn (): bool => true,
            'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
        ]);
        $manager->arm(['mode' => 'solo', 'actorIds' => [10]]);
        $manager->send(['text' => 'Think about the road.']);

        // Simulate a worker that claimed the unit and crashed mid-flight.
        $state = $store->load();
        $state['pendingSolo']['status'] = 'running';
        $state['pendingSolo']['claimedAt'] = $now;
        $store->save($state);

        self::assertFalse($manager->send(['text' => 'Retry now'])['ok']);

        $now += SceneManager::SOLO_CLAIM_TTL_SECONDS;
        $status = $manager->status();
        self::assertSame('failed', $status['pendingSolo']['status']);
        self::assertSame('worker_timeout', $status['pendingSolo']['error']);

        $next = $manager->send(['text' => 'Try again after timeout.']);
        self::assertTrue($next['ok']);
        self::assertTrue($next['queued']);
    }

    public function testPairAutomaticExchangeRunsFourTurnsAndStops(): void
    {
        [$context, $manager, $hooks] = $this->makeConversationRig();
        $armed = $manager->arm(['mode' => 'pair', 'actorIds' => [12, 13], 'sceneCard' => 'By the hearth.']);
        self::assertTrue($armed['ok']);
        self::assertSame(4, $armed['scene']['maxTurns']);

        $sent = $manager->send(['speakerCharacterId' => 12, 'listenerCharacterId' => 13, 'text' => 'Ask about the bridge.']);
        self::assertTrue($sent['ok']);
        self::assertCount(1, $context->gameService->turns);
        self::assertSame(12, $context->gameService->turns[0]['speaker']);
        self::assertFalse($context->gameService->turns[0]['options']['rechat']);

        for ($hop = 1; $hop <= 4; ++$hop) {
            $last = $context->gameService->turns[$hop - 1];
            $manager->onReplyCompleted(new DialogueReplyCompletedEvent(
                'req-' . $hop,
                'pt-1',
                null,
                $last['speaker'],
                "Line {$hop}",
                [],
                100 + $hop,
                TurnKind::PLUGIN_TURN,
                $last['turnId'],
            ));
        }

        self::assertCount(4, $context->gameService->turns);
        self::assertSame([12, 13, 12, 13], array_column($context->gameService->turns, 'speaker'));
        self::assertNull($manager->status()['activeTurn']);
        self::assertSame(4, $manager->status()['transcriptCount']);
        self::assertNotNull($hooks);
    }

    public function testPlayerListenerPauseEndAndPlayerInputStopContinuation(): void
    {
        // Player listener stops after 1 turn.
        [$context, $manager] = $this->makeConversationRig();
        $manager->arm(['mode' => 'pair', 'actorIds' => [12, 13], 'includePlayer' => true, 'maxTurns' => 4]);
        $manager->send(['speakerCharacterId' => 12, 'listenerCharacterId' => 0, 'text' => 'Good evening.']);
        self::assertSame('Good evening.', $context->gameService->turns[0]['options']['as_player']);
        $manager->onReplyCompleted(new DialogueReplyCompletedEvent('r1', 'pt-1', null, 12, 'Evening.', [], 1, TurnKind::PLUGIN_TURN, $context->gameService->turns[0]['turnId']));
        self::assertCount(1, $context->gameService->turns);

        // Pause stops future auto-turns.
        [$context, $manager] = $this->makeConversationRig();
        $manager->arm(['mode' => 'pair', 'actorIds' => [12, 13], 'maxTurns' => 4]);
        $manager->send(['speakerCharacterId' => 12, 'listenerCharacterId' => 13, 'text' => 'Start.']);
        $manager->pause();
        $manager->onReplyCompleted(new DialogueReplyCompletedEvent('r1', 'pt-1', null, 12, 'First.', [], 1, TurnKind::PLUGIN_TURN, $context->gameService->turns[0]['turnId']));
        self::assertCount(1, $context->gameService->turns);

        // Ordinary player input stops future auto-turns.
        [$context, $manager] = $this->makeConversationRig();
        $manager->arm(['mode' => 'pair', 'actorIds' => [12, 13], 'maxTurns' => 4]);
        $manager->send(['speakerCharacterId' => 12, 'listenerCharacterId' => 13, 'text' => 'Start.']);
        $manager->onPlayerInput();
        $manager->onReplyCompleted(new DialogueReplyCompletedEvent('r1', 'pt-1', null, 12, 'First.', [], 1, TurnKind::PLUGIN_TURN, $context->gameService->turns[0]['turnId']));
        self::assertCount(1, $context->gameService->turns);

        // Failed turn clears activeTurn and stops auto-turns.
        [$context, $manager] = $this->makeConversationRig();
        $manager->arm(['mode' => 'pair', 'actorIds' => [12, 13], 'maxTurns' => 4]);
        $manager->send(['speakerCharacterId' => 12, 'listenerCharacterId' => 13, 'text' => 'Start.']);
        $manager->onTurnCompleted(new TurnCompletedEvent('pt-1', $context->gameService->turns[0]['turnId'], 'start_turn', 'full', 12, null, TurnCompletedEvent::FAILED, 'cancelled', '2026-12-28T00:00:00Z'));
        self::assertNull($manager->status()['activeTurn']);
        self::assertCount(1, $context->gameService->turns);
    }

    public function testGroupRoundRobinCyclesThroughCast(): void
    {
        [$context, $manager] = $this->makeConversationRig();
        $manager->arm(['mode' => 'group', 'actorIds' => [12, 13, 14], 'maxTurns' => 3]);
        $manager->send(['speakerCharacterId' => 12, 'listenerCharacterId' => 13, 'text' => 'Open discussion.']);
        for ($hop = 1; $hop <= 3; ++$hop) {
            $last = $context->gameService->turns[$hop - 1];
            $manager->onReplyCompleted(new DialogueReplyCompletedEvent(
                'g-' . $hop,
                'pt-1',
                null,
                $last['speaker'],
                "Group line {$hop}",
                [],
                200 + $hop,
                TurnKind::PLUGIN_TURN,
                $last['turnId'],
            ));
        }
        self::assertSame([12, 13, 14], array_column($context->gameService->turns, 'speaker'));
    }

    public function testSceneHooksFilterContextStripMarkerAndIgnoreForeignTurns(): void
    {
        [$context, $manager, $hooks] = $this->makeConversationRig();
        $manager->arm(['mode' => 'pair', 'actorIds' => [12, 13], 'bystanders' => 'exclude', 'turnLength' => 'short', 'allowActions' => false, 'sceneCard' => 'Secret talk.']);
        $manager->send(['speakerCharacterId' => 12, 'listenerCharacterId' => 13, 'text' => 'Whisper about the vault.']);
        $turn = $context->gameService->turns[0];

        $payload = new ContextSectionsPayload('pt-1', 12, 100, 'chain-owned', [
            'history' => [['speaker' => 'Player', 'text' => 'UNRELATED_HISTORY']],
            'playerLook' => 'Tall Nord',
            'nearbyActors' => [['name' => 'Bystander']],
            'actions' => [['name' => 'GiveItem', 'description' => 'give']],
        ], npcName: 'Mira', turnKind: TurnKind::PLUGIN_TURN);

        $filtered = $hooks->onContextSections($payload);
        self::assertArrayNotHasKey('history', $filtered->sections);
        self::assertArrayNotHasKey('playerLook', $filtered->sections);
        self::assertArrayNotHasKey('nearbyActors', $filtered->sections);
        self::assertContains('GiveItem', $filtered->hiddenActions());
        self::assertContains('attack', $filtered->hiddenActions());
        self::assertSame(['listener_character_id' => 13], $filtered->forcedReplyFields());
        $sectionText = json_encode($filtered->pluginSections(), JSON_THROW_ON_ERROR);
        self::assertStringContainsString('Secret talk.', $sectionText);
        self::assertStringContainsString('one or two sentences', $sectionText);

        // Foreign plugin turn is untouched.
        $foreign = new ContextSectionsPayload('pt-1', 12, 100, 'chain-foreign', [
            'history' => [['speaker' => 'Player', 'text' => 'KEEP_ME']],
        ], npcName: 'Mira', turnKind: TurnKind::PLUGIN_TURN);
        self::assertSame($foreign, $hooks->onContextSections($foreign));

        // Non-PLUGIN_TURN is untouched.
        $ordinary = new ContextSectionsPayload('pt-1', 12, 100, 'chain-owned', [
            'history' => [['speaker' => 'Player', 'text' => 'KEEP_ME']],
        ], npcName: 'Mira', turnKind: TurnKind::PLAYER);
        self::assertSame($ordinary, $hooks->onContextSections($ordinary));

        // Prompt messages hook strips [PCV:marker] and <speech_to_answer>.
        $prompt = new PromptMessagesPayload('req-1', [
            ['role' => 'system', 'content' => "<player_identity>Secret Hero</player_identity>\n<pcv_scene>Keep scene</pcv_scene>"],
            ['role' => 'user', 'content' => "<speech_to_answer>...</speech_to_answer>\nDirection: " . $turn['instruction']],
        ], TurnKind::PLUGIN_TURN);
        $rewritten = $hooks->onPromptMessages($prompt);
        $joined = json_encode($rewritten->messages, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('[PCV:', $joined);
        self::assertStringNotContainsString('Secret Hero', $joined);
        self::assertStringNotContainsString('<speech_to_answer>', $joined);
        self::assertStringContainsString('Keep scene', $joined);
        self::assertStringContainsString('Whisper about the vault.', $joined);

        // Unmarked prompt is untouched.
        $unmarked = new PromptMessagesPayload('req-2', [['role' => 'user', 'content' => 'Ordinary prompt']], TurnKind::PLUGIN_TURN);
        self::assertSame($unmarked, $hooks->onPromptMessages($unmarked));
    }

    public function testSoloPausedBeforeWorkerRunsDoesNotCallLlmOrSay(): void
    {
        $chatCalls = 0;
        $sayCalls = 0;
        $context = new TestPluginContext();
        $store = new SceneStore($context->saveStore());
        $reflector = new SoloReflector($context, [
            'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
            'listMemories' => static fn (): array => [],
            'recentSpeech' => static fn (): array => [],
            'replyLanguage' => static fn (): string => 'auto',
            'chat' => static function () use (&$chatCalls): string {
                ++$chatCalls;
                return 'Should not generate.';
            },
            'say' => static function () use (&$sayCalls): bool {
                ++$sayCalls;
                return true;
            },
        ]);
        $manager = new SceneManager($context, $store, $reflector, null, [
            'playthroughActive' => static fn (): bool => true,
            'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
        ]);
        $worker = new SoloWorker($manager);

        $manager->arm(['mode' => 'solo', 'actorIds' => [10]]);
        $manager->send(['text' => 'Reflect quietly.']);
        $manager->pause();

        self::assertSame(0, $worker->pendingUnits());
        $report = $worker->run(new WorkerLimits(1, 30000));
        self::assertSame(WorkerReport::IDLE, $report->status());
        self::assertSame(0, $chatCalls);
        self::assertSame(0, $sayCalls);
        self::assertSame('cancelled', $manager->status()['pendingSolo']['status']);
    }

    public function testSoloEndedOrPausedDuringLlmGenerationCancelsBeforeSay(): void
    {
        foreach (['end', 'pause'] as $action) {
            $chatCalls = 0;
            $sayCalls = 0;
            $context = new TestPluginContext();
            $store = new SceneStore($context->saveStore());
            $manager = null;
            $reflector = new SoloReflector($context, [
                'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
                'listMemories' => static fn (): array => [],
                'recentSpeech' => static fn (): array => [],
                'replyLanguage' => static fn (): string => 'auto',
                'chat' => static function () use (&$chatCalls, &$manager, $action): string {
                    ++$chatCalls;
                    $manager->{$action}();
                    return 'Too late to speak.';
                },
                'say' => static function () use (&$sayCalls): bool {
                    ++$sayCalls;
                    return true;
                },
            ]);
            $manager = new SceneManager($context, $store, $reflector, null, [
                'playthroughActive' => static fn (): bool => true,
                'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
            ]);
            $worker = new SoloWorker($manager);

            $manager->arm(['mode' => 'solo', 'actorIds' => [10]]);
            $manager->send(['text' => 'Reflect quietly.']);
            $worker->run(new WorkerLimits(1, 30000));

            self::assertSame(1, $chatCalls, "Expected 1 LLM call for {$action}");
            self::assertSame(0, $sayCalls, "Expected 0 say() calls for {$action}");
            $status = $manager->status();
            self::assertSame('cancelled', $status['pendingSolo']['status']);
            self::assertSame('cancelled', $status['recentTurns'][0]['status']);
        }
    }

    public function testDuplicateRequestIdPreventsDoubleSendInSoloAndPair(): void
    {
        // Solo dedup even after first reflection completed.
        $sayCalls = 0;
        $context = new TestPluginContext();
        $store = new SceneStore($context->saveStore());
        $reflector = new SoloReflector($context, [
            'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
            'listMemories' => static fn (): array => [],
            'recentSpeech' => static fn (): array => [],
            'replyLanguage' => static fn (): string => 'auto',
            'chat' => static fn (): string => 'Quiet morning.',
            'say' => static function () use (&$sayCalls): bool {
                ++$sayCalls;
                return true;
            },
        ]);
        $manager = new SceneManager($context, $store, $reflector, null, [
            'playthroughActive' => static fn (): bool => true,
            'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
        ]);
        $worker = new SoloWorker($manager);

        $manager->arm(['mode' => 'solo', 'actorIds' => [10]]);
        $first = $manager->send(['text' => 'Reflect.', 'requestId' => 'req-solo-1']);
        self::assertTrue($first['ok']);
        self::assertTrue($first['queued']);
        $worker->run(new WorkerLimits(1, 30000));
        self::assertSame(1, $sayCalls);

        $dup = $manager->send(['text' => 'Reflect.', 'requestId' => 'req-solo-1']);
        self::assertTrue($dup['ok']);
        self::assertTrue($dup['duplicate']);
        self::assertSame(0, $worker->pendingUnits());
        self::assertSame(1, $sayCalls);

        // Pair dedup even after turn completed and cleared activeTurn.
        [$pairCtx, $pairManager] = $this->makeConversationRig();
        $pairManager->arm(['mode' => 'pair', 'actorIds' => [12, 13], 'maxTurns' => 1]);
        $pairFirst = $pairManager->send([
            'speakerCharacterId' => 12,
            'listenerCharacterId' => 13,
            'text' => 'Ask about the road.',
            'requestId' => 'req-pair-1',
        ]);
        self::assertTrue($pairFirst['ok']);
        $turnId = $pairCtx->gameService->turns[0]['turnId'];
        $pairManager->onReplyCompleted(new DialogueReplyCompletedEvent('r-1', 'pt-1', null, 12, 'All clear.', [], 1, TurnKind::PLUGIN_TURN, $turnId));

        $pairDup = $pairManager->send([
            'speakerCharacterId' => 12,
            'listenerCharacterId' => 13,
            'text' => 'Ask about the road.',
            'requestId' => 'req-pair-1',
        ]);
        self::assertTrue($pairDup['ok']);
        self::assertTrue($pairDup['duplicate']);
        self::assertCount(1, $pairCtx->gameService->turns);
    }

    public function testSoloReflectorCallsMindPoisoningEvaluateReflectionAndHandlesAbsence(): void
    {
        $captured = null;
        $mpService = new class ($captured) {
            public function __construct(public mixed &$captured) {}
            /** @param array<string, mixed> $request @return array{status: string, sourceEventId: int} */
            public function evaluateReflection(array $request): array
            {
                $this->captured = $request;
                return ['status' => 'accepted', 'sourceEventId' => 42];
            }
        };

        $context = new TestPluginContext();
        $store = new SceneStore($context->saveStore());
        $reflector = new SoloReflector($context, [
            'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
            'listMemories' => static fn (): array => [],
            'recentSpeech' => static fn (): array => [],
            'replyLanguage' => static fn (): string => 'auto',
            'chat' => static fn (): string => 'Aela has always stood by the Companions.',
            'say' => static fn (): bool => true,
            'mindPoisoning' => static fn (): object => $mpService,
        ]);
        $manager = new SceneManager($context, $store, $reflector, null, [
            'playthroughActive' => static fn (): bool => true,
            'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
        ]);
        $worker = new SoloWorker($manager);

        $manager->arm(['mode' => 'solo', 'actorIds' => [10]]);
        $manager->send(['text' => 'Think about Aela.']);
        $worker->run(new WorkerLimits(1, 30000));

        self::assertSame([
            'version' => 1,
            'ownerId' => 10,
            'text' => 'Aela has always stood by the Companions.',
            'direction' => 'Think about Aela.',
        ], $captured);
        self::assertSame('done', $manager->status()['pendingSolo']['status']);
        self::assertSame('accepted', $manager->status()['pendingSolo']['mindPoisoning']);

        // Throwing MP service never breaks Solo speech delivery.
        $failingMp = new class {
            /** @param array<string, mixed> $request @return array<string, mixed> */
            public function evaluateReflection(array $request): array
            {
                throw new RuntimeException('mp_boom');
            }
        };
        $store2 = new SceneStore(new InMemoryPluginStore());
        $reflector2 = new SoloReflector($context, [
            'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
            'listMemories' => static fn (): array => [],
            'recentSpeech' => static fn (): array => [],
            'replyLanguage' => static fn (): string => 'auto',
            'chat' => static fn (): string => 'Still quiet tonight.',
            'say' => static fn (): bool => true,
            'mindPoisoning' => static fn (): object => $failingMp,
        ]);
        $manager2 = new SceneManager($context, $store2, $reflector2, null, [
            'playthroughActive' => static fn (): bool => true,
            'getNpc' => static fn (int $id): array => ['characterId' => $id, 'name' => 'Lydia', 'isDead' => false],
        ]);
        $manager2->arm(['mode' => 'solo', 'actorIds' => [10]]);
        $manager2->send(['text' => 'Think again.']);
        (new SoloWorker($manager2))->run(new WorkerLimits(1, 30000));
        self::assertSame('done', $manager2->status()['pendingSolo']['status']);
        self::assertSame('unavailable', $manager2->status()['pendingSolo']['mindPoisoning']);
    }

    public function testOneHundredCyclesNeverHitJournalFull(): void
    {
        [$context, $manager] = $this->makeConversationRig();
        for ($i = 0; $i < 100; ++$i) {
            $armed = $manager->arm(['mode' => 'pair', 'actorIds' => [12, 13], 'maxTurns' => 1]);
            self::assertTrue($armed['ok']);
            $sent = $manager->send(['speakerCharacterId' => 12, 'listenerCharacterId' => 13, 'text' => "Cycle {$i}"]);
            self::assertTrue($sent['ok']);
            $turn = $context->gameService->turns[$i];
            $manager->onReplyCompleted(new DialogueReplyCompletedEvent("r-{$i}", 'pt-1', null, 12, "Reply {$i}", [], $i, TurnKind::PLUGIN_TURN, $turn['turnId']));
            $ended = $manager->end();
            self::assertTrue($ended['ok']);
        }
        $status = $manager->status();
        self::assertLessThanOrEqual(SceneStore::MAX_RECENT_TURNS, count($status['recentTurns']));
        self::assertLessThanOrEqual(SceneStore::MAX_TRANSCRIPT, $status['transcriptCount']);
    }

    /** @return array{0: TestPluginContext, 1: SceneManager, 2: SceneHooks} */
    private function makeConversationRig(): array
    {
        $names = [12 => 'Mira', 13 => 'Nils', 14 => 'Talia'];
        $context = new TestPluginContext();
        $store = new SceneStore($context->saveStore());
        $manager = new SceneManager($context, $store, new SoloReflector($context), null, [
            'playthroughActive' => static fn (): bool => true,
            'spectatorEnabled' => static fn (): bool => false,
            'getNpc' => static fn (int $id): ?array => isset($names[$id]) ? ['characterId' => $id, 'name' => $names[$id], 'isDead' => false] : null,
        ]);
        $hooks = new SceneHooks($store, static fn (string $chainId, ?string $expectedTurnId): bool => $chainId === 'chain-owned');
        return [$context, $manager, $hooks];
    }
}

final class InMemoryPluginStore implements PluginStore
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->data) ? $this->data[$key] : $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function delete(string $key): bool
    {
        if (!array_key_exists($key, $this->data)) {
            return false;
        }
        unset($this->data[$key]);
        return true;
    }

    public function keys(string $prefix = ''): array
    {
        return array_values(array_filter(array_keys($this->data), static fn (string $k): bool => str_starts_with($k, $prefix)));
    }
}

final class FakeGameService implements GameService
{
    /** @var list<array{turnId: string, speaker: int|string, instruction: string, options: array<string, mixed>}> */
    public array $turns = [];
    public bool $failNext = false;

    public function notify(string $text, array $options = []): bool { return true; }

    public function startTurn(int|string $speaker, string $instruction, array $options = []): string
    {
        if ($this->failNext) {
            $this->failNext = false;
            throw new GameNotConnectedException('No game connected.');
        }
        $turnId = 'turn-' . (count($this->turns) + 1);
        $this->turns[] = compact('turnId', 'speaker', 'instruction', 'options');
        return $turnId;
    }

    public function director(string $instruction, array $characterIds): ?string { return null; }
    public function runAction(int $actorCharacterId, string $action, ?int $targetCharacterId = null, float $value = 0.0, array $arguments = []): string { return ''; }
    public function sendModEvent(string $name, array $json = [], float $num = 0.0, array $options = []): bool { return true; }
    public function beginOverride(int $characterId, string $key, string $value, string $scopeId): bool { return true; }
    public function endOverride(string $scopeId): bool { return true; }
    public function say(int|string $speaker, string $text, array $options = []): bool { return true; }
    public function interrupt(int|string $target = 'all'): bool { return true; }
    public function giveLetter(int|string $from, string $recipient, string $title, string $body, array $options = []): bool { return true; }
}

final class TestPluginContext implements PluginContext
{
    public InMemoryPluginStore $store;
    public FakeGameService $gameService;
    /** @var list<string> */
    public array $wakes = [];

    public function __construct()
    {
        $this->store = new InMemoryPluginStore();
        $this->gameService = new FakeGameService();
    }

    public function id(): string { return Plugin::ID; }
    public function version(): string { return '0.2.0-beta.1'; }
    public function setting(string $name): mixed { return null; }
    public function log(int $level, string $message): void {}
    public function npcData(int $characterId): array { return []; }
    public function setNpcData(int $characterId, array $data): bool { return true; }
    public function globalStore(): PluginStore { return $this->store; }
    public function saveStore(): PluginStore { return $this->store; }
    public function database(): PluginDatabase { throw new LogicException('Not used in unit test.'); }
    public function core(): CoreService { throw new LogicException('Not used in unit test.'); }
    public function llm(): LlmService { throw new LogicException('Not used in unit test.'); }
    public function game(): GameService { return $this->gameService; }
    public function tts(): TtsService { throw new LogicException('Not used in unit test.'); }
    public function stt(): SttService { throw new LogicException('Not used in unit test.'); }
    public function vision(): VisionService { throw new LogicException('Not used in unit test.'); }
    public function wakeWorker(string $name): bool { $this->wakes[] = $name; return true; }
    public function service(string $pluginId, string $name): ?object { return null; }
}

final class TestPluginRegistrar implements PluginRegistrar
{
    /** @var list<string> */
    public array $hooks = [];
    /** @var array<string, WorkerInterface> */
    public array $workers = [];
    /** @var array<string, object> */
    public array $services = [];
    /** @var array<string, callable> */
    public array $routes = [];

    public function __construct(private readonly PluginContext $context)
    {
    }

    public function context(): PluginContext { return $this->context; }
    public function filter(string $hook, callable $handler, int $priority = 100, array $turnKinds = []): void { $this->hooks[] = $hook; }
    public function on(string $hook, callable $handler, int $priority = 100): void { $this->hooks[] = $hook; }
    public function promptSection(string $name, callable $lines, string $after = 'character', int $priority = 100, array $turnKinds = []): void {}
    public function route(string $method, string $pattern, callable $handler): void { $this->routes[strtoupper($method) . ' ' . $pattern] = $handler; }
    public function action(ActionProvider $provider, int $priority = 100): void {}
    public function worker(WorkerInterface $worker): void { $this->workers[$worker->name()] = $worker; }
    public function service(string $name, object $service): void { $this->services[$name] = $service; }
}
