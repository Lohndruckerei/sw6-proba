<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Cart;

use Lohndruckerei\Proba\Core\Content\Upload\ProbaUploadEntity;
use Lohndruckerei\Proba\Service\Upload\UploadException;

/**
 * Prüfung von Aufteilung (Stück je Motiv; bei 4/4 über die Vorderseiten) und Antworten auf Fragen zu den Seiten – gleich im Warenkorb
 * (PATCH line-item) und auf der Link-Seite (attach, Store-API 0.4).
 */
final class ArtworkInput
{
    private function __construct()
    {
    }

    /**
     * @param array<string, ProbaUploadEntity> $uploads
     *
     * @return list<array{uploadId: string, page: int, quantity: int}>
     */
    public static function distribution(mixed $rows, array $uploads, int $quantity): array
    {
        if (!\is_array($rows)) {
            throw UploadException::invalid('distribution');
        }
        $result = [];
        $sum = 0;
        foreach ($rows as $row) {
            $id = \is_array($row) ? ($row['uploadId'] ?? null) : null;
            $page = \is_array($row) ? ($row['page'] ?? null) : null;
            $qty = \is_array($row) ? ($row['quantity'] ?? null) : null;
            if (!\is_string($id) || !isset($uploads[$id]) || !\is_int($page) || $page < 1 || !\is_int($qty) || $qty < 0
                || $page > max(1, (int) ($uploads[$id]->getPageCount() ?? 1))
                || (self::duplex($uploads[$id]) && $page % 2 === 0)) {
                throw new UploadException(422, 'PROBA__DISTRIBUTION_INVALID', 'error.distribution_invalid');
            }
            $result[] = ['uploadId' => $id, 'page' => $page, 'quantity' => $qty];
            $sum += $qty;
        }
        if ($result !== [] && $sum !== $quantity) {
            throw new UploadException(422, 'PROBA__DISTRIBUTION_SUM', 'error.distribution_sum', ['sum' => $sum, 'quantity' => $quantity], ['sum' => $sum, 'quantity' => $quantity]);
        }

        return $result;
    }

    /**
     * @param array<string, ProbaUploadEntity> $uploads
     *
     * @return list<array{uploadId: string, key: string, answer: string}>
     */
    public static function answers(mixed $rows, array $uploads): array
    {
        if (!\is_array($rows)) {
            throw UploadException::invalid('answers');
        }
        $result = [];
        foreach ($rows as $row) {
            $id = \is_array($row) ? ($row['uploadId'] ?? null) : null;
            $question = \is_string($id) && isset($uploads[$id]) ? ($uploads[$id]->getAnalysis()['pages']['question'] ?? null) : null;
            $allowed = \is_array($question) ? array_column($question['answers'] ?? [], 'key') : [];
            if (!\is_array($question) || ($row['key'] ?? null) !== ($question['key'] ?? null) || !\in_array($row['answer'] ?? null, $allowed, true)) {
                throw new UploadException(422, 'PROBA__ANSWER_INVALID', 'error.answer_invalid');
            }
            $result[] = ['uploadId' => $id, 'key' => (string) $row['key'], 'answer' => (string) $row['answer']];
        }

        return $result;
    }

    /**
     * Beidseitiger Druck mit Vorder- und Rückseiten in der Datei (Seite 1+2, 3+4 …): Aufteilung nur über die
     * Vorderseiten (Store-API 0.4.1). Einseitige Dateien mit Antwort „Rückseite gleich/leer“ zählen nicht dazu.
     */
    public static function duplex(ProbaUploadEntity $upload): bool
    {
        $pages = (int) ($upload->getPageCount() ?? 1);

        return (int) ($upload->getAnalysis()['pages']['sides'] ?? 1) === 2 && $pages >= 2 && $pages % 2 === 0;
    }

    /**
     * Offene Frage zu den Seiten ohne Antwort (z. B. 4/4 gewählt, 1 Seite geliefert)?
     *
     * @param list<array{uploadId: string, key: string, answer: string}> $answers
     */
    public static function questionOpen(ProbaUploadEntity $upload, array $answers): bool
    {
        $question = $upload->getAnalysis()['pages']['question'] ?? null;
        if (!\is_array($question)) {
            return false;
        }
        foreach ($answers as $answer) {
            if ($answer['uploadId'] === $upload->getId() && $answer['key'] === ($question['key'] ?? null)) {
                return false;
            }
        }

        return true;
    }
}
