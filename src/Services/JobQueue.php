<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Jobs\JobInterface;

/**
 * Database-backed async job queue voor GaragePro.
 *
 * Geen Redis/RabbitMQ nodig — alles in MariaDB.
 * Cron triggert JobWorkerController elke minuut via routes/automation.php.
 *
 * Gebruik (vanuit een controller of service):
 *
 *   // Dispatch (niet-blokkerend — job wordt ingepland):
 *   JobQueue::dispatch(new SendEmailJob($to, $subject, $html));
 *   JobQueue::dispatch(new SendPeppolJob($invoiceId));
 *   JobQueue::dispatch(new SubmitCarPassJob($workorderId), delaySeconds: 30);
 *
 *   // Verwerken (door worker/cron):
 *   $stats = JobQueue::processAll('email', limit: 20);
 */
class JobQueue
{
    /** Alleen deze job-klassen mogen ooit uitgevoerd worden. */
    public const ALLOWED_JOB_CLASSES = [
        \GaragePro\Jobs\SendEmailJob::class,
        \GaragePro\Jobs\SendPeppolJob::class,
        \GaragePro\Jobs\SubmitCarPassJob::class,
    ];

    public static function isAllowedJobClass(string $class): bool
    {
        return in_array($class, self::ALLOWED_JOB_CLASSES, true);
    }

    /** Payload-redactie voor beheer-weergave (geen bodies/secrets). */
    public static function redactPayload(mixed $payload): mixed
    {
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            return is_array($decoded) ? self::redactPayload($decoded) : '***';
        }
        if (!is_array($payload)) {
            return $payload;
        }
        $out = [];
        foreach ($payload as $key => $value) {
            if (preg_match('/pass|token|secret|html|body|attachment|credential/i', (string) $key)) {
                $out[$key] = '***';
            } elseif (is_array($value)) {
                $out[$key] = self::redactPayload($value);
            } elseif (is_string($value) && mb_strlen($value) > 200) {
                $out[$key] = mb_substr($value, 0, 200) . '…';
            } else {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    /** Vastgelopen processing-jobs (>15 min) terug naar pending. */
    public static function reclaimStuck(): int
    {
        $stmt = Database::execute(
            "UPDATE jobs SET status = 'pending', available_at = NOW(),"
            . " error = 'Herclaimd na vastgelopen worker'"
            . " WHERE status = 'processing' AND started_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
        );
        return $stmt->rowCount();
    }

    /**
     * available_at in UTC (DB-conventie, zie Database::connect).
     * Vroeger schreef PHP Brussels-tijd terwijl MariaDB NOW() in UTC
     * vergeleek: jobs werden 1-2 uur te laat opgepikt.
     */
    public static function availableAt(?int $delaySeconds = null, ?int $now = null): string
    {
        return gmdate('Y-m-d H:i:s', ($now ?? time()) + max(0, $delaySeconds ?? 0));
    }

    // ── Dispatch ────────────────────────────────────────────────────────────

    /**
     * Voeg een job toe aan de wachtrij.
     *
     * @param  int|null $delaySeconds  Start de job pas na X seconden (null = direct).
     * @return int                     ID van de nieuwe job-rij.
     */
    public static function dispatch(JobInterface $job, ?int $delaySeconds = null): int
    {
        if (!self::isAllowedJobClass(get_class($job))) {
            throw new \RuntimeException('Job-klasse niet toegestaan: ' . get_class($job));
        }
        $db = Database::getInstance();

        $availableAt = self::availableAt($delaySeconds);

        $stmt = $db->prepare(
            'INSERT INTO jobs (queue, job_class, payload, max_attempts, available_at)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $job->getQueue(),
            get_class($job),
            json_encode($job->toPayload(), JSON_UNESCAPED_UNICODE),
            $job->getMaxAttempts(),
            $availableAt,
        ]);

        return (int) $db->lastInsertId();
    }

    // ── Processing ──────────────────────────────────────────────────────────

    /**
     * Verwerk alle beschikbare jobs (optioneel gefilterd op queue).
     * Gooit NOOIT een exception — fouten worden per job afgehandeld.
     *
     * @return array{processed:int, failed:int, skipped:int, results:array}
     */
    public static function processAll(?string $queue = null, int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));
        self::reclaimStuck();
        $stats = ['processed' => 0, 'failed' => 0, 'skipped' => 0, 'results' => []];

        for ($i = 0; $i < $limit; $i++) {
            $result = self::processNext($queue);
            if ($result === null) {
                break; // geen jobs meer
            }
            $stats['results'][] = $result;
            if ($result['success']) {
                $stats['processed']++;
            } else {
                $stats['failed']++;
            }
        }

        return $stats;
    }

    /**
     * Verwerk één job uit de wachtrij (SELECT … FOR UPDATE voorkomt race conditions).
     * Geeft null terug als de wachtrij leeg is.
     *
     * @return array{id:int,class:string,success:bool,error:?string}|null
     */
    public static function processNext(?string $queue = null): ?array
    {
        $db = Database::getInstance();

        // Atomisch claimen via pessimistisch slot
        $db->beginTransaction();
        try {
            $queueFilter = $queue ? 'AND queue = ?' : '';
            $params = $queue ? [$queue] : [];

            $stmt = $db->prepare(
                "SELECT * FROM jobs
                  WHERE status = 'pending'
                    AND available_at <= NOW()
                    {$queueFilter}
                  ORDER BY id ASC
                  LIMIT 1
                  FOR UPDATE SKIP LOCKED"
            );
            $stmt->execute($params);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$row) {
                $db->rollBack();
                return null;
            }

            // Markeer als 'processing'
            $db->prepare(
                "UPDATE jobs SET status = 'processing', started_at = NOW(), attempts = attempts + 1 WHERE id = ?"
            )->execute([$row['id']]);

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        // Voer de job uit (buiten transactie)
        $jobId    = (int) $row['id'];
        $jobClass = $row['job_class'];

        try {
            if (!self::isAllowedJobClass((string) $jobClass) || !class_exists($jobClass)) {
                throw new \RuntimeException("Job-klasse '{$jobClass}' niet toegestaan.");
            }

            $job = $jobClass::fromPayload(json_decode($row['payload'], true));
            $job->handle();

            $db->prepare(
                "UPDATE jobs SET status = 'done', finished_at = NOW(), error = NULL WHERE id = ?"
            )->execute([$jobId]);

            return ['id' => $jobId, 'class' => $jobClass, 'success' => true, 'error' => null];
        } catch (\Throwable $e) {
            $error    = $e->getMessage();
            $attempts = (int) $row['attempts']; // al verhoogd tijdens claim

            if ($attempts >= (int) $row['max_attempts']) {
                // Definitief mislukt → archiveer
                self::moveToFailed($db, $row, $error);
                $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$jobId]);
            } else {
                // Opnieuw proberen met exponentiële backoff
                $retryAfter = self::availableAt(60 * (2 ** $attempts));
                $db->prepare(
                    "UPDATE jobs SET status = 'pending', available_at = ?, error = ?, finished_at = NULL WHERE id = ?"
                )->execute([$retryAfter, $error, $jobId]);
            }

            return ['id' => $jobId, 'class' => $jobClass, 'success' => false, 'error' => $error];
        }
    }

    // ── Beheer ──────────────────────────────────────────────────────────────

    /**
     * Herstart een mislukte job vanuit failed_jobs.
     */
    public static function retry(int $failedJobId): int
    {
        $db  = Database::getInstance();
        $row = Database::fetchOne("SELECT * FROM failed_jobs WHERE id = {$failedJobId}");

        if (!$row) {
            throw new \RuntimeException("Mislukte job #{$failedJobId} niet gevonden.");
        }
        if (!self::isAllowedJobClass((string) $row['job_class'])) {
            throw new \RuntimeException('Job-klasse niet toegestaan: ' . $row['job_class']);
        }

        $stmt = $db->prepare(
            'INSERT INTO jobs (queue, job_class, payload, max_attempts) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$row['queue'], $row['job_class'], $row['payload'], 3]);
        $newId = (int) $db->lastInsertId();

        $db->prepare("DELETE FROM failed_jobs WHERE id = ?")->execute([$failedJobId]);

        return $newId;
    }

    /**
     * Wachtrij-statistieken.
     */
    public static function stats(): array
    {
        $db = Database::getInstance();

        $pending = Database::fetchAll(
            "SELECT queue, COUNT(*) AS count FROM jobs WHERE status = 'pending' GROUP BY queue"
        );

        $failed = (int) (Database::fetchOne('SELECT COUNT(*) AS c FROM failed_jobs')['c'] ?? 0);
        $done   = (int) (Database::fetchOne(
            "SELECT COUNT(*) AS c FROM jobs WHERE status = 'done'"
        )['c'] ?? 0);

        return [
            'pending_by_queue' => array_column($pending, 'count', 'queue'),
            'pending_total'    => array_sum(array_column($pending, 'count')),
            'failed_total'     => $failed,
            'done_total'       => $done,
        ];
    }

    /**
     * Lijst van mislukte jobs.
     */
    public static function listFailed(int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));
        $rows = Database::fetchAll(
            "SELECT * FROM failed_jobs ORDER BY failed_at DESC LIMIT {$limit}"
        );
        foreach ($rows as &$row) {
            $row['payload'] = self::redactPayload($row['payload'] ?? null);
            if (isset($row['error']) && is_string($row['error'])) {
                $row['error'] = mb_substr($row['error'], 0, 500);
            }
        }
        return $rows;
    }

    /**
     * Verwijder afgeronde jobs ouder dan X dagen.
     */
    public static function purge(int $daysOld = 30): int
    {
        // Nooit alles wissen: daysOld<=0 betekent cutoff in de toekomst.
        $daysOld = max(1, min($daysOld, 3650));
        $db   = Database::getInstance();
        $stmt = $db->prepare("DELETE FROM jobs WHERE status = 'done' AND finished_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt->execute([$daysOld]);
        return $stmt->rowCount();
    }

    // ── Intern ──────────────────────────────────────────────────────────────

    private static function moveToFailed(\PDO $db, array $row, string $error): void
    {
        $db->prepare(
            'INSERT INTO failed_jobs (job_id, queue, job_class, payload, attempts, error)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $row['id'],
            $row['queue'],
            $row['job_class'],
            $row['payload'],
            $row['attempts'],
            $error,
        ]);
    }
}
