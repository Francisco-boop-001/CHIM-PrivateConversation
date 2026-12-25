<?php

/**
 * Private Conversation for CHIM: the server half.
 *
 * The page (web/index.php) and the in-game page (ingame/index.html) stage a scene through the routes below. The
 * player's next ordinary line starts it; SceneRouting keeps the following turns inside the cast until the player
 * ends it, wraps it up or it expires. The scene is kept per playthrough in saveStore (SceneStore).
 */
declare(strict_types=1);

namespace ChimPrivateConversation;

use Chim\Lib\Logger;
use Chim\Managers\PluginManager\Api\Hooks;
use Chim\Managers\PluginManager\Api\Payload\ApiResponse;
use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\DialogueReplyCompletedEvent;
use Chim\Managers\PluginManager\Api\Payload\DialogueRequestPayload;
use Chim\Managers\PluginManager\Api\Payload\GameEventRecordedEvent;
use Chim\Managers\PluginManager\Api\Payload\UnpromptedDecisionPayload;
use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Managers\PluginManager\Api\PluginInterface;
use Chim\Managers\PluginManager\Api\PluginRegistrar;
use Chim\Managers\PluginManager\Api\PluginRoute;
use Chim\Managers\PluginManager\Api\TurnKind;
use InvalidArgumentException;
use LogicException;

final class PrivateConversationPlugin implements PluginInterface
{
    /**
     * Attaches the dialogue hooks and the page routes. register() must not read the database.
     */
    public function register(PluginRegistrar $registrar): void
    {
        $context = $registrar->context();
        $store = new SceneStore($context);
        $reflection = new ReflectionHandoff($context, $store);
        $routing = new SceneRouting($context, $store, $reflection);

        $registrar->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, fn (DialogueRequestPayload $request) => $routing->onRequest($request));
        // Late, so the actions other plugins' providers add this turn are in the list the scene narrows.
        $registrar->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS, fn (ContextSectionsPayload $turn) => $routing->onSections($turn),
            900, [TurnKind::PLAYER, TurnKind::RECHAT]);
        $registrar->filter(Hooks::DIALOGUE_UNPROMPTED_DECIDE, fn (UnpromptedDecisionPayload $decision) => $routing->onUnprompted($decision));
        // Solo Reflection lines for Mind Poisoning, when it is installed (manifest "suggests").
        $registrar->on(Hooks::DIALOGUE_LINE_SPOKEN, fn (GameEventRecordedEvent $line) => $reflection->onLineSpoken($line));
        $registrar->on(Hooks::DIALOGUE_REPLY_COMPLETED, fn (DialogueReplyCompletedEvent $reply) => $reflection->onReplyCompleted($reply));

        $registrar->route('GET', 'state', fn (PluginRoute $route) => new ApiResponse(200, self::statePayload($context, $store)));
        $registrar->route('POST', 'arm', fn (PluginRoute $route) => $this->arm($context, $store, $route));
        $registrar->route('POST', 'end', fn (PluginRoute $route) => $this->end($context, $store, $reflection, $route));
    }

    /**
     * Stages a scene for the next ordinary line, replacing any staged one. An active scene keeps running until then.
     */
    private function arm(PluginContext $context, SceneStore $store, PluginRoute $route): ApiResponse
    {
        $body = $route->json();
        $refused = self::checkPage($context, $body);
        if ($refused !== null) {
            return $refused;
        }
        try {
            $config = $store->normalizeConfig($body);
        } catch (InvalidArgumentException $error) {
            return new ApiResponse(400, ['error' => 'invalid_scene', 'message' => $error->getMessage()]);
        }
        $state = $store->read();
        $state['pending'] = $config;
        $state['notice'] = null;
        try {
            $store->write($state);
        } catch (LogicException) {
            return new ApiResponse(409, ['error' => 'no_save_loaded', 'message' => 'Load a save first.']);
        }
        $context->log(Logger::INFO, "Scene staged ({$config['mode']}, " . count($config['members']) . ' members).');

        return new ApiResponse(200, self::statePayload($context, $store));
    }

    /**
     * Clears the staged and active scene. A line already being answered still finishes.
     */
    private function end(PluginContext $context, SceneStore $store, ReflectionHandoff $reflection, PluginRoute $route): ApiResponse
    {
        $refused = self::checkPage($context, $route->json());
        if ($refused !== null) {
            return $refused;
        }
        try {
            $store->write(['pending' => null, 'active' => null, 'notice' => null]);
        } catch (LogicException) {
            return new ApiResponse(409, ['error' => 'no_save_loaded', 'message' => 'Load a save first.']);
        }
        $reflection->flush('scene_ended');
        $context->log(Logger::INFO, 'Scene ended from the page.');

        return new ApiResponse(200, self::statePayload($context, $store));
    }

    /**
     * Refuses a write without a JSON body, before a save is loaded, or from a page drawn for another playthrough.
     *
     * @param array<string, mixed>|null $body
     */
    private static function checkPage(PluginContext $context, ?array $body): ?ApiResponse
    {
        if ($body === null) {
            return new ApiResponse(400, ['error' => 'invalid_json', 'message' => 'Send the form as JSON.']);
        }
        $playthrough = $context->core()->playthrough();
        if ($playthrough === null) {
            return new ApiResponse(409, ['error' => 'no_save_loaded', 'message' => 'Load a save first.']);
        }
        if (($body['playthrough_id'] ?? null) !== $playthrough['id']) {
            return new ApiResponse(409, ['error' => 'stale_page',
                'message' => 'CHIM switched playthrough since this page loaded. Refresh and choose the cast again.']);
        }

        return null;
    }

    /**
     * Returns what both pages draw: the playthrough, the scene and the NPCs to choose from.
     *
     * @return array<string, mixed>
     */
    public static function statePayload(PluginContext $context, SceneStore $store): array
    {
        $playthrough = $context->core()->playthrough();
        $empty = ['pending' => null, 'active' => null, 'notice' => null];

        return [
            'playthrough_id' => $playthrough['id'] ?? null,
            'scene' => SceneStore::visible($playthrough === null ? $empty : $store->read()),
            'candidates' => $playthrough === null ? ['observed_gamets' => null, 'actors' => []] : $store->candidates(),
            'limits' => ['group_max' => SceneStore::GROUP_MAX, 'free_max' => SceneStore::FREE_MAX, 'card_max' => SceneStore::CARD_MAX],
        ];
    }
}
