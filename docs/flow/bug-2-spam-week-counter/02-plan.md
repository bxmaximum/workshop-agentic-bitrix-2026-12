# План: Баг №2 — исключение `SPAM` из недельного счётчика откликов

- **Ветка:** `fix/bug-2-spam-week-counter`
- **Спека и критерии приёмки:** `./01-task.md`
- **Статус:** выполнен (`cp-19`)

## 1. Цель и выбранный вариант
Убрать учёт `SPAM` из недельного счётчика детальной страницы и свести условие валидного отклика всех счётчиков `VacancyResponseRepository` к единому методу `validFilter()` (Вариант Б).

## 2. Критерии приёмки
- [x] `getWeekValidCount` для `senior-php-bitrix` возвращает `2`, `getWeekSummary` — `['count' => 7, 'vacancies' => 6]`.
- [x] `tests/` (`45 passed`) и `e2e/` (`67 passed`) зелёные.
- [x] `docs/bugfix_plan.md` и `project-context/SKILL.md` актуализированы.

## 3. Затрагиваемые файлы

| Файл | Что меняется |
|---|---|
| `www/local/modules/ws.vacancies/lib/Internals/Repository/VacancyResponseRepository.php` | Константа `EXCLUDED_STATUS`, приватный `validFilter()`, замена `getWeekCountIncludingSpam` → `getWeekValidCount` |
| `www/local/modules/ws.vacancies/lib/Public/Service/StatService.php` | Вызов `getWeekValidCount()` вместо `getWeekCountIncludingSpam()` |
| `tests/tests/Integration/VacancyRepositoryTest.php` | Обновление интеграционного теста под `getWeekValidCount === 2` |
| `e2e/tests/Browser/VacanciesTest.php` | `'3 за неделю'` → `'2 за неделю'`, правка описаний тестов сайдбара и детальной |
| `docs/bugfix_plan.md`, `.agents/skills/project-context/SKILL.md` | Отметка фикса бага №2 и исправление «6 на 6» → «7 на 6» |

## 4. Шаги реализации
- [x] **Шаг 1 (красный тест).** Обновить `tests/tests/Integration/VacancyRepositoryTest.php` под целевое `getWeekValidCount() === 2`.
- [x] **Шаг 2 (реализация).** Внедрить `validFilter()` и `getWeekValidCount()` в `VacancyResponseRepository` и `StatService`.
- [x] **Шаг 3 (характеризующие e2e).** Обновить ожидания `'2 за неделю'` и названия тестов в `e2e/tests/Browser/VacanciesTest.php`.
- [x] **Шаг 4 (прогон всех сьютов и ревью).** Проверить `tests/` и `e2e/`, оформить `03-review.md`, актуализировать доки (`docs-keeper`).

## 5. Команды проверки
- `cd tests && composer test`
- `cd e2e && SITE_URL=http://agentic-12-26.bitrix:8765 ./vendor/bin/pest`
- MCP `sql_select`: `SELECT STATUS, COUNT(*) CNT FROM legacy_vacancy_response WHERE CREATED >= NOW() - INTERVAL 7 DAY GROUP BY STATUS` → `NEW 6, VIEWED 1, SPAM 1`.
