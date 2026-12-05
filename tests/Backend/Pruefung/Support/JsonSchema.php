<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung\Support;

/**
 * Kleiner JSON-Schema-Prüfer für die Vertragsbeispiele (ohne Composer-Bibliothek): type, required, properties,
 * additionalProperties, items, enum, const, minimum, maximum, pattern, minItems und lokale $ref (#/…).
 * Andere Schlüsselwörter (format, description …) werden übergangen.
 */
final class JsonSchema
{
    /** @var array<string, mixed> */
    private array $root;

    /**
     * @param array<string, mixed> $root
     */
    private function __construct(array $root)
    {
        $this->root = $root;
    }

    /**
     * @param array<string, mixed>|null $schema Teil-Schema (Vorgabe: das ganze)
     *
     * @return list<string> Fehler mit Pfad, leer = gültig
     */
    public static function validate(string $schemaFile, mixed $data, ?array $schema = null): array
    {
        $root = json_decode((string) file_get_contents($schemaFile), true, 512, \JSON_THROW_ON_ERROR);
        $errors = [];
        (new self($root))->check($schema ?? $root, $data, '$', $errors);

        return $errors;
    }

    /**
     * @param array<string, mixed> $schema
     * @param list<string>         $errors
     */
    private function check(array $schema, mixed $data, string $path, array &$errors): void
    {
        while (isset($schema['$ref'])) {
            $ref = (string) $schema['$ref'];
            unset($schema['$ref']);
            $schema = $this->resolve($ref) + $schema;
        }
        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            $ok = false;
            foreach ($types as $type) {
                $ok = $ok || match ($type) {
                    'object' => \is_array($data) && ($data === [] || !array_is_list($data)),
                    'array' => \is_array($data) && array_is_list($data),
                    'string' => \is_string($data),
                    'integer' => \is_int($data),
                    'number' => \is_int($data) || \is_float($data),
                    'boolean' => \is_bool($data),
                    'null' => $data === null,
                    default => false,
                };
            }
            if (!$ok) {
                $errors[] = $path . ': Typ ' . implode('|', $types) . ' erwartet, ' . get_debug_type($data) . ' gefunden';

                return;
            }
        }
        if (isset($schema['enum']) && !\in_array($data, $schema['enum'], true)) {
            $errors[] = $path . ': Wert nicht in enum';
        }
        if (\array_key_exists('const', $schema) && $data !== $schema['const']) {
            $errors[] = $path . ': const erwartet';
        }
        if ((\is_int($data) || \is_float($data)) && isset($schema['minimum']) && $data < $schema['minimum']) {
            $errors[] = $path . ': kleiner als minimum';
        }
        if ((\is_int($data) || \is_float($data)) && isset($schema['maximum']) && $data > $schema['maximum']) {
            $errors[] = $path . ': größer als maximum';
        }
        if (\is_string($data) && isset($schema['pattern']) && preg_match('/' . str_replace('/', '\/', (string) $schema['pattern']) . '/u', $data) !== 1) {
            $errors[] = $path . ': passt nicht zu pattern';
        }
        if (\is_array($data) && array_is_list($data)) {
            if (isset($schema['minItems']) && \count($data) < $schema['minItems']) {
                $errors[] = $path . ': zu wenige Einträge';
            }
            if (\is_array($schema['items'] ?? null)) {
                foreach ($data as $i => $item) {
                    $this->check($schema['items'], $item, $path . '[' . $i . ']', $errors);
                }
            }
        }
        if (\is_array($data) && ($data === [] || !array_is_list($data))) {
            foreach ((array) ($schema['required'] ?? []) as $key) {
                if (!\array_key_exists($key, $data)) {
                    $errors[] = $path . ': Pflichtfeld ' . $key . ' fehlt';
                }
            }
            foreach ($data as $key => $value) {
                $sub = $schema['properties'][$key] ?? null;
                if (\is_array($sub)) {
                    $this->check($sub, $value, $path . '.' . $key, $errors);
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $errors[] = $path . ': Feld ' . $key . ' nicht erlaubt';
                } elseif (\is_array($schema['additionalProperties'] ?? null)) {
                    $this->check($schema['additionalProperties'], $value, $path . '.' . $key, $errors);
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resolve(string $ref): array
    {
        if (!str_starts_with($ref, '#/')) {
            throw new \InvalidArgumentException('nur lokale $ref: ' . $ref);
        }
        $node = $this->root;
        foreach (explode('/', substr($ref, 2)) as $part) {
            $node = $node[str_replace(['~1', '~0'], ['/', '~'], $part)] ?? null;
            if (!\is_array($node)) {
                throw new \InvalidArgumentException('$ref nicht gefunden: ' . $ref);
            }
        }

        return $node;
    }
}
