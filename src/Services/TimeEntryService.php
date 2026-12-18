<?php

/**
 * TimeEntryService
 *
 * Beheert time_entries voor werkorders.
 * start()     → maakt actieve entry als er geen is (idempotent)
 * stop()      → sluit actieve entry, berekent total_hours
 * getActive() → geeft de lopende entry (of null)
 */

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;

class TimeEntryService
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Publieke interface ────────────────────────────────────────────────

    public function start(int $workorderId): ?array
    {
        $active = $this->getActive($workorderId);
        if ($active) {
            error_log("[TimeEntryService] WO#{$workorderId} heeft al actieve entry (id={$active['id']})");
            return $active;
        }

        $wo = $this->db->query(
            "SELECT assigned_to, monteur_name, workorder_number FROM workorders WHERE id = {$workorderId} LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);

        if (!$wo) {
            error_log("[TimeEntryService] Werkorder #{$workorderId} niet gevonden");
            return null;
        }

        $employeeId   = (int)($wo['assigned_to'] ?? 0);
        $employeeName = $wo['monteur_name']     ?? '';
        $woNumber     = $wo['workorder_number'] ?? '';

        if ($employeeId <= 0) {
            error_log("[TimeEntryService] WO#{$workorderId} heeft geen monteur; timer-start geannuleerd");
            return null;
        }

        $now  = new \DateTime();
        $stmt = $this->db->prepare(
            "INSERT INTO time_entries
             (employee_id, employee_name, workorder_id, workorder_number, date, start_time, status)
             VALUES (?, ?, ?, ?, ?, ?, 'actief')"
        );
        $stmt->execute([
            $employeeId,
            $employeeName,
            $workorderId,
            $woNumber,
            $now->format('Y-m-d'),
            $now->format('H:i'),
        ]);
        $id = (int)$this->db->lastInsertId();
        error_log("[TimeEntryService] Timer gestart WO#{$workorderId} entry#{$id} om {$now->format('H:i')}");
        return $this->findById($id);
    }

    public function stop(int $workorderId): ?array
    {
        $active = $this->getActive($workorderId);
        if (!$active) {
            error_log("[TimeEntryService] WO#{$workorderId} geen actieve entry; stop genegeerd");
            return null;
        }

        $now      = new \DateTime();
        $endTime  = $now->format('H:i');
        $hours    = $this->calcHours($active['start_time'], $endTime);
        $breakMin = (int)($active['break_minutes'] ?? 0);
        if ($breakMin > 0) {
            $hours = max(0.0, $hours - ($breakMin / 60.0));
        }
        $hours = round($hours, 2);

        $stmt = $this->db->prepare(
            "UPDATE time_entries SET end_time = ?, total_hours = ?, status = 'afgerond' WHERE id = ?"
        );
        $stmt->execute([$endTime, $hours, $active['id']]);
        error_log("[TimeEntryService] Timer gestopt WO#{$workorderId} entry#{$active['id']} {$hours}u");
        return $this->findById($active['id']);
    }

    public function getActive(int $workorderId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM time_entries WHERE workorder_id = ? AND status = 'actief' ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$workorderId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    // ── Private helpers ───────────────────────────────────────────────────

    private function findById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM time_entries WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    private function calcHours(string $start, string $end): float
    {
        [$sh, $sm] = explode(':', $start) + [0, 0];
        [$eh, $em] = explode(':', $end)   + [0, 0];
        $startMin  = (int)$sh * 60 + (int)$sm;
        $endMin    = (int)$eh * 60 + (int)$em;
        if ($endMin < $startMin) {
            $endMin += 24 * 60;
        } // middernacht
        return ($endMin - $startMin) / 60.0;
    }
}
