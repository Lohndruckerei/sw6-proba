<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

use Lohndruckerei\Proba\Service\Analysis\Pdf\PdfDocument;
use Lohndruckerei\Proba\Service\Analysis\Pdf\PdfRef;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;

/**
 * Gemeinsames für die Regeln einer Prüfung: Anfrage, Werkzeuge, PDF-Leser (einmal geöffnet) und Texte.
 * Texte der Tiefenprüfung sind für den Mitarbeiter (Checkliste), daher Deutsch, solange nichts anderes übergeben wird.
 */
final class PreflightContext
{
    private ?PdfDocument $doc = null;

    private bool $opened = false;

    public function __construct(
        public readonly PreflightRequest $request,
        public readonly ToolLocator $tools,
        public readonly ProcessRunner $runner,
        public readonly string $locale = 'de-DE',
    ) {
    }

    /**
     * PDF-Leser oder null, wenn die Datei kein lesbares PDF ist.
     */
    public function pdf(): ?PdfDocument
    {
        if (!$this->opened) {
            $this->opened = true;
            try {
                $doc = new PdfDocument($this->request->path);
                // ohne Katalog ist es kein lesbares PDF (der Leser wirft dann nicht, findet aber nichts)
                $this->doc = $doc->catalog() !== null ? $doc : null;
            } catch (\Throwable) {
                $this->doc = null;
            }
        }

        return $this->doc;
    }

    /**
     * @param array<string, string|int|float> $params
     */
    public function text(string $key, array $params = []): string
    {
        return ProbaTexts::get($key, $this->locale, $params);
    }

    /**
     * Ruft $visit für die Ressourcen jeder Seite und jedes darin benutzten Form-XObjects auf (Tiefe ≤ 8, jedes
     * Form nur einmal).
     *
     * @param callable(array<string, mixed>, int, string): void $visit Ressourcen, Seite (1-basiert), Inhaltsstrom der Seite bzw. des Forms (bei Fehler leer)
     */
    public function eachResources(callable $visit): void
    {
        $doc = $this->pdf();
        if ($doc === null) {
            return;
        }
        $seen = [];
        $walk = function (array $resources, int $page, int $depth, string $content) use (&$walk, &$seen, $doc, $visit): void {
            if ($depth > 8) {
                return;
            }
            $visit($resources, $page, $content);
            foreach ($doc->dict($resources['XObject'] ?? null) ?? [] as $xobject) {
                if (!$xobject instanceof PdfRef || isset($seen[$xobject->num])) {
                    continue;
                }
                $seen[$xobject->num] = true;
                $dict = $doc->dict($xobject) ?? [];
                if ($doc->name($dict['Subtype'] ?? null) === 'Form') {
                    $walk($doc->dict($dict['Resources'] ?? null) ?? [], $page, $depth + 1, (string) ($doc->stream($xobject) ?? ''));
                }
            }
        };
        foreach ($doc->pages() as $index => $page) {
            $content = '';
            $contents = $page['Contents'] ?? null;
            foreach ($contents instanceof PdfRef ? [$contents] : (\is_array($doc->resolve($contents)) ? $doc->resolve($contents) : []) as $ref) {
                $content .= ($ref instanceof PdfRef ? (string) ($doc->stream($ref) ?? '') : '') . "\n";
            }
            $walk($doc->dict($page['Resources'] ?? null) ?? [], $index + 1, 0, $content);
        }
    }

    /**
     * Name ohne Groß-/Kleinschreibung und Leerzeichen (wie die Konturerkennung der Schnellprüfung).
     */
    public static function normalize(string $name): string
    {
        return strtolower(preg_replace('/\s+/', '', $name) ?? $name);
    }
}
