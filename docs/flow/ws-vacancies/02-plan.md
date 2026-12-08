# План рефакторинга: legacy:vacancies → ws.vacancies

Ориентир: `01-spec.md`, карта: `docs/legacy/map.md`, реестр багов на занятие 4: `docs/bugfix_plan.md`.
CLI из `www/`: `php bitrix/bitrix.php <команда> -n`.

## Шаг 1 · Данные: таблеты и сервисы вместо 8 мест сырого SQL

Команды:
```bash
cd www
php bitrix/bitrix.php make:module ws.vacancies --name='Вакансии' --description='Модуль раздела вакансий' --module-version=1.0.0 -n
php bitrix/bitrix.php make:tablet legacy_vacancy_stat ws.vacancies --namespace='Ws\Vacancies\Internals\Model' -n
php bitrix/bitrix.php make:tablet legacy_vacancy_response ws.vacancies --namespace='Ws\Vacancies\Internals\Model' -n
php bitrix/bitrix.php make:service Stat -m ws.vacancies -n
php bitrix/bitrix.php make:service Response -m ws.vacancies -n
```

Создать:
- `www/local/modules/ws.vacancies/install/{index.php,version.php}`, `lang/ru/install/index.php` — установщик `ws_vacancies` только регистрирует/удаляет модуль (таблицы не создаёт и не дропает).
- `www/local/modules/ws.vacancies/lib/Internals/Model/{LegacyVacancyStatTable,LegacyVacancyResponseTable}.php`.
- `www/local/modules/ws.vacancies/lib/Internals/Repository/{VacancyStatRepository,VacancyResponseRepository}.php`.
- `www/local/modules/ws.vacancies/lib/Public/Dto/VacancyResponseInputDto.php`.
- `www/local/modules/ws.vacancies/lib/Public/Service/{StatService,ResponseService}.php` (сохранить баг №2: `getWeekResponseCount` включает `SPAM`).

Изменить:
- `www/local/php_interface/include/legacy_helpers.php` — `legacy_get_views`, `legacy_register_view`, `legacy_get_response_count`, `legacy_get_popular_ids` делегируют `StatService` (сигнатуры без изменений); добавить `legacy_get_week_response_count` и `legacy_get_week_summary`.
- `www/local/components/legacy/vacancies/component.php:295–312` — `INSERT` → `ResponseService::create()`.
- `www/local/components/legacy/vacancies/ajax.php:134–164` — `INSERT` → `ResponseService::create()`.
- `www/local/components/legacy/vacancies/templates/.default/template.php:34–44, 312–323` — два SQL-блока → `legacy_get_week_response_count` и `legacy_get_week_summary`.

~~- Создать таблицы в `install/migrations/tables.php`~~ (запрещено `01-spec.md`: таблицы уже существуют)
~~- Отфильтровать SPAM в недельном счётчике~~ (баг №2 сохраняем)

Проверка: `cd e2e && ./vendor/bin/pest` (69/69), `grep -rn '\$DB->Query\|ForSql\|LastID' www/local` пуст, `main:module:list` содержит `ws.vacancies`.

<!-- смена харнесса -->

## Шаг 2 · Выборка: ORM инфоблока (`ElementVacancyTable`) и снятие N+1

Команда: `cd www && php bitrix/bitrix.php make:service Vacancy -m ws.vacancies -n`.

Создать:
- `www/local/modules/ws.vacancies/lib/Public/Dto/{VacancyFilterDto,VacancyDto,VacancyListDto,SectionDto}.php`.
- `www/local/modules/ws.vacancies/lib/Internals/Repository/VacancyRepository.php` — ORM инфоблока `Bitrix\Iblock\Elements\ElementVacancyTable` (`API_CODE = Vacancy`), пакетная загрузка `TAGS` по `ID IN`, `SectionTable`, `PropertyEnumerationTable`, `IblockTable`. Сохранить баги №3 (похожие по городу), №8 (`SALARY_FROM` без `SALARY_TO`), №9 (`q` по `PREVIEW_TEXT`).
- `www/local/modules/ws.vacancies/lib/Public/Service/VacancyService.php` — список (баг №1: `sort=views` — `usort` текущей страницы; пакетные `getViewsMap` и `getValidCountMap`), детальная, похожие, популярные, справочники.

Изменить:
- `www/local/components/legacy/vacancies/component.php` — перевести все выборки на `VacancyService`, сохранив ключи `$arResult` и экранирование (`htmlspecialcharsEx` + `~`-ключи, баг №14). Шаблон и `result_modifier.php` не трогать.
- `www/local/components/legacy/vacancies/ajax.php` — проверки существования вакансии через `VacancyService`.
- `www/local/php_interface/include/legacy_helpers.php` — `legacy_get_iblock_id`, `legacy_get_enum_list`, `legacy_get_city_list`, `legacy_get_vacancy_by_id_old` через `VacancyService`.

~~- Кеш списка вакансий~~ (запрещено `01-spec.md`)
~~- Глобальная сортировка `sort=views` через `Reference`~~ (баг №1 сохраняем)

Проверка: `cd e2e && ./vendor/bin/pest` (69/69), `grep -rn 'CIBlockElement\|CIBlockSection\|CIBlockPropertyEnum' www/local/components www/local/php_interface` пуст.

## Шаг 3 · Компонент `class.php`, `$this->request`, D7-сессия, тонкий шаблон

Команды:
```bash
cd www
php bitrix/bitrix.php make:service Favorite -m ws.vacancies -n
php bitrix/bitrix.php make:service Sidebar -m ws.vacancies -n
php bitrix/bitrix.php make:service VacancyPage -m ws.vacancies -n
```

Создать:
- `lib/Public/Service/FavoriteService.php` — D7-сессия `Application::getInstance()->getSession()` с прежним ключом `LEGACY_VACANCY_FAV`.
- `lib/Public/Service/SidebarService.php`, `lib/Public/Service/VacancyPageService.php`, `lib/Internals/Presenter/VacancyPresenter.php`.
- `lib/Public/Dto/{SidebarDto,NavigationDto,PageMetaDto,ListPageDto,DetailPageDto}.php`.
- `www/local/components/legacy/vacancies/class.php` — `LegacyVacanciesComponent extends CBitrixComponent`, `onPrepareComponentParams()`, `$this->request`, перенос логики из `result_modifier.php`.

Изменить / удалить:
- Удалить `www/local/components/legacy/vacancies/component.php` и `templates/.default/result_modifier.php`.
- `templates/.default/template.php` — убрать `global $DB, $USER` и вызовы `legacy_get_*` (брать `RESPONSES`, `WEEK_COUNT`, `WEEK_SUMMARY` и предзаполнение формы из `$arResult`); HTML/CSS/JS без изменений.
- `www/local/components/legacy/vacancies/ajax.php` — убрать `global`, `$_REQUEST`/`$_POST`/`$_SESSION`, перевести на `Context::getCurrent()->getRequest()`, `FavoriteService`, `ResponseService`.
- `legacy_helpers.php` — `legacy_*_favorite` делегируют `FavoriteService`.

Проверка: `cd e2e && ./vendor/bin/pest` (69/69), `grep -rn '\$_REQUEST\|\$_POST\|\$_SESSION\|\$DB\|global ' www/local/components/legacy` пуст.
