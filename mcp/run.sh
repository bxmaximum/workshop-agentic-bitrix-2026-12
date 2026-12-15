#!/usr/bin/env bash
# Общая точка запуска MCP-сервера bitrix-stand для любого харнесса (Codex, Claude Code, Cursor, IDE).
# Находит PHP Omut через общий скрипт .githooks/lib/php-bin.sh — без хардкода путей пользователя в конфигах.
# STDOUT принадлежит протоколу JSON-RPC: ничего не выводим.
set -euo pipefail

repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
# shellcheck source=../.githooks/lib/php-bin.sh
source "$repo_root/.githooks/lib/php-bin.sh"

exec "$PHP_BIN" "$repo_root/mcp/server.php" "$@"
