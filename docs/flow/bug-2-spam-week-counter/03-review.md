# Ревью: `bug-2-spam-week-counter` · 2026-12-17 (круг 1)

**Область:** `VacancyResponseRepository.php`, `StatService.php`, `tests/tests/Integration/VacancyRepositoryTest.php`, `e2e/tests/Browser/VacanciesTest.php`.
**Не смотрели:** остальные открытые баги `docs/bugfix_plan.md` (вне скоупа задачи).
**Известные баги:** учтён `docs/bugfix_plan.md` (баг №2 закрыт; ошибка в ожидании сайдбара «6 на 6» подтверждена по БД и исправлена).

## Находки

Критичных, важных и замечаний по скоупу правки нет.

## Проверено и чисто
- **SQLi / ORM:** все 4 агрегации `VacancyResponseRepository` используют ORM D7 и единый `validFilter()` с константой `EXCLUDED_STATUS = 'SPAM'`; пользовательский ввод в фильтры/порядок не попадает.
- **Контракты и ссылки:** вызовов удалённого `getWeekCountIncludingSpam` в `www/local/`, `tests/` и `e2e/` не осталось (`StatService.php:60` обновлён).
- **Тесты и e2e:** Integration и e2e обновлены строго по реальным данным `seed.php` (`2 за неделю`, сайдбар `7 откликов на 6 вакансий`).
- **D7-флаги:** `declare(strict_types=1)` сохранён, ядро `www/bitrix/` не затронуто.

## Вердикт
**APPROVE** — можно передавать `docs-keeper` и на Гейт 3.
