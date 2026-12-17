#!/usr/bin/env node
// Минимальный Telegram-бот фермы (Node 22+, ноль npm-зависимостей).
// Принимает задачи ТОЛЬКО от TELEGRAM_ALLOWED_USER_IDS, находит проект в Projects/registry.md,
// запускает bin/farm run <slug> <задача> и возвращает итог в тот же чат.
import { spawn } from 'node:child_process'
import { readFileSync, existsSync } from 'node:fs'
import { join, resolve, dirname } from 'node:path'
import { fileURLToPath } from 'node:url'

const FARM_ROOT = process.env.FARM_ROOT
  ? resolve(process.env.FARM_ROOT)
  : resolve(dirname(fileURLToPath(import.meta.url)), '..')

// Подгружаем config/farm.env, если запущены напрямую
const envFile = join(FARM_ROOT, 'config', 'farm.env')
if (existsSync(envFile)) {
  for (const line of readFileSync(envFile, 'utf8').split('\n')) {
    const trimmed = line.trim()
    if (!trimmed || trimmed.startsWith('#')) continue
    const idx = trimmed.indexOf('=')
    if (idx === -1) continue
    const k = trimmed.slice(0, idx).trim()
    let v = trimmed.slice(idx + 1).trim()
    if ((v.startsWith('"') && v.includes('"', 1)) || (v.startsWith("'") && v.includes("'", 1))) {
      const q = v[0]
      v = v.slice(1, v.indexOf(q, 1))
    } else {
      v = v.replace(/\s+#.*$/, '').trim()
    }
    if (!process.env[k]) process.env[k] = v
  }
}

const TOKEN = process.env.TELEGRAM_BOT_TOKEN || ''
const ALLOWED = new Set(
  (process.env.TELEGRAM_ALLOWED_USER_IDS || '')
    .split(',')
    .map(s => s.trim())
    .filter(Boolean)
)
const ENGINE = process.env.FARM_ENGINE || 'codex'
const WEB_PORT = process.env.FARM_WEB_PORT || '4420'
const REGISTRY = join(FARM_ROOT, 'Projects', 'registry.md')
const FARM_BIN = join(FARM_ROOT, 'bin', 'farm')
const RUNS_DIR = join(FARM_ROOT, 'runs')

const log = m => process.stderr.write(`[farm-bot] ${new Date().toISOString()} ${m}\n`)

if (!TOKEN) {
  log('TELEGRAM_BOT_TOKEN не задан — выход.')
  process.exit(1)
}
if (ALLOWED.size === 0) {
  log('TELEGRAM_ALLOWED_USER_IDS пуст — безопасность не позволяет принимать команды ото всех.')
  process.exit(1)
}

function readProjects() {
  if (!existsSync(REGISTRY)) return []
  const out = []
  for (const line of readFileSync(REGISTRY, 'utf8').split('\n')) {
    if (!/^\|/.test(line)) continue
    const c = line.split('|').slice(1, -1).map(s => s.trim())
    if (c.length < 4 || c[0] === 'Slug' || /^-+$/.test(c[0])) continue
    out.push({ slug: c[0], repo: c[1].replace(/`/g, ''), mode: c[2], status: c[3] })
  }
  return out
}

async function tg(method, body = {}) {
  const res = await fetch(`https://api.telegram.org/bot${TOKEN}/${method}`, {
    method: 'POST',
    headers: { 'content-type': 'application/json' },
    body: JSON.stringify(body),
    signal: AbortSignal.timeout(35_000),
  })
  const data = await res.json()
  if (!data.ok) throw new Error(`Telegram ${method}: ${data.description || res.status}`)
  return data.result
}

async function reply(chatId, text) {
  const chunk = String(text).slice(0, 3900)
  await tg('sendMessage', { chat_id: chatId, text: chunk })
}

function parseTaskMessage(text, projects) {
  const clean = text.trim()
  const cmdMatch = /^\/run\s+([a-z0-9_-]+)\s+([\s\S]+)$/i.exec(clean)
  if (cmdMatch) return { slug: cmdMatch[1], task: cmdMatch[2].trim() }

  // Естественный текст: «Запусти flow на баге №3 в agentic-12-26»
  for (const p of projects) {
    const re = new RegExp(`\\b${p.slug.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\b`, 'i')
    if (re.test(clean)) return { slug: p.slug, task: clean }
  }
  return null
}

function readRunResult(runId) {
  const outMd = join(RUNS_DIR, `${runId}.out.md`)
  if (existsSync(outMd)) return readFileSync(outMd, 'utf8').trim()
  const outJson = join(RUNS_DIR, `${runId}.json`)
  if (existsSync(outJson)) {
    try {
      const data = JSON.parse(readFileSync(outJson, 'utf8'))
      return typeof data.result === 'string' ? data.result.trim() : JSON.stringify(data).slice(0, 2000)
    } catch {
      return ''
    }
  }
  return ''
}

function readRunError(runId) {
  const errFile = join(RUNS_DIR, `${runId}.err`)
  if (!existsSync(errFile)) return ''
  return readFileSync(errFile, 'utf8').trim().slice(-1500)
}

async function handleMessage(msg) {
  const userId = String(msg.from?.id || '')
  const chatId = msg.chat?.id
  const text = (msg.text || '').trim()
  if (!chatId || !text) return

  if (!ALLOWED.has(userId)) {
    log(`Отклонено сообщение от неавторизованного user_id=${userId}`)
    return
  }

  const projects = readProjects()

  if (text === '/start' || text === '/help') {
    await reply(
      chatId,
      'Ферма Agentic Bitrix 2.0.\n' +
        'Команды:\n' +
        '• /projects — реестр проектов\n' +
        '• /run <slug> <задача> — запустить конвейер\n' +
        '• или напиши: «Запусти flow на баге №3 в agentic-12-26»'
    )
    return
  }

  if (text === '/projects') {
    const lines = projects.map(p => `• ${p.slug} (${p.mode}, ${p.status}) → ${p.repo}`)
    await reply(chatId, lines.length ? lines.join('\n') : 'Реестр пуст.')
    return
  }

  const parsed = parseTaskMessage(text, projects)
  if (!parsed) {
    await reply(
      chatId,
      'Не нашёл проект из реестра в сообщении. Укажи slug, например:\n/run agentic-12-26 Баг №3 из docs/bugfix_plan.md'
    )
    return
  }

  const proj = projects.find(p => p.slug === parsed.slug)
  if (!proj || proj.status !== 'ready') {
    await reply(chatId, `Проект «${parsed.slug}» не найден или не в статусе ready.`)
    return
  }

  await reply(
    chatId,
    `Принял: ${proj.slug} (${ENGINE}, режим ${proj.mode}).\nЗапускаю в фоне — следить: http://localhost:${WEB_PORT}`
  )

  const startedAt = Date.now()
  const child = spawn(FARM_BIN, ['run', proj.slug, parsed.task], {
    cwd: FARM_ROOT,
    env: { ...process.env, FARM_ROOT },
    stdio: ['ignore', 'pipe', 'pipe'],
  })

  let stdout = ''
  let stderr = ''
  child.stdout.on('data', d => { stdout += d.toString() })
  child.stderr.on('data', d => { stderr += d.toString() })

  child.on('close', async code => {
    const runId = stdout.trim().split('\n').pop() || ''
    const sec = Math.round((Date.now() - startedAt) / 1000)
    const summary = runId ? readRunResult(runId) : ''
    const runErr = runId ? readRunError(runId) : ''
    const header = code === 0
      ? `Готово: ${proj.slug} (${runId}, ${sec} с)`
      : `Ошибка (код ${code}): ${proj.slug} (${runId || 'без runId'}, ${sec} с)`
    const body = code === 0
      ? (summary || 'Готово. Подробности на канбан-доске.')
      : (runErr || summary || stderr.trim().slice(-1200) || 'Подробности на канбан-доске.')
    try {
      await reply(chatId, `${header}\n\n${body}`)
    } catch (e) {
      log(`Ошибка отправки ответа: ${e.message}`)
    }
  })
}

async function poll() {
  let offset = 0
  log(`Бот запущен (engine=${ENGINE}, allowlist=${ALLOWED.size} user)`)
  while (true) {
    try {
      const updates = await tg('getUpdates', { offset, timeout: 25, allowed_updates: ['message'] })
      for (const u of updates) {
        offset = u.update_id + 1
        if (u.message) handleMessage(u.message).catch(e => log(`handleMessage: ${e.message}`))
      }
    } catch (e) {
      const detail = e?.cause?.message || e?.message || String(e)
      log(`poll error: ${detail}`)
      await new Promise(r => setTimeout(r, 3000))
    }
  }
}

poll()
