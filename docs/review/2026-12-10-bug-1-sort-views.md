# Ревью: баг №1 (`sort=views`) · 2026-12-10

**Область:** дифф фикса бага №1 (`www/local/modules/ws.vacancies/lib/Internals/Repository/VacancyRepository.php`, `www/local/modules/ws.vacancies/lib/Public/Service/VacancyService.php`, `e2e/tests/Browser/VacanciesTest.php`), файлов: 3. **Не смотрели:** остальные 17 багов из `docs/bugfix_plan.md` (отдельные задачи и аудит безопасности).
**Известные баги:** учтён `docs/bugfix_plan.md`; проверяли только баг №1 (глобальная сортировка по просмотрам).

## Находки

| № | Серьёзность | Класс | Файл:строка | Что не так | Как исправить | Как проверить (уровень теста) |
|---|---|---|---|---|---|---|
| 1 | замечание | Крайние случаи и покрытие | `www/local/modules/ws.vacancies/lib/Internals/Repository/VacancyRepository.php:239-250`, `e2e/tests/Browser/VacanciesTest.php:152`, `docs/legacy/seed.php:376` | В `seed.php` у всех активных вакансий разные `VIEWS` и у каждой есть строка в `legacy_vacancy_stat`. Во-первых, не проверен второй ключ `ID DESC` при равных `VIEWS`. Во-вторых, при сортировке по `STAT.VIEWS DESC` вакансия без строки в `legacy_vacancy_stat` получает `NULL` и в MySQL уходит ниже вакансии с явным `VIEWS = 0`, хотя обе имеют 0 просмотров. | Заменить сортировку на runtime-выражение `ExpressionField('VIEWS_SORT', 'IFNULL(%s, 0)', ['STAT.VIEWS'])` и сортировать по `['VIEWS_SORT' => 'DESC', 'ID' => 'DESC']`. Добавить два интеграционных теста в `tests/`. | Integration: (1) две вакансии с одинаковым `VIEWS` идут по `ID DESC`; (2) вакансия без строки `legacy_vacancy_stat` остаётся в выдаче (14 из 14) и среди нулей сортируется по `ID DESC` наравне с `VIEWS = 0`. |

## Проверено и чисто

- Глобальная сортировка: runtime-`Reference` на `LegacyVacancyStatTable` с `Join::TYPE_LEFT` регистрируется до `setOrder()`, сортировка `ORDER BY STAT.VIEWS DESC, ID DESC` идёт в SQL до `LIMIT/OFFSET`, PHP-`usort` среза в `VacancyService::getList()` удалён (`VacancyRepository.php:236-265`, `VacancyService.php:82-125`).
- Кардинальность JOIN: `VACANCY_ID` — первичный ключ `legacy_vacancy_stat`, поэтому `LEFT JOIN` не размножает строки и не искажает пагинацию; `queryCountTotal()` идёт без лишнего JOIN (`VacancyRepository.php:227-229`).
- SQLi: параметр `sort` валидируется белым списком `ALLOWED_SORTS` в `LegacyVacanciesComponent::parseFilter()` (`class.php:447-450`) и мапится через `match` на константные ключи; пользовательские данные в `setOrder()` не попадают.
- XSS / CSRF / права: публичное чтение списка, мутаций и вывода HTML дифф не добавляет; известная CSRF-уязвимость формы и `ajax.php` (баг №11) вынесена в отдельный аудит безопасности.
- Архитектура D7: `declare(strict_types=1)` сохранён, запрос в `Internals/Repository`, сервис в `Public/Service`, браузерный тест в `e2e/` обновлён строго под баг №1 (`VacanciesTest.php:152-162`).

## Решения (заполняет человек)

- №1 — **исправлено (`cp-10`)**: добавлена пирамида `tests/` (`Unit`, `Integration`, `Feature`), два Integration-теста в `tests/tests/Integration/VacancyRepositoryTest.php` и `ExpressionField('VIEWS_SORT', 'IFNULL(%s, 0)', ['STAT.VIEWS'])` в `VacancyRepository.php`.
