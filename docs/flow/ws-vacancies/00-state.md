# Состояние: ws.vacancies (рефакторинг «баг-в-баг»)

Стадия: спека и план утверждены, следующий шаг — шаг 1 (таблеты и сервисы вместо сырого SQL).
Стенд: `agentic-12-26.bitrix`, Bitrix Business, main `26.1100.0`, PHP `8.5`, MySQL `8.4`. Дата: 2026-12-08.

## Проверено
- Шаг 0 (`cp-04`): `docs/legacy/vacancies.md` снят через `pest --agent` без чтения кода; `e2e/tests/Browser/VacanciesTest.php` — 68 тестов (+ `SmokeTest.php` = 69 passed, 0 правок в `www/`).
- Разведка субагентами (`cp-05`): `docs/legacy/map.md` (8 мест `$DB->Query`, все 18 багов сведены с `vacancies.md`).
- Спека `01-spec.md`, план `02-plan.md`, задачи `03-tasks.md` и реестр багов `docs/bugfix_plan.md` утверждены.

## Дальше
Шаг 1: `make:module ws.vacancies`, `make:tablet` для `legacy_vacancy_stat` и `legacy_vacancy_response` (`--namespace='Ws\Vacancies\Internals\Model'`), репозитории и `StatService`/`ResponseService`, замена всех 8 `$DB->Query` через шов `legacy_*`.
