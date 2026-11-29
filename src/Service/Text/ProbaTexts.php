<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Text;

/**
 * Kundentexte der Prüfung (Schnellprüfung, Fehlermeldungen der Store-API) auf Deutsch und Englisch.
 * Kurz, freundlich, sagen was zu tun ist (PRUEFREGELN 1). Platzhalter: %name%.
 * Sprache aus dem Kontext: de* → Deutsch, sonst Englisch.
 */
final class ProbaTexts
{
    private const TEXTS = [
        'de' => [
            'type.pdf' => 'PDF', 'type.ai' => 'Adobe Illustrator (AI)', 'type.eps' => 'EPS', 'type.jpg' => 'JPG',
            'type.png' => 'PNG', 'type.tiff' => 'TIFF', 'type.psd' => 'Photoshop (PSD)',
            'file.type.ok' => '%type% erkannt.',
            'file.type.unknown' => 'Dieses Dateiformat können wir nicht verarbeiten.',
            'file.type.unknown.fix' => 'Bitte laden Sie ein PDF (bevorzugt), JPG, TIFF, PNG, EPS, PSD oder AI hoch.',
            'file.type.takeover_only' => 'Offene Daten (%name%) nehmen wir nur bei „Übernahme offener Daten“ an.',
            'file.type.takeover_only.fix' => 'Bitte wählen Sie die Option „Übernahme offener Daten“ oder laden Sie ein druckfertiges PDF hoch.',
            'file.type.takeover' => 'Offene Daten (%name%) für die Bearbeitung durch uns.',
            'file.readable.empty' => 'Die Datei ist leer.',
            'file.readable.damaged' => 'Die Datei ist beschädigt oder unvollständig.',
            'file.readable.encrypted' => 'Die Datei ist passwortgeschützt.',
            'file.readable.fix' => 'Bitte speichern Sie die Datei neu (ohne Passwort- oder Druckschutz) und laden Sie sie noch einmal hoch.',
            'error.file_too_large' => 'Die Datei ist größer als %max%. Bitte senden Sie sie uns auf anderem Weg, z. B. per WeTransfer an %mail%.',
            'error.format_not_allowed' => 'Das Format „.%ext%“ können wir nicht annehmen. Erlaubt sind: %list%.',
            'error.upload_not_found' => 'Diesen Upload gibt es nicht (mehr).',
            'error.request_invalid' => 'Die Anfrage ist unvollständig: %detail%',
            'error.chunk_invalid' => 'Das Teilstück %index% ist ungültig. Bitte laden Sie es erneut hoch.',
            'error.chunks_missing' => 'Es fehlen noch Teile der Datei. Bitte setzen Sie den Upload fort.',
            'error.checksum_mismatch' => 'Die Datei ist beim Hochladen beschädigt worden. Bitte laden Sie sie noch einmal hoch.',
            'error.upload_state' => 'Der Upload ist in diesem Schritt nicht möglich (Stand: %state%).',
            'error.upload_locked' => 'Die Datei gehört schon zu einer Bestellung und kann hier nicht mehr gelöscht werden.',
            'error.file_unreadable' => 'Die Datei konnte nicht gelesen werden. Bitte laden Sie sie noch einmal hoch.',
            'channel.wetransfer' => 'WeTransfer', 'channel.mail' => 'E-Mail',
            'channel.link' => 'Download-Link (Dropbox, Google Drive …)', 'channel.other' => 'Anderer Weg',
            'external.hint' => 'Bitte geben Sie bei der Übertragung Ihre Bestellnummer an. Wir ordnen die Daten Ihrer Bestellung zu.',
        ],
        'en' => [
            'type.pdf' => 'PDF', 'type.ai' => 'Adobe Illustrator (AI)', 'type.eps' => 'EPS', 'type.jpg' => 'JPG',
            'type.png' => 'PNG', 'type.tiff' => 'TIFF', 'type.psd' => 'Photoshop (PSD)',
            'file.type.ok' => '%type% detected.',
            'file.type.unknown' => 'We cannot process this file format.',
            'file.type.unknown.fix' => 'Please upload a PDF (preferred), JPG, TIFF, PNG, EPS, PSD or AI file.',
            'file.type.takeover_only' => 'We only accept open files (%name%) with the option “Take over open files”.',
            'file.type.takeover_only.fix' => 'Please choose the option “Take over open files” or upload a print-ready PDF.',
            'file.type.takeover' => 'Open files (%name%) for us to work on.',
            'file.readable.empty' => 'The file is empty.',
            'file.readable.damaged' => 'The file is damaged or incomplete.',
            'file.readable.encrypted' => 'The file is password-protected.',
            'file.readable.fix' => 'Please save the file again (without password or print protection) and upload it once more.',
            'error.file_too_large' => 'The file is larger than %max%. Please send it another way, e.g. via WeTransfer to %mail%.',
            'error.format_not_allowed' => 'We cannot accept the format “.%ext%”. Allowed: %list%.',
            'error.upload_not_found' => 'This upload does not exist (any more).',
            'error.request_invalid' => 'The request is incomplete: %detail%',
            'error.chunk_invalid' => 'Part %index% is invalid. Please upload it again.',
            'error.chunks_missing' => 'Parts of the file are still missing. Please resume the upload.',
            'error.checksum_mismatch' => 'The file was damaged during upload. Please upload it again.',
            'error.upload_state' => 'This step is not possible for the upload (state: %state%).',
            'error.upload_locked' => 'The file already belongs to an order and cannot be deleted here.',
            'error.file_unreadable' => 'The file could not be read. Please upload it again.',
            'channel.wetransfer' => 'WeTransfer', 'channel.mail' => 'E-mail',
            'channel.link' => 'Download link (Dropbox, Google Drive …)', 'channel.other' => 'Other way',
            'external.hint' => 'Please state your order number with the transfer. We will assign the files to your order.',
        ],
    ];

    private function __construct()
    {
    }

    public static function language(string $localeCode): string
    {
        return str_starts_with(strtolower($localeCode), 'de') ? 'de' : 'en';
    }

    /**
     * @param array<string, string|int|float> $params
     */
    public static function get(string $key, string $localeCode, array $params = []): string
    {
        $text = self::TEXTS[self::language($localeCode)][$key] ?? self::TEXTS['de'][$key] ?? $key;
        foreach ($params as $name => $value) {
            $text = str_replace('%' . $name . '%', (string) $value, $text);
        }

        return $text;
    }
}
