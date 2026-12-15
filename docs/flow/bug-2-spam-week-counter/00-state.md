# State: bug-2-spam-week-counter

| Поле | Значение |
|---|---|
| Задача | Баг №2 из `docs/bugfix_plan.md`: исключить `SPAM` из недельного счётчика откликов |
| Стадия | Готово |
| Гейты | человек |
| База | `cp-18` (`main`) |
| Ветка | `fix/bug-2-spam-week-counter` (влито в эталонный тег `cp-19`) |
| Вариант | Б — единый критерий `validFilter()` в `VacancyResponseRepository` + переименование `getWeekCountIncludingSpam` → `getWeekValidCount` |

## Журнал решений
- 2026-12-17 20:15 — **Уточнение (`clarifier`):** подтвердил баг в `VacancyResponseRepository::getWeekCountIncludingSpam()` (`:87`, 3 вместо 2 у `senior-php-bitrix`). Через MCP `bitrix-stand` (`sql_select`) обнаружил ошибку в `docs/bugfix_plan.md`: за 7 дней в базе 6 `NEW` + 1 `VIEWED` + 1 `SPAM`, значит `getWeekSummary()` уже выдаёт правильные «7 откликов на 6 вакансий» (а не «6 на 6»).
- 2026-12-17 20:18 — **ГЕЙТ 1 (человек):** выбран Вариант Б (единый `validFilter()` в репозитории, чтобы ни один будущий счётчик не забыл про `SPAM`); тест сайдбара оставляем на 7 и исправляем реестр.
- 2026-12-17 20:21 — **ГЕЙТ 2 (человек):** план `02-plan.md` утверждён (TDD Integration → фикс → обновление e2e).
- 2026-12-17 20:26 — **Реализация (`implementer`):** красный тест → фикс → `tests/` (45 passed) и `e2e/` (67 passed) зелёные.
- 2026-12-17 20:29 — **Ревью (`reviewer`, круг 1):** критичных и важных 0, вердикт **APPROVE** (`03-review.md`).
- 2026-12-17 20:31 — **Целостность (`docs-keeper`):** обновлены `docs/bugfix_plan.md` (§2 п.4, §3) и `project-context/SKILL.md`.
- 2026-12-17 20:32 — **ГЕЙТ 3 (человек):** готово к мерджу (`cp-19`).
