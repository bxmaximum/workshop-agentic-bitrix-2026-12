#!/usr/bin/env bash
# Поиск PHP: приоритет у PHP_BIN, затем shim/бинарники Omut на macOS, затем системный php из PATH.
if [[ -z "${PHP_BIN:-}" ]]; then
    for candidate in \
        "$HOME/Library/Application Support/Omut/bin/shims/php" \
        "$HOME/Library/Application Support/Omut/bin/php-8.5/php" \
        "$HOME/Library/Application Support/Omut/bin/php-8.4/php"
    do
        if [[ -x "$candidate" ]]; then
            PHP_BIN="$candidate"
            break
        fi
    done
    PHP_BIN="${PHP_BIN:-php}"
fi
