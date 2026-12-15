# Спека: Баг №2 — исключение `SPAM` из недельного счётчика откликов

## 1. Постановка
Закрыть баг №2 из `docs/bugfix_plan.md`: на детальной странице вакансии недельный счётчик откликов включает записи со статусом `SPAM`, из-за чего у `senior-php-bitrix` выводится `2 отклика` и `3 за неделю`.

## 2. Факты кода и живой БД (MCP `bitrix-stand`)
- Код: `www/local/modules/ws.vacancies/lib/Internals/Repository/VacancyResponseRepository.php:87` — метод `getWeekCountIncludingSpam()` не фильтрует `!=STATUS => 'SPAM'`, вызывается в `StatService.php:60`.
- Код сайдбара: `VacancyResponseRepository::getWeekSummary()` (`:104`) уже содержит `'!=STATUS' => 'SPAM'`.
- Живая БД (`sql_select` после `php docs/legacy/seed.php`):
  - всего за 7 дней: `NEW = 6`, `VIEWED = 1`, `SPAM = 1` → **7 валидных откликов на 6 вакансий**;
  - `senior-php-bitrix` за 7 дней: `NEW = 1`, `VIEWED = 1`, `SPAM = 1` → **2 валидных** (сейчас отображается 3).
- **Расхождение с `docs/bugfix_plan.md`:** в §2 п.4 и §3 ошибочно ожидалось «6 откликов на 6 вакансий» в сайдбаре. Фактически 7 — правильное число без спама.

## 3. Решение Гейта 1
Выбран **Вариант Б**: вынести в `VacancyResponseRepository` константу `EXCLUDED_STATUS = 'SPAM'` и приватный `validFilter(array $extra = []): array`, перевести все 4 счётчика репозитория на него и заменить `getWeekCountIncludingSpam()` на `getWeekValidCount()`.

## 4. Критерии приёмки
- [x] `VacancyResponseRepository::getWeekValidCount($seniorId)` возвращает `2`.
- [x] `VacancyResponseRepository::getWeekSummary()` возвращает `['count' => 7, 'vacancies' => 6]`.
- [x] На странице `/vacancies/?CODE=senior-php-bitrix` выводится `2 отклика` и `2 за неделю`.
- [x] `tests/` (`Unit`, `Integration`, `Feature`) и `e2e/` проходят без ошибок.
- [x] В `docs/bugfix_plan.md` отмечено закрытие бага №2 и исправлено ошибочное ожидание «6 на 6» для сайдбара.
