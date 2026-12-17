#!/usr/bin/env node
// Веб-панель фермы — живая Канбан-доска по стадиям /flow (Node 22+, ноль npm-зависимостей).
// Следит по SSE за farm/runs/ и docs/flow/*/00-state.md всех проектов из Projects/registry.md.
// Поддерживает оба движка: codex exec (.jsonl + .out.md) и claude -p (.json).
import http from 'node:http'
import { readFileSync, readdirSync, existsSync, statSync, watch } from 'node:fs'
import { join, resolve, dirname } from 'node:path'
import { fileURLToPath } from 'node:url'
import { homedir } from 'node:os'

const FARM_ROOT = process.env.FARM_ROOT
  ? resolve(process.env.FARM_ROOT)
  : resolve(dirname(fileURLToPath(import.meta.url)), '..')
const PORT = Number(process.env.FARM_WEB_PORT || 4420)
const RUNS = join(FARM_ROOT, 'runs')
const REGISTRY = join(FARM_ROOT, 'Projects', 'registry.md')
const log = m => process.stderr.write(`[farm-web] ${m}\n`)

const COLUMNS = [
  { id: 'clarifier',   step: '01', title: 'Уточнение',   role: 'clarifier · RO',    accent: '#6483FF', hint: 'факты кода и MCP БД' },
  { id: 'planner',     step: '02', title: 'План',        role: 'planner · спека',   accent: '#A176FF', hint: 'ветка, 01-task, 02-plan' },
  { id: 'implementer', step: '03', title: 'Реализация',  role: 'implementer · TDD', accent: '#FFB34E', hint: 'красный тест → фикс' },
  { id: 'reviewer',    step: '04', title: 'Ревью',       role: 'reviewer · RO',     accent: '#F472B6', hint: 'чеклист ⇄ правки' },
  { id: 'docs',        step: '05', title: 'Целостность', role: 'docs-keeper',       accent: '#38BDF8', hint: 'доки и project-context' },
  { id: 'done',        step: '06', title: 'Готово',      role: 'гейт 3 · ветка',    accent: '#35C98A', hint: 'готово к мерджу' },
]

function resolveRepoPath(raw) {
  let p = String(raw || '').trim().replace(/^`|`$/g, '')
  if (!p) return ''
  if (p.startsWith('~/')) p = join(homedir(), p.slice(2))
  return p.startsWith('/') ? resolve(p) : resolve(FARM_ROOT, p)
}

function projects() {
  if (!existsSync(REGISTRY)) return []
  const out = []
  for (const line of readFileSync(REGISTRY, 'utf8').split('\n')) {
    if (!/^\|/.test(line)) continue
    const c = line.split('|').slice(1, -1).map(s => s.trim())
    if (c.length < 4 || c[0] === 'Slug' || /^-+$/.test(c[0])) continue
    const repoRaw = c[1].replace(/`/g, '')
    out.push({
      slug: c[0],
      repo: repoRaw,
      repoAbs: resolveRepoPath(repoRaw),
      mode: c[2],
      status: c[3],
      notes: c[4] ?? '',
    })
  }
  return out
}

function readJson(p) { try { return JSON.parse(readFileSync(p, 'utf8')) } catch { return null } }
function readText(p) { try { return readFileSync(p, 'utf8') } catch { return '' } }
function tail(p, n) {
  try { return readFileSync(p, 'utf8').split('\n').slice(-n).join('\n').trim() } catch { return '' }
}

function mapStageToColumn(raw) {
  const s = String(raw || '').toLowerCase()
  if (!s) return 'clarifier'
  if (/готов|завершен|финал|\bdone\b|finished|completed|merged/.test(s)) return 'done'
  if (/целостност|docs-keeper|docs_keeper|документац|\bдоки\b/.test(s)) return 'docs'
  if (/ревью|review/.test(s)) return 'reviewer'
  if (/реализац|implement|правк|фикс|разработ|код/.test(s)) return 'implementer'
  if (/план|спек|plan|spec/.test(s)) return 'planner'
  return 'clarifier'
}

function cleanMd(s) {
  return String(s || '')
    .replace(/\*\*(.+?)\*\*/g, '$1')
    .replace(/`([^`]+)`/g, '$1')
    .trim()
}

function parseFlowStateFile(statePath, projectSlug, flowSlug) {
  const text = readText(statePath)
  if (!text) return null
  const lines = text.split('\n')
  const fields = {}
  let heading = ''
  let inJournal = false
  const journal = []

  for (let i = 0; i < lines.length; i++) {
    const line = lines[i].trim()
    if (!heading && /^#\s+/.test(line)) {
      heading = cleanMd(line.replace(/^#\s+/, '').replace(/^(State|Состояние):\s*/i, ''))
    }
    if (/^\|/.test(line)) {
      const cols = line.split('|').slice(1, -1).map(s => s.trim())
      if (cols.length >= 2 && !/^-+$/.test(cols[0]) && cols[0] !== 'Поле' && cols[0] !== 'Артефакт' && cols[0] !== 'Тема') {
        fields[cols[0].toLowerCase()] = cols[1]
      }
    }
    if (/^##\s+/.test(line)) {
      inJournal = /журнал|проверено/i.test(line)
      continue
    }
    if (inJournal && /^[-*]\s+/.test(line)) {
      journal.push(cleanMd(line.replace(/^[-*]\s+/, '')))
    }
  }

  // Извлекаем стадию из таблицы или из заголовка / абзаца (поддержка старых 00-state.md)
  let stageRaw = fields['стадия'] || ''
  if (!stageRaw) {
    const inline = /^Стадия:\s*(.+)$/im.exec(text)
    if (inline) stageRaw = inline[1]
  }
  if (!stageRaw) {
    const sec = /^##\s*Стадия\s*\n+([^\n]+)/im.exec(text)
    if (sec) stageRaw = sec[1]
  }
  stageRaw = cleanMd(stageRaw).split(/[—–]/)[0].trim()
  if (stageRaw.length > 48) stageRaw = stageRaw.slice(0, 48).trim()

  const column = mapStageToColumn(stageRaw)
  const dir = dirname(statePath)
  const artifacts = existsSync(dir)
    ? readdirSync(dir).filter(f => f.endsWith('.md')).sort()
    : ['00-state.md']
  const stat = statSync(statePath)
  const task = cleanMd(fields['задача'] || heading || flowSlug)
  const branch = cleanMd(fields['ветка'] || '')
  const gates = cleanMd(fields['гейты'] || '')
  const variant = cleanMd(fields['вариант'] || '')

  return {
    id: `flow:${projectSlug}:${flowSlug}`,
    source: 'flow',
    flowSlug,
    projectSlug,
    title: task,
    column,
    stageLabel: stageRaw || COLUMNS.find(c => c.id === column)?.title || 'Уточнение',
    branch,
    gates,
    variant,
    journal,
    artifacts,
    updatedMs: stat.mtimeMs,
    updated: new Date(stat.mtimeMs).toISOString(),
    statePath,
  }
}

function scanProjectFlows(projs) {
  const out = []
  for (const p of projs) {
    if (!p.repoAbs) continue
    const flowDir = join(p.repoAbs, 'docs', 'flow')
    if (!existsSync(flowDir)) continue
    let entries = []
    try { entries = readdirSync(flowDir, { withFileTypes: true }) } catch { continue }
    for (const ent of entries) {
      if (!ent.isDirectory()) continue
      const statePath = join(flowDir, ent.name, '00-state.md')
      if (!existsSync(statePath)) continue
      const parsed = parseFlowStateFile(statePath, p.slug, ent.name)
      if (parsed) out.push({ ...parsed, repoAbs: p.repoAbs })
    }
  }
  return out
}

function inspectCodexJsonl(jsonlPath) {
  if (!existsSync(jsonlPath)) return { stage: null, stageLabel: '', activity: '', flowSlug: '', events: 0, logLines: [] }
  const raw = readText(jsonlPath)
  if (!raw) return { stage: null, stageLabel: '', activity: '', flowSlug: '', events: 0, logLines: [] }

  let stage = null
  let stageLabel = ''
  let activity = ''
  let flowSlug = ''
  let events = 0
  const logLines = []

  const detectStage = (text) => {
    const s = String(text || '')
    const slugMatch = /docs\/flow\/([a-z0-9][a-z0-9_-]*)/i.exec(s)
    if (slugMatch && slugMatch[1] !== 'slug') flowSlug = slugMatch[1]

    if (/\bdocs-keeper\b|стадия[^.\n]{0,20}целостност/i.test(s)) {
      stage = 'docs'; stageLabel = 'Целостность (docs-keeper)'
    } else if (/\breviewer\b|03-review\.md|bitrix-code-review|стадия[^.\n]{0,20}ревью/i.test(s)) {
      stage = 'reviewer'; stageLabel = 'Ревью (reviewer)'
    } else if (/\bimplementer\b|composer test|vendor\/bin\/pest|стадия[^.\n]{0,20}реализац/i.test(s)) {
      stage = 'implementer'; stageLabel = 'Реализация (implementer)'
    } else if (/\bplanner\b|01-task\.md|02-plan\.md|git checkout -b|git switch -c|стадия[^.\n]{0,20}план/i.test(s)) {
      stage = 'planner'; stageLabel = 'План (planner)'
    } else if (/\bclarifier\b|bitrix-stand|sql_select|стадия[^.\n]{0,20}уточнен/i.test(s)) {
      stage = 'clarifier'; stageLabel = 'Уточнение (clarifier)'
    }
  }

  for (const line of raw.split('\n')) {
    const trimmed = line.trim()
    if (!trimmed || !trimmed.startsWith('{')) continue
    let ev
    try { ev = JSON.parse(trimmed) } catch { continue }
    events++

    const item = ev.item || ev.payload || ev
    const itemType = item?.type || ev.type || ''

    if (itemType === 'command_execution' && item.command) {
      const cmd = String(item.command).replace(/\s+/g, ' ').trim()
      activity = `bash: ${cmd.slice(0, 90)}`
      detectStage(cmd)
      if (ev.type === 'item.completed' || ev.type === 'item.started') logLines.push(`$ ${cmd.slice(0, 140)}`)
    } else if (itemType === 'mcp_tool_call') {
      const label = [item.server, item.tool || item.name].filter(Boolean).join(':')
      activity = `MCP ${label || 'tool'}`
      detectStage(label + ' ' + JSON.stringify(item.arguments || ''))
      logLines.push(`MCP ${label}`)
    } else if (itemType === 'file_change' && Array.isArray(item.changes)) {
      const paths = item.changes.map(c => c.path).filter(Boolean)
      if (paths.length) {
        const last = paths[paths.length - 1]
        activity = `файл: ${last.replace(/^.*\/agentic-12-26\.bitrix\//, '')}`
        detectStage(paths.join(' '))
        if (/www\/|tests\//.test(last)) {
          stage = 'implementer'
          if (!stageLabel) stageLabel = 'Реализация'
        }
        logLines.push(`edit ${last.slice(-80)}`)
      }
    } else if (/collab|subagent|spawn_agent/i.test(itemType) || item?.agent_type || item?.receiver_thread_id) {
      const role = item.agent_type || item.role || item.name || item.tool || 'subagent'
      activity = `субагент: ${role}`
      detectStage(JSON.stringify(item))
      logLines.push(`agent → ${role}`)
    } else if (itemType === 'agent_message' && item.text) {
      const firstLine = cleanMd(String(item.text).split('\n').find(l => l.trim()) || '')
      if (firstLine) {
        activity = firstLine.slice(0, 100)
        detectStage(item.text)
        logLines.push(`msg: ${firstLine.slice(0, 140)}`)
      }
    } else if (itemType === 'reasoning' && item.text) {
      const firstLine = cleanMd(String(item.text).split('\n').find(l => l.trim()) || '')
      if (firstLine && !activity) activity = firstLine.slice(0, 90)
      detectStage(item.text)
    }
  }

  return {
    stage,
    stageLabel,
    activity,
    flowSlug,
    events,
    logLines: logLines.slice(-18),
  }
}

// Встроенные безопасные демо-карточки (в памяти, без git и без токенов)
const demoCards = new Map()
const demoTimers = new Set()

function clearDemos() {
  for (const t of demoTimers) clearTimeout(t)
  demoTimers.clear()
  demoCards.clear()
  broadcastChange()
}

function startDemoRun() {
  const id = `demo-${Date.now().toString().slice(-6)}`
  const startedMs = Date.now()
  const steps = [
    {
      delay: 0,
      column: 'clarifier',
      stageLabel: 'Уточнение · clarifier',
      activity: 'MCP bitrix-stand → sql_select по b_iblock_element + чтение VacancyRepository.php',
      journal: 'Уточнение (clarifier · RO): воспроизвёл баг — getSimilar() не исключает ID текущей вакансии.',
      branch: '',
      done: false,
    },
    {
      delay: 2500,
      column: 'planner',
      stageLabel: 'План · planner',
      activity: 'создаёт ветку fix/bug-3-similar-vacancies, 01-task.md и 02-plan.md',
      journal: 'ГЕЙТ 1–2 (агент): ветка fix/bug-3-similar-vacancies, план TDD утверждён (1 Integration-тест + фикс фильтра != ID).',
      branch: 'fix/bug-3-similar-vacancies',
      done: false,
    },
    {
      delay: 5200,
      column: 'implementer',
      stageLabel: 'Реализация · TDD',
      activity: 'bash: cd tests && composer test → красный тест → правка фильтра → 46/46 зелёные',
      journal: 'Реализация (implementer): красный тест подтвердил баг, добавлен != ID в VacancyRepository::getSimilar(), tests/ 46 passed.',
      branch: 'fix/bug-3-similar-vacancies',
      done: false,
    },
    {
      delay: 8000,
      column: 'reviewer',
      stageLabel: 'Ревью · круг 1',
      activity: 'reviewer · RO проверяет diff по чеклисту bitrix-code-review',
      journal: 'Ревью (reviewer, круг 1): 1 важное замечание — не проверен кейс, когда похожих вакансий меньше лимита (пустой ID <= 0).',
      branch: 'fix/bug-3-similar-vacancies',
      done: false,
    },
    {
      delay: 10800,
      column: 'implementer',
      stageLabel: 'Реализация · правка',
      activity: 'implementer закрывает замечание ревьюера и прогоняет tests/ + e2e/',
      journal: 'Правка по ревью (implementer): добавлена валидация excludeId > 0 и граничный Unit-тест, 47 tests и 67 e2e зелёные.',
      branch: 'fix/bug-3-similar-vacancies',
      done: false,
    },
    {
      delay: 13400,
      column: 'reviewer',
      stageLabel: 'Ревью · круг 2',
      activity: 'reviewer · RO повторно проверяет diff → вердикт APPROVE',
      journal: 'Ревью (reviewer, круг 2): критичных 0, важных 0 → вердикт APPROVE (03-review.md).',
      branch: 'fix/bug-3-similar-vacancies',
      done: false,
    },
    {
      delay: 15800,
      column: 'docs',
      stageLabel: 'Целостность · docs-keeper',
      activity: 'обновляет docs/bugfix_plan.md и .agents/skills/project-context/SKILL.md',
      journal: 'Целостность (docs-keeper): Баг №3 отмечен закрытым в docs/bugfix_plan.md, счётчик тестов обновлён.',
      branch: 'fix/bug-3-similar-vacancies',
      done: false,
    },
    {
      delay: 18200,
      column: 'done',
      stageLabel: 'Готово · Гейт 3',
      activity: 'Ветка fix/bug-3-similar-vacancies готова к мерджу (без git push)',
      journal: 'ГЕЙТ 3 (агент): ветка готова к проверке человеком; 47 tests · 67 e2e зелёные.',
      branch: 'fix/bug-3-similar-vacancies',
      done: true,
    },
  ]

  const card = {
    id,
    run: id,
    source: 'demo',
    slug: 'agentic-12-26',
    flowSlug: 'bug-3-similar-vacancies',
    engine: 'codex',
    mode: 'flow',
    model: 'demo-sim',
    effort: 'high',
    worktree: false,
    title: 'Баг №3 из docs/bugfix_plan.md: исключить текущую вакансию из блока «Похожие вакансии»',
    column: 'clarifier',
    stageLabel: 'Уточнение · clarifier',
    status: 'running',
    running: true,
    exit: null,
    started: new Date(startedMs).toISOString(),
    startedMs,
    duration_s: 0,
    branch: '',
    gates: 'агент (демо)',
    variant: 'Б — фильтр != ID в VacancyRepository::getSimilar()',
    activity: steps[0].activity,
    journal: [],
    artifacts: ['00-state.md', '01-task.md', '02-plan.md', '03-review.md'],
    events: 0,
    result: '',
    err_tail: '',
    logLines: [],
  }
  demoCards.set(id, card)

  for (let i = 0; i < steps.length; i++) {
    const st = steps[i]
    const t = setTimeout(() => {
      const c = demoCards.get(id)
      if (!c) return
      const nowStr = new Date().toTimeString().slice(0, 8)
      c.column = st.column
      c.stageLabel = st.stageLabel
      c.activity = st.activity
      c.branch = st.branch
      c.events = (i + 1) * 4
      c.journal = [...c.journal, `${nowStr} — ${st.journal}`]
      c.logLines = [...c.logLines, `[${nowStr}] ${st.stageLabel}: ${st.activity}`]
      c.duration_s = Math.round((Date.now() - startedMs) / 1000)
      if (st.done) {
        c.running = false
        c.status = 'done'
        c.exit = 0
        c.result = [
          'Ветка: fix/bug-3-similar-vacancies (без git push)',
          'Коммиты:',
          '  a1b2c3d test(vacancies): failing integration test for bug #3',
          '  d4e5f6g fix(vacancies): exclude current vacancy from similar list',
          '  9876abc docs(flow): mark bug #3 resolved after review round 2',
          'Проверки: tests/ 47 passed · e2e/ 67 passed · reviewer APPROVE (круг 2).',
        ].join('\n')
      }
      broadcastChange()
    }, st.delay)
    demoTimers.add(t)
  }

  return id
}

function buildState() {
  const projs = projects()
  const flowItems = scanProjectFlows(projs)
  const claimedFlowIds = new Set()
  const cards = []

  // 1. Запуски из farm/runs/
  if (existsSync(RUNS)) {
    for (const f of readdirSync(RUNS)) {
      if (!f.endsWith('.meta.json')) continue
      const run = f.slice(0, -'.meta.json'.length)
      const meta = readJson(join(RUNS, f)) ?? { run }
      const exitFile = join(RUNS, run + '.exit')
      const finished = existsSync(exitFile)
      const exit = finished ? Number(readText(exitFile).trim()) : null
      const outMdPath = join(RUNS, run + '.out.md')
      const jsonRes = readJson(join(RUNS, run + '.json'))
      const resultText = existsSync(outMdPath)
        ? readText(outMdPath).trim()
        : (typeof jsonRes?.result === 'string' ? jsonRes.result.trim() : (jsonRes ? JSON.stringify(jsonRes).slice(0, 2000) : ''))
      const startedMs = meta.started ? new Date(meta.started).getTime() : statSync(join(RUNS, f)).mtimeMs
      const endMs = finished ? statSync(exitFile).mtimeMs : Date.now()
      const isErr = finished && (exit !== 0 || Boolean(jsonRes?.is_error))

      const jsonlInfo = inspectCodexJsonl(join(RUNS, run + '.jsonl'))

      // Связываем прогон с docs/flow/<slug>/00-state.md (по упоминанию slug или по mtime во время прогона)
      const repoAbs = resolveRepoPath(meta.repo || '')
      let matchedFlow = null
      const slugFromText = jsonlInfo.flowSlug
        || (/docs\/flow\/([a-z0-9][a-z0-9_-]*)/i.exec(resultText)?.[1] || '')
      if (slugFromText) {
        matchedFlow = flowItems.find(fl => fl.flowSlug === slugFromText && (!repoAbs || fl.repoAbs === repoAbs))
      }
      if (!matchedFlow) {
        const candidates = flowItems
          .filter(fl => (!repoAbs || fl.repoAbs === repoAbs) && fl.updatedMs >= startedMs - 5000 && fl.updatedMs <= endMs + 15000)
          .sort((a, b) => b.updatedMs - a.updatedMs)
        matchedFlow = candidates[0] || null
      }
      if (matchedFlow) claimedFlowIds.add(matchedFlow.id)

      // Опциональный явный файл стадии farm/runs/<run>.stage
      const explicitStage = readText(join(RUNS, run + '.stage')).trim()

      // Приоритет определения колонки: явный .stage → 00-state.md → JSONL → финал exit=0
      let column = 'clarifier'
      let stageLabel = !finished ? 'Старт · ожидание' : (isErr ? `Ошибка (код ${exit})` : 'Готово')

      if (explicitStage) {
        column = mapStageToColumn(explicitStage)
        stageLabel = explicitStage
      } else if (matchedFlow) {
        column = matchedFlow.column
        stageLabel = matchedFlow.stageLabel
      } else if (jsonlInfo.stage) {
        column = jsonlInfo.stage
        stageLabel = jsonlInfo.stageLabel || COLUMNS.find(c => c.id === column)?.title || column
      }

      if (finished && !isErr) {
        column = 'done'
        stageLabel = matchedFlow?.stageLabel || 'Готово'
      }

      const status = !finished ? 'running' : (isErr ? 'error' : 'done')

      cards.push({
        id: `run:${run}`,
        run,
        source: matchedFlow ? 'run+flow' : 'run',
        slug: meta.slug ?? run.replace(/-\d{10}$/, ''),
        flowSlug: matchedFlow?.flowSlug || slugFromText || '',
        engine: meta.engine ?? 'codex',
        mode: meta.mode ?? '',
        model: meta.model ?? '',
        effort: meta.effort ?? '',
        worktree: Boolean(meta.worktree),
        title: meta.task || matchedFlow?.title || run,
        column,
        stageLabel,
        status,
        running: !finished,
        exit,
        started: meta.started ?? new Date(startedMs).toISOString(),
        startedMs,
        duration_s: Math.max(0, Math.round((endMs - startedMs) / 1000)),
        cost_usd: jsonRes?.total_cost_usd ?? null,
        turns: jsonRes?.num_turns ?? null,
        branch: matchedFlow?.branch || '',
        gates: matchedFlow?.gates || (meta.mode === 'flow' ? 'агент' : ''),
        variant: matchedFlow?.variant || '',
        activity: jsonlInfo.activity || (isErr ? tail(join(RUNS, run + '.err'), 2) : ''),
        journal: matchedFlow?.journal || [],
        artifacts: matchedFlow?.artifacts || [],
        events: jsonlInfo.events,
        result: resultText,
        err_tail: tail(join(RUNS, run + '.err'), 25),
        logLines: jsonlInfo.logLines,
      })
    }
  }

  // 2. Карточки напрямую из docs/flow/*/00-state.md (история + живые ручные запуски /flow из IDE)
  for (const fl of flowItems) {
    if (claimedFlowIds.has(fl.id)) continue
    const isActive = fl.column !== 'done'
    cards.push({
      id: fl.id,
      run: '',
      source: 'flow',
      slug: fl.projectSlug,
      flowSlug: fl.flowSlug,
      engine: 'flow',
      mode: 'flow',
      model: '00-state.md',
      effort: '',
      worktree: false,
      title: fl.title,
      column: fl.column,
      stageLabel: fl.stageLabel,
      status: isActive ? 'running' : 'done',
      running: isActive,
      exit: isActive ? null : 0,
      started: fl.updated,
      startedMs: fl.updatedMs,
      duration_s: null,
      cost_usd: null,
      turns: null,
      branch: fl.branch,
      gates: fl.gates,
      variant: fl.variant,
      activity: fl.journal.length ? fl.journal[fl.journal.length - 1] : `docs/flow/${fl.flowSlug}/00-state.md`,
      journal: fl.journal,
      artifacts: fl.artifacts,
      events: fl.journal.length,
      result: '',
      err_tail: '',
      logLines: fl.journal,
    })
  }

  // 3. Активные демо-карточки (если запущен «▶ Демо-прогон»)
  for (const dc of demoCards.values()) {
    const copy = { ...dc }
    if (copy.running) copy.duration_s = Math.max(0, Math.round((Date.now() - copy.startedMs) / 1000))
    cards.push(copy)
  }

  cards.sort((a, b) => {
    if (a.running !== b.running) return a.running ? -1 : 1
    return (b.startedMs || 0) - (a.startedMs || 0)
  })

  return {
    root: FARM_ROOT,
    now: new Date().toISOString(),
    columns: COLUMNS,
    projects: projs.map(({ repoAbs, ...rest }) => rest),
    cards: cards.slice(0, 60),
    hasDemo: demoCards.size > 0,
  }
}

const sse = new Set()
let changeTimer = null
function broadcastChange() {
  clearTimeout(changeTimer)
  changeTimer = setTimeout(() => {
    for (const r of sse) {
      try { r.write('event: change\ndata: {}\n\n') } catch {}
    }
  }, 180)
}

const watchers = new Map()
function safeWatch(p, recursive = false) {
  if (!p || watchers.has(p) || !existsSync(p)) return
  try {
    const w = watch(p, { recursive }, () => broadcastChange())
    w.on('error', () => { watchers.delete(p) })
    watchers.set(p, w)
  } catch (e) {
    log(`watch ${p}: ${e.message}`)
  }
}

function attachProjectWatchers() {
  safeWatch(RUNS, false)
  safeWatch(join(FARM_ROOT, 'Projects'), false)
  for (const p of projects()) {
    if (!p.repoAbs) continue
    const flowDir = join(p.repoAbs, 'docs', 'flow')
    const docsDir = join(p.repoAbs, 'docs')
    if (existsSync(flowDir)) safeWatch(flowDir, true)
    else if (existsSync(docsDir)) safeWatch(docsDir, false)
  }
}
attachProjectWatchers()
// Периодически подхватываем новые docs/flow, если папка появилась после старта
setInterval(attachProjectWatchers, 10_000)

const server = http.createServer((req, res) => {
  const url = new URL(req.url, 'http://localhost')
  const json = (o, code = 200) => {
    res.writeHead(code, { 'content-type': 'application/json; charset=utf-8' })
    res.end(JSON.stringify(o))
  }
  if (url.pathname === '/') {
    res.writeHead(200, { 'content-type': 'text/html; charset=utf-8' })
    return res.end(PAGE)
  }
  if (url.pathname === '/api/state') {
    return json(buildState())
  }
  if (url.pathname === '/api/demo' && req.method === 'POST') {
    const id = startDemoRun()
    broadcastChange()
    return json({ ok: true, id })
  }
  if (url.pathname === '/api/demo/clear' && req.method === 'POST') {
    clearDemos()
    return json({ ok: true })
  }
  if (url.pathname === '/events') {
    res.writeHead(200, {
      'content-type': 'text/event-stream',
      'cache-control': 'no-cache',
      connection: 'keep-alive',
    })
    res.write('event: hello\ndata: {}\n\n')
    sse.add(res)
    req.on('close', () => sse.delete(res))
    return
  }
  const m = /^\/runs\/([A-Za-z0-9_.-]+)\.(err|json|jsonl|out\.md|stage)$/.exec(url.pathname)
  if (m) {
    const p = join(RUNS, `${m[1]}.${m[2]}`)
    if (!existsSync(p)) return json({ error: 'нет файла' }, 404)
    res.writeHead(200, { 'content-type': 'text/plain; charset=utf-8' })
    return res.end(readFileSync(p, 'utf8'))
  }
  json({ error: 'not found' }, 404)
})

server.listen(PORT, '127.0.0.1', () => log(`http://localhost:${PORT} · ${FARM_ROOT}`))

const PAGE = `<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Agentic Bitrix 2.0 · /flow Kanban</title>
<style>
:root{
  --bg:#090C12;--bg2:#0F1420;--card:#141B29;--card-hover:#192235;
  --line:#243045;--line-soft:#1B2436;--text:#EEF2F9;--muted:#95A2B8;--dim:#6B778D;
  --accent:#6483FF;--purple:#A176FF;--green:#35C98A;--amber:#FFB34E;--red:#F06B6B;--pink:#F472B6;--sky:#38BDF8;
}
*{box-sizing:border-box}
html,body{height:100%}
body{margin:0;background:var(--bg);color:var(--text);font:14px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,Arial,sans-serif;display:flex;flex-direction:column}
.mono{font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,monospace}

header{display:flex;align-items:center;gap:14px;padding:14px 22px;background:var(--bg2);border-bottom:1px solid var(--line);flex-wrap:wrap}
.brand{display:flex;align-items:center;gap:10px}
.live-dot{width:10px;height:10px;border-radius:50%;background:var(--green);box-shadow:0 0 0 0 rgba(53,201,138,.7);animation:pulse 2.2s infinite}
.live-dot.off{background:var(--red);animation:none}
@keyframes pulse{0%{box-shadow:0 0 0 0 rgba(53,201,138,.65)}70%{box-shadow:0 0 0 9px rgba(53,201,138,0)}100%{box-shadow:0 0 0 0 rgba(53,201,138,0)}}
header h1{font-size:14px;margin:0;letter-spacing:1.8px;color:var(--text)}
header h1 span{color:var(--accent)}
.proj-bar{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.proj-chip{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;background:#111726;border:1px solid var(--line);font-size:12px;color:var(--muted)}
.proj-chip b{color:var(--text);font-weight:600}
.proj-chip .st{width:7px;height:7px;border-radius:50%;background:var(--green)}
.proj-chip .st.draft{background:var(--amber)}
.actions{margin-left:auto;display:flex;align-items:center;gap:8px}
.btn{cursor:pointer;border:1px solid var(--line);background:#151D2E;color:var(--text);padding:6px 12px;border-radius:8px;font:12px/1.2 inherit;font-weight:600;transition:.15s}
.btn:hover{border-color:var(--accent);background:#1B2640}
.btn.primary{background:linear-gradient(135deg,#4F6BFF,#7A5CFF);border-color:transparent;color:#fff}
.btn.primary:hover{filter:brightness(1.1)}
.btn.danger{color:var(--red);border-color:rgba(240,107,107,.35)}
.btn.danger:hover{border-color:var(--red);background:rgba(240,107,107,.1)}
.stats{font-size:12px;color:var(--muted);padding-right:4px}

.toast-wrap{position:fixed;bottom:18px;right:20px;display:flex;flex-direction:column;gap:8px;z-index:60;pointer-events:none}
.toast{background:#162035;border:1px solid var(--accent);color:var(--text);padding:9px 14px;border-radius:10px;font-size:12px;box-shadow:0 10px 30px rgba(0,0,0,.45);animation:slideIn .25s ease}
@keyframes slideIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}

main{flex:1;overflow-x:auto;padding:18px 20px 24px;display:flex;flex-direction:column;gap:14px}
.board{display:grid;grid-template-columns:repeat(6,minmax(225px,1fr));gap:14px;flex:1;align-items:start}

.col{background:var(--bg2);border:1px solid var(--line-soft);border-radius:12px;display:flex;flex-direction:column;min-height:calc(100vh - 120px);transition:border-color .3s,box-shadow .3s}
.col.flash{border-color:var(--col-accent);box-shadow:0 0 0 1px var(--col-accent),0 0 26px rgba(100,131,255,.16)}
.col-head{padding:12px 13px 10px;border-bottom:1px solid var(--line-soft);border-top:3px solid var(--col-accent);border-radius:12px 12px 0 0}
.col-top{display:flex;align-items:center;gap:8px}
.col-step{font-size:11px;font-weight:700;color:var(--col-accent);opacity:.95}
.col-title{font-size:14px;font-weight:700;color:var(--text);margin:0}
.col-count{margin-left:auto;min-width:22px;height:20px;padding:0 6px;border-radius:999px;background:#172033;border:1px solid var(--line);color:var(--muted);font-size:11px;display:inline-flex;align-items:center;justify-content:center}
.col-role{margin-top:4px;font-size:11px;color:var(--dim);display:flex;justify-content:space-between;gap:6px}
.col-body{padding:10px;display:flex;flex-direction:column;gap:10px;flex:1}
.col-empty{color:var(--dim);font-size:12px;text-align:center;padding:24px 10px;border:1px dashed var(--line-soft);border-radius:9px}

.card{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:11px 12px;cursor:pointer;transition:transform .16s ease,border-color .2s,background .15s,box-shadow .25s;position:relative}
.card:hover{background:var(--card-hover);border-color:#3B4D70;transform:translateY(-1px)}
.card.running{border-color:rgba(255,179,78,.7);box-shadow:0 0 0 1px rgba(255,179,78,.22),0 8px 22px rgba(0,0,0,.28)}
.card.error{border-color:rgba(240,107,107,.85);background:#1D141B}
.card.just-moved{animation:cardPop .95s cubic-bezier(.22,1,.36,1)}
@keyframes cardPop{
  0%{transform:scale(.94) translateY(-6px);box-shadow:0 0 0 2px var(--accent),0 0 26px rgba(100,131,255,.5)}
  45%{transform:scale(1.02) translateY(0);box-shadow:0 0 0 2px var(--green),0 0 22px rgba(53,201,138,.4)}
  100%{transform:scale(1);box-shadow:none}
}

.card-head{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:7px}
.pill{display:inline-flex;align-items:center;gap:4px;padding:2px 7px;border-radius:999px;font-size:10px;font-weight:600;border:1px solid var(--line);color:var(--muted);letter-spacing:.2px}
.pill.codex{color:#C3A6FF;border-color:rgba(161,118,255,.45);background:rgba(161,118,255,.08)}
.pill.claude{color:#9BB1FF;border-color:rgba(100,131,255,.45);background:rgba(100,131,255,.08)}
.pill.flow{color:#7DD3FC;border-color:rgba(56,189,248,.35);background:rgba(56,189,248,.07)}
.pill.demo{color:var(--amber);border-color:rgba(255,179,78,.45);background:rgba(255,179,78,.09)}
.pill.err{color:var(--red);border-color:rgba(240,107,107,.5);background:rgba(240,107,107,.12)}
.pill.run-badge{color:var(--amber);border-color:rgba(255,179,78,.5);background:rgba(255,179,78,.1)}
.spin{width:7px;height:7px;border-radius:50%;background:var(--amber);display:inline-block;animation:blink 1.1s infinite}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.25}}

.card-title{font-size:13px;font-weight:600;color:var(--text);line-height:1.38;margin:0 0 7px;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.card-branch{font-size:11px;color:#93C5FD;background:#0D1526;border:1px solid #1E2E4A;border-radius:6px;padding:3px 7px;margin-bottom:7px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.card-activity{font-size:11px;color:var(--muted);background:#0C111B;border-left:2px solid var(--col-accent,var(--accent));padding:5px 7px;border-radius:0 6px 6px 0;margin-bottom:8px;line-height:1.35;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.card.error .card-activity{border-left-color:var(--red);color:#FCA5A5}
.card-foot{display:flex;align-items:center;justify-content:space-between;gap:6px;font-size:11px;color:var(--dim)}
.card-slug{color:var(--muted);max-width:58%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

.progress-dots{display:flex;gap:3px;margin:0 0 8px}
.progress-dots span{height:3px;flex:1;border-radius:2px;background:#1E293B}
.progress-dots span.passed{background:var(--green)}
.progress-dots span.current{background:var(--amber)}
.progress-dots span.failed{background:var(--red)}

/* Модалка / боковая панель подробностей карточки */
.backdrop{position:fixed;inset:0;background:rgba(4,7,13,.68);backdrop-filter:blur(3px);z-index:80;display:none;justify-content:flex-end}
.backdrop.open{display:flex}
.drawer{width:min(600px,95vw);height:100%;background:var(--bg2);border-left:1px solid var(--line);display:flex;flex-direction:column;overflow:hidden;box-shadow:-20px 0 50px rgba(0,0,0,.55)}
.drawer-head{padding:16px 20px;border-bottom:1px solid var(--line);display:flex;align-items:flex-start;gap:12px}
.drawer-head h2{margin:0;font-size:16px;line-height:1.35;flex:1}
.drawer-close{cursor:pointer;background:none;border:1px solid var(--line);color:var(--muted);width:30px;height:30px;border-radius:8px;font-size:16px}
.drawer-close:hover{color:var(--text);border-color:var(--accent)}
.drawer-body{padding:18px 20px;overflow:auto;display:flex;flex-direction:column;gap:16px;flex:1}
.kv{display:grid;grid-template-columns:120px 1fr;gap:6px 12px;font-size:12px;background:var(--card);border:1px solid var(--line);border-radius:10px;padding:12px 14px}
.kv .k{color:var(--dim)}
.kv .v{color:var(--text);word-break:break-word}
.sec-title{font-size:11px;letter-spacing:1.4px;text-transform:uppercase;color:var(--muted);margin:0 0 8px}
.journal{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:6px}
.journal li{font-size:12px;background:var(--card);border:1px solid var(--line-soft);border-radius:8px;padding:8px 10px;line-height:1.4}
pre{white-space:pre-wrap;word-break:break-word;background:#080B11;border:1px solid var(--line);border-radius:9px;padding:12px;font-size:12px;max-height:300px;overflow:auto;margin:0;color:#D6DEEB}
a{color:var(--accent);text-decoration:none}
a:hover{text-decoration:underline}
.links{display:flex;gap:12px;font-size:12px}
</style></head><body>

<header>
  <div class="brand">
    <div class="live-dot" id="sseDot" title="SSE подключён"></div>
    <h1 class="mono">AGENTIC BITRIX 2.0 · <span>/FLOW KANBAN</span></h1>
  </div>
  <div class="proj-bar" id="projects"></div>
  <div class="actions">
    <span class="stats mono" id="stats"></span>
    <button class="btn primary" id="demoBtn" title="Безопасная симуляция переходов по всем стадиям /flow (без git и токенов)">▶ Демо-прогон</button>
    <button class="btn danger" id="clearDemoBtn" style="display:none">Очистить демо</button>
  </div>
</header>

<main>
  <div class="board" id="board"></div>
</main>

<div class="toast-wrap" id="toasts"></div>

<div class="backdrop" id="backdrop">
  <div class="drawer" role="dialog" aria-modal="true">
    <div class="drawer-head">
      <h2 id="drawerTitle"></h2>
      <button class="drawer-close" id="drawerClose" aria-label="Закрыть">×</button>
    </div>
    <div class="drawer-body" id="drawerBody"></div>
  </div>
</div>

<script>
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]))
const dur = s => {
  if (s == null) return ''
  return s >= 3600 ? Math.floor(s/3600)+' ч '+Math.floor(s%3600/60)+' мин'
    : s >= 60 ? Math.floor(s/60)+' мин '+(s%60)+' с'
    : s+' с'
}

const prevCols = new Map()
const justMovedUntil = new Map()
const flashColUntil = new Map()
let latestState = null
let openCardId = null

function showToast(text) {
  const wrap = document.getElementById('toasts')
  const el = document.createElement('div')
  el.className = 'toast'
  el.textContent = text
  wrap.appendChild(el)
  setTimeout(() => { el.style.opacity = '0'; el.style.transition = 'opacity .3s'; setTimeout(() => el.remove(), 300) }, 3200)
}

function renderCardHtml(card, colIdx, totalCols) {
  const moved = (justMovedUntil.get(card.id) || 0) > Date.now()
  const cls = ['card', card.status, moved ? 'just-moved' : ''].filter(Boolean).join(' ')
  const liveDur = card.running && card.startedMs
    ? Math.max(0, Math.round((Date.now() - card.startedMs) / 1000))
    : card.duration_s

  let dots = '<div class="progress-dots">'
  for (let i = 0; i < totalCols; i++) {
    let dc = ''
    if (card.status === 'error' && i === colIdx) dc = 'failed'
    else if (card.status === 'done' || i < colIdx) dc = 'passed'
    else if (i === colIdx) dc = 'current'
    dots += '<span class="'+dc+'"></span>'
  }
  dots += '</div>'

  const badges = []
  if (card.source === 'demo') badges.push('<span class="pill demo">демо</span>')
  else badges.push('<span class="pill '+esc(card.engine)+'">'+esc(card.engine)+'</span>')

  if (card.running) badges.push('<span class="pill run-badge"><span class="spin"></span>в работе</span>')
  else if (card.status === 'error') badges.push('<span class="pill err">ошибка · '+esc(card.exit)+'</span>')
  if (card.worktree) badges.push('<span class="pill">worktree</span>')

  const slugLabel = card.flowSlug || card.run || card.slug
  const rightMeta = liveDur != null ? dur(liveDur) : (card.gates ? 'гейты: '+card.gates : '')

  return '<article class="'+cls+'" data-card-id="'+esc(card.id)+'">' +
    dots +
    '<div class="card-head">'+badges.join('')+'</div>' +
    '<h3 class="card-title">'+esc(card.title)+'</h3>' +
    (card.branch ? '<div class="card-branch mono" title="'+esc(card.branch)+'">⎇ '+esc(card.branch)+'</div>' : '') +
    (card.activity ? '<div class="card-activity">'+esc(card.activity)+'</div>' : '') +
    '<div class="card-foot mono">' +
      '<span class="card-slug" title="'+esc(slugLabel)+'">'+esc(slugLabel)+'</span>' +
      '<span>'+esc(rightMeta)+'</span>' +
    '</div>' +
  '</article>'
}

function renderDrawer(card) {
  if (!card) return
  document.getElementById('drawerTitle').textContent = card.title
  const liveDur = card.running && card.startedMs
    ? Math.max(0, Math.round((Date.now() - card.startedMs) / 1000))
    : card.duration_s

  const rows = [
    ['Стадия', card.stageLabel],
    ['Проект', card.slug + (card.flowSlug ? ' · docs/flow/' + card.flowSlug : '')],
    ['Движок', card.engine + (card.model ? ' · ' + card.model : '') + (card.effort ? ' (' + card.effort + ')' : '')],
    ['Ветка', card.branch || '—'],
    ['Гейты', card.gates || '—'],
    ['Вариант', card.variant || '—'],
    ['Время', (liveDur != null ? dur(liveDur) : '—') + (card.started ? ' · старт ' + card.started.replace('T', ' ').slice(0, 19) : '')],
  ]

  let html = '<div class="kv">' + rows.map(([k, v]) => '<div class="k">'+esc(k)+'</div><div class="v mono">'+esc(v)+'</div>').join('') + '</div>'

  if (card.run && card.source !== 'demo') {
    html += '<div class="links mono">' +
      '<a href="/runs/'+esc(card.run)+'.out.md" target="_blank">out.md</a>' +
      '<a href="/runs/'+esc(card.run)+'.jsonl" target="_blank">jsonl</a>' +
      '<a href="/runs/'+esc(card.run)+'.err" target="_blank">stderr</a>' +
    '</div>'
  }

  if (card.artifacts && card.artifacts.length) {
    html += '<div><h4 class="sec-title">Артефакты docs/flow</h4><div class="proj-bar">' +
      card.artifacts.map(a => '<span class="pill flow mono">'+esc(a)+'</span>').join('') +
    '</div></div>'
  }

  if (card.journal && card.journal.length) {
    html += '<div><h4 class="sec-title">Журнал решений ('+card.journal.length+')</h4><ul class="journal">' +
      card.journal.map(j => '<li>'+esc(j)+'</li>').join('') +
    '</ul></div>'
  }

  if (card.result) {
    html += '<div><h4 class="sec-title">Итог агента</h4><pre class="mono">'+esc(card.result)+'</pre></div>'
  }

  if (card.logLines && card.logLines.length && card.source !== 'flow') {
    html += '<div><h4 class="sec-title">Лента действий</h4><pre class="mono">'+esc(card.logLines.join('\\n'))+'</pre></div>'
  }

  if (card.err_tail) {
    html += '<div><h4 class="sec-title">stderr (хвост)</h4><pre class="mono">'+esc(card.err_tail)+'</pre></div>'
  }

  document.getElementById('drawerBody').innerHTML = html
}

function draw() {
  if (!latestState) return
  const st = latestState
  const colNames = Object.fromEntries(st.columns.map(c => [c.id, c.title]))

  // Детектируем прыжки карточек между колонками
  const now = Date.now()
  for (const card of st.cards) {
    const prev = prevCols.get(card.id)
    if (prev && prev !== card.column) {
      justMovedUntil.set(card.id, now + 1400)
      flashColUntil.set(card.column, now + 1100)
      const shortTitle = card.flowSlug || card.title.slice(0, 32)
      showToast(shortTitle + ': ' + (colNames[prev] || prev) + ' → ' + (colNames[card.column] || card.column))
    }
    prevCols.set(card.id, card.column)
  }

  document.getElementById('projects').innerHTML = st.projects.map(p =>
    '<span class="proj-chip mono" title="'+esc(p.repo)+'">' +
      '<span class="st '+esc(p.status)+'"></span><b>'+esc(p.slug)+'</b> · '+esc(p.mode)+'</span>'
  ).join('')

  const activeCount = st.cards.filter(c => c.running).length
  const doneCount = st.cards.filter(c => c.column === 'done' && c.status === 'done').length
  document.getElementById('stats').textContent = 'в работе: '+activeCount+' · готово: '+doneCount
  document.getElementById('clearDemoBtn').style.display = st.hasDemo ? 'inline-block' : 'none'

  const byCol = Object.fromEntries(st.columns.map(c => [c.id, []]))
  for (const card of st.cards) {
    (byCol[card.column] || byCol.clarifier).push(card)
  }

  const board = document.getElementById('board')
  board.innerHTML = st.columns.map((col, idx) => {
    const items = byCol[col.id] || []
    const isFlash = (flashColUntil.get(col.id) || 0) > now
    return '<section class="col'+(isFlash ? ' flash' : '')+'" style="--col-accent:'+col.accent+'">' +
      '<div class="col-head">' +
        '<div class="col-top">' +
          '<span class="col-step mono">'+col.step+'</span>' +
          '<h2 class="col-title">'+esc(col.title)+'</h2>' +
          '<span class="col-count mono">'+items.length+'</span>' +
        '</div>' +
        '<div class="col-role mono"><span>'+esc(col.role)+'</span><span>'+esc(col.hint)+'</span></div>' +
      '</div>' +
      '<div class="col-body">' +
        (items.length
          ? items.map(c => renderCardHtml(c, idx, st.columns.length)).join('')
          : '<div class="col-empty">пусто</div>') +
      '</div>' +
    '</section>'
  }).join('')

  if (openCardId) {
    const found = st.cards.find(c => c.id === openCardId)
    if (found) renderDrawer(found)
    else closeDrawer()
  }
}

async function refresh() {
  try {
    latestState = await (await fetch('/api/state')).json()
    draw()
  } catch (e) {
    console.error(e)
  }
}

function openDrawer(cardId) {
  openCardId = cardId
  const found = latestState?.cards.find(c => c.id === cardId)
  if (!found) return
  renderDrawer(found)
  document.getElementById('backdrop').classList.add('open')
}
function closeDrawer() {
  openCardId = null
  document.getElementById('backdrop').classList.remove('open')
}

document.getElementById('board').addEventListener('click', e => {
  const cardEl = e.target.closest('[data-card-id]')
  if (cardEl) openDrawer(cardEl.dataset.cardId)
})
document.getElementById('drawerClose').addEventListener('click', closeDrawer)
document.getElementById('backdrop').addEventListener('click', e => {
  if (e.target.id === 'backdrop') closeDrawer()
})
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeDrawer() })

document.getElementById('demoBtn').addEventListener('click', async () => {
  await fetch('/api/demo', { method: 'POST' })
})
document.getElementById('clearDemoBtn').addEventListener('click', async () => {
  await fetch('/api/demo/clear', { method: 'POST' })
})

refresh()
const sseDot = document.getElementById('sseDot')
const es = new EventSource('/events')
es.addEventListener('change', refresh)
es.addEventListener('open', () => sseDot.classList.remove('off'))
es.addEventListener('error', () => sseDot.classList.add('off'))

// Живой тик таймеров и подстраховка опроса пока есть активная задача
setInterval(() => {
  if (latestState?.cards.some(c => c.running)) refresh()
}, 2000)
</script></body></html>`
