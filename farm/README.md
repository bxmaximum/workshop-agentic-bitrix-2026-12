# `farm/` — кросс-харнесс автоферма агентов (Agentic Bitrix 2.0)

Минимальная автономная ферма без npm-зависимостей (чистый **Node 22+** и **bash**): принимает задачу из Telegram, находит проект в `Projects/registry.md`, запускает headless-агента (**`codex exec`** или **`claude -p`**) в репозитории проекта по конвейеру `/flow` (`Гейты: агент`) и присылает итог в Telegram + показывает живую **Канбан-доску по 6 стадиям `/flow`** (`Уточнение → План → Реализация → Ревью → Целостность → Готово`) на `http://localhost:4420` по SSE.

```text
Телефон (Telegram) ──▶ farm/bot/telegram.mjs (allowlist, Long Polling)
                              │
                              ├─ Projects/registry.md      slug → repo, flow/manual, ready
                              ├─ farm/bin/farm run …       codex exec / claude -p (без IDE)
                              └─ farm/runs/<id>.out.md     итог и логи ──▶ farm/web/server.mjs (:4420)
```

## Почему отдельный бот лучше плагина внутри агента

1. **Работает с любым движком (`FARM_ENGINE=codex|claude`)** — не привязана к одному вендору.
2. **Нет конфликта Telegram-поллера:** открытая локальная сессия или вложенный агент не перехватывают поллер у бота.
3. **Ноль лишних токенов в простое:** бот — обычный Node-процесс; LLM тратит токены только на реальный запуск `bin/farm run`.

## Запуск за 5 минут

1. Нужны **Node 22+** и залогиненный **`codex`** (или **`claude`**).
2. Создай бота в `@BotFather`, узнай свой numeric `user_id` (например, `@userinfobot`).
3. Скопируй конфиг и выставь права `600`:
   ```bash
   cp farm/config/farm.env.example farm/config/farm.env
   chmod 600 farm/config/farm.env
   # Заполни TELEGRAM_BOT_TOKEN и TELEGRAM_ALLOWED_USER_IDS
   ```
4. Проверь готовность и запусти:
   ```bash
   farm/bin/farm doctor
   farm/bin/farm up
   ```
5. Открой веб-панель `http://localhost:4420` и напиши боту:
   > `Запусти flow на баге №3 в agentic-12-26`

## Безопасность в headless-режиме

- **Строгий allowlist:** если `TELEGRAM_ALLOWED_USER_IDS` пуст, бот не стартует; сообщения чужих пользователей отбрасываются.
- **Секреты вне Git:** `farm/config/farm.env` в `.gitignore`, права `600`.
- **Никакого `git push` и деплоя:** в `codex exec` включён `--approve-for-me` (включает песочницу `workspace-write` автоматически), в `claude -p` — `--disallowedTools` на `git push`, `ssh`, `scp`, `git reset --hard`, `sudo`, `rm -rf`. Ветку мерджит и пушит только человек.
- **Защита от гонки:** lock-файл на `slug` не даёт двум прогонам драться в одном каталоге. Для параллельных задач включи `FARM_USE_WORKTREE=1` (`--worktree`).

## Проверка без траты токенов (dry-run)

```bash
FARM_DRY_RUN=1 farm/bin/farm run agentic-12-26 "Баг №3: похожие вакансии"
```
