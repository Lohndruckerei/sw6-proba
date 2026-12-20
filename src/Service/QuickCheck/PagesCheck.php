<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;

/**
 * Seiten gegen Motive, Seiten je Motiv (Farbigkeit) und Stückzahl (KONZEPT 2.3, Regeln pages.count und
 * pages.sides) mit Vorschlag zur Aufteilung. Zählt die Seiten über alle Dateien einer Position.
 *
 * Beidseitiger Druck (Seiten je Motiv = 2): Seite 1 ist die Vorderseite, Seite 2 die Rückseite desselben Motivs,
 * ebenso 3+4 usw. Der Vorschlag zur Aufteilung nennt dann nur die Vorderseiten (Store-API 0.4.1).
 *
 * Modi (Vertrag pages.mode): match = Seiten passen, even = gleichmäßig teilbar (Vorschlag bestätigen),
 * manual = Kunde verteilt selbst, single = eine Seite für alle, ask = Frage an den Kunden (z. B. Rückseite fehlt).
 */
class PagesCheck
{
    /**
     * @param list<array{uploadId: string, pageCount: int}> $files
     * @param array<string, mixed>                            $target
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>|null} pages-Objekt und Prüfergebnis
     */
    public function check(array $files, array $target, string $locale): array
    {
        $t = fn (string $key, array $params = []): string => ProbaTexts::get($key, $locale, array_map('strval', $params));
        $motifs = max(1, (int) ($target['motifs'] ?? 1));
        $perMotif = max(1, (int) ($target['perMotif'] ?? 1));
        $quantity = max(1, (int) ($target['quantity'] ?? $motifs * $perMotif));
        $sides = (int) ($target['sides'] ?? 1) === 2 ? 2 : 1;
        $expected = $motifs * $sides;

        $units = [];
        foreach ($files as $file) {
            for ($page = 1; $page <= $file['pageCount']; ++$page) {
                $units[] = ['uploadId' => $file['uploadId'], 'page' => $page];
            }
        }
        $total = \count($units);
        $pages = [
            'total' => $total, 'quantity' => $quantity, 'motifs' => $motifs, 'perMotif' => $perMotif,
            'sides' => $sides, 'expected' => $expected, 'mode' => 'match', 'suggestion' => [], 'question' => null,
        ];
        $pagesText = $this->count($t, 'pages', $total);
        $motifsText = $this->count($t, 'motifs', $motifs);

        // Beidseitig gewählt, aber Rückseiten fehlen
        if (PartsPages::asks($sides, $total, $expected)) {
            $pages['mode'] = 'ask';
            $pages['question'] = [
                'key' => 'pages.sides',
                'text' => $t('pages.sides.question'),
                'answers' => array_map(
                    static fn (string $key): array => ['key' => $key, 'label' => ProbaTexts::get('pages.sides.' . $key, $locale)],
                    ['back_blank', 'back_same', 'upload_more']
                ),
            ];

            return [$pages, QuickCheckService::result('pages.sides', CheckResult::WARNING, $t('pages.sides', ['pages' => $pagesText]), $t('pages.sides.fix'), $total, $expected)];
        }

        // je Motiv eine Zeile: bei beidseitig nur die Vorderseiten (1, 3, …), die folgende Seite ist die Rückseite
        $front = $sides === 2 ? array_values(array_filter($units, static fn (array $u): bool => $u['page'] % 2 === 1)) : $units;

        if ($total === $expected) {
            $pages['suggestion'] = array_map(static fn (array $u): array => $u + ['quantity' => $perMotif], $front);

            return [$pages, QuickCheckService::result('pages.count', CheckResult::OK,
                $t($sides === 2 ? 'pages.match_sides' : 'pages.match', ['pages' => $pagesText, 'motifs' => $motifsText]))];
        }

        if ($total === 1 && $sides === 1) {
            $pages['mode'] = 'single';
            $pages['suggestion'] = [$units[0] + ['quantity' => $quantity]];

            return [$pages, QuickCheckService::result('pages.count', CheckResult::WARNING,
                $t('pages.single', ['motifs' => $motifsText, 'q' => $quantity]), $t('pages.single.fix'), $total, $expected)];
        }

        // Stück gleichmäßig auf die Motive (bei beidseitig: Seitenpaare) verteilen
        $motifCount = $sides === 2 ? intdiv($total, 2) : $total;
        if ($motifCount > 0 && $quantity % $motifCount === 0) {
            $each = intdiv($quantity, $motifCount);
            $pages['mode'] = 'even';
            $pages['suggestion'] = array_map(static fn (array $u): array => $u + ['quantity' => $each], $front);

            return [$pages, QuickCheckService::result('pages.count', CheckResult::WARNING,
                $t('pages.even', ['pages' => $pagesText, 'q' => $quantity, 'e' => $each]), $t('pages.even.fix'), $total, $expected)];
        }

        $pages['mode'] = 'manual';
        if ($quantity === 1) {
            // 1 Stück kann man nicht verteilen (Benutzer 20.12., F-4): anderer Text, sonst gleich
            return [$pages, QuickCheckService::result('pages.count', CheckResult::WARNING,
                $t('pages.one_piece', ['pages' => $pagesText]), $t('pages.one_piece.fix'), $total, $expected)];
        }

        return [$pages, QuickCheckService::result('pages.count', CheckResult::WARNING,
            $t('pages.manual', ['pages' => $pagesText, 'q' => $quantity]), $t('pages.manual.fix'), $total, $expected)];
    }

    /**
     * „Übernahme offener Daten“: keine Prüfung, nur Stand für das Frontend.
     *
     * @param array<string, mixed>|null $target
     *
     * @return array<string, mixed>
     */
    public function takeover(int $pageCount, ?array $target): array
    {
        $motifs = max(1, (int) ($target['motifs'] ?? 1));
        $perMotif = max(1, (int) ($target['perMotif'] ?? 1));
        $sides = (int) ($target['sides'] ?? 1) === 2 ? 2 : 1;

        return [
            'total' => $pageCount, 'quantity' => (int) ($target['quantity'] ?? $motifs * $perMotif), 'motifs' => $motifs,
            'perMotif' => $perMotif, 'sides' => $sides, 'expected' => $motifs * $sides, 'mode' => 'single',
            'suggestion' => [], 'question' => null,
        ];
    }

    private function count(callable $t, string $what, int $n): string
    {
        return $n === 1 ? $t($what . '.one') : $t($what . '.many', ['n' => $n]);
    }
}
