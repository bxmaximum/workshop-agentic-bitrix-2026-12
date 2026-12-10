#!/usr/bin/env bash
# Unit-тесты Pest (ядро Битрикса и БД не нужны, ~0.15 с).
# Общий скрипт для git pre-commit, хуков агентов и локальных проверок.
set -uo pipefail

# shellcheck source=php-bin.sh
source "$(dirname "${BASH_SOURCE[0]}")/php-bin.sh"

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$root/tests" || exit 1

if [[ ! -x vendor/bin/pest ]]; then
    echo "tests/vendor не установлен: cd tests && composer install" >&2
    exit 1
fi

"$PHP_BIN" vendor/bin/pest --testsuite=Unit --colors=never
