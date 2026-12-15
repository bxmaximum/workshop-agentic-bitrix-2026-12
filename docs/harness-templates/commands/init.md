# `/init` — инициализация или актуализация проектного AI-слоя

Запускает скилл `.agents/skills/project-init/SKILL.md`:

1. Интервью с разработчиком (в главном чате, по `assets/interview.md`).
2. Автономный read-only анализ репозитория субагентом `analyzer`.
3. **Гейт 1:** согласование плана изменений (`AGENTS.md`, `.agents/skills/project-context/`, проектные скиллы).
4. **Гейт 2:** идемпотентная запись и просмотр `git diff`.

Использование: `/init` или `/init <краткое описание проекта>`.
При копировании в Cursor положи в `.cursor/commands/init.md`, в Claude Code — в `.claude/commands/init.md`.
В Codex вызывай напрямую: «Запусти `/init` по скиллу `project-init`».
