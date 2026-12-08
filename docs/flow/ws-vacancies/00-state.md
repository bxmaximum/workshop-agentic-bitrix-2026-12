# Состояние: ws.vacancies (рефакторинг «баг-в-баг»)

Стадия: шаг 1 выполнен (`cp-06`), следующий — шаг 2 (ORM инфоблока `ElementVacancyTable` и снятие N+1).
Стенд: `agentic-12-26.bitrix`, Bitrix Business, main `26.1100.0`, PHP `8.5`, MySQL `8.4`. Дата: 2026-12-08.

## Проверено
- Шаг 0 (`cp-04`): 69/69 браузерных тестов Pest зелёные.
- Разведка и спека (`cp-05`): `docs/legacy/map.md`, `docs/flow/ws-vacancies/*`, `docs/bugfix_plan.md`.
- Шаг 1 (`cp-06`): модуль `ws.vacancies` установлен (`install/index.php` таблицы не создаёт и не удаляет), `LegacyVacancyStatTable` и `LegacyVacancyResponseTable` сгенерированы `make:tablet --namespace='Ws\Vacancies\Internals\Model'`, `StatService` и `ResponseService` в `lib/Public/Service/`, все 8 `$DB->Query` заменены через шов `legacy_*`, `grep '\$DB->Query\|ForSql\|LastID' www/local` пуст, 69/69 Pest зелёные, `git diff cp-04 -- e2e/tests/` пуст.

## Дальше
Шаг 2: `VacancyRepository` + `VacancyService` поверх `ElementVacancyTable` (`API_CODE = Vacancy`), пакетные теги/просмотры/отклики, сохранение формы и экранирования `$arResult`, сохранение багов №1, №3, №8, №9, №14. Шаг 1 не переделывать.
