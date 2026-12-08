# Карта легаси: раздел «Вакансии» (`/vacancies/`)

Собранная субагентами-разведчиками археологическая карта кода (только факты с `файл:строка`, без предложений исправлений).

Файлы: `www/vacancies/index.php` (58 строк), `www/vacancies/ajax.php` (8), `www/local/components/legacy/vacancies/component.php` (667),
`templates/.default/template.php` (353), `templates/.default/result_modifier.php` (110), `ajax.php` (176), `.parameters.php` (113),
`www/local/php_interface/include/legacy_helpers.php` (357). Итого ≈ 1 842 строки PHP/HTML без CSS.

## 1. Точки входа

| Вход | Файл:строки | Что делает |
|---|---|---|
| `GET /vacancies/` | `www/vacancies/index.php:1–58` → `component.php:450–649` | список с фильтром, сортировкой, постраничкой и сайдбаром |
| `GET /vacancies/?ID=N`, `?CODE=slug`, `?vacancy=N` | `component.php:125–132, 185–444` | детальная страница; `ID` имеет приоритет над `CODE`; строчные `code`/`id` игнорируются; `vacancy` — алиас `ID` |
| `POST /vacancies/?CODE=slug` с `legacy_respond=Y` | `component.php:254–337` | отклик → валидация → `INSERT` → `CEvent::Send` → `LocalRedirect(...&sent=Y)` |
| `GET /vacancies/ajax.php?action=favorite&id=N` | `www/vacancies/ajax.php:1–8` → `ajax.php:28–55` | переключение избранного в сессии (GET с побочным эффектом, без CSRF) |
| `GET /vacancies/ajax.php?action=favorites` / `views&id=N` | `ajax.php:57–71` | чтение избранного / просмотров и числа откликов |
| `POST /vacancies/ajax.php?action=respond` | `ajax.php:73–168` | дубль формы отклика через AJAX, с `check_bitrix_sessid()` (`ajax.php:78`) |

Страница `www/vacancies/index.php` не использует шаблон сайта: `prolog_before` + своя разметка + `epilog_after`.

## 2. Источники данных и все 8 мест с сырым SQL

- Инфоблок `VACANCIES` (тип `legacy`, `API_CODE = Vacancy`): ищется по коду через `CIBlock::GetList` (`legacy_helpers.php:23–44`).
  Свойства: `CITY` (список), `EXPERIENCE` (список), `HOT` (список-чекбокс), `SALARY_FROM` / `SALARY_TO` (число), `TAGS` (строка, множественное), `CONTACT_EMAIL`.
- Таблица `legacy_vacancy_stat (VACANCY_ID PK, VIEWS, LAST_VIEW)`.
- Таблица `legacy_vacancy_response (ID PK AI, VACANCY_ID, USER_ID, NAME, EMAIL, PHONE, MESSAGE, IP, STATUS, CREATED)`.
- Сессия PHP: `$_SESSION["LEGACY_VACANCY_FAV"]` (`legacy_helpers.php:268–293`), `$_SESSION["LEGACY_LAST_RESPONSE"]` (`component.php:285, 313`, `ajax.php:106, 152`).
- Почтовое событие `LEGACY_VACANCY_RESPONSE`: `CEvent::Send` (`component.php:327`, `ajax.php:154`).

**Точный список всех 8 вызовов `$DB->Query`:**
1. `legacy_helpers.php:208` — `SELECT VIEWS FROM legacy_vacancy_stat WHERE VACANCY_ID = ...`
2. `legacy_helpers.php:227` — `INSERT INTO legacy_vacancy_stat ... ON DUPLICATE KEY UPDATE VIEWS = VIEWS + 1`
3. `legacy_helpers.php:238` — `SELECT COUNT(*) CNT FROM legacy_vacancy_response WHERE VACANCY_ID = ... AND STATUS <> 'SPAM'`
4. `legacy_helpers.php:256` — `SELECT VACANCY_ID, VIEWS FROM legacy_vacancy_stat ORDER BY VIEWS DESC, VACANCY_ID ASC LIMIT ...`
5. `component.php:307` — `INSERT INTO legacy_vacancy_response (...) VALUES (...)` + `$DB->LastID()` (`component.php:312`)
6. `ajax.php:145` — `INSERT INTO legacy_vacancy_response (...) VALUES (...)` + `$DB->LastID()` (`ajax.php:163`)
7. `templates/.default/template.php:34` — `SELECT COUNT(*) CNT FROM legacy_vacancy_response WHERE VACANCY_ID = ... AND CREATED >= DATE_SUB(..., INTERVAL 7 DAY)` (без фильтра по `SPAM`!)
8. `templates/.default/template.php:312` — `SELECT COUNT(*) CNT, COUNT(DISTINCT VACANCY_ID) VAC FROM legacy_vacancy_response WHERE CREATED >= DATE_SUB(..., INTERVAL 7 DAY) AND STATUS <> 'SPAM'`

## 3. Побочные эффекты

- `+1` к просмотрам на каждом `GET` детальной, включая `?sent=Y` (`component.php:344–346`).
- `INSERT` отклика + `$_SESSION["LEGACY_LAST_RESPONSE"] = time()` + `CEvent::Send` + `LocalRedirect` (`component.php:295–332`).
- Двойной `$APPLICATION->SetTitle`: сначала в `component.php:413, 646`, затем перезаписывается на детальной в `result_modifier.php:55–59` (добавляет зарплату в скобках).
- `$APPLICATION->SetPageProperty("description" / "keywords")` только в `result_modifier.php:66, 68, 101`.
- `CHTTP::SetStatus("404 Not Found")` + `@define("ERROR_404", "Y")` на закрытой/несуществующей вакансии (`component.php:207–208`).
- `AddMessage2Log` через `legacy_log()` (`legacy_helpers.php:298–304`).

## 4. Глобальное состояние

- `global $APPLICATION, $USER, $DB` в `component.php:24`, `ajax.php:15`; `global $DB, $USER` в `template.php:13`; `global $APPLICATION` в `result_modifier.php:14`; `global $LEGACY_CACHE` в `legacy_helpers.php:17`.
- Константы `LEGACY_*` в `legacy_helpers.php:12–15`.
- Мёртвый код: `__legacy_vacancies_salary_range_filter` (`component.php:654–667`), `legacy_get_vacancy_by_id_old` (`legacy_helpers.php:345–357`).
- Вспомогательные функции в `result_modifier.php:22–48` (`__lv_is_new`, `__lv_prepare_tags`).

## 5. Дублирование

- Разбор свойств элемента в `$arItem`: три копии — детальная (`component.php:218–250`), список (`:530–569`), похожие (`:365–375` и `:398–408`).
- Валидация и `INSERT` отклика: `component.php:258–333` и `ajax.php:87–165`.
- Блок «Популярные»: `component.php:421–440` и `:619–632`.
- Две выборки «Похожих»: `component.php:350–376` и `:379–409`.

## 6. N+1 и запросы в цикле

На списке из 5 вакансий выполняется ~25 запросов:
- На каждую карточку в списке: `CIBlockElement::GetProperty(... TAGS)` (`component.php:544`), `CIBlockSection::GetByID` (`:557`), `legacy_get_views` (`:569`), в шаблоне `legacy_get_response_count` (`template.php:235`).
- В «Популярных»: `CIBlockElement::GetByID` в цикле (`component.php:430, 622`).
- В «Похожих»: `legacy_get_views` в цикле (`component.php:373, 406`).

## 7. Разбор запроса и валидация

- `$_REQUEST`: `ID`, `CODE`, `vacancy`, `city`, `section`, `exp`, `salary`, `q`, `hot`, `fav`, `sort`, `page`, `sent` (`component.php:125–144, 339`); `action`, `id` (`ajax.php:23, 29, 63`).
- `$_POST`: `legacy_respond`, `name`, `email`, `phone`, `message` (`component.php:254–261`); `vacancy_id`, `name`, `email`, `phone`, `message` (`ajax.php:87–91`).
- Скрытое поле `sessid` рендерится в форме (`template.php:116`), но в `component.php:256` не проверяется.

## 8. Известные баги и аномалии (сведены с `docs/legacy/vacancies.md`)

1. `sort=views` сортирует только срез текущей страницы в PHP (`component.php:497–501, 574–581`).
2. Рассинхрон откликов: `template.php:34–40` считает `SPAM` в «N за неделю», а `legacy_helpers.php:238` исключает `SPAM` из «Откликов: N» (при этом в `seed.php` сводка за неделю даёт 7 откликов на 6 вакансий).
3. Похожие вакансии при нехватке в разделе добирают из чужих разделов по `PROPERTY_CITY` (`component.php:379–409`).
4. Регистрозависимые `ID`/`CODE`: читаются строго `$_REQUEST["ID"]` и `$_REQUEST["CODE"]` (`component.php:125–126`).
5. Приоритет `ID` над `CODE` (`component.php:194–198`).
6. ЧПУ `/vacancies/<slug>/` не настроено (`urlrewrite.php` без правила).
7. `page=99` зажимается к последней странице (`component.php:512–514`), `page <= 0` к 1 (`:148–150`).
8. Фильтр `salary` проверяет только `>=PROPERTY_SALARY_FROM` (`component.php:466–468`), игнорируя `SALARY_TO`.
9. Поиск `q` ищет по `NAME`, `PREVIEW_TEXT` и `PROPERTY_TAGS` (`component.php:479–487`).
10. `mb_strlen($message) < 10` возвращает общую фразу `LEGACY_VACANCIES_FORM_ERR_MESSAGE` (`component.php:280–282`). Валидация имени — байтовый `strlen($name) < 2` (`:271`).
11. CSRF (`sessid`) в форме не проверяется (`component.php:256`); в `ajax.php?action=favorite` тоже нет CSRF и работает по GET (`ajax.php:28`).
12. Прямой GET `?sent=Y` выставляет `FORM.SENT = true` (`component.php:339–341`).
13. Просмотры инкрементируются на каждом GET детальной (`component.php:344–346`).
14. Контракт экранирования держится на `GetFields()`/`GetProperties()`: в шаблоне `$arItem["NAME"]` и `$arItem["PREVIEW_TEXT"]` выводятся без экранирования (`template.php:57, 79, 239, 251`); теги в списке проходят `htmlspecialcharsEx` (`component.php:548`) и выводятся напрямую (`template.php:256`), на детальной — `htmlspecialcharsbx` (`template.php:72`).
15. JS в `template.php:346` оставляет текст `★` в списке и меняет текст на детальной.
16. Сайдбар на списке/детальной разный (`template.php:142–167` vs `:289–324`), на 404 сайдбара нет (`:19–25`).
17. `result_modifier.php:55–59` дописывает зарплату в `<title>` детальной; `:96–102` клеит `<meta name="description">` списка из первых 5 названий.
18. Порог новизны: `$NEW_DAYS = 3` с `(time() - $ts) < $days * 86400` (`result_modifier.php:16, 32`) даёт бейдж «Новая» только при `daysAgo <= 2`.
- Дополнительно: «Популярные» (`component.php:620–631`) запрашивают ровно 5 ID из `legacy_vacancy_stat` и отсеивают неактивные позже — из-за неактивной `closed-php-2024` (500 просмотров) в списке 4 популярных вместо 5.

## 9. Дыры безопасности (фиксируем, чиним на занятии 4)

- Отсутствие проверки `sessid` в POST-форме отклика (`component.php:256`) и GET-действии `favorite` (`ajax.php:28`).
- 8 точек сырого SQL с конкатенацией.
- `$_REQUEST` вместо разделения GET/POST.
- Вывод `$arItem["NAME"]`, `$arItem["PREVIEW_TEXT"]` без экранирования в шаблоне — при переходе на D7 ORM экранирование нужно воспроизвести в слое сборки `$arResult`.
