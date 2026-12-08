# Задачи: рефакторинг legacy:vacancies → ws.vacancies

## Шаг 0 · Слепок поведения и карта
- [x] 0.1 Развернуть `e2e/` (Pest 5 + Playwright), прогнать `SmokeTest.php` и `--agent`
- [x] 0.2 Снять слепок поведения `docs/legacy/vacancies.md` без чтения кода
- [x] 0.3 Написать `e2e/tests/Browser/VacanciesTest.php` (68 тестов), довести до зелёного без правок `www/`
- [x] 0.4 Провести разведку кода 3 субагентами → `docs/legacy/map.md` (8 SQL, 18 багов)
- [x] 0.5 Утвердить `01-spec.md`, `02-plan.md`, `03-tasks.md` и `docs/bugfix_plan.md`

## Шаг 1 · Данные: таблеты и сервисы вместо сырого SQL
- [ ] 1.1 `cd www && php bitrix/bitrix.php make:module ws.vacancies -n` (установщик без создания/удаления таблиц)
- [ ] 1.2 `make:tablet legacy_vacancy_stat` и `legacy_vacancy_response` с `--namespace='Ws\Vacancies\Internals\Model'`
- [ ] 1.3 `VacancyStatRepository`, `VacancyResponseRepository` (`lib/Internals/Repository/`)
- [ ] 1.4 `make:service Stat` и `make:service Response` (`lib/Public/Service/`); сохранить баг №2 (SPAM в недельном счётчике)
- [ ] 1.5 Заменить все 8 `$DB->Query` в `legacy_helpers.php`, `component.php`, `ajax.php`, `template.php`, сохранив сигнатуры `legacy_*`
- [ ] 1.6 Проверка: `./vendor/bin/pest` (69/69), `git diff cp-04 -- e2e/tests/` пуст, `grep '\$DB->Query\|ForSql\|LastID' www/local` пуст

<!-- смена харнесса -->

## Шаг 2 · Выборка: ORM инфоблока и снятие N+1
- [ ] 2.1 `VacancyRepository` поверх `ElementVacancyTable` (`API_CODE = Vacancy`) + DTO
- [ ] 2.2 `make:service Vacancy` (`lib/Public/Service/`) с пакетной загрузкой тегов, просмотров и откликов
- [ ] 2.3 Перевести `component.php`, `ajax.php` и `legacy_helpers.php` на `VacancyService`, сохранив форму/экранирование `$arResult` и баги №1, №3, №8, №9, №14
- [ ] 2.4 Проверка: `./vendor/bin/pest` (69/69), `grep 'CIBlockElement\|CIBlockSection\|CIBlockPropertyEnum'` пуст, N+1 снят

## Шаг 3 · Компонент `class.php`, `$this->request`, D7-сессия, тонкий шаблон
- [ ] 3.1 `make:service Favorite`, `Sidebar`, `VacancyPage` + `VacancyPresenter` (ключи сессии `LEGACY_VACANCY_FAV`, `LEGACY_LAST_RESPONSE`)
- [ ] 3.2 `class.php` (`onPrepareComponentParams`, `$this->request`) вместо `component.php` и `result_modifier.php`
- [ ] 3.3 Убрать `global` и вызовы SQL/логики из `template.php` без изменения HTML/CSS/JS; перевести `ajax.php` на `Request` + сервисы
- [ ] 3.4 Проверка: `./vendor/bin/pest` (69/69), `grep '\$_REQUEST\|\$_POST\|\$_SESSION\|\$DB\|global ' www/local/components/legacy` пуст, заполнить `04-review.md`
