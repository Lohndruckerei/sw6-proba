<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Handover;

/**
 * Verschlüsselt Link-Tokens, die der Mitarbeiter später noch einmal braucht (Download-Link der Übergabe in der Akte,
 * „Link kopieren“). Gesucht wird weiter nur über den SHA-256; gespeichert wird zusätzlich der verschlüsselte Token
 * (libsodium secretbox, Schlüssel aus APP_SECRET). Ohne Schlüssel bleibt der Link nur direkt nach dem Senden sichtbar.
 */
class TokenVault
{
    private ?string $key;

    public function __construct(?string $secret = null)
    {
        $secret ??= (string) ($_SERVER['APP_SECRET'] ?? $_ENV['APP_SECRET'] ?? getenv('APP_SECRET') ?: '');
        $this->key = $secret !== '' && \function_exists('sodium_crypto_secretbox')
            ? sodium_crypto_generichash('ld-proba-link-token|' . $secret, '', \SODIUM_CRYPTO_SECRETBOX_KEYBYTES)
            : null;
    }

    public function encrypt(string $token): ?string
    {
        if ($this->key === null) {
            return null;
        }
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($token, $nonce, $this->key));
    }

    public function decrypt(?string $stored): ?string
    {
        if ($this->key === null || $stored === null || $stored === '') {
            return null;
        }
        $raw = base64_decode($stored, true);
        if ($raw === false || \strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key);

        return $plain === false ? null : $plain;
    }
}
