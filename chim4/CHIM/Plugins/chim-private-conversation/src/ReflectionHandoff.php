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
 * Only the reply to a turn that carries the reflection prompt (a player or Rechat turn, see REFLECTION_KINDS) is a
 * reflection, as CHIM (Legacy) registered only solo_reflection requests. The same NPC can still speak in other turns
 * during the scene (combat barks, plugin turns, and with Present But Silent idle lines, greetings and comments). Line
 * events do not say which turn they belong to, so a kept line goes only when it is part of a reflection reply's text.
 *
 * A reply counts as over when its spoken lines add up to the reply text dialogue.reply.completed reported, at the
 * player's next line, when the scene ends, or when it reaches the service's line limit. The reply text usually comes
 * before the first line is played, so it can open the kept reply. The last line event id handed over per NPC is kept
 * under "reflection_sent", so a line delivered again is never registered twice. Without Mind Poisoning nothing is kept.
 */
declare(strict_types=1);

namespace ChimPrivateConversation;

use Chim\Lib\Logger;
use Chim\Managers\PluginManager\Api\Payload\DialogueReplyCompletedEvent;
use Chim\Managers\PluginManager\Api\Payload\GameEventRecordedEvent;
use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Managers\PluginManager\Api\TurnKind;
use LogicException;
use Throwable;

final class ReflectionHandoff
{
    public const KEY = 'reflection';
    public const SENT_KEY = 'reflection_sent';
    private const SERVICE_VERSION = 2;
    private const MAX_LINES = 24;
    // The turns SceneRouting gives the reflection prompt (dialogue.context.sections); their reply is the reflection.
    private const REFLECTION_KINDS = [TurnKind::PLAYER, TurnKind::RECHAT];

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
            || $event->playthroughId !== ($this->context->core()->playthrough()['id'] ?? null)
            || $event->eventId <= $this->sentUpTo($actorId)) {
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
        if (!is_string($buffer['reply'] ?? null)) {
            // No reflection reply claims these lines yet: keep only the newest. A reply that comes later picks its own.
            $buffer['lines'] = array_slice($buffer['lines'], -self::MAX_LINES, null, true);
        }
        $this->keep($buffer);
        if (count(self::claimed($buffer)) >= self::MAX_LINES || self::complete($buffer)) {
            $this->flush('reply_spoken');
        }
    }

    /**
     * Notes the reflection reply's whole text, so its last spoken line can close it. Replies to other turns are ignored.
     */
    public function onReplyCompleted(DialogueReplyCompletedEvent $reply): void
    {
        $actorId = $this->reflector();
        $text = self::plain($reply->text);
        if ($actorId === null || $reply->npcCharacterId !== $actorId || $text === '' || $this->service() === null
            || !in_array($reply->turnKind(), self::REFLECTION_KINDS, true)
            || $reply->playthroughId === null || $reply->playthroughId !== ($this->context->core()->playthrough()['id'] ?? null)) {
            return;
        }
        $sceneId = (string) ($this->store->read()['active']['id'] ?? '');
        $buffer = $this->buffer();
        $lines = [];
        if ($buffer !== null && ($buffer['scene_id'] !== $sceneId || $buffer['actor_id'] !== $actorId)) {
            $this->flush('scene_changed');
        } elseif ($buffer !== null && is_string($buffer['reply'] ?? null) && $buffer['reply'] !== $text) {
            // An earlier reflection reply goes first. Kept lines that are not part of it may already be this reply's.
            $previous = $buffer['reply'];
            $lines = array_filter($buffer['lines'], static fn (array $line): bool => !self::partOf($line, $previous));
            $this->flush('next_reply');
        } elseif ($buffer !== null) {
            $lines = $buffer['lines'];
        }
        // The reply usually ends before its first line is played: its text opens the kept reply. Kept lines that are
        // not part of it came from another turn and are dropped.
        $buffer = ['scene_id' => $sceneId, 'actor_id' => $actorId, 'playthrough_id' => $reply->playthroughId, 'reply' => $text,
            'lines' => array_filter($lines, static fn (array $line): bool => self::partOf($line, $text))];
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
        // Lines already handed over (a delivery repeated after a flush) would get the whole registration refused.
        // Lines no reflection reply claims (a bark, an idle line, another plugin's turn) are not a reflection.
        $sent = $this->sentUpTo((int) $buffer['actor_id']);
        $lines = [];
        foreach (self::claimed($buffer) as $line) {
            if ((int) $line['event_id'] > $sent) {
                $lines[] = ['event_id' => (int) $line['event_id'], 'text_sha256' => (string) $line['text_sha256']];
            }
        }
        if ($service === null || $lines === []) {
            return;
        }
        try {
            $limit = $service->capability()['max_lines'] ?? self::MAX_LINES;
            $lines = array_slice($lines, 0, is_int($limit) && $limit > 0 ? min($limit, self::MAX_LINES) : self::MAX_LINES);
            $this->markSent((int) $buffer['actor_id'], $lines[count($lines) - 1]['event_id']);
            $answer = $service->submit([
                'playthrough_id' => (string) $buffer['playthrough_id'],
                'actor_id' => (int) $buffer['actor_id'],
                'lines' => $lines,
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
            && implode('', array_column(self::claimed($buffer), 'plain')) === $buffer['reply'];
    }

    /**
     * Returns the kept lines that are part of the buffer's reflection reply, or none before a reflection reply came.
     *
     * @param array<string, mixed> $buffer
     * @return array<int|string, array<string, mixed>>
     */
    private static function claimed(array $buffer): array
    {
        $reply = $buffer['reply'] ?? null;

        return is_string($reply) && $reply !== ''
            ? array_filter($buffer['lines'], static fn (mixed $line): bool => is_array($line) && self::partOf($line, $reply))
            : [];
    }

    /**
     * Tells whether a kept line's text is part of a reply's text (both as plain()).
     *
     * @param array<string, mixed> $line
     */
    private static function partOf(array $line, string $reply): bool
    {
        $plain = (string) ($line['plain'] ?? '');

        return $plain !== '' && str_contains($reply, $plain);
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

    /**
     * Returns the last line event id handed over for this NPC, or 0. Event ids grow in the order lines were made.
     */
    private function sentUpTo(int $actorId): int
    {
        $sent = $this->context->saveStore()->get(self::SENT_KEY, null);

        return is_array($sent) && is_int($sent[$actorId] ?? null) ? $sent[$actorId] : 0;
    }

    private function markSent(int $actorId, int $eventId): void
    {
        $sent = $this->context->saveStore()->get(self::SENT_KEY, null);
        $sent = is_array($sent) ? $sent : [];
        $sent[$actorId] = max($eventId, is_int($sent[$actorId] ?? null) ? $sent[$actorId] : 0);
        try {
            $this->context->saveStore()->set(self::SENT_KEY, $sent);
        } catch (LogicException) {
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
