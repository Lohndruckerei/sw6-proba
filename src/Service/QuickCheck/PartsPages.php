<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

/**
 * Seitenfrage bei mehreren Dateien je Position (p25-1 a): Die Teile a, b … sind **ein** Datenstand, die Seiten zählen
 * fortlaufend. Die Frage „Rückseite fehlt?“ ergibt sich daher aus den Gesamtseiten über alle Teile – mit derselben Regel
 * wie bei einer Datei (PagesCheck). Gibt es sie, zählt die Antwort nur an Teil a (`uploadIds[0]`); eine Antwort an einem
 * anderen Teil (z. B. nach dem Umsortieren) wird nicht angerechnet, der Kunde antwortet neu. Bei einer Datei bleibt alles
 * wie bisher (Frage und Antwort an dieser Datei).
 *
 * Reines PHP, ohne Shopware.
 */
final class PartsPages
{
    private function __construct()
    {
    }

    /** Regel aus PagesCheck: beidseitig gewählt, aber Rückseiten fehlen (zu wenige Seiten oder ungerade Zahl). */
    public static function asks(int $sides, int $total, int $expected): bool
    {
        return $sides === 2 && ($total < $expected || $total % 2 === 1);
    }

    /**
     * Offene Seitenfrage der Position.
     *
     * @param list<array{uploadId: string, pageCount: ?int, pages: ?array<string, mixed>}> $files in Reihenfolge der Teile
     *
     * @return array{uploadId: string, question: array<string, mixed>}|null uploadId = Teil a (bzw. die eine Datei)
     */
    public static function question(array $files): ?array
    {
        $files = array_values($files);
        if ($files === []) {
            return null;
        }
        if (\count($files) === 1) {
            $question = $files[0]['pages']['question'] ?? null;

            return \is_array($question) ? ['uploadId' => (string) $files[0]['uploadId'], 'question' => $question] : null;
        }
        $info = null;
        $question = null;
        $total = 0;
        foreach ($files as $file) {
            $pages = \is_array($file['pages'] ?? null) ? $file['pages'] : null;
            $info ??= $pages;
            $total += max(1, (int) ($file['pageCount'] ?? $pages['total'] ?? 1));
            if ($question === null && \is_array($pages['question'] ?? null)) {
                $question = $pages['question']; // gleiche Sollwerte je Position: Wortlaut und Antworten sind bei allen Teilen gleich
            }
        }
        if ($info === null || $question === null) {
            return null; // ohne Frage an einem Teil kann auch die Summe keine ergeben (Summe gerader Zahlen ist gerade)
        }
        $sides = (int) ($info['sides'] ?? 1) === 2 ? 2 : 1;
        $expected = max(1, (int) ($info['expected'] ?? max(1, (int) ($info['motifs'] ?? 1)) * $sides));

        return self::asks($sides, $total, $expected) ? ['uploadId' => (string) $files[0]['uploadId'], 'question' => $question] : null;
    }

    /**
     * Antwortzeile zulässig? Sie muss an der Datei der Frage stehen (Teil a bzw. die eine Datei), den Schlüssel der Frage
     * und eine erlaubte Antwort tragen.
     *
     * @param array{uploadId: string, question: array<string, mixed>}|null $question
     * @param array<string, mixed>                                          $row
     */
    public static function validAnswer(?array $question, array $row): bool
    {
        if ($question === null || ($row['uploadId'] ?? null) !== $question['uploadId']) {
            return false;
        }
        $allowed = array_column($question['question']['answers'] ?? [], 'key');

        return ($row['key'] ?? null) === ($question['question']['key'] ?? null) && \in_array($row['answer'] ?? null, $allowed, true);
    }

    /**
     * Frage offen? Beantwortet ist sie nur mit einer Zeile zum Schlüssel an der Datei der Frage (Teil a).
     *
     * @param array{uploadId: string, question: array<string, mixed>}|null $question
     * @param list<mixed>                                                   $answers
     */
    public static function open(?array $question, array $answers): bool
    {
        if ($question === null) {
            return false;
        }
        foreach ($answers as $answer) {
            if (\is_array($answer) && ($answer['key'] ?? null) === ($question['question']['key'] ?? null) && ($answer['uploadId'] ?? null) === $question['uploadId']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Antworten, die bei der Bestellung an die Version gehen: bei mehreren Teilen nur die zählende Zeile an Teil a.
     *
     * @param list<mixed>  $answers
     * @param list<string> $uploadIds in Reihenfolge der Teile
     *
     * @return list<array<string, mixed>>
     */
    public static function keep(array $answers, array $uploadIds): array
    {
        $uploadIds = array_values($uploadIds);
        $allowed = \count($uploadIds) > 1 ? [$uploadIds[0]] : $uploadIds;

        return array_values(array_filter($answers, static fn ($row): bool => \is_array($row) && \in_array($row['uploadId'] ?? null, $allowed, true)));
    }

    /**
     * Sicht je Datei (Warenkorb `uploads[].pages`): bei mehreren Teilen steht die Frage nur an Teil a, und nur wenn die
     * Gesamtseiten sie ergeben; die anderen Teile tragen keine Frage.
     *
     * @param list<array<string, mixed>>                                    $serialized uploads[] in Reihenfolge der Teile
     * @param array{uploadId: string, question: array<string, mixed>}|null $question
     *
     * @return list<array<string, mixed>>
     */
    public static function viewUploads(array $serialized, ?array $question): array
    {
        if (\count($serialized) < 2) {
            return $serialized;
        }
        foreach ($serialized as $i => $upload) {
            if (\is_array($upload['pages'] ?? null)) {
                $own = $i === 0 && $question !== null ? $question['question'] : null;
                $serialized[$i]['pages']['question'] = $own;
                if (($upload['pages']['mode'] ?? null) === 'ask' && $own === null) {
                    $serialized[$i]['pages']['mode'] = 'match';
                }
            }
        }

        return $serialized;
    }
}
