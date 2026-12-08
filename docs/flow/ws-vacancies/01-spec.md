# Рефакторинг раздела «Вакансии» — спецификация (баг-в-баг)

Контур: коробка, `DOCUMENT_ROOT` = `www/`, main **26.1100.0**, PHP **8.5**, MySQL **8.4**.
Исходный код: `www/vacancies/`, `www/local/components/legacy/vacancies/`, `www/local/php_interface/include/legacy_helpers.php`.

## 1. Что сохраняем (поведение)

- Эталон поведения — браузерные тесты `e2e/tests/Browser/VacanciesTest.php` + `SmokeTest.php` (Pest 5 + Playwright, 69 тестов), зелёные на неизменённом коде.
  После каждого шага `./vendor/bin/pest` зелёный; каталог `e2e/tests/` в диффе рефакторинга не меняется.
- Все URL и параметры: `/vacancies/`, `?ID=`, `?CODE=`, `?vacancy=`, `city`, `section`, `exp`, `salary`, `q`, `hot`, `fav`, `sort`, `page`, `sent`; `/vacancies/ajax.php?action=...`.
- HTML-разметка, ID, CSS-классы, тексты ошибок и JS-поведение без изменений.
- Побочные эффекты в тех же местах: `+1` к просмотрам на каждом GET детальной; запись отклика + `CEvent::Send('LEGACY_VACANCY_RESPONSE', ...)` + пауза `LEGACY_LAST_RESPONSE`; избранное в сессии под прежним ключом `LEGACY_VACANCY_FAV`.
- Все 18 известных багов и аномалий из `docs/legacy/vacancies.md` и `docs/legacy/map.md` сохраняются в точности (реестр исправлений — в `docs/bugfix_plan.md`, занятие 4).

## 2. Границы и целевая архитектура (задана до промпта)

- Новый модуль `www/local/modules/ws.vacancies/`, namespace `Ws\Vacancies`, PHP 8.2+, `declare(strict_types=1);`.
- Слои строго по `.agents/skills/bitrix-modules/rules/architecture.md`:
  - `lib/Internals/Model/` — ORM-таблеты `LegacyVacancyStatTable`, `LegacyVacancyResponseTable` через `make:tablet --namespace='Ws\Vacancies\Internals\Model'`.
    Таблицы `legacy_vacancy_stat` и `legacy_vacancy_response` уже существуют с данными HR: `DoInstall()` их не создаёт, `DoUninstall()` не удаляет.
  - `lib/Internals/Repository/` — `VacancyStatRepository`, `VacancyResponseRepository`, `VacancyRepository` (поверх `Bitrix\Iblock\Elements\ElementVacancyTable`, `API_CODE = Vacancy`).
  - `lib/Internals/Presenter/` — `VacancyPresenter` (сборка `$arResult` с сохранением контракта экранирования `KEY` / `~KEY`).
  - `lib/Public/Service/` — `StatService`, `ResponseService`, `VacancyService`, `FavoriteService`, `SidebarService`, `VacancyPageService` (`make:service -m ws.vacancies -n`).
  - `lib/Public/Dto/` — `readonly` DTO (`VacancyFilterDto`, `VacancyListDto`, `VacancyDto`, `VacancyResponseInputDto`, `SectionDto`, `SidebarDto`, `ListPageDto`, `DetailPageDto`, `NavigationDto`, `PageMetaDto`).
  - `lib/Infrastructure/Controller/` и `Request/` — перенос `ajax.php` на Engine-контроллеры в шаге 4 (ДЗ).
- Компонент `legacy:vacancies` остаётся под тем же именем и шаблоном; `component.php` заменяется на `class.php` (шаг 3), `result_modifier.php` переносится в класс и удаляется.
- Шов (seam): функции `legacy_*` в `legacy_helpers.php` сохраняют сигнатуры на шагах 1–2 и делегируют сервисам модуля. Удаление — только после `grep` (0 вызовов).
- Не трогать: `www/bitrix/`, `www/local/modules/ws.faq/`, `docs/flow/ws-faq/`, `e2e/tests/`.

## 3. Стратегия по шагам

| Шаг | Что меняется | Что не трогаем | Проверка |
|---|---|---|---|
| 0 | `e2e/`: разведка `vacancies.md` + 68 зелёных тестов `VacanciesTest.php` | весь `www/` | `./vendor/bin/pest` (69/69) |
| 1 | `make:module ws.vacancies`, `make:tablet` ×2, `StatService`, `ResponseService`; уходят все 8 `$DB->Query` через шов `legacy_*` | выборка инфоблока, разметка, URL | Pest 69/69; `grep '\$DB->Query\|ForSql\|LastID' www/local` пуст |
| 2 | `VacancyRepository` + `VacancyService` на `ElementVacancyTable`, пакетные теги/счётчики, сохранение формы и экранирования `$arResult` | `template.php`, `result_modifier.php`, `ajax.php` | Pest 69/69; `grep 'CIBlockElement\|CIBlockSection\|CIBlockPropertyEnum'` пуст; ≤ 4 SQL на список |
| 3 | `class.php` вместо `component.php`, удаление `result_modifier.php`, `$this->request`, `FavoriteService` (`LEGACY_VACANCY_FAV`), тонкий `template.php` | HTML/CSS/JS, URL, ключ сессии | Pest 69/69; `grep '\$_REQUEST\|\$_POST\|\$_SESSION\|\$DB\|global ' www/local/components/legacy` пуст |
| 4 (ДЗ) | Engine-контроллеры + Request DTO, тонкий прокси `ajax.php`, чистка `legacy_helpers.php` | JSON-контракт `ajax.php` | Pest 69/69 |

## 4. Критерии приёмки

1. `cd e2e && ./vendor/bin/pest` — 69/69 зелёные после каждого шага; `git diff cp-04 -- e2e/tests/` пуст.
2. После шага 1: `grep -rn '\$DB->Query\|ForSql\|LastID' www/local` пуст; структура таблиц в БД не менялась.
3. После шага 2: `grep -rn 'CIBlockElement\|CIBlockSection\|CIBlockPropertyEnum' www/local/components www/local/php_interface` пуст; N+1 на списке снят.
4. После шага 3: в `www/local/components/legacy/` нет `$_REQUEST`, `$_POST`, `$_SESSION`, `$DB`, `global`.
5. `cd www && php bitrix/bitrix.php main:module:list --format=json -n` показывает `ws.vacancies`; удаление модуля не удаляет таблицы.

## 5. Чего не делать

- Не переписывать с нуля и не создавать второй компонент рядом.
- Не чинить ни один из 18 багов (реестр — в `docs/bugfix_plan.md`).
- Не добавлять проверку CSRF (`sessid`) в форму и `ajax.php?action=favorite` на шагах 1–3.
- Не менять HTML-разметку, CSS-классы, тексты ошибок и порядок карточек.
- Не добавлять кеш, события, агенты, `install/migrations/`, индексы, `options.php`, unit-тесты (они в занятии 4).
- Не переименовывать таблицы, колонки, коды свойств, параметры URL и ключи сессии (`LEGACY_VACANCY_FAV`, `LEGACY_LAST_RESPONSE`).
- Не трогать `ws.faq`, `/bitrix/`, `e2e/tests/`.
