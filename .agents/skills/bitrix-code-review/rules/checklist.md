# Чек-лист ревью 1С-Битрикс: SQLi · XSS · CSRF · права · D7

Для каждого класса: команды поиска, критерий находки (**Ф**) и способ исправления со ссылкой на `.agents/skills/bitrix-security/rules/*.md`. `grep` — только отправная точка: найденное место читается целиком вместе с вызывающим кодом.

---

## 1. SQL-инъекции (SQLi)

Эталон: `.agents/skills/bitrix-security/rules/sql-ssrf.md`.

### Где искать
```bash
grep -rn '\$DB->Query\|->query(\|queryExecute(\|ForSql\|forSql\|SqlExpression\|ExpressionField' www/local
grep -rn 'setOrder(\|setSelect(\|->order\|"order" =>\|\x27order\x27 =>' www/local
grep -rn 'whereLike\|LIKE' www/local
```

### Что считать находкой
- **Ф критично.** Конкатенация ввода в SQL без `(int)` / `$helper->forSql()`: `"WHERE ID = " . $id`, `"LIKE '%" . $q . "%'"`.
- **Ф критично.** Имя поля или направление сортировки из запроса в `setOrder()`, `setSelect()`, ключах `filter` или `ExpressionField`/`SqlExpression` без белого списка и плейсхолдеров `?#`, `?s`, `?i`.
- **Ф важно.** Сырой SQL вне слоя `Repository` (в компоненте, шаблоне, сервисе, `ajax.php`).
- **Ф важно.** `$DB->Query($sql, true, …)` — глушит ошибки SQL.
- **Ф замечание.** Сырой SQL в `Repository`, когда есть прямой ORM-эквивалент.

### Как проверять
Integration: `q = "x' OR 1=1 --"` возвращает пустой список; `sort=views' --` откатывается к безопасному значению. Unit: нормализация `sort` пропускает только белый список.

---

## 2. XSS и экранирование вывода

Эталон: `.agents/skills/bitrix-security/rules/csrf-xss.md`.

### Где искать
```bash
grep -rn '<?=' www/local/components www/local/modules/*/install/components | grep -v 'htmlspecialcharsbx\|GetMessage\|Loc::'
grep -rn "\['~" www/local
grep -rn 'TEXT_TYPE.*html\|nl2br(' www/local
grep -rn 'json_encode\|<script' www/local/components
grep -rn 'href="<?=' www/local/components
```

### Что считать находкой
- **Ф критично.** Вывод пользовательского ввода (`q`, поля формы в `value=""`, ошибки с эхо-вводом) без `htmlspecialcharsbx()`.
- **Ф важно.** Вывод `~KEY` или HTML-полей (`PREVIEW_TEXT`, `DETAIL_TEXT`) без `CBXSanitizer`, если поле редактируют не только администраторы (если только админы — **замечание** с пометкой о доверенном вводе).
- **Ф важно.** Конкатенация данных внутрь `<script>` вместо `\Bitrix\Main\Web\Json::encode()` или неэкранированные `data-*` атрибуты.
- **Ф важно.** URL со склейкой параметров без `urlencode()`/`http_build_query()` или `href` с внешним URL без проверки схемы (`javascript:`, `data:`).

### Как проверять
Feature / e2e: параметр `?q="><script>alert(1)</script>` возвращается экранированным в HTML и не исполняется.

---

## 3. CSRF и мутирующие GET

Эталон: `.agents/skills/bitrix-security/rules/csrf-xss.md`.

### Где искать
```bash
grep -rn 'isPost\|getPost\|legacy_respond\|action=' www/local www/vacancies
grep -rn 'check_bitrix_sessid\|bitrix_sessid\|Csrf::class\|DisablePrefilters' www/local www/vacancies
```

### Что считать находкой
- **Ф критично.** POST-обработчик (форма, `ajax.php`, кастомная страница) не вызывает `check_bitrix_sessid()` или отключает `ActionFilter\Csrf` на записывающем действии.
- **Ф критично.** Изменение состояния (БД, сессия, отправка письма) через `GET`-запрос (например, `ajax.php?action=favorite&id=2`).
- **Ф важно.** Скрытое поле `bitrix_sessid_post()` выводится в форме, но на сервере не проверяется (ложное ощущение защиты).

### Как проверять
Feature: POST без `sessid` или с чужим `sessid` отклоняется без записи и без редиректа; GET на мутирующий endpoint возвращает ошибку; POST с валидным `sessid` проходит.

---

## 4. Права доступа и изоляция данных

Эталон: `.agents/skills/bitrix-security/rules/jwt-crypto-access.md`.

### Где искать
```bash
grep -rn 'NOT_CHECK_PERMISSIONS\|CHECK_PERMISSIONS\|IsAuthorized\|IsAdmin\|CanDoOperation\|GetUserRight' www/vacancies www/local
grep -rn 'Authentication::class\|ActionAccess\|CurrentUser::get' www/local/modules/*/lib
```

### Что считать находкой
- **Ф критично.** IDOR: чтение или изменение чужой записи по `ID` из запроса без проверки владельца.
- **Ф критично.** Административное действие в публичном контроллере без `Authentication` и проверки права (`#[ActionAccess]` / `CanDoOperation`).
- **Ф важно.** `define('NOT_CHECK_PERMISSIONS', true)` в точке входа с мутациями или непубличными данными. На чисто публичной точке — **замечание** («зафиксировать публичность явно»).
- **Ф важно.** Отключение `Authentication` на публичной записи без троттлинга/защиты от спама.
- **Ф замечание.** `global $USER` внутри `lib/Public/Service/` вместо `CurrentUser::get()` или параметра `$userId`.

### Как проверять
Feature: две разные cookie-сессии не видят и не меняют состояние друг друга; запрос без прав на админское действие отклоняется.

---

## 5. Типовые риски и архитектурные красные флаги D7

- **Open redirect (важно):** `LocalRedirect($request->get('backurl'))` без проверки локального пути.
- **Массовое присваивание (критично):** `Table::add($request->toArray())` вместо явного DTO.
- **Секреты в репозитории (критично):** токены, пароли, ключи API в коде или `.settings.php`.
- **Раскрытие ошибок (важно):** вывод `$e->getMessage()` / трассировки наружу в проде.
- **Красные флаги D7 (важно/замечание):** SQL или бизнес-логика в шаблоне/контроллере, `throw` вместо `Result` через границу сервиса, `$_GET`/`$_POST`/`$_REQUEST`/`$_SESSION` вне точек входа, отсутствие `declare(strict_types=1)` в новых файлах `lib/`, `DoInstall()` пересоздаёт существующие бизнес-таблицы.
- **Крайние случаи и покрытие (важно/замечание):** `LEFT JOIN` vs `INNER JOIN` при отсутствующей связанной строке, детерминированность сортировки (`tie-break`) при равных значениях, протухание тегированного кеша после записи.

---

## 6. Что НЕ является находкой

- Известный баг из `docs/bugfix_plan.md` упоминается одной строкой со ссылкой на номер бага (если не выше по серьёзности).
- Сырой SQL внутри `Repository`, когда ORM-эквивалента нет и все параметры экранированы `(int)`/`forSql()`, — максимум замечание.
- Стиль форматирования, имена переменных, длина методов — не область этого скилла.
- Отсутствие кеша само по себе — не дефект безопасности.

---

## 7. Самопроверка отчёта

- [ ] У каждой находки есть точный `файл:строка`, серьёзность, класс и уровень теста (`Unit`/`Integration`/`Feature`/`e2e`).
- [ ] Критичные находки воспроизведены запросом или помечены «по коду, не проверено».
- [ ] Есть раздел «Проверено и чисто».
- [ ] Код сайта и тесты не изменены (`git status` показывает только файл в `docs/review/`).
