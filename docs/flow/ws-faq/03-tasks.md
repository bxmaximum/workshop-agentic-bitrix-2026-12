# ws.faq — чек-лист задач

Источник: `02-plan.md`, контракт: `01-spec.md`.  
CLI: `cd www && php bitrix/bitrix.php … -n`.

## Подготовка

- [x] 1. Прочитать `bitrix-framework`, `bitrix-modules` (installer, architecture, install-migrations), `bitrix-orm`, `bitrix-controllers`, `bitrix-result-and-errors`, `bitrix-validation`.
- [x] 2. Проверить `php bitrix/bitrix.php list -n` из `www/`.
- [x] 3. **Проверка:** `SM_VERSION` ≥ 26.600 (миграции) и ≥ 26.250 (атрибуты фильтров); факт проекта: 26.1100.0.

## Каркас

- [x] 4. `php bitrix/bitrix.php make:module ws.faq --name='FAQ' --description='Questions and answers with useful/not useful votes' --module-version=1.0.0 -n`
- [x] 5. Доработать `install/index.php`: `installMigrations` / `uninstallMigrations`, `Option::delete`, partner `Ws`; убрать mysql sql-заглушки при наличии.
- [x] 6. Заполнить `lang/ru/install/index.php` (имя/описание).
- [x] 7. **Проверка:** каталог `www/local/modules/ws.faq/` существует; класс установщика `ws_faq`.

## Схема БД

- [x] 8. Создать `install/migrations/tables.php` для `ws_faq_question` и `ws_faq_vote` (поля и индексы из spec).
- [x] 9. **Проверка:** в файле нет `event()`/`agent()`; уникальный индекс голоса `(QUESTION_ID, VOTER_KEY)`.

## ORM

- [x] 10. Создать вручную `lib/Internals/Model/QuestionTable.php` по `bitrix-orm`.
- [x] 11. Создать вручную `lib/Internals/Model/VoteTable.php`.
- [x] 12. **Проверка:** `getTableName()` совпадают с DDL; `BooleanField`/`Enum` для `ACTIVE`/`VALUE` с `Y`/`N`; **не** использован `make:tablet`.

## Сервис

- [x] 13. `php bitrix/bitrix.php make:service Question -m ws.faq -n`
- [x] 14. Реализовать `listActive`, `getActiveByCode`, `vote` с `Result`/`Error` и кодами `WS_FAQ_*`.
- [x] 15. В `vote` — транзакция: insert голоса + инкремент счётчика; повтор → `WS_FAQ_ALREADY_VOTED`.
- [x] 16. **Проверка:** сервис не читает `Request`/cookie напрямую; принимает `voterKey`/`userId`; нет кеша и событий.

## Request + контроллер

- [x] 17. `php bitrix/bitrix.php make:request VoteQuestion -m ws.faq --fields=code,value -n`
- [x] 18. Добавить validation на `code` и `value` (`Y`/`N`).
- [x] 19. `php bitrix/bitrix.php make:controller Question -m ws.faq --actions=list,get -n`
- [x] 20. Добавить `voteAction`; фильтры list/get без Auth/CSRF; vote без Auth, CSRF включён.
- [x] 21. Реализовать выдачу/чтение cookie `WS_FAQ_VOTER` и сборку `VOTER_KEY` (`u:` / `g:`).
- [x] 22. Создать `.settings.php` с `controllers.defaultNamespace`.
- [x] 23. **Проверка:** action-имена `ws:faq.Question.list|get|vote`; контроллер только делегирует в сервис + `addErrors`.

## Локализация и установка

- [x] 24. Lang-сообщения для ошибок сервиса.
- [x] 25. Установить модуль; убедиться, что таблицы созданы.
- [ ] 26. Опционально: `php bitrix/bitrix.php orm:annotate -m ws.faq --inside -n` — пропущено.
- [x] 27. **Проверка:** `Loader::includeModule('ws.faq') === true`; `\Bitrix\Main\Application::getConnection()->isTableExists('ws_faq_question')`.

## Приёмка

- [x] 28. Сид: ≥2 активных + 1 неактивный вопрос (ORM/SQL, не продукт).
- [x] 29. Критерий 1–3 spec: install, list+nav, get by code / not found.
- [x] 30. Критерий 4–5: гостевой vote + повтор `WS_FAQ_ALREADY_VOTED` (curl/fetch + cookie jar + sessid).
- [x] 31. Критерий 6: голос авторизованного пользователя один раз.
- [x] 32. **Проверка:** все 6 пунктов `01-spec.md` «Критерии приёмки» зелёные; uninstall с drop не оставляют таблицы модуля (на тестовом контуре).

## Стоп-условия

- [x] 33. Нет админки/компонентов/кеша/событий/REST.
- [x] 34. Код только под `www/local/modules/ws.faq/`.
