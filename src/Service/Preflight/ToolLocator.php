<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

/**
 * Findet die freien Werkzeuge der Tiefenprüfung (KONZEPT 3.5): Ghostscript, qpdf, pdfcpu.
 *
 * Reihenfolge: fest übergebener Pfad (Tests), Umgebungsvariable `LD_PROBA_TOOL_<NAME>` (z. B. `LD_PROBA_TOOL_GS`),
 * zusätzliche Ordner aus `LD_PROBA_TOOL_PATH`, dann `PATH`. Fehlt ein Werkzeug, läuft Proba trotzdem: die Regeln
 * dazu bleiben `not_checked` (Mitarbeiter) bzw. nutzen den PHP-Weg.
 */
class ToolLocator
{
    public const GHOSTSCRIPT = 'gs';
    public const QPDF = 'qpdf';
    public const PDFCPU = 'pdfcpu';

    /** Werkzeug → Argumente für die Versionsabfrage */
    private const TOOLS = [
        self::GHOSTSCRIPT => ['--version'],
        self::QPDF => ['--version'],
        self::PDFCPU => ['version'],
    ];

    /** @var array<string, array{path: string|null, version: string|null}> */
    private array $cache = [];

    /**
     * @param array<string, string|null>|null $paths      Werkzeug → Pfad (null = nicht vorhanden); ersetzt die Suche
     * @param string|null                     $searchPath Ordnerliste wie PATH; Standard: LD_PROBA_TOOL_PATH + PATH
     */
    public function __construct(
        private readonly ProcessRunner $runner,
        private readonly ?array $paths = null,
        private readonly ?string $searchPath = null,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::TOOLS);
    }

    public function find(string $tool): ?string
    {
        return $this->lookup($tool)['path'];
    }

    public function version(string $tool): ?string
    {
        return $this->lookup($tool)['version'];
    }

    /**
     * Stand aller Werkzeuge für Prüfbericht und Befehl.
     *
     * @return array<string, array{available: bool, path?: string, version?: string}>
     */
    public function status(): array
    {
        $status = [];
        foreach (self::names() as $tool) {
            $found = $this->lookup($tool);
            $status[$tool] = array_filter(
                ['available' => $found['path'] !== null, 'path' => $found['path'], 'version' => $found['version']],
                static fn ($v): bool => $v !== null,
            );
        }

        return $status;
    }

    /**
     * @return array{path: string|null, version: string|null}
     */
    private function lookup(string $tool): array
    {
        if (!isset(self::TOOLS[$tool])) {
            return ['path' => null, 'version' => null];
        }
        if (isset($this->cache[$tool])) {
            return $this->cache[$tool];
        }

        $path = $this->paths !== null ? ($this->paths[$tool] ?? null) : $this->search($tool);
        if ($path !== null && (!is_file($path) || !is_executable($path))) {
            $path = null;
        }
        $version = null;
        if ($path !== null) {
            $run = $this->runner->run([$path, ...self::TOOLS[$tool]], 10);
            if ($run['exit'] === 0) {
                $version = self::parseVersion($run['stdout'] . "\n" . $run['stderr']);
            } else {
                $path = null; // vorhanden, aber nicht lauffähig (z. B. fehlende Bibliothek)
            }
        }

        return $this->cache[$tool] = ['path' => $path, 'version' => $version];
    }

    private function search(string $tool): ?string
    {
        $env = getenv('LD_PROBA_TOOL_' . strtoupper($tool));
        if (\is_string($env) && $env !== '') {
            return $env;
        }
        $dirs = $this->searchPath ?? implode(\PATH_SEPARATOR, array_filter([
            (string) getenv('LD_PROBA_TOOL_PATH'),
            (string) getenv('PATH'),
        ]));
        foreach (explode(\PATH_SEPARATOR, $dirs) as $dir) {
            if ($dir === '') {
                continue;
            }
            $candidate = rtrim($dir, '/\\') . \DIRECTORY_SEPARATOR . $tool;
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Erste Versionsnummer der Ausgabe („10.02.1“, „qpdf version 11.9.0“, „pdfcpu: v0.8.1 dev“).
     */
    public static function parseVersion(string $output): ?string
    {
        return preg_match('/v?(\d+(?:\.\d+)+)/', $output, $m) === 1 ? $m[1] : null;
    }
}
