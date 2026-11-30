#!/bin/bash
# Backend-Tests ohne Shopware-Kernel (tests/Backend). Aus dem Plugin-Verzeichnis aufrufen.
# Nutzt `phpunit` aus dem PATH (GitHub-Prüfung) oder lädt das Phar einmalig nach .cache/ (bzw. /tmp, falls nicht beschreibbar).
set -euo pipefail
if command -v phpunit > /dev/null 2>&1; then
    PHPUNIT=phpunit
else
    CACHE=.cache
    mkdir -p "$CACHE" 2> /dev/null && [ -w "$CACHE" ] || CACHE="${TMPDIR:-/tmp}/ld-proba-cache"
    mkdir -p "$CACHE"
    if [ ! -f "$CACHE/phpunit-11.phar" ]; then
        curl -fsSL -o "$CACHE/phpunit-11.phar" https://phar.phpunit.de/phpunit-11.phar
    fi
    PHPUNIT="php $CACHE/phpunit-11.phar"
fi
$PHPUNIT -c tests/Backend/phpunit.xml.dist --do-not-cache-result "$@"
