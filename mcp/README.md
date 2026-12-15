# `bitrix-stand` — read-only MCP-сервер стенда

Учебный MCP-сервер к занятию 5 потока Agentic Bitrix 2.0. Даёт агенту доступ **только на чтение** к живому стенду: опции модулей, инфоблоки, `SELECT`-запросы к БД и список установленных модулей.

Написан на официальном PHP SDK [`mcp/sdk`](https://github.com/modelcontextprotocol/php-sdk) (`^0.10`), транспорт `stdio`, ядро Битрикса грузится лениво из `../www`. Один сервер из этого репозитория подключается в **Codex**, **Claude Code** и **Cursor** через общую обёртку `mcp/run.sh`.

## Инструменты и ресурс

| Имя | Тип | Что делает |
| --- | --- | --- |
| `module_options` | tool | Опции модуля из `b_option` и `default_option.php`. Секреты (`pass`, `secret`, `token`, `key`, `salt`, `hash`) маскируются как `***` |
| `iblock_elements` | tool | Инфоблок по `CODE` или `ID`: поля инфоблока, свойства и первые элементы (до 50) |
| `sql_select` | tool | Один `SELECT` / `SHOW` / `DESCRIBE` / `EXPLAIN` (до 50 строк), `SqlGuard` + `START TRANSACTION READ ONLY` + таймаут 5 с |
| `bitrix://modules` | resource | Список установленных модулей стенда и их версии |

## Устройство

```text
mcp/
├── run.sh               # общая обёртка: находит PHP Omut через .githooks/lib/php-bin.sh
├── server.php           # точка входа: Server::builder(), discovery по src/, StdioTransport
├── src/Kernel.php       # ленивая загрузка ядра (как bootBitrix в tests/), шум ядра в STDERR
├── src/StandTools.php   # #[McpTool] / #[McpResource], ToolCallException для модели
├── src/SqlGuard.php     # 1-й слой защиты (без зависимости от SDK, покрыт Unit-тестами в tests/)
└── configs/             # готовые фрагменты подключения для Codex, Claude Code и Cursor
```

Четыре правила, на которых держится сервер:

1. **STDOUT занят протоколом JSON-RPC.** Любой `echo`, `var_dump` или PHP warning в `STDOUT` ломает обмен. Ошибки PHP идут в `STDERR` (`display_errors=stderr`), вывод ядра перехватывается `ob_start()` и уводится в `STDERR`.
2. **Ленивый старт ядра.** `Kernel::boot()` вызывается при первом обращении к тулу: сервер отвечает на `initialize` и `tools/list`, даже если MySQL сейчас остановлен.
3. **Ошибки для модели — `ToolCallException`.** Агент получает осмысленный текст («модуль не установлен», «разрешены только SELECT…») и исправляет вызов сам, вместо безликого `internal error`.
4. **Чтение защищено в три слоя:** `SqlGuard` (отсекает DML, DDL, мультизапросы и комментарии) → `START TRANSACTION READ ONLY` + `MAX_EXECUTION_TIME = 5000` → на общем стенде отдельный MySQL-пользователь с правами только на `SELECT`. Помни: DDL (`DROP`, `ALTER`) в MySQL делает неявный `COMMIT` и обходит `READ ONLY`, его держит первый и третий слой. `readOnlyHint: true` — это подсказка клиенту, а не защита.

## Установка и подключение в харнессах

Установить зависимости один раз (через PHP Omut):

```bash
export PATH="$HOME/Library/Application Support/Omut/bin/shims:$PATH"
cd mcp && composer install
```

Подключение из одного репозитория (общая обёртка `mcp/run.sh` сама находит Omut PHP без хардкода домашней папки):

- **Codex:** уже подключено в `.codex/config.toml` (`[mcp_servers.bitrix-stand]`). Проверка: `codex mcp list` или `/mcp` внутри сессии.
- **Claude Code:** скопируй шаблон в корень репозитория:
  ```bash
  cp mcp/configs/claude.mcp.json .mcp.json
  ```
- **Cursor:** скопируй шаблон в `.cursor/mcp.json`:
  ```bash
  mkdir -p .cursor && cp mcp/configs/cursor.mcp.json .cursor/mcp.json
  ```
  Затем Cursor → Settings → MCP → включить `bitrix-stand`.

## Отладка без харнесса

```bash
npx @modelcontextprotocol/inspector bash mcp/run.sh
```

Процесс долгоживущий: ядро Битрикса кеширует `Option` в памяти PHP. После изменения кода сервера или настроек модуля в админке перезапусти MCP-сервер в клиенте.

## Грабли

- Если `php docs/legacy/seed.php` не проходит, MCP-сервер тоже не поднимет ядро — сначала чини окружение Omut.
- `mcp/sdk` до версии `1.0` помечен `experimental` — между `0.8` и `0.10` сменились неймспейсы (`Mcp\Server\*`). Версия зафиксирована в `mcp/composer.json` и `mcp/composer.lock`.
- В процессе живут два автолоадера (`mcp/vendor` и корневой `vendor/` из `init.php`) — следи за совместимостью общих пакетов (`psr/*`, `symfony/*`).
