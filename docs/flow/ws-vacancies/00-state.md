# Состояние: ws.vacancies (рефакторинг «баг-в-баг»)

Стадия: шаг 2 выполнен (`cp-07`), следующий — шаг 3 (`class.php`, `$this->request`, D7-сессия, тонкий шаблон).
Стенд: `agentic-12-26.bitrix`, Bitrix Business, main `26.1100.0`, PHP `8.5`, MySQL `8.4`. Дата: 2026-12-08.

## Проверено
- Шаг 0 (`cp-04`): 69/69 браузерных тестов Pest зелёные.
- Разведка и спека (`cp-05`): `docs/legacy/map.md`, `docs/flow/ws-vacancies/*`, `docs/bugfix_plan.md`.
- Шаг 1 (`cp-06`): модуль `ws.vacancies`, таблеты через `make:tablet`, `StatService`/`ResponseService`, 0 сырых `$DB->Query`, 69/69 Pest.
- Шаг 2 (`cp-07`): `VacancyRepository` + `VacancyService` на `ElementVacancyTable` (`API_CODE = Vacancy`), пакетные теги/просмотры/отклики, `template.php` и `result_modifier.php` не тронуты, `grep 'CIBlockElement\|CIBlockSection\|CIBlockPropertyEnum'` пуст, 69/69 Pest зелёные, `git diff cp-04 -- e2e/tests/` пуст.

## Дальше
Шаг 3: `FavoriteService` (ключ сессии `LEGACY_VACANCY_FAV`), `SidebarService`, `VacancyPageService`, `VacancyPresenter`, замена `component.php` и `result_modifier.php` на `class.php` с `$this->request`, очистка `template.php` и `ajax.php` от `global` и суперглобалов, запись `04-review.md`.
