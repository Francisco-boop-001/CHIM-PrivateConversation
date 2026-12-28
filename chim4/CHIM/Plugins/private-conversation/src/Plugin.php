<?php
declare(strict_types=1);

namespace PrivateConversation;

use Chim\Managers\PluginManager\Api\Hooks;
use Chim\Managers\PluginManager\Api\Payload\ApiResponse;
use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\DialogueReplyCompletedEvent;
use Chim\Managers\PluginManager\Api\Payload\DialogueRequestPayload;
use Chim\Managers\PluginManager\Api\Payload\PromptMessagesPayload;
use Chim\Managers\PluginManager\Api\Payload\SaveEvent;
use Chim\Managers\PluginManager\Api\Payload\TurnCompletedEvent;
use Chim\Managers\PluginManager\Api\PluginInterface;
use Chim\Managers\PluginManager\Api\PluginRegistrar;
use Chim\Managers\PluginManager\Api\PluginRoute;
use Chim\Managers\PluginManager\Api\TurnKind;
use Throwable;

final class Plugin implements PluginInterface
{
    public const ID = 'private-conversation';

    public function register(PluginRegistrar $registrar): void
    {
        $context = $registrar->context();
        $store = new SceneStore($context->saveStore());
        $reflector = new SoloReflector($context);
        $manager = new SceneManager($context, $store, $reflector);

        $ownerVerifier = static function (string $chainId, ?string $expectedTurnId) use ($context): bool {
            try {
                $row = $context->database()->fetchOne(
                    "SELECT request_payload->'plugin_turn'->>'plugin_id' AS plugin_id, "
                    . "request_payload->'plugin_turn'->>'turn_id' AS turn_id "
                    . 'FROM public.core_dialogue_request WHERE chain_id = ? LIMIT 1',
                    [$chainId],
                );
                if (!is_array($row) || ($row['plugin_id'] ?? null) !== self::ID) {
                    return false;
                }
                return $expectedTurnId === null || ($row['turn_id'] ?? null) === $expectedTurnId;
            } catch (Throwable) {
                return false;
            }
        };

        $hooks = new SceneHooks($store, $ownerVerifier);

        $registrar->worker(new SoloWorker($manager));
        $registrar->service('availability', $manager);

        $registrar->on(Hooks::SAVE_LOADED, static function (SaveEvent $event) use ($manager): void {
            $manager->onSaveLoaded($event->playthroughId);
        });
        $registrar->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, static function (DialogueRequestPayload $payload) use ($manager): DialogueRequestPayload {
            $manager->onPlayerInput();
            return $payload;
        });
        $registrar->filter(
            Hooks::DIALOGUE_CONTEXT_SECTIONS,
            static fn (ContextSectionsPayload $payload): ContextSectionsPayload => $hooks->onContextSections($payload),
            turnKinds: [TurnKind::PLUGIN_TURN],
        );
        $registrar->filter(
            Hooks::DIALOGUE_PROMPT_MESSAGES,
            static fn (PromptMessagesPayload $payload): PromptMessagesPayload => $hooks->onPromptMessages($payload),
            turnKinds: [TurnKind::PLUGIN_TURN],
        );
        $registrar->on(Hooks::DIALOGUE_REPLY_COMPLETED, static function (DialogueReplyCompletedEvent $event) use ($manager): void {
            $manager->onReplyCompleted($event);
        });
        $registrar->on(Hooks::PLUGIN_TURN_COMPLETED, static function (TurnCompletedEvent $event) use ($manager): void {
            $manager->onTurnCompleted($event);
        });

        $registrar->route('GET', 'status', static fn (PluginRoute $route): ApiResponse => self::response($manager->status()));
        $registrar->route('GET', 'cast', static fn (PluginRoute $route): ApiResponse => self::response($manager->cast()));
        $registrar->route('POST', 'arm', static fn (PluginRoute $route): ApiResponse => self::response($manager->arm($route->json() ?? [])));
        $registrar->route('POST', 'send', static fn (PluginRoute $route): ApiResponse => self::response($manager->send($route->json() ?? [])));
        $registrar->route('POST', 'submit', static fn (PluginRoute $route): ApiResponse => self::response($manager->send($route->json() ?? [])));
        $registrar->route('POST', 'pause', static fn (PluginRoute $route): ApiResponse => self::response($manager->pause()));
        $registrar->route('POST', 'resume', static fn (PluginRoute $route): ApiResponse => self::response($manager->resume()));
        $registrar->route('POST', 'end', static fn (PluginRoute $route): ApiResponse => self::response($manager->end()));
    }

    /** @param array<string, mixed> $body */
    private static function response(array $body): ApiResponse
    {
        $status = match ($body['error'] ?? null) {
            'bad_request' => 400,
            'solo_busy', 'turn_busy', 'invalid_state', 'turn_start_failed' => 409,
            'no_playthrough', 'cast_unavailable' => 503,
            default => 200,
        };
        return new ApiResponse($status, $body);
    }
}
