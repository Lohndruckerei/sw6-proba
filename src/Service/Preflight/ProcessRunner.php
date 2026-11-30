<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

/**
 * Startet ein Werkzeug ohne Shell (Argumente als Liste, kein Einschleusen über Dateinamen) mit Zeitgrenze.
 * Reines PHP (proc_open), damit die Backend-Tests auch ohne Shopware/Symfony laufen.
 */
class ProcessRunner
{
    private const MAX_OUTPUT = 1048576; // 1 MiB je Ausgabe genügt für Prüfmeldungen

    /**
     * @param list<string> $command
     *
     * @return array{exit: int, stdout: string, stderr: string, timedOut: bool}
     */
    public function run(array $command, int $timeoutSeconds = 120): array
    {
        $pipes = [];
        $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!\is_resource($process)) {
            return ['exit' => 127, 'stdout' => '', 'stderr' => 'nicht startbar: ' . ($command[0] ?? ''), 'timedOut' => false];
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $out = ['', ''];
        $deadline = microtime(true) + max(1, $timeoutSeconds);
        $timedOut = false;
        $exit = null;
        while (true) {
            $read = [$pipes[1], $pipes[2]];
            $write = null;
            $except = null;
            if (@stream_select($read, $write, $except, 0, 200000) !== false) {
                foreach ($read as $pipe) {
                    $i = $pipe === $pipes[1] ? 0 : 1;
                    $chunk = (string) fread($pipe, 65536);
                    if (\strlen($out[$i]) < self::MAX_OUTPUT) {
                        $out[$i] .= substr($chunk, 0, self::MAX_OUTPUT - \strlen($out[$i]));
                    }
                }
            }
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exit = $status['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($process, 9);
                break;
            }
        }
        foreach ([1, 2] as $i) {
            $rest = (string) stream_get_contents($pipes[$i]);
            if (\strlen($out[$i - 1]) < self::MAX_OUTPUT) {
                $out[$i - 1] .= substr($rest, 0, self::MAX_OUTPUT - \strlen($out[$i - 1]));
            }
            fclose($pipes[$i]);
        }
        $closed = proc_close($process);

        return [
            'exit' => $timedOut ? 124 : ($exit ?? $closed),
            'stdout' => $out[0],
            'stderr' => $out[1],
            'timedOut' => $timedOut,
        ];
    }
}
