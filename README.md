# Agentic Bitrix 2.0: стенд воркшопа

Стенд второго потока воркшопа [«Agentic Bitrix: разработка на 1С-Битрикс через AI-агентов»](https://bxmax.ru/workshops/agentic-bitrix), декабрь 2026 года. Ведёт Кирилл Новожилов.

Сейчас в репозитории лежат материалы первых трёх занятий (1, 3 и 8 декабря): настройка окружения и скиллов, модуль `ws.faq` по Spec Driven Development и пошаговый рефакторинг легаси-раздела «Вакансии» в модуль `ws.vacancies` под браузерными тестами. Следующие занятия (4–6) будут добавляться сюда же.

Репозиторий первого (сентябрьского) потока: [`bxmaximum/workshop-agentic-bitrix`](https://github.com/bxmaximum/workshop-agentic-bitrix).

## Чекпоинты (теги)

В репозитории одна ветка `main` и теги по шагам занятий. Посмотреть всю историю по порядку:

```bash
git log --oneline --reverse main
```

Переключиться на нужный шаг (создаст свою рабочую ветку от тега):

```bash
git switch -c my-step cp-04
```

| Тег | Коммит | Что сделано |
|---|---|---|
| [`cp-03`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-03) | `51a66b5` | Занятия 1–2 (1 и 3 декабря): `AGENTS.md`, 50 скиллов `bitrix-framework-skills`, спека в `docs/flow/ws-faq/` и модуль `ws.faq` |
| [`cp-03-legacy`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-03-legacy) | `5bcea52` | Старт занятия 3 (8 декабря): исходный легаси `legacy:vacancies`, `legacy_helpers.php`, `docs/legacy/seed.php`, скилл `pest-browser-characterization`, каркас `e2e/` с `SmokeTest.php` |
| [`cp-04`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-04) | `8d179f8` | Шаг 0: слепок поведения `docs/legacy/vacancies.md` и 68 браузерных тестов Pest в `e2e/tests/Browser/VacanciesTest.php` |
| [`cp-05`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-05) | `67b4759` | Разведка субагентами (`docs/legacy/map.md`), спека и план «баг-в-баг» в `docs/flow/ws-vacancies/`, реестр 18 багов `docs/bugfix_plan.md` |
| [`cp-06`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-06) | `d55eecf` | Шаг 1: модуль `ws.vacancies`, ORM-таблеты через `make:tablet`, репозитории, `StatService` и `ResponseService` вместо 8 сырых `$DB->Query` |
| [`cp-07`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-07) | `4bc94bf` | Шаг 2: `VacancyRepository` и `VacancyService` на `ElementVacancyTable` (`API_CODE = Vacancy`), снятие N+1 и сохранение контракта экранирования |
| [`cp-08`](https://github.com/bxmaximum/workshop-agentic-bitrix-2026-12/tree/cp-08) | `cfd1433` | Шаг 3: `class.php` вместо `component.php` и `result_modifier.php`, `$this->request`, D7-сессия (`FavoriteService`, `ResponseService`), `SidebarService`, `VacancyPresenter`, тонкий `template.php` и итоги ревью в `docs/flow/ws-vacancies/04-review.md` |

## Что где

| Путь | Что внутри |
|---|---|
| `AGENTS.md` | правила D7, индекс скиллов и команды стенда для агентов |
| `.agents/skills/` | 50 скиллов `bitrix-framework-skills` и проектный `pest-browser-characterization` |
| `docs/flow/ws-faq/` | спека, план, задачи и состояние модуля `ws.faq` |
| `docs/flow/ws-vacancies/` | спека «баг-в-баг», план, задачи, состояние и таблица ревью по 7 красным флагам |
| `docs/legacy/` | `seed.php`, описание поведения `vacancies.md`, карта кода `map.md`, эталон `pest/VacanciesTest.reference.php` |
| `docs/bugfix_plan.md` | реестр 18 багов легаси, которые сознательно сохранили до занятия 4 |
| `www/local/modules/ws.faq/` | модуль вопросов и ответов с оценкой полезности (занятие 2) |
| `www/local/modules/ws.vacancies/` | модуль раздела «Вакансии»: `Internals/Model`, `Internals/Repository`, `Internals/Presenter`, `Public/Dto`, `Public/Service` (занятие 3) |
| `www/local/components/legacy/vacancies/` | компонент раздела после рефакторинга (`class.php`, `ajax.php`, шаблон) |
| `www/vacancies/` | публичные точки входа `/vacancies/` и `/vacancies/ajax.php` |
| `e2e/` | отдельный проект браузерных тестов на Pest 5 + Playwright (69 тестов, 247 проверок) |

## Запуск и проверки

Репозиторий лежит в корне сайта [Omut](https://omut.bxmax.ru/docs) с `DOCUMENT_ROOT` в `www/`. Ядро Битрикса, база, `vendor/` и зависимости `e2e/` в Git не входят.

Стенд ведущего работает на Битрикс Бизнес, `main` 26.1100.0, PHP 8.5, MySQL 8.4, адрес по умолчанию `http://agentic-12-26.bitrix:8765`. Участникам на своём хосте достаточно передать `SITE_URL`.

Подключить PHP из Omut (с нужным `php.ini` и `ext-sockets`):

```bash
export PATH="$HOME/Library/Application Support/Omut/bin/shims:$PATH"
```

Поставить зависимости корня и браузерных тестов:

```bash
composer install
cd e2e && composer install && npm install && npx playwright install chromium
```

Залить эталонные данные раздела «Вакансии» из корня сайта. Скрипт создаёт тип и инфоблок `VACANCIES` (`API_CODE = Vacancy`), таблицы `legacy_vacancy_stat` и `legacy_vacancy_response`, 16 вакансий и отключает `statistic/DEFENCE_ON`, чтобы Playwright не получал 503 на быстром прогоне:

```bash
php docs/legacy/seed.php
```

Установить модули в коробке: на `/bitrix/admin/partner_modules.php?lang=ru` установить `ws.faq` (с `cp-03`) и `ws.vacancies` (с `cp-06`). Установщик `ws.vacancies` только регистрирует модуль и не трогает таблицы `legacy_vacancy_*`.

Прогнать браузерные тесты (вместо `http://workshop.bitrix` подставьте свой хост Omut):

```bash
cd e2e && SITE_URL=http://workshop.bitrix ./vendor/bin/pest
```

Команды CLI Битрикса запускаются из `www/`:

```bash
cd www && php bitrix/bitrix.php main:module:list -n
```
