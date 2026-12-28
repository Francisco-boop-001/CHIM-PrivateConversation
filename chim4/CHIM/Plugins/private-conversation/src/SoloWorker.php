<?php
declare(strict_types=1);

namespace PrivateConversation;

use Chim\Managers\PluginManager\Api\WorkerInterface;
use Chim\Managers\PluginManager\Api\WorkerLimits;
use Chim\Managers\PluginManager\Api\WorkerReport;

final class SoloWorker implements WorkerInterface
{
    public const NAME = 'solo-fixed-say';

    public function __construct(private readonly SceneManager $manager)
    {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'Generate and speak a queued Private Conversation solo reflection.';
    }

    public function pendingUnits(): int
    {
        return $this->manager->pendingSoloUnits();
    }

    public function run(WorkerLimits $limits): WorkerReport
    {
        if ($limits->reached(0)) {
            return WorkerReport::idle(self::NAME, 'limit_reached');
        }
        $outcome = $this->manager->processNextSoloUnit();
        if ($outcome === 'unavailable') {
            return WorkerReport::failed(self::NAME, 'storage_unavailable');
        }
        if ($outcome !== 'processed') {
            return WorkerReport::idle(self::NAME, $outcome);
        }

        $report = new WorkerReport(self::NAME);
        $report->unitsDone = 1;
        return $report->finish($this->pendingUnits());
    }
}
