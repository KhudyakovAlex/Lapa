# Lapa — система умного дома «Лапа»

«Лапа» — система автоматизации всех автоматизируемых устройств в квартире и коттедже (не только освещения): программно-аппаратный комплекс из хаба, прошивки хаба, мобильного приложения Android и сайта с веб-приложением PWA.

«Лапа» — способ определиться с ТЗ методом «разведки боем». По [стратегии проекта](Docs/STRATEGY.md) выстраиваем все процессы полноценной компании, от предложения на сайте до работы системы в квартире, денежных переводов и обслуживания. Проверяем прототип на себе, родственниках, друзьях и знакомых. Учитываем [принятые решения](Docs/PROJECT_QUESTIONS.md). Перед выходом на рынок на базе «Лапы» делается чистовой вариант под другим брендом.

- Сайт проекта: [lapa-home.ru](https://lapa-home.ru)
- Прежнее рабочее имя — Luxi. В проекте используется только Lapa / «Лапа».
- Старый репозиторий `D:\Git\Luxi` — проба и источник требований. Код прошивки оттуда не переносится: новая прошивка пишется с нуля.

## Идея и пользователи

- Принцип — простота: установка доступна домохозяйке, «справится даже котёнок».
- Основной покупатель — **Якин**: покупает заранее настроенный готовый комплект, сам вкручивает лампы, крепит датчики и подключает хаб. Привязывать устройства, настраивать сценарии и выбирать протоколы ему не нужно.
- Другие клиенты: **Грозный** (установка под ключ), **Шпак** (самостоятельный монтаж с электрикой), **Шурик** (энтузиаст: свои устройства и расширенные настройки). Исполнители: **Феофан**, **Бунша**, **Жорж**.
- Якин не видит различий между Zigbee, Matter по Wi-Fi/Thread, Bluetooth Mesh, Z-Wave и Tuya: ни в каталоге, ни при установке, ни в управлении. Технические сведения — только в расширенных настройках.
- Готовые комплекты настраиваем на складе. Сначала отрабатываем заказы и дозаказы на своём сайте, затем продажи на Ozon и WB. Автоматизация работает локально, без интернета.
- Общие требования и словарь — в [Docs/ТЗ.md](Docs/ТЗ.md), связь решений с ТЗ компонентов и проверками — в [Docs/STATE.md](Docs/STATE.md#покрытие-решений). Материалы прежнего проекта и ревью дают исторический контекст. В опросе ориентируйся на принятые решения и уточнения, а не на пометки «рекомендуемый».

## Целевая структура

- `Site/` — сайт, серверная часть, веб-приложение PWA.
- `Hub/FW/` — прошивка хаба (с нуля).
- `Mobile/Android/` — мобильное приложение Android.
- `Docs/` — план, структура, задачи, прогресс; `Research/` — варианты реализации; `Prototype/` — артефакты шагов.

## Базовая архитектура

- Целевая плата хаба — Orange Pi Zero 3 (1 ГБ), прототип — Raspberry Pi 3.
- Радиомодули: USB-координатор Zigbee; Wi-Fi/Ethernet — подключение к роутеру или собственная точка доступа Lapa; встроенный Bluetooth — для Bluetooth Mesh (позже); USB-стик Thread и USB-контроллер Z-Wave — вне первой версии.
- Протоколы первой рабочей версии Лапы: Zigbee (основа) и Matter по Wi-Fi. Tuya локально и Z-Wave — не делаем. Matter по Thread и Bluetooth Mesh — позже, после оценки рынка. Единая модель устройств не зависит от протокола.
- Сетевые режимы хаба: Ethernet к роутеру (приоритет, Wi-Fi выключен) → Wi-Fi к роутеру → точка доступа Lapa без роутера.
- Требования к хабу: корень только для чтения через overlayroot (tmpfs), загрузочный FAT только для чтения, настройки на отдельном ext4-разделе (`/var/lib/lapa/settings.json` + `.bak`), журнал systemd в памяти, подкачка только zram, оперативные данные (движение, освещённость, таймеры, состояние ламп) не пишутся на карту.
- `Hub/FW` — Rust (tokio + axum); выбор зафиксирован в `Research/hub-fw-stack.md`.
- `Site` — PHP 8.3 + Laravel 13 + MySQL 8 (хостинг Beget), локально в Docker; выбор зафиксирован в `Research/site-stack.md`.
- Выбор технологий для `Mobile/Android` фиксируется в `AGENTS.md` после разбора вариантов в `Research/`.

## Конвенции для агентов

- Ответы в чате — коротко по-русски, не больше 500 токенов; больше — только по отдельной просьбе пользователя.
- Вопросы задавай нумерованным списком; у каждого вопроса — пронумерованные варианты ответа с отступом в два пробела, рекомендуемый помечай «(рекомендуемый)». Каждый пункт — с новой строки, в конце строки два пробела для жёсткого переноса Markdown:

  ```
  1. Вопрос
    1.1. Ответ (рекомендуемый)
    1.2. Следующий ответ
  2. Следующий вопрос
    2.1. Ответ (рекомендуемый)
    2.2. Следующий ответ
  ```
- Основной язык документации и комментариев — русский.
- Код и переменные — на английском.
- Перед внесением изменений изучай существующий код и придерживайся его стиля.
- Не добавляй бинарные артефакты, секреты и `.env`-файлы в репозиторий.
- Коммиты — по смыслу, с понятными сообщениями.
- `git push` и деплой на прод выполняй только по явной команде пользователя на каждое действие. Все остальные правки выполняй локально.
- План, текущий шаг и задачи ведутся в `Docs/` (Harness SRD) и дублируются задачами Beads в `.beads/`.
- ТЗ на каждый компонент лежит рядом с ним (`Site/ТЗ.md`, `Hub/FW/ТЗ.md`, `Mobile/Android/ТЗ.md`) и уточняется параллельно с разработкой: планирование минимальное, но без ТЗ работу не начинаем.
- Текущее состояние и следующий шаг — в `Docs/TASKS.md`, `Docs/PROGRESS.md`, `Docs/ROADMAP.md`; локальный запуск сайта — в `Site/README.md`.

## Каталог Lapa Pro

- Модель с экземплярами сохраняй всегда, включая списанные устройства. Если карточка исчезла или товар распродан, после подтверждения сними предложение через Pro или `OfferWriter::remove`. С последним предложением модель и фото остаются в каталоге с отметкой «В архиве» на модели. При появлении товара добавь действующее предложение к той же модели через Pro или `OfferWriter::append`. Не создавай дубль. Ошибка доступа не доказывает выбытие.
- До работы с категориями, моделями и предложениями прочитай [правила каталога](Docs/CATALOG.md).
- Связи таблиц описаны в [схеме БД](Docs/DATABASE.md). Перед массовыми изменениями используй [проверяемую копию каталога и экземпляров](Docs/CATALOG_BACKUP.md). Команды выгрузки и расчёта троек приведены в регламенте.
- По запросу «актуализируй каталог» или «продолжи сверку» следуй [регламенту актуализации](Docs/CATALOG_REFRESH.md). Работай в локальном DEV. Единица сверки — предложение. Учитывай все ссылки каждой модели, в том числе отдельные магазины.
- При полной актуализации каждый раз ищи в каждой конечной категории три самые дешёвые и три самые быстрые модели на Ozon, WB и AliExpress вместе. Правила порога рейтинга 4 и двух групп E27 см. в регламенте.
- Соблюдай указанный пользователем объём. Сверка отдельных полей не даёт основания для удаления или смены даты полной проверки. При продолжении сначала найди журнал прогона.

<!-- BEGIN BEADS INTEGRATION v:1 profile:full hash:bacef91e -->
## Issue Tracking with bd (beads)

**IMPORTANT**: This project uses **bd (beads)** for ALL issue tracking. Do NOT use markdown TODOs, task lists, or other tracking methods.

### Why bd?

- Dependency-aware: Track blockers and relationships between issues
- Git-friendly: Dolt-powered version control with native sync
- Agent-optimized: JSON output, ready work detection, discovered-from links
- Prevents duplicate tracking systems and confusion

### Quick Start

**Check for ready work:**

```bash
bd ready --json
```

**Create new issues:**

```bash
bd create "Issue title" --description="Detailed context" -t bug|feature|task -p 0-4 --json
bd create "Issue title" --description="What this issue is about" -p 1 --deps discovered-from:bd-123 --json
```

**Claim and update:**

```bash
bd update <id> --claim --json
bd update bd-42 --priority 1 --json
```

**Complete work:**

```bash
bd close bd-42 --reason "Completed" --json
```

### Issue Types

- `bug` - Something broken
- `feature` - New functionality
- `task` - Work item (tests, docs, refactoring)
- `epic` - Large feature with subtasks
- `chore` - Maintenance (dependencies, tooling)

### Priorities

- `0` - Critical (security, data loss, broken builds)
- `1` - High (major features, important bugs)
- `2` - Medium (default, nice-to-have)
- `3` - Low (polish, optimization)
- `4` - Backlog (future ideas)

### Workflow for AI Agents

1. **Check ready work**: `bd ready` shows unblocked issues
2. **Claim your task atomically**: `bd update <id> --claim`
3. **Work on it**: Implement, test, document
4. **Discover new work?** Create linked issue:
   - `bd create "Found bug" --description="Details about what was found" -p 1 --deps discovered-from:<parent-id>`
5. **Complete**: `bd close <id> --reason "Done"`

### Quality
- Use `--acceptance` and `--design` fields when creating issues
- Use `--validate` to check description completeness

### Lifecycle
- `bd defer <id>` / `bd supersede <id>` for issue management
- `bd stale` / `bd orphans` / `bd lint` for hygiene
- `bd human <id>` to flag for human decisions
- `bd formula list` / `bd mol pour <name>` for structured workflows

### Sync

bd stores issue history in Dolt:

- Each write auto-commits to Dolt history
- Use `bd dolt push`/`bd dolt pull` for remote sync
- Do not treat `.beads/issues.jsonl` as the sync protocol

**Architecture in one line:** issues live in a local Dolt DB; sync uses `refs/dolt/data` on your git remote; `.beads/issues.jsonl` is a passive export. See https://github.com/gastownhall/beads/blob/main/docs/core-concepts/sync-concepts.md for details and anti-patterns.

### Important Rules

- ✅ Use bd for ALL task tracking
- ✅ Always use `--json` flag for programmatic use
- ✅ Link discovered work with `discovered-from` dependencies
- ✅ Check `bd ready` before asking "what should I work on?"
- ❌ Do NOT create markdown TODO lists
- ❌ Do NOT use external issue trackers
- ❌ Do NOT duplicate tracking systems

For more details, see README.md and https://github.com/gastownhall/beads/blob/main/docs/getting-started/quickstart.md.

## Agent Context Profiles

The managed Beads block is task-tracking guidance, not permission to override repository, user, or orchestrator instructions.

- **Conservative (default)**: Use `bd` for task tracking. Do not run git commits, git pushes, or Dolt remote sync unless explicitly asked. At handoff, report changed files, validation, and suggested next commands.
- **Minimal**: Keep tool instruction files as pointers to `bd prime`; use the same conservative git policy unless active instructions say otherwise.
- **Team-maintainer**: Only when the repository explicitly opts in, agents may close beads, run quality gates, commit, and push as part of session close. A current "do not commit" or "do not push" instruction still wins.

## Session Completion

This protocol applies when ending a Beads implementation workflow. It is subordinate to explicit user, repository, and orchestrator instructions.

1. **File issues for remaining work** - Create beads for anything that needs follow-up
2. **Run quality gates** (if code changed) - Tests, linters, builds
3. **Update issue status** - Close finished work, update in-progress items
4. **Handle git/sync by active profile**:
   ```bash
   # Conservative/minimal/default: report status and proposed commands; wait for approval.
   git status

   # Team-maintainer opt-in only, unless current instructions forbid it:
   git pull --rebase
   bd dolt push
   git push
   git status
   ```
5. **Hand off** - Summarize changes, validation, issue status, and any blocked sync/commit/push step

**Critical rules:**
- Explicit user or orchestrator instructions override this Beads block.
- Do not commit or push without clear authority from the active profile or the current user request.
- If a required sync or push is blocked, stop and report the exact command and error.

<!-- END BEADS INTEGRATION -->
