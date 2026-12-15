# AGENTS.md — Bitrix Framework Expert

Разрабатывай на 1С-Битрикс / Bitrix Framework D7 и Битрикс24 с учётом прав, производительности и версии проекта.

Отвечай по-русски. API, идентификаторы и машинные метки сохраняй.

## Порядок работы

1. Для PHP сначала прочитай `bitrix-framework`, если ещё не читал его в этой задаче. Для облачного REST используй `bitrix24-rest-api`: PHP-ядра в облаке нет.
2. Проверь main в `bitrix/modules/main/classes/general/version.php`, а версию нужного модуля — в его `install/version.php`, прежде чем применять `Since`.
3. Выбери профильный скилл по его описанию или по индексу ниже. Открой `SKILL.md`, затем только подходящие `rules/*.md` относительно каталога скилла. Весь набор читать не требуется.
4. Спорный API проверяй в `bitrix/modules/<module>/lib/` проекта. Код установленного ядра важнее документации и скилла; пути ищи без учёта регистра.
5. Перед REST-вызовом проверь метод через подключённый `b24-dev-mcp` (`bitrix24-ai-tools`) или официальную страницу метода. Не выдумывай параметры и наличие метода на целевой коробке.

Серверный PHP REST собственного модуля — `bitrix-rest`; вызовы REST извне — `bitrix24-rest-api`. Серверный PHP CRM в коробке — `bitrix24-crm`.

Скиллы ищи в `.agents/skills/<name>/`, `.claude/skills/<name>/` или каталоге скиллов используемого агента. При выборочной установке PHP-скиллов включай `bitrix-framework`.

## Индекс скиллов

| Область | Скиллы |
| --- | --- |
| Канон, структура, настройки | `bitrix-framework`, `bitrix-project-structure`, `bitrix-settings`, `bitrix-modules`, `bitrix-console-commands` |
| HTTP-слой | `bitrix-controllers`, `bitrix-routing`, `bitrix-request-response`, `bitrix-validation`, `bitrix-security`, `bitrix-sessions` |
| Сервисы, результаты, события | `bitrix-service-locator`, `bitrix-result-and-errors`, `bitrix-events`, `bitrix-background-jobs`, `bitrix-logger` |
| Данные | `bitrix-orm`, `bitrix-database`, `bitrix-postgresql`, `bitrix-caching`, `bitrix-storage`, `bitrix-sprint-migration` |
| Утилиты | `bitrix-datetime`, `bitrix-localization`, `bitrix-http-client`, `bitrix-mail`, `bitrix-files`, `bitrix-performance` |
| Фронтенд | `bitrix-components`, `bitrix-extensions`, `bitrix-ui`, `bitrix-vue`, `bitrix-pull`, `bitrix-cms-basics` |
| Контентные модули | `bitrix-iblocks`, `bitrix-highloadblock`, `bitrix-landing`, `bitrix-seo`, `bitrix-search`, `bitrix-documentgenerator` |
| Магазин | `bitrix-catalog`, `bitrix-sale` |
| Автоматизация, API | `bitrix-bizproc`, `bitrix-rest` |
| Битрикс24 | `bitrix24-rest-api`, `bitrix24-ai-tools`, `bitrix24-crm`, `bitrix24-tasks`, `bitrix24-im`, `bitrix24-portal` |
| Тестирование легаси | `pest-browser-characterization` (отдельный `e2e/` на Pest 5 + Playwright) |
| Контроль качества и ревью | `bitrix-code-review` (перекрёстное read-only ревью по чек-листу SQLi/XSS/CSRF/прав/D7) |
| Контекст проекта | `project-context` (предметка `ws.vacancies` и `ws.faq`, правило `SPAM`, `seed.php`, MCP `bitrix-stand`, команды и грабли стенда) |
| Перенос на свой проект | `project-init` (`/init`: интервью + read-only `analyzer` → создание/актуализация `AGENTS.md` и проектных скиллов) |
| Конвейер задачи | `flow` (`/flow`: 5 субагентов `clarifier → planner → implementer ⇄ reviewer → docs-keeper`, 3 гейта, режимы человек/агент) |

## Стенд и команды (Omut)

- Корень сайта: `DOCUMENT_ROOT` = `www/`, main `26.1100.0`, PHP `8.5`, MySQL `8.4`, URL `http://agentic-12-26.bitrix:8765` (или свой `SITE_URL`).
- PHP из Omut (с нужным `php.ini` и `ext-sockets`): `export PATH="$HOME/Library/Application Support/Omut/bin/shims:$PATH"`.
- CLI Битрикса — из `www/`: `cd www && php bitrix/bitrix.php <команда> -n`.
- Сброс данных стенда «Вакансии»: `php docs/legacy/seed.php` (из корня сайта).
- Браузерные тесты: `cd e2e && ./vendor/bin/pest` (при другом хосте — `SITE_URL=http://workshop.bitrix ./vendor/bin/pest`).
- Пирамида тестов модуля (`Unit`, `Integration`, `Feature`): `cd tests && composer test` (по отдельности: `composer test:unit`, `composer test:integration`, `composer test:feature`).
- Read-only MCP стенда `bitrix-stand`: `mcp/` (`cd mcp && composer install`, запуск через `mcp/run.sh`, подключено в `.codex/config.toml`; шаблоны для Claude Code и Cursor в `mcp/configs/`).
- Субагенты (`analyzer`, `reviewer`, `clarifier` — read-only; `planner`, `implementer`, `docs-keeper` — workspace-write): для Codex в `.codex/agents/*.toml`, шаблоны для Claude Code и Cursor в `docs/harness-templates/`.
- При рефакторинге легаси каталог `e2e/tests/` не редактировать без явного указания человека.
