<?php

declare(strict_types=1);

namespace GaragePro\Utils;

/**
 * Subprocess met harde timeout: een hangende pdftotext/mysqldump
 * mag geen worker eeuwig blokkeren.
 */
final class ProcessRunner
{
    /**
     * @param list<string> $command argv (geen shell)
     * @return array{exit: int, stderr: string, timed_out: bool}
     */
    public static function run(array $command, int $timeoutSeconds, ?string $stdoutFile = null): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => $stdoutFile !== null ? ['file', $stdoutFile, 'w'] : ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            return ['exit' => -1, 'stderr' => 'start mislukt', 'timed_out' => false];
        }
        fclose($pipes[0]);
        if (isset($pipes[1]) && is_resource($pipes[1])) {
            stream_set_blocking($pipes[1], false);
        }
        stream_set_blocking($pipes[2], false);
        $stderr = '';
        $deadline = microtime(true) + max(1, $timeoutSeconds);
        $timedOut = false;
        while (true) {
            $status = proc_get_status($process);
            $chunk = stream_get_contents($pipes[2]);
            if (is_string($chunk)) {
                $stderr .= $chunk;
            }
            if (isset($pipes[1]) && is_resource($pipes[1])) {
                stream_get_contents($pipes[1]); // drain, voorkomt pipe-blokkade
            }
            if (!$status['running']) {
                $exit = (int) $status['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($process, 15);
                usleep(200000);
                $status = proc_get_status($process);
                if ($status['running']) {
                    proc_terminate($process, 9);
                }
                $exit = -1;
                break;
            }
            usleep(50000);
        }
        if (isset($pipes[1]) && is_resource($pipes[1])) {
            fclose($pipes[1]);
        }
        fclose($pipes[2]);
        proc_close($process);
        return [
            'exit' => $exit,
            'stderr' => mb_substr($stderr, 0, 4000),
            'timed_out' => $timedOut,
        ];
    }
}
