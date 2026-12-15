# Agentic Bitrix 2.0: стенд воркшопа

Стенд второго потока воркшопа [«Agentic Bitrix: разработка на 1С-Битрикс через AI-агентов»](https://bxmax.ru/workshops/agentic-bitrix), декабрь 2026 года. Ведёт Кирилл Новожилов.

В репозитории лежат материалы всех шести занятий потока 2.0 (1, 3, 8, 10, 15 и 17 декабря): настройка окружения и скиллов, модуль `ws.faq` по Spec Driven Development, рефакторинг легаси-раздела «Вакансии» в модуль `ws.vacancies`, пирамида тестов `tests/`, перекрёстное ревью по скиллу `bitrix-code-review`, фиксы багов №1, №2 и №11, общие git-хуки, CI, стресс-тест `pest-plugin-stressless`, тегированный кеш компонента, проектный скилл `project-context`, read-only MCP-сервер `bitrix-stand` на PHP 8.5, субагенты и скилл `/init`, полный кросс-харнесс конвейер `/flow` на трёх гейтах и автономная ферма агентов `farm/` (Telegram + `codex exec` / `claude -p` + веб-панель SSE).

Репозиторий первого (сентябрьского) потока: [`bxmaximum/workshop-agentic-bitrix`](https://github.com/bxmaximum/workshop-agentic-bitrix).

## Чекпоинты (теги)

В репозитории одна ветка `main` и теги по шагам занятий. Посмотреть всю историю по порядку:

```bash
git log --oneline --reverse main
```

Переключиться на нужный шаг (создаст свою рабочую ветку от тега):

```bash
git switch -c my-step cp-08
```

| Тег | Коммит | Что сделано |
|---|---|---|
| [`cp-03`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-03) | `51a66b5` | Занятия 1–2 (1 и 3 декабря): `AGENTS.md`, 50 скиллов `bitrix-framework-skills`, спека в `docs/flow/ws-faq/` и модуль `ws.faq` |
| [`cp-03-legacy`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-03-legacy) | `5bcea52` | Старт занятия 3 (8 декабря): исходный легаси `legacy:vacancies`, `legacy_helpers.php`, `docs/legacy/seed.php`, скилл `pest-browser-characterization`, каркас `e2e/` с `SmokeTest.php` |
| [`cp-04`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-04) | `8d179f8` | Занятие 3 · шаг 0: слепок поведения `docs/legacy/vacancies.md` и 68 браузерных тестов Pest в `e2e/tests/Browser/VacanciesTest.php` |
| [`cp-05`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-05) | `67b4759` | Занятие 3: разведка субагентами (`docs/legacy/map.md`), спека и план «баг-в-баг» в `docs/flow/ws-vacancies/`, реестр 18 багов `docs/bugfix_plan.md` |
| [`cp-06`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-06) | `d55eecf` | Занятие 3 · шаг 1: модуль `ws.vacancies`, ORM-таблеты через `make:tablet`, репозитории, `StatService` и `ResponseService` вместо 8 сырых `$DB->Query` |
| [`cp-07`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-07) | `4bc94bf` | Занятие 3 · шаг 2: `VacancyRepository` и `VacancyService` на `ElementVacancyTable` (`API_CODE = Vacancy`), снятие N+1 и сохранение контракта экранирования |
| [`cp-08`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-08) | `cfd1433` | Занятие 3 · шаг 3: `class.php` вместо `component.php` и `result_modifier.php`, `$this->request`, D7-сессия (`FavoriteService`, `ResponseService`), `SidebarService`, `VacancyPresenter`, тонкий `template.php` и итоги ревью в `docs/flow/ws-vacancies/04-review.md` |
| [`cp-09`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-09) | `c138a38` | Занятие 4 · шаг 1 (10 декабря): скилл `.agents/skills/bitrix-code-review/`, фикс бага №1 (`sort=views` в SQL через `Reference` на `LegacyVacancyStatTable`) и отчёт перекрёстного ревью `docs/review/2026-12-10-bug-1-sort-views.md` |
| [`cp-10`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-10) | `512b57e` | Занятие 4 · шаг 2: пирамида тестов `tests/` (`Unit`, `Integration`, `Feature` на Pest 5 + `pest-plugin-stressless`) и закрытие находки ревью по TDD (`IFNULL(STAT.VIEWS, 0)` + тесты на равные `VIEWS` и вакансию без статистики) |
| [`cp-11`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-11) | `ccd3821` | Занятие 4 · шаг 3: аудит безопасности `docs/review/2026-12-10-vacancies-security.md` и закрытие критической находки CSRF (баг №11) в форме отклика и `ajax.php?action=favorite` + Feature и e2e тесты |
| [`cp-12`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-12) | `ad49583` | Занятие 4 · шаг 4: общие скрипты проверок `.githooks/lib/` (`php-bin.sh`, `lint-file.sh`, `unit.sh`), git-хук `.githooks/pre-commit` и GitHub Actions `.github/workflows/ci.yml` |
| [`cp-13`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-13) | `7cdd532` | Занятие 4 · шаг 5: тегированный кеш компонента `LegacyVacanciesComponent` (`startResultCache`, `ws_vacancies`, персональные `FORM`/`IS_FAVORITE`/`sessid` мимо кеша, сброс тегов при отклике) и замер `pest-plugin-stressless` до/после |
| [`cp-14`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-14) | `6e4bece` | Занятие 5 · шаг 1 (15 декабря): проектный скилл `.agents/skills/project-context/` (предметка `ws.vacancies`/`ws.faq`, правило `SPAM`, `seed.php`, команды и грабли) |
| [`cp-15`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-15) | `10ad76e` | Занятие 5 · шаг 2: read-only MCP-сервер `bitrix-stand` на PHP 8.5 (`mcp/sdk ^0.10`, `mcp/run.sh`), `SqlGuard` + 22 Unit-теста в `tests/`, подключение в `.codex/config.toml` и шаблоны для Claude Code / Cursor в `mcp/configs/` |
| [`cp-16`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-16) | `1ca81d8` | Занятие 5 · шаг 3: read-only субагенты `analyzer`, `reviewer`, `clarifier` в `.codex/agents/*.toml` и кросс-харнесс шаблоны с матрицей отличий в `docs/harness-templates/` |
| [`cp-17`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-17) | `a9f350c` | Занятие 5 · шаг 4: скилл `/init` (`.agents/skills/project-init/`) для переноса агентного слоя на свой проект, обновлённые `AGENTS.md` и `README.md` |
| [`cp-18`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-18) | `f31f298` | Занятие 6 · шаг 1 (17 декабря): кросс-харнесс конвейер `/flow` (`.agents/skills/flow/`) и роли `planner`, `implementer`, `docs-keeper` (`.codex/agents/` + шаблоны Claude/Cursor) |
| [`cp-19`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-19) | `ce73f20` | Занятие 6 · шаг 2: эталонный прогон `/flow` на баге №2 (`SPAM` в недельном счётчике), единый `validFilter()`, артефакты `docs/flow/bug-2-spam-week-counter/`, зелёные `tests/` (45) и `e2e/` (67) |
| [`cp-20`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-20) | `b88b76f` | Занятие 6 · шаг 3: автономная ферма `farm/` (Telegram-бот без зависимостей, headless `codex exec` / `claude -p`, веб-панель SSE `:4420`) |

## Что где

| Путь | Что внутри |
|---|---|
| `AGENTS.md` | правила D7, индекс скиллов и команды стенда для агентов |
| `.agents/skills/` | 50 скиллов `bitrix-framework-skills`, `pest-browser-characterization`, `bitrix-code-review`, `project-context`, `project-init` и `flow` |
| `mcp/` | read-only MCP-сервер `bitrix-stand` на PHP 8.5 (`mcp/sdk ^0.10`), общая обёртка `mcp/run.sh` и шаблоны подключения `mcp/configs/` |
| `.codex/` | проектный конфиг Codex (`config.toml` с MCP `bitrix-stand` и 6 ролей субагентов `agents/*.toml`) |
| `docs/harness-templates/` | матрица отличий харнессов (Codex / Claude Code / Cursor), шаблоны всех 6 субагентов и команд `/init`, `/flow` |
| `farm/` | автономная ферма агентов: Telegram-бот (`bot/telegram.mjs`), CLI (`bin/farm` для `codex exec` и `claude -p`), реестр `Projects/registry.md`, веб-панель SSE (`web/server.mjs`) |
| `docs/flow/ws-faq/` | спека, план, задачи и состояние модуля `ws.faq` |
| `docs/flow/ws-vacancies/` | спека «баг-в-баг», план, задачи, состояние и таблица ревью по 7 красным флагам |
| `docs/review/` | отчёты перекрёстного ревью по скиллу `bitrix-code-review` |
| `docs/legacy/` | `seed.php`, описание поведения `vacancies.md`, карта кода `map.md`, эталон `pest/VacanciesTest.reference.php` |
| `docs/bugfix_plan.md` | реестр 18 багов легаси (№1, №2 и №11 закрыты на занятиях 4 и 6; №3 — демо фермы, остальные — в ДЗ) |
| `www/local/modules/ws.faq/` | модуль вопросов и ответов с оценкой полезности (занятие 2) |
| `www/local/modules/ws.vacancies/` | модуль раздела «Вакансии»: `Internals/Model`, `Internals/Repository`, `Internals/Presenter`, `Public/Dto`, `Public/Service` (занятия 3–4) |
| `www/local/components/legacy/vacancies/` | компонент раздела: `class.php` с тегированным кешем и проверкой CSRF, `ajax.php`, тонкий шаблон |
| `www/vacancies/` | публичные точки входа `/vacancies/` и `/vacancies/ajax.php` |
| `tests/` | пирамида тестов на Pest 5: `Unit` (27: `VacancyPresenter` + `SqlGuard`), `Integration` (8), `Feature` (10) + плагин `pest-plugin-stressless` |
| `e2e/` | отдельный проект браузерных тестов на Pest 5 + Playwright (67 тестов, 242 проверки) |
| `.githooks/` | общие скрипты `lib/{php-bin,lint-file,unit}.sh` и git-хук `pre-commit` |
| `.github/workflows/ci.yml` | GitHub Actions: `php -l` по `www/local` и Unit-тесты Pest на каждый push и PR |

## Запуск и проверки

Репозиторий лежит в корне сайта [Omut](https://omut.bxmax.ru/docs) с `DOCUMENT_ROOT` в `www/`. Ядро Битрикса, база, `vendor/`, `tests/vendor/` и зависимости `e2e/` в Git не входят.

Стенд ведущего работает на Битрикс Бизнес, `main` 26.1100.0, PHP 8.5, MySQL 8.4, адрес по умолчанию `http://agentic-12-26.bitrix:8765`. Участникам на своём хосте достаточно передать `SITE_URL`.

Подключить PHP из Omut (с нужным `php.ini` и `ext-sockets`):

```bash
export PATH="$HOME/Library/Application Support/Omut/bin/shims:$PATH"
```

Поставить зависимости корня, MCP-сервера, пирамиды тестов и браузерных тестов:

```bash
composer install
cd mcp && composer install
cd ../tests && composer install
cd ../e2e && composer install && npm install && npx playwright install chromium
```

Подключить git-хуки один раз после клонирования (на каждый `git commit` из консоли проверяет `php -l` по staged-файлам и `Unit`-тесты):

```bash
git config core.hooksPath .githooks
```

Залить эталонные данные раздела «Вакансии» из корня сайта. Скрипт создаёт тип и инфоблок `VACANCIES` (`API_CODE = Vacancy`), таблицы `legacy_vacancy_stat` и `legacy_vacancy_response`, 16 вакансий, сбрасывает тег кеша `ws_vacancies` и отключает `statistic/DEFENCE_ON`:

```bash
php docs/legacy/seed.php
```

Установить модули в коробке: на `/bitrix/admin/partner_modules.php?lang=ru` установить `ws.faq` (с `cp-03`) и `ws.vacancies` (с `cp-06`). Установщик `ws.vacancies` только регистрирует модуль и не трогает таблицы `legacy_vacancy_*`.

Прогнать пирамиду тестов (вместо `http://workshop.bitrix` подставьте свой хост Omut):

```bash
cd tests && SITE_URL=http://workshop.bitrix composer test
# по отдельности:
composer test:unit          # без ядра, ~0.1 с
composer test:integration   # на ядре и БД стенда, ~0.5 с
SITE_URL=http://workshop.bitrix composer test:feature  # HTTP без браузера, ~0.4 с
```

Прогнать нагрузочный тест `pest-plugin-stressless`:

```bash
cd tests && ./vendor/bin/pest stress http://workshop.bitrix/vacancies/ --concurrency=50 --duration=10
```

Прогнать браузерные тесты:

```bash
cd e2e && SITE_URL=http://workshop.bitrix ./vendor/bin/pest
```

Команды CLI Битрикса запускаются из `www/`:

```bash
cd www && php bitrix/bitrix.php main:module:list -n
```
