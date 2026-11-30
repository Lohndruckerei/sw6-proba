<?php

declare(strict_types=1);

/*
 * Bootstrap der Backend-Tests ohne Shopware: Leser, Schnellprüfung, Seiten, Einordnung und Texte sind reines PHP.
 * Einfacher PSR-4-Autoloader für Plugin und Tests. Ist Shopware nicht da (GitHub-Prüfung), werden nur die wenigen
 * Schnittstellen nachgebildet, die diese Klassen in Signaturen nennen.
 */
spl_autoload_register(static function (string $class): void {
    $map = [
        'Lohndruckerei\\Proba\\Tests\\Backend\\' => __DIR__ . '/',
        'Lohndruckerei\\Proba\\' => \dirname(__DIR__, 2) . '/src/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});

if (!interface_exists(\Psr\Log\LoggerInterface::class)) {
    require __DIR__ . '/Pruefung/Support/psr-log-stub.php';
}
