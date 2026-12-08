# ws.faq — спецификация

Модуль FAQ: активные вопросы/ответы и оценка «полезно / не полезно». Только D7-модуль и Engine AJAX API.

Контур: коробка, `DOCUMENT_ROOT` = `www/`, main **26.1100.0**.

## Границы

| Разрешено | Запрещено в этой задаче |
| --- | --- |
| `www/local/modules/ws.faq/` | Правки `/bitrix/`, админка, `options.php` UI |
| Слои по `bitrix-modules` architecture | Компоненты, шаблоны, JS-расширения |
| Engine-контроллер + сервис + ORM | Кеш (`Cache`/`TaggedCache`), события модуля, агенты |
| Ошибки сервиса через `Result`/`Error` | REST 3.0 / classic REST (не используем) |
| Миграции `install/migrations/tables.php` | `make:tablet` (таблиц ещё нет) |

Корень модуля: `www/local/modules/ws.faq/`.  
PSR-4: `Ws\Faq\` → `lib/`.  
Установщик: класс `ws_faq`, ID `ws.faq`.

Слои:

| Слой | Путь | Назначение |
| --- | --- | --- |
| ORM | `lib/Internals/Model/` | `QuestionTable`, `VoteTable` |
| Сервис | `lib/Public/Service/` | `QuestionService` — сценарии list/get/vote |
| Контроллер | `lib/Infrastructure/Controller/` | `Question` — HTTP → сервис |
| Request DTO | `lib/Infrastructure/Controller/Request/` | `VoteQuestionRequest` |
| Установщик | `install/` | регистрация, `migrations/tables.php` |

Репозиторий и `Internals/Entity` не вводим: доступ к данным из сервиса напрямую через ORM.

## Сущности

### `ws_faq_question`

| Поле | Тип | Правила |
| --- | --- | --- |
| `ID` | int AI PK | |
| `CODE` | varchar(64) NOT NULL | уникальный slug `[a-z0-9\-]+`, lowercase |
| `QUESTION` | varchar(500) NOT NULL | текст вопроса |
| `ANSWER` | text NOT NULL | plain text (не HTML) |
| `ACTIVE` | char(1) NOT NULL DEFAULT `'Y'` | `Y`/`N` |
| `SORT` | int NOT NULL DEFAULT `500` | меньше — выше в списке |
| `USEFUL_Y` | int NOT NULL DEFAULT `0` | денормализованный счётчик |
| `USEFUL_N` | int NOT NULL DEFAULT `0` | денормализованный счётчик |
| `DATE_CREATE` | datetime NOT NULL | |
| `DATE_MODIFY` | datetime NOT NULL | |

Индексы: `ux_ws_faq_question_code` (`CODE`); `ix_ws_faq_question_active_sort` (`ACTIVE`, `SORT`, `ID`).

### `ws_faq_vote`

| Поле | Тип | Правила |
| --- | --- | --- |
| `ID` | int AI PK | |
| `QUESTION_ID` | int NOT NULL | FK логический на вопрос |
| `VALUE` | char(1) NOT NULL | только `Y` или `N` |
| `USER_ID` | int NULL | ID пользователя Битрикс или `NULL` у гостя |
| `VOTER_KEY` | varchar(80) NOT NULL | стабильный ключ голосующего |
| `DATE_CREATE` | datetime NOT NULL | |

Индексы: `ux_ws_faq_vote_question_voter` (`QUESTION_ID`, `VOTER_KEY`); `ix_ws_faq_vote_question` (`QUESTION_ID`).

## Инварианты

1. Публичный list/get видят только `ACTIVE = 'Y'`.
2. `CODE` уникален глобально; при создании/смене — валидация формата.
3. Один голос на пару (`QUESTION_ID`, `VOTER_KEY`); повтор → ошибка `WS_FAQ_ALREADY_VOTED` без изменения счётчиков.
4. Смена голоса `Y↔N` и отзыв **запрещены**.
5. Голос только по активному вопросу; иначе `WS_FAQ_QUESTION_NOT_FOUND` (неактивный = как отсутствующий для публичного API).
6. `VALUE` строго `Y`|`N`; иначе `WS_FAQ_VOTE_INVALID`.
7. При успешном голосе атомарно: INSERT в `ws_faq_vote` + инкремент `USEFUL_Y` или `USEFUL_N` в одной транзакции.
8. Ожидаемые отказы сервиса — только через `Bitrix\Main\Result` + `Error` со стабильным `code`. Исключения — для сбоев инфраструктуры.

### Идентификация голосующего (`VOTER_KEY`)

| Кто | Ключ | Детали |
| --- | --- | --- |
| Авторизованный | `u:{USER_ID}` | `USER_ID` из `CurrentUser`; cookie гостя не используется |
| Гость | `g:{sha256(cookie)}` | Cookie `WS_FAQ_VOTER`: opaque 32 hex, `HttpOnly`, `Path=/`, `Max-Age=31536000`, `SameSite=Lax`. Если нет — контроллер создаёт и ставит Set-Cookie до/после успешной привязки |

В БД хранится только `VOTER_KEY` (хеш для гостя), не сырой cookie и не IP.

## API (Engine AJAX)

Базовый URL: `/bitrix/services/main/ajax.php`  
Имена действий: `ws:faq.Question.list` | `ws:faq.Question.get` | `ws:faq.Question.vote`

| Действие | HTTP | Auth | CSRF | Вход | Успех `data` |
| --- | --- | --- | --- | --- | --- |
| `list` | GET | нет | нет | `nav` (`PageNavigation`, size 1–50, default 20) | `{ items: QuestionDto[], total: int }` |
| `get` | GET | нет | нет | `code: string` | `{ item: QuestionDto }` |
| `vote` | POST | нет | **да** (`sessid` / `X-Bitrix-Csrf-Token`) | `code`, `value` (`Y`\|`N`) через `VoteQuestionRequest` | `{ item: QuestionDto, value: 'Y'\|'N' }` |

Сортировка list: `SORT ASC`, `ID ASC`.

`QuestionDto` (ключи ответа):

```json
{
  "id": 1,
  "code": "shipping",
  "question": "…",
  "answer": "…",
  "sort": 100,
  "usefulY": 3,
  "usefulN": 1
}
```

Коды ошибок (программные):

| code | Когда |
| --- | --- |
| `WS_FAQ_QUESTION_NOT_FOUND` | Нет активного вопроса с таким `code` |
| `WS_FAQ_ALREADY_VOTED` | Повторный голос тем же `VOTER_KEY` |
| `WS_FAQ_VOTE_INVALID` | `value` не `Y`/`N` или пустой `code` |
| `WS_FAQ_INTERNAL_ERROR` | Неожиданный сбой на границе контроллера |

Права модуля / scopes REST не вводим. Наполнение вопросов в этой задаче — вручную через ORM/SQL (админки нет).

## Критерии приёмки (проверяемые)

Рабочий каталог CLI: `www/` → `php bitrix/bitrix.php … -n`.

1. **Установка модуля** — после `make:module` + доработки установщика модуль ставится из админки или аналога; `Loader::includeModule('ws.faq') === true`; в БД есть таблицы `ws_faq_question`, `ws_faq_vote`.
2. **Список с пагинацией** — есть ≥2 активных вопроса; `GET …?action=ws:faq.Question.list&nav=page-1-size-1` возвращает `status: success`, ровно 1 элемент в `items`, `total` ≥ 2; неактивные в выдаче отсутствуют.
3. **Карточка по code** — `GET …?action=ws:faq.Question.get&code={code}` для активного → `item.code` совпадает; для несуществующего/неактивного → `status: error`, code `WS_FAQ_QUESTION_NOT_FOUND`.
4. **Голос гостя** — `POST` vote с `sessid`, `code`, `value=Y` без авторизации → `success`, `usefulY` увеличился на 1; в ответе есть Set-Cookie `WS_FAQ_VOTER` (если cookie не было).
5. **Один голос** — повторный vote тем же cookie/`sessid`-сессией и тем же `code` → `WS_FAQ_ALREADY_VOTED`, счётчики без изменений.
6. **Голос пользователя** — под авторизованным пользователем первый vote успешен с `VOTER_KEY=u:{id}`; тот же пользователь не может проголосовать второй раз (даже с другим cookie).

Проверка 4–5 удобна через `fetch`/curl с cookie jar; проверка 1 — CLI/`bitrix.php` + SQL; 2–3 — curl GET.

## Чего не делать

- Не создавать админку, компоненты, шаблоны, lang UI сверх установщика.
- Не подключать кеш и не регистрировать события/агенты.
- Не публиковать REST-методы и не включать `restIntegration`, если не требуется для Engine.
- Не использовать `make:tablet` до появления таблиц; таблеты писать вручную в `Internals/Model` по `bitrix-orm`.
- Не менять голос и не принимать IP как идентификатор.
- Не отдавать неактивные вопросы в публичном API.
- Не класть секреты в опции/миграции; cookie — не секрет приложения, а клиентский идентификатор.
- Не править ядро `/bitrix/`.
- Не добавлять write/CRUD API вопросов в этой итерации.
