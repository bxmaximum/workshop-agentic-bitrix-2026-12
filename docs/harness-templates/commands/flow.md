# `/flow` — конвейер «задача → проверенная ветка»

Запускает скилл `.agents/skills/flow/SKILL.md`:

`clarifier` (RO) → **Гейт 1** → `planner` → **Гейт 2** → `implementer` ⇄ `reviewer` (RO, до 3 кругов) → `docs-keeper` → **Гейт 3** → мердж делает человек.

Использование:
- Интерактивно: `/flow Баг №2 из docs/bugfix_plan.md` (по умолчанию `Гейты: человек`)
- Headless / ферма: `/flow Баг №3 из docs/bugfix_plan.md. Гейты: агент.`

При копировании в Cursor положи в `.cursor/commands/flow.md`, в Claude Code — в `.claude/commands/flow.md`.
В Codex вызывай напрямую по скиллу `.agents/skills/flow/SKILL.md`.
