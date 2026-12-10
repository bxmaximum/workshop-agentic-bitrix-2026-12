# Ревью безопасности: раздел «Вакансии» (`ws.vacancies` + `legacy:vacancies`) · 2026-12-10

**Область:** `www/local/modules/ws.vacancies/`, `www/local/components/legacy/vacancies/`, `www/vacancies/`, `www/local/php_interface/include/legacy_helpers.php` (файлов: 24). **Не смотрели:** `www/local/modules/ws.faq/` и ядро `www/bitrix/`.
**Известные баги:** учтён `docs/bugfix_plan.md`; совпадения помечены номерами.

## Находки

| № | Серьёзность | Класс | Файл:строка | Что не так | Как исправить | Как проверить (уровень теста) |
|---|---|---|---|---|---|---|
| 1 | **критично** | CSRF | `www/local/components/legacy/vacancies/class.php:175,260`, `www/local/components/legacy/vacancies/ajax.php:42`, `templates/.default/template.php:312` | POST формы отклика не проверяет `check_bitrix_sessid()`, хотя скрытое поле `bitrix_sessid_post()` в форме есть. `ajax.php?action=favorite` меняет сессию через GET без `sessid` (баг №11). Воспроизведено: `curl -X POST /vacancies/?CODE=presale-engineer` с `sessid=` дал `302 &sent=Y`. | Проверять `check_bitrix_sessid()` в `handleFormSubmit()` до валидации полей; для `action=favorite` требовать `POST + check_bitrix_sessid()`, пробросить `data-sessid` в шаблон и слать `POST` из JS. | Feature: POST формы с пустым `sessid` → 200 и ошибка CSRF без 302; GET `action=favorite` → ошибка CSRF; POST с валидным `sessid` проходит. e2e: клик ★ и форма работают. |
| 2 | важно | XSS | `www/local/components/legacy/vacancies/templates/.default/template.php:62,65` | При `PREVIEW_TEXT_TYPE === 'html'` или `DETAIL_TEXT_TYPE === 'html'` выводится сырой `~PREVIEW_TEXT` / `~DETAIL_TEXT` без `CBXSanitizer` (баг №14). Сейчас инфоблок редактируют админы, но при открытии прав HR возможен stored XSS. | Пропускать HTML-поля через `CBXSanitizer` (`SECURE_LEVEL_MIDDLE`) в `VacancyPresenter`. | Unit / Feature: `<script>alert(1)</script>` в HTML-анонсе вырезается, безопасная разметка `<p>/<ul>` сохраняется. |
| 3 | замечание | Права | `www/vacancies/ajax.php:5` | `define('NOT_CHECK_PERMISSIONS', true)` в точке входа, где есть записывающий `action=respond` и `action=favorite`. Эндпоинт гостевой, но публичность и ограничения не зафиксированы комментарием, а троттлинг работает только через сессию (сбрасывается новой cookie). | Добавить комментарий о публичном контракте; на этапе перевода в Engine-контроллеры (`Infrastructure/Controller`) оставить `Authentication` выключенным явно через `#[DisablePrefilters]` и добавить лимит по IP / капчу. | Feature: две разные cookie-сессии не видят избранное друг друга. |
| 4 | замечание | D7 / HTTP | `www/local/components/legacy/vacancies/ajax.php:22,149` | Прямые вызовы `header()` и `json_encode()` вместо `\Bitrix\Main\Engine\Response\AjaxJson` / `\Bitrix\Main\Web\Json::encode()` (шаг 4 / ДЗ занятия 3). | Перевести `ajax.php` в тонкий фасад над Engine-контроллерами модуля. | Feature: заголовки `Content-Type: application/json`, `Cache-Control: no-store` и формат JSON сохранены. |

## Проверено и чисто

- **SQLi:** `grep -rn '\$DB->Query\|ForSql\|LastID' www/local` пуст; все выборки в `VacancyRepository`, `VacancyStatRepository`, `VacancyResponseRepository` идут через D7 ORM; `sort` проходит белый список `ALLOWED_SORTS` (`class.php:28,448`); `whereLike` экранирует параметр ORM-драйвером.
- **Экранирование ввода:** `q` и значения полей формы в `template.php` экранируются `htmlspecialcharsbx()` (`template.php:99,103,107,111,155`); теги в `VacancyPresenter::buildUrl()` кодируются `http_build_query()`.
- **Массовое присваивание:** `LegacyVacancyResponseTable::add()` получает явные поля из `VacancyResponseInputDto` (`VacancyResponseRepository.php:19-29`), статус жёстко задан `'NEW'`.
- **Установщик модуля:** `ws.vacancies/install/index.php` проверяет `$GLOBALS['USER']->IsAdmin()` и не создаёт/не удаляет существующие таблицы `legacy_vacancy_*`.
- **Секреты:** токенов, паролей и ключей API в `www/local/` не найдено.

## Решения (заполняет человек)

- **№1 (критично, CSRF)** — **исправлено (`cp-11`)**: добавлена проверка `check_bitrix_sessid()` в `handleFormSubmit()` и `POST + check_bitrix_sessid()` в `ajax.php` + `template.php`; закрыто Feature и e2e тестами.
- **№2 (важно, XSS `CBXSanitizer`)** — в план на ДЗ / следующую итерацию (сейчас редактируют только админы).
- **№3, №4 (замечания)** — в бэклог вместе с переводом `ajax.php` на Engine-контроллеры.
