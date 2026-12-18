<?php

declare(strict_types=1);

namespace GaragePro\Services;

class BridgeTimeOrchestrator
{
    private const TIMER_START = ['IN_PROGRESS','WERKEN_GESTART','VERDER_WERKEN'];
    private const TIMER_STOP  = [
        'WACHT_ONDERDELEN','WACHT_GOEDKEURING','WERKEN_IN_PAUZE',
        'BIJKOMENDE_DIAGNOSE','KWALITEITSCONTROLE','AFGEWERKT',
        'KLAAR','AFGELEVERD','GEFACTUREERD','GEANNULEERD','VERVALLEN',
        'WAITING_PARTS','WAITING_APPROVAL','PAUSED','DONE','DELIVERED','INVOICED','CANCELLED','COMPLETED',
    ];

    private ?TimeEntryService $timeEntry   = null;
    private ?WorkorderCostService $costService = null;

    public function handleStatusChange(int $workorderId, string $newStatus): void
    {
        if ($workorderId <= 0) {
            return;
        }
        $upper = strtoupper(trim($newStatus));
        if (in_array($upper, self::TIMER_START, true)) {
            $this->doStart($workorderId, $upper);
        } elseif (in_array($upper, self::TIMER_STOP, true)) {
            $this->doStop($workorderId, $upper);
        }
    }

    private function doStart(int $workorderId, string $status): void
    {
        try {
            $entry = $this->timeEntry()->start($workorderId);
            if ($entry) {
                error_log("[BTO] Timer gestart WO#{$workorderId} '$status' entry#{$entry['id']}");
            }
        } catch (\Throwable $t) {
            error_log("[BTO] doStart WO#{$workorderId}: " . $t->getMessage());
        }
    }

    private function doStop(int $workorderId, string $status): void
    {
        try {
            $entry = $this->timeEntry()->stop($workorderId);
            if (!$entry) {
                return;
            }
            error_log("[BTO] Timer gestopt WO#{$workorderId} '$status' entry#{$entry['id']}");
            if (class_exists(WorkorderCostService::class)) {
                $this->costService()->syncTimeEntries($workorderId);
            }
        } catch (\Throwable $t) {
            error_log("[BTO] doStop WO#{$workorderId}: " . $t->getMessage());
        }
    }

    private function timeEntry(): TimeEntryService
    {
        return $this->timeEntry ??= new TimeEntryService();
    }

    private function costService(): WorkorderCostService
    {
        return $this->costService ??= new WorkorderCostService();
    }
}
