# ws.faq — план реализации

Ориентир: `01-spec.md`. CLI всегда из `www/`:

```bash
cd /path/to/www
php bitrix/bitrix.php <command> -n
```

Ядро: main **26.1100.0** → доступны `make:module`, `make:service`, `make:request`, `make:controller`, `install/migrations/`.

## Список файлов

### Создать (генераторы + ручная доработка)

| Файл | Как | Назначение |
| --- | --- | --- |
| `www/local/modules/ws.faq/install/index.php` | `make:module` | установщик `ws_faq` |
| `www/local/modules/ws.faq/install/version.php` | `make:module` | версия модуля |
| `www/local/modules/ws.faq/lang/ru/install/index.php` | `make:module` | имя/описание |
| `www/local/modules/ws.faq/default_option.php` | `make:module` | можно оставить пустым/минимальным |
| `www/local/modules/ws.faq/install/migrations/tables.php` | вручную | DDL `ws_faq_question`, `ws_faq_vote` |
| `www/local/modules/ws.faq/.settings.php` | вручную | `controllers`, при необходимости `services` |
| `www/local/modules/ws.faq/lib/Internals/Model/QuestionTable.php` | вручную | ORM вопроса |
| `www/local/modules/ws.faq/lib/Internals/Model/VoteTable.php` | вручную | ORM голоса |
| `www/local/modules/ws.faq/lib/Public/Service/QuestionService.php` | `make:service` + доработка | list / getByCode / vote |
| `www/local/modules/ws.faq/lib/Infrastructure/Controller/Request/VoteQuestionRequest.php` | `make:request` + доработка | `code`, `value` + validation |
| `www/local/modules/ws.faq/lib/Infrastructure/Controller/Question.php` | `make:controller` + доработка | `list`/`get`/`vote` |
| `www/local/modules/ws.faq/lang/ru/lib/Public/Service/QuestionService.php` | вручную | тексты ошибок (или общий lang файл ошибок) |

### Изменить после генерации

| Файл | Что |
| --- | --- |
| `install/index.php` | `InstallDB`/`UnInstallDB` через `installMigrations()` / `uninstallMigrations($dropTables)`; `PARTNER_NAME` = `Ws` |
| `install/version.php` | стартовая `1.0.0` + актуальная дата |
| `.settings.php` | `controllers.defaultNamespace` = `\\Ws\\Faq\\Infrastructure\\Controller` |
| `QuestionService.php` | методы и `Result`; без кеша/событий |
| `Question.php` | фильтры (публичный доступ), `PageNavigation`, cookie/`VOTER_KEY`, `voteAction` |
| `VoteQuestionRequest.php` | правила валидации `code`, `value` |

### Не создавать

Админка, components, events.php, agents.php, cache helpers, REST controllers, sprint-migration проекта (схема только в install migrations модуля).

---

## Шаги

### 0. Предусловия

- [x] Убедиться, что Symfony Console доступен (`php bitrix/bitrix.php list -n`).
- [x] Прочитать скиллы: `bitrix-framework`, `bitrix-modules` (installer + architecture + install-migrations), `bitrix-orm` (tablet-map + writing), `bitrix-controllers` (basics + filters), `bitrix-result-and-errors`, `bitrix-validation` (для Request).

### 1. Каркас модуля

```bash
php bitrix/bitrix.php make:module ws.faq --name='FAQ' --description='Questions and answers with useful/not useful votes' --module-version=1.0.0 -n
```

Доработать `install/index.php`: миграции main 26.600+, симметричный uninstall с `Option::delete`, `PARTNER_*`.  
Удалить пустые `install/mysql/*.sql`, если генератор их создал — вместо них `install/migrations/tables.php`.

### 2. DDL

Создать `install/migrations/tables.php` по `bitrix-modules/rules/install-migrations.md`:

- `ws_faq_question` — поля и индексы из spec;
- `ws_faq_vote` — поля и уникальный индекс `(QUESTION_ID, VOTER_KEY)`.

События/агенты не регистрировать.

### 3. ORM-таблеты (вручную)

Писать по `bitrix-orm` в:

- `lib/Internals/Model/QuestionTable.php` → table `ws_faq_question`
- `lib/Internals/Model/VoteTable.php` → table `ws_faq_vote`

`make:tablet` **не использовать** (таблиц ещё нет / нет смысла через perfmon).

После установки модуля опционально:

```bash
php bitrix/bitrix.php orm:annotate -m ws.faq --inside -n
```

### 4. Сервис

```bash
php bitrix/bitrix.php make:service Question -m ws.faq -n
```

Ожидаемый путь: `lib/Public/Service/QuestionService.php`.

Реализовать:

- `listActive(PageNavigation $nav): Result` — select активных, `setRecordCount`, data `items` + `total`;
- `getActiveByCode(string $code): Result`;
- `vote(string $code, string $value, string $voterKey, ?int $userId): Result` — транзакция, уникальность, инкремент счётчика.

Маппинг в DTO-массив (`id`, `code`, …) — приватный метод сервиса.  
Конкретный класс сервиса в `.settings.php` **не** регистрировать (автосборка).

### 5. Request DTO

```bash
php bitrix/bitrix.php make:request VoteQuestion -m ws.faq --fields=code,value -n
```

Добавить validation rules (`code` required + формат; `value` in `Y`,`N`). Скилл: `bitrix-validation`.

### 6. Контроллер

```bash
php bitrix/bitrix.php make:controller Question -m ws.faq --actions=list,get -n
```

Вручную добавить `voteAction(VoteQuestionRequest $request, QuestionService $service, CurrentUser $user)`.

Фильтры (атрибуты main ≥ 26.250):

- `list` / `get`: `HttpMethod(GET)`, `DisablePrefilters([Authentication, Csrf])`;
- `vote`: `HttpMethod(POST)`, `DisablePrefilters([Authentication])`, CSRF оставить.

В контроллере: резолв `VOTER_KEY` + Set-Cookie для гостя; `addErrors` из `Result`.

Создать `.settings.php` с `controllers.defaultNamespace`.

### 7. Локализация ошибок

Сообщения `Error` через `Loc::getMessage` с кодами из spec (`WS_FAQ_*`).

### 8. Установка и сид для приёмки

1. Установить модуль (админка «Настройки → Модули» или установочный вызов `DoInstall` под админом).
2. Вставить 2+ активных и 1 неактивный вопрос через ORM/`bitrix.php` одноразовым скриптом (не часть продукта; только для проверки).
3. Прогнать 6 критериев из `01-spec.md` (curl/fetch + CLI).

### 9. Финальная сверка

- Симметрия uninstall (DROP при `$dropTables = true`).
- Нет лишних слоёв/кеша/событий.
- `declare(strict_types=1)` во всех PHP модуля.
- Action-имена: `ws:faq.Question.list|get|vote`.
