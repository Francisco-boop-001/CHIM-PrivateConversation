<?php

/**
 * Hands a Solo Reflection's spoken lines to Mind Poisoning, when it is installed and on.
 *
 * This replaces CHIM (Legacy)'s reply registration (postrequest.php, reflection.php) and its `_speech` ACK
 * (reflection_receipt.php). CHIM reports each line the game really played in dialogue.line.spoken; the reflecting
 * NPC's lines are kept under the saveStore key "reflection" until the reply is over, then sent as one registration
 * to Mind Poisoning's "reflection" service (version 2, _contracts/mind-poisoning.md). The reflecting NPC's own
 * opinions then change in Mind Poisoning's worker.
 *
 * A reply counts as over when its spoken lines add up to the reply text dialogue.reply.completed reported, at the
 * player's next line, when the scene ends, or when it reaches the service's line limit. Without Mind Poisoning
 * nothing is kept.
 */
declare(strict_types=1);

namespace ChimPrivateConversation;

use Chim\Lib\Logger;
use Chim\Managers\PluginManager\Api\Payload\DialogueReplyCompletedEvent;
use Chim\Managers\PluginManager\Api\Payload\GameEventRecordedEvent;
use Chim\Managers\PluginManager\Api\PluginContext;
use LogicException;
use Throwable;

final class ReflectionHandoff
{
    public const KEY = 'reflection';
    private const SERVICE_VERSION = 2;
    private const MAX_LINES = 24;

    public function __construct(private readonly PluginContext $context, private readonly SceneStore $store)
    {
    }

    /**
     * Keeps one spoken line of the reflecting NPC, and hands the reply over once it is complete.
     */
    public function onLineSpoken(GameEventRecordedEvent $event): void
    {
        $actorId = $this->reflector();
        $buffer = $this->buffer();
        if ($actorId === null) {
            // The scene is over: a reply still kept goes now.
            if ($buffer !== null) {
                $this->flush('scene_over');
            }

            return;
        }
        $speaker = null;
        foreach ($event->charactersPresent as $person) {
            if (is_array($person) && ($person['role'] ?? null) === 'speaker') {
                $speaker = $person['character_id'] ?? null;
                break;
            }
        }
        $text = trim((string) ($event->payload['text'] ?? ''));
        if ($speaker !== $actorId || $text === '' || $this->service() === null
            || $event->playthroughId !== ($this->context->core()->playthrough()['id'] ?? null)) {
            return;
        }
        $sceneId = (string) ($this->store->read()['active']['id'] ?? '');
        if ($buffer !== null && ($buffer['scene_id'] !== $sceneId || $buffer['actor_id'] !== $actorId)) {
            $this->flush('scene_changed');
            $buffer = null;
        }
        $buffer ??= ['scene_id' => $sceneId, 'actor_id' => $actorId, 'playthrough_id' => $event->playthroughId, 'lines' => [], 'reply' => null];
        // Deferred events come at least once and not always in order: one entry per event, sorted.
        $buffer['lines'][(string) $event->eventId] = ['event_id' => $event->eventId, 'text_sha256' => hash('sha256', $text),
            'plain' => self::plain($text)];
        ksort($buffer['lines'], SORT_NUMERIC);
        $this->keep($buffer);
        if (count($buffer['lines']) >= self::MAX_LINES || self::complete($buffer)) {
            $this->flush('reply_spoken');
        }
    }

    /**
     * Notes the reflection reply's whole text, so its last spoken line can close it.
     */
    public function onReplyCompleted(DialogueReplyCompletedEvent $reply): void
    {
        $actorId = $this->reflector();
        $buffer = $this->buffer();
        if ($actorId === null || $reply->npcCharacterId !== $actorId || $buffer === null || $buffer['actor_id'] !== $actorId) {
            return;
        }
        $buffer['reply'] = self::plain($reply->text);
        $this->keep($buffer);
        if (self::complete($buffer)) {
            $this->flush('reply_spoken');
        }
    }

    /**
     * Sends the kept lines as one reflection, then forgets them. Safe in a filter: submit() only queues the claim.
     */
    public function flush(string $why): void
    {
        $buffer = $this->buffer();
        if ($buffer === null) {
            return;
        }
        $this->forget();
        $service = $this->service();
        if ($service === null || $buffer['lines'] === []) {
            return;
        }
        $lines = array_map(static fn (array $line): array => ['event_id' => (int) $line['event_id'], 'text_sha256' => (string) $line['text_sha256']],
            array_values($buffer['lines']));
        try {
            $limit = $service->capability()['max_lines'] ?? self::MAX_LINES;
            $answer = $service->submit([
                'playthrough_id' => (string) $buffer['playthrough_id'],
                'actor_id' => (int) $buffer['actor_id'],
                'lines' => array_slice($lines, 0, is_int($limit) && $limit > 0 ? min($limit, self::MAX_LINES) : self::MAX_LINES),
                'ref' => 'pcv:' . preg_replace('/[^A-Za-z0-9]/', '', (string) $buffer['scene_id']),
            ]);
            $this->context->log(Logger::INFO, 'Reflection handed to Mind Poisoning (' . count($lines) . " lines, {$why}): "
                . (string) ($answer['status'] ?? 'unknown') . (is_string($answer['reason'] ?? null) ? " ({$answer['reason']})" : '') . '.');
        } catch (Throwable $error) {
            $this->context->log(Logger::WARN, 'Reflection not handed to Mind Poisoning: ' . $error->getMessage());
        }
    }

    /**
     * Returns the reflecting NPC of the active Solo scene, or null when none is running.
     */
    private function reflector(): ?int
    {
        $active = $this->store->read()['active'];
        $id = ($active['mode'] ?? null) === 'solo' ? ($active['members'][0]['id'] ?? null) : null;

        return is_int($id) ? $id : null;
    }

    /**
     * Returns Mind Poisoning's reflection service at the version this plugin speaks, or null.
     */
    private function service(): ?object
    {
        try {
            $service = $this->context->service('mind-poisoning', 'reflection');
        } catch (Throwable) {
            return null;
        }

        return $service !== null && method_exists($service, 'version') && $service->version() === self::SERVICE_VERSION
            && method_exists($service, 'submit') && method_exists($service, 'capability') ? $service : null;
    }

    /**
     * Tells whether the kept lines add up to the reply text, compared on letters and digits only.
     *
     * @param array<string, mixed> $buffer
     */
    private static function complete(array $buffer): bool
    {
        return is_string($buffer['reply'] ?? null) && $buffer['reply'] !== ''
            && implode('', array_column($buffer['lines'], 'plain')) === $buffer['reply'];
    }

    /**
     * Returns a text's letters and digits, lowercased, so line splits, spacing and punctuation do not matter.
     */
    private static function plain(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $text), 'UTF-8');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buffer(): ?array
    {
        $buffer = $this->context->saveStore()->get(self::KEY, null);

        return is_array($buffer) && is_array($buffer['lines'] ?? null) && is_int($buffer['actor_id'] ?? null) ? $buffer : null;
    }

    /**
     * @param array<string, mixed> $buffer
     */
    private function keep(array $buffer): void
    {
        try {
            $this->context->saveStore()->set(self::KEY, $buffer);
        } catch (LogicException) {
            // No save is loaded: there is nothing to keep it in.
        }
    }

    private function forget(): void
    {
        try {
            $this->context->saveStore()->delete(self::KEY);
        } catch (LogicException) {
        }
    }
}
