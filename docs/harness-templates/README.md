# Настройки субагентов и MCP по харнессам

Главный принцип Agentic Bitrix 2.0: **логика, правила и инструменты лежат в одном нейтральном месте**, а у каждого харнесса свои только тонкие файлы-адаптеры.

## Что общее, а что своё

| Слой | Общее в репозитории | Codex | Claude Code | Cursor |
| --- | --- | --- | --- | --- |
| Правила | `AGENTS.md` | `AGENTS.md` | `CLAUDE.md` (ссылка на `AGENTS.md`) | `AGENTS.md`, `.cursor/rules/` |
| Скиллы | `.agents/skills/*/SKILL.md` | `.agents/skills/` | `.agents/skills/` или `.claude/skills/` | `.agents/skills/` или `.cursor/skills/` |
| MCP-код | `mcp/` + `mcp/run.sh` | `.codex/config.toml` (`[mcp_servers.*]`) | `.mcp.json` (JSON) | `.cursor/mcp.json` (JSON, `${workspaceFolder}`) |
| Субагенты | — (формат свой у каждого!) | `.codex/agents/*.toml` | `.claude/agents/*.md` | `.cursor/agents/*.md` (также читает `.claude/agents/`) |
| Read-only режим роли | — | `sandbox_mode = "read-only"` | `disallowedTools: Edit, Write, NotebookEdit` (или `tools:`) | `readonly: true` |
| Модель / effort | — | `model`, `model_reasoning_effort` | `model: inherit / sonnet / opus` | `model: inherit` |
| Предзагрузка скиллов | ссылки внутри промпта роли | в `developer_instructions` | поле `skills: [...]` во frontmatter | ссылки в теле `.md` |

## Почему роли держим тонкими

Не копируй чек-лист ревью в три файла субагентов (`.codex/agents/reviewer.toml`, `.claude/agents/reviewer.md`, `.cursor/agents/reviewer.md`) — через месяц они разойдутся. Чек-лист лежит **один раз** в `.agents/skills/bitrix-code-review/`, а тонкий файл субагента лишь задаёт роль, read-only ограничения и ссылку на этот скилл.

## Быстрое подключение на своём стенде

- **Codex:** уже работает из коробки — `.codex/config.toml` и 6 ролей в `.codex/agents/{analyzer,clarifier,planner,implementer,reviewer,docs-keeper}.toml` лежат в репозитории.
- **Claude Code:**
  ```bash
  cp mcp/configs/claude.mcp.json .mcp.json
  mkdir -p .claude/agents .claude/commands
  cp docs/harness-templates/claude-agents/*.md .claude/agents/
  cp docs/harness-templates/commands/*.md .claude/commands/
  ```
- **Cursor:**
  ```bash
  mkdir -p .cursor/agents .cursor/commands
  cp mcp/configs/cursor.mcp.json .cursor/mcp.json
  cp docs/harness-templates/cursor-agents/*.md .cursor/agents/
  cp docs/harness-templates/commands/*.md .cursor/commands/
  ```
  *(В Cursor достаточно положить агентов в `.claude/agents/` — он читает их напрямую, но шаблон с `readonly: true` даёт нативный read-only режим Cursor.)*
