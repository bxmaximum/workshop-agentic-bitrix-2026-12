---
name: project-context
description: "Предметка, команды и договорённости стенда agentic-12-26.bitrix: раздел «Вакансии» (модуль ws.vacancies, инфоблок VACANCIES, таблицы legacy_vacancy_stat и legacy_vacancy_response), модуль ws.faq, правило про SPAM, эталонные данные seed.php, реестр 18 багов docs/bugfix_plan.md, пирамида тестов tests/ и браузерные e2e/. Используй перед правкой кода, при разборе багов, проверке счётчиков и запуске тестов на этом стенде."
---

# Стенд `agentic-12-26.bitrix` — контекст проекта

Учебный стенд потока Agentic Bitrix 2.0 (Битрикс Бизнес, `main` 26.1100.0, PHP 8.5, MySQL 8.4). Пользовательский код живёт только в `www/local/` и публичной точке `www/vacancies/`; ядро `www/bitrix/` не редактируем. Каноны D7 — в `AGENTS.md` и паке `bitrix-framework-skills`.

## Предметка: раздел «Вакансии» (`/vacancies/`) и `ws.faq`

| Сущность | Где и как устроено |
| --- | --- |
| Модуль `ws.vacancies` | `www/local/modules/ws.vacancies/lib/`: `Internals/Model` (ORM), `Internals/Repository`, `Internals/Presenter`, `Public/Dto`, `Public/Service` |
| Компонент `legacy:vacancies` | `www/local/components/legacy/vacancies/`: тонкий `class.php` с тегированным кешем (`ws_vacancies`, `ws_vacancies_item_<id>`) и CSRF-проверкой, `ajax.php`, тонкий шаблон |
| Инфоблок вакансий | `VACANCIES` (тип `legacy`, `API_CODE = Vacancy`, ORM `ElementVacancyTable`): 16 элементов (14 активных, 2 закрытых), 3 раздела (`dev`, `sales`, `support`) |
| Просмотры | Таблица `legacy_vacancy_stat` (`VACANCY_ID`, `VIEWS`, `LAST_VIEW`), ORM `LegacyVacancyStatTable` |
| Отклики | Таблица `legacy_vacancy_response`, ORM `LegacyVacancyResponseTable`, репозиторий `VacancyResponseRepository` |
| Статусы откликов | `NEW`, `VIEWED`, `SPAM`. **Бизнес-правило: `SPAM` не входит ни в один счётчик** — ни в общий, ни в недельный, ни в сводку сайдбара |
| Модуль `ws.faq` | `www/local/modules/ws.faq/` — вопросы и ответы с оценкой полезности (создан на занятии 2 по SDD, спека в `docs/flow/ws-faq/`) |

## Эталонные данные

- `php docs/legacy/seed.php` (из корня сайта) идемпотентно сбрасывает инфоблок `VACANCIES`, просмотры и отклики к эталону: 12 откликов, из них 1 `SPAM` (у `senior-php-bitrix`, 1 день назад). Даты откликов вычисляются от `NOW()`, поэтому срез «за 7 дней» стабилен сразу после запуска сида.
- `seed.php` также сбрасывает тег кеша `ws_vacancies` и отключает `statistic/DEFENCE_ON` (иначе быстрые тесты ловят 503 `activity_limit.php`).
- Сьюты `Integration`, `Feature` и `e2e` перед прогоном сами запускают `seed.php` и **пишут в БД**. В read-only задачах (ревью, разведка, анализ) эти сьюты не запускай — допустим только `Unit`.

## Реестр багов и сверка фактов

- `docs/bugfix_plan.md` — реестр 18 багов раздела и матрица обновления e2e (§3).
- Уже закрыты на занятиях 4 и 6: **баг №1** (`sort=views` в SQL через `Reference` + `IFNULL`), **баг №2** (`SPAM` исключён через единый `validFilter()` в `VacancyResponseRepository`) и **баг №11** (CSRF `check_bitrix_sessid()` в форме отклика и `POST` в `ajax.php?action=favorite`).
- **Важно:** ожидаемые числа в `docs/bugfix_plan.md` всегда сверяй с кодом и живой БД — реестр составлен в занятии 3, и отдельные цифры (например, сводка сайдбара для бага №2) могут отличаться от фактических данных после `seed.php`.

## Команды стенда (Omut, PHP 8.5)

```bash
export PATH="$HOME/Library/Application Support/Omut/bin/shims:$PATH"

php docs/legacy/seed.php                                             # сброс БД и тега кеша
cd tests && composer test:unit                                       # без ядра (~0.1 с), безопасно в read-only
cd tests && composer test:integration                                # ядро + БД (перезаливает seed)
cd tests && SITE_URL=http://agentic-12-26.bitrix:8765 composer test:feature  # HTTP без браузера
cd e2e && SITE_URL=http://agentic-12-26.bitrix:8765 ./vendor/bin/pest        # Chromium (перезаливает seed)
```

## Git, хуки и CI

- Подключение локального `pre-commit` (`php -l` по staged PHP + `Unit`): `git config core.hooksPath .githooks`.
- Облачный CI (`.github/workflows/ci.yml`) гоняет только `php -l` по `www/local` и `Unit`-тесты: ядра `www/bitrix` и БД в CI нет.
- Характеризующие `e2e/tests/` фиксируют текущее поведение (включая часть багов с меткой «баг №N»). При закрытии бага обновляй ожидания по §3 реестра, а не удаляй тест.

## MCP `bitrix-stand` (только чтение)

Сервер лежит в `mcp/`, запускается общей обёрткой `mcp/run.sh` (подключено в `.codex/config.toml`; шаблоны для Claude Code и Cursor — в `mcp/configs/`).

| Имя | Тип | Когда использовать |
| --- | --- | --- |
| `sql_select` | tool | Посчитать строки, проверить гипотезу по БД, сверить фактические цифры до и после правки |
| `iblock_elements` | tool | Узнать `ID`, `API_CODE`, свойства и элементы инфоблока (`VACANCIES`) |
| `module_options` | tool | Проверить опции и версии модулей (`main`, `statistic`, `ws.faq`, `ws.vacancies`) с маскированием секретов |
| `bitrix://modules` | resource | Список установленных модулей и версий (вместо `SELECT` по `b_module`) |

Пример быстрой сверки бага №2 после `seed.php`:
```sql
SELECT STATUS, COUNT(*) CNT
FROM legacy_vacancy_response
WHERE CREATED >= NOW() - INTERVAL 7 DAY
GROUP BY STATUS
```

## Грабли, которые уже ловили

- В пути Omut на macOS есть пробел (`Application Support`) — в shell и `exec()` всегда бери путь к PHP в кавычки / `escapeshellarg()`.
- В `LegacyVacanciesComponent` персональные данные (`FORM`, `IS_FAVORITE`, `sessid`) и режим `fav=Y` не должны попадать в общий кеш `startResultCache()`.
- Не переписывай в этот скилл универсальные правила D7 — ссылайся на паковые скиллы `bitrix-*` из `.agents/skills/`.
