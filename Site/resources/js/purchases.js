import { matchReceipt } from './purchase-receipt.js';
import { canMarkMatch, cardIssues, catalogIndex, diagnosticLabels, ignoreKey, matchModel, purchaseEvidence, purchaseReference, reconciliation, reviewRows, selectedRows, suggestions } from './purchase-matching.js';

function element(tag, text, className = '') {
    const node = document.createElement(tag);
    node.textContent = text;
    node.className = className;
    return node;
}

function button(text, click, primary = false) {
    const node = element('button', text, primary ? 'btn btn-primary' : 'btn');
    node.type = 'button';
    node.onclick = click;
    return node;
}

export async function request(url, payload) {
    const response = await fetch(url, {
        method: payload ? 'POST' : 'GET', cache: 'no-store', redirect: 'error',
        headers: {
            Accept: 'application/json', 'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('#workspace input[name="_token"]').value,
        },
        body: JSON.stringify(payload),
    });
    if (response.status === 422) throw Error((await response.json()).message);
    if (!response.ok) throw Error('Проверьте подключение и доступ к каталогу, затем повторите синхронизацию.');
    return response.json();
}

export async function reconcile(shell, catalog, rows, source, verify, progress = () => {}) {
    if (!catalog.reconcile) return 0;
    const { observations, repeats: candidates } = reconciliation(rows, source, catalog.imported);
    let count = 0;
    const repeats = [];
    if (candidates.length) {
        const checked = await verify(candidates.map(({ line_key, order_number }) => ({ line_key, order_number })));
        const statuses = new Map(checked.map(row => [row.line_key, row.status]));
        repeats.push(...candidates.filter(row => statuses.get(row.line_key) === row.status));
    }
    for (let i = 0; i * 500 < observations.length || i * 100 < repeats.length; i++) {
        const saved = await request(catalog.reconcile, {
            connection_key: catalog.key, observations: observations.slice(i * 500, i * 500 + 500),
            rows: repeats.slice(i * 100, i * 100 + 100),
        });
        for (const row of rows) {
            if (saved.created[row.line_key]) {
                row.imported = saved.created[row.line_key];
                count++;
            }
        }
        const history = shell.querySelector('[data-history]');
        if (saved.history && history) history.innerHTML = saved.history;
        for (const id of saved.changed || []) {
            const notice = shell.querySelector('[data-purchase="' + id + '"] [data-stage-notice]');
            if (notice) notice.hidden = false;
        }
        progress(count);
    }
    return count;
}

const filters = { found: 'Найдены в каталоге', possible: 'Проверить вручную', unknown: 'Неизвестные', ignored: 'Игнорируемые', imported: 'Импортированы' };
function group(row) {
    if (row.imported) return 'imported';
    if (row.ignored) return 'ignored';
    return row.match ? 'found' : row.possible ? 'possible' : 'unknown';
}

export function bindPurchases(account, section, checkAccount, tracker) {
    const root = section.closest('[data-marketplaces]');
    const shop = section.dataset.shop;
    const key = account.dataset.connection;
    const sync = account.querySelector('[data-sync]');
    const preview = account.nextElementSibling;
    const status = preview.querySelector('[role=status]');
    const review = preview.querySelector('[data-review]');
    const scope = [root.dataset.marketplaces, shop, key];
    let rows = [], models, index, active;
    let lastRead = [];
    const dryRun = account.querySelector('[data-dry-run]');
    const settings = account.querySelector('[data-market-settings]');
    const exceptionsKey = ignoreKey(scope, { line_key: 'exceptions' });

    async function exceptions() {
        return (localStorage.getItem(await exceptionsKey) || '').split(',').filter(key => /^lapa\.ignore\.[a-f0-9]{64}$/.test(key));
    }

    async function setIgnored(key, ignored) {
        const keys = new Set(await exceptions());
        if (ignored) {
            localStorage.setItem(key, '1');
            keys.add(key);
        } else {
            localStorage.removeItem(key);
            keys.delete(key);
        }
        localStorage.setItem(await exceptionsKey, [...keys].join(','));
        for (const row of [...rows, ...lastRead]) {
            if (row.ignore !== key) continue;
            row.ignored = ignored;
            row.selected = false;
            if (!ignored) row.ignore = row.currentIgnore;
        }
    }

    function show(message, result = '') {
        status.textContent = message;
        status.dataset.result = result;
    }

    function receiptSummary(result) {
        if (shop === 'ozon' && result.rows.length) {
            const report = result.ozonReceipts;
            if (!report) return ' Для поиска чеков Ozon обновите расширение Лапы до 1.14.0.';
            const messages = {
                matched: 'Заказов подтверждено чеком Ozon',
                changed: 'Состав заказа не подтверждён',
                missing: 'Чек покупки не найден',
                ambiguous: 'Неоднозначный выбор чека',
                link: 'Ссылка на чек недоступна',
                noButton: 'Не нашли кнопку «Чеки по заказу»',
                download: 'Ozon не выдал PDF',
                format: 'Не удалось прочитать PDF',
                build: 'Обновите сборку расширения для PDF',
                mismatch: 'Чек не совпал с полным составом заказа',
                limit: 'Пропущено по лимиту проверки чеков',
                unavailable: 'Чеки Ozon недоступны',
            };
            const notes = Object.entries(messages).filter(([code]) => report[code])
                .map(([code, label]) => label + ' · ' + report[code] + '.');
            return notes.length ? ' ' + notes.join(' ') : '';
        }
        if (shop !== 'wb' || !result.rows.length) return '';
        const messages = {
            missing: 'Подходящие чеки WB не найдены. Можно открыть чек вручную и повторить проверку.',
            limit: 'Оставьте открытыми до 10 чеков WB и повторите проверку.',
            unavailable: 'Чек WB не прочитан. Откройте чек покупки и проверьте доступ расширения к receipt.wb.ru.',
            partial: 'Часть чеков WB прочитать не удалось.',
            unmatched: 'В проверенных чеках WB нет совпадений с текущими доставками.',
            conflict: 'Данные чеков WB расходятся. Проверьте спорные позиции вручную.',
            matched: '',
            found: 'Чек WB найден автоматически.',
        };
        const count = result.rows.filter(row => row.quantitySource === 'receipt').length;
        const note = messages[result.receipts] ?? 'Для поиска чеков WB обновите расширение Лапы до 1.13.0.';
        return (count ? ' Чек WB подтвердил количество в ' + count + ' из ' + result.rows.length + ' поз.' : '') + (note ? ' ' + note : '');
    }

    function receiptControls(inspected, labels) {
        const controls = element('div', '', 'market-row');
        const feedback = element('span', 'PDF проверяется в браузере. На сервер файл не отправляется.', 'hint');
        feedback.setAttribute('aria-live', 'polite');
        const file = element('input', '');
        Object.assign(file, { type: 'file', accept: 'application/pdf,.pdf', hidden: true });
        const choose = button('Сверить чек Ozon (PDF)', () => file.click());
        file.onchange = async () => {
            const selected = file.files[0];
            file.value = '';
            if (!selected) return;
            choose.disabled = true;
            feedback.textContent = 'Сверяем состав и суммы…';
            try {
                const { receiptText } = await import('./receipt-pdf.js');
                const matches = matchReceipt(inspected.map(row => row.evidence), await receiptText(selected));
                if (!controls.isConnected || lastRead !== inspected) return;
                if (!matches.length) {
                    feedback.textContent = 'Нет однозначного совпадения. Проверьте подключение, состав и суммы заказа.';
                    return;
                }
                const counts = new Map(matches.map(item => [item.line_key, item.quantity]));
                let added = 0, differences = 0;
                for (const row of inspected) {
                    const quantity = counts.get(row.line_key);
                    if (!quantity) continue;
                    if (row.quantity != null && quantity !== row.quantity) differences++;
                    if (row.evidence.quantity != null || row.ignored) continue;
                    if (!labels && !row.imported && !row.selected && row.quantity == null) row.quantity = quantity;
                    row.receiptQuantity = quantity;
                    added++;
                }
                const message = 'Совпало строк заказа · ' + matches.length + '. Уточнено по чеку · ' + added
                    + '. Расхождений с введённым количеством · ' + differences + '.';
                if (labels) {
                    feedback.textContent = message + ' Пробный прогон без записи.';
                    for (const row of inspected) {
                        if (row.receiptQuantity) labels.get(row).textContent = 'Упаковок по чеку · ' + row.receiptQuantity;
                    }
                } else {
                    draw();
                    show(message + ' Проверьте количество перед импортом.', differences ? 'warning' : 'match');
                }
            } catch {
                feedback.textContent = 'Не удалось прочитать чек. Выберите текстовый PDF Ozon до 5 МБ и 10 страниц.';
            } finally {
                choose.disabled = false;
            }
        };
        controls.append(choose, file, feedback);
        return controls;
    }

    function referenceControls(row, change) {
        const controls = element('div', '', 'market-row');
        const input = element('input', '');
        const label = shop === 'ozon' ? 'Ссылка или артикул Ozon' : 'Ссылка на карточку Wildberries';
        Object.assign(input, { placeholder: label, maxLength: 2048, value: change ? row.referenceInput || '' : '' });
        input.setAttribute('aria-label', label);
        const feedback = element('div', '', 'hint');
        feedback.setAttribute('aria-live', 'polite');
        function inspect() {
            const reference = purchaseReference(shop, input.value);
            const invalid = Boolean(input.value.trim() && !reference);
            const model = reference && matchModel(index, reference);
            if (invalid) feedback.textContent = 'Укажите прямую ссылку на товар этой площадки.';
            else if (!reference) feedback.textContent = '';
            else {
                const variant = reference.variant ? ' · вариант ' + reference.variant : '';
                const result = model ? ' · Найдена модель ' + models.get(model) : ' · В каталоге нет однозначной модели';
                const expected = row.evidence.product_id ?? (row.imported ? row.product_id : null);
                const check = expected ? (reference.product_id === expected ? ' · Артикул совпал с данными строки'
                    : ' · Артикул отличается от данных строки') : ' · Проверьте товар по заказу';
                feedback.textContent = 'Ручная сверка · арт. ' + reference.product_id + variant + result + check;
            }
            return { reference, invalid, model };
        }
        inspect();
        input.oninput = () => {
            const result = inspect();
            if (change) change(result, input.value);
        };
        controls.append(input, feedback);
        if (shop === 'wb' && row.fromImage && /^\d{1,40}$/.test(row.evidence.product_id ?? '')) {
            const link = element('a', 'Сверить карточку по фото ↗');
            link.href = 'https://www.wildberries.ru/catalog/' + row.evidence.product_id + '/detail.aspx';
            link.target = '_blank';
            link.rel = 'noreferrer';
            controls.append(link);
        }
        return controls;
    }

    async function run(action) {
        sync.disabled = true;
        dryRun.disabled = settings.disabled = true;
        const suggested = account.querySelector('[data-suggestions]');
        suggested.disabled = true;
        preview.hidden = false;
        review.inert = true;
        try {
            await action();
        } catch (error) {
            show(error instanceof TypeError ? 'Проверьте связь с Pro и повторите попытку.' : error.message, 'warning');
        } finally {
            sync.disabled = false;
            dryRun.disabled = settings.disabled = false;
            suggested.disabled = false;
            review.inert = false;
        }
    }

    account.querySelector('[data-suggestions]').onclick = () => sync.click();
    const read = dry => run(async () => {
        if (!document.documentElement.dataset.lapaPurchases) throw Error('Обновите расширение Лапы до 1.6.0 и перезагрузите Pro.');
        if (selectedRows(rows).length && !confirm('Снять отметки и прочитать заказы заново?')) return;
        review.replaceChildren();
        rows = [];
        show('Сверяем аккаунт и читаем заказы в фоновых вкладках…');
        const catalog = await request(sync.dataset.sync);
        if (catalog.key !== key || !account.isConnected) throw Error('Обновите панель маркетплейсов.');
        const result = await checkAccount(section, key, true);
        if (result.key !== key || !result.rows) throw Error(result.error || 'Не удалось прочитать позиции.');
        const accountStatus = section.querySelector('[data-account-status]');
        accountStatus.dataset.result = 'match';
        accountStatus.textContent = 'Распознан аккаунт «' + account.querySelector('strong').textContent + '» · ' + new Date().toLocaleTimeString('ru-RU');
        models = new Map(catalog.models.map(model => [model.id, model.title + (model.archived_at ? ' · В архиве' : '')]));
        index = catalogIndex(shop, catalog.offers);
        const inspected = await reviewRows(scope, index, catalog.imported, result.rows, localStorage, catalog.rules);
        lastRead = inspected;
        if (dry) {
            const { diagnostics, repeats } = reconciliation(inspected, result.rows, catalog.imported);
            if (repeats.length) {
                const checked = await checkAccount(section, key, false, {
                    targets: repeats.map(({ line_key, order_number }) => ({ line_key, order_number })),
                });
                const statuses = new Map((checked.key === key ? checked.rows ?? [] : []).map(row => [row.line_key, row.status]));
                for (const entry of diagnostics) {
                    if (entry.code === 'ready' && statuses.get(entry.row.line_key) !== entry.row.status) entry.code = 'repeat';
                }
            }
            let positions = 0, remaining = 10000;
            for (const entry of diagnostics.filter(entry => entry.code === 'ready')) {
                if (positions++ % 100 === 0) remaining = 10000;
                const count = entry.row.quantity * entry.row.rule.units_per_pack;
                if (count > remaining) entry.code = 'limit';
                else remaining -= count;
            }
            const ready = diagnostics.filter(entry => entry.code === 'ready');
            const units = ready.reduce((sum, { row }) => sum + row.quantity * row.rule.units_per_pack, 0);
            show('Прочитано позиций — ' + inspected.length + '. Автосоздание — ' + ready.length + ' поз., ' + units
                + ' шт. Пропущено при чтении — ' + (result.skipped || 0) + '.' + receiptSummary(result),
                result.skipped || result.receipts === 'conflict' ? 'warning' : 'match');
            const totals = new Map();
            for (const { code } of diagnostics) totals.set(code, (totals.get(code) || 0) + 1);
            const details = element('ul', '');
            for (const [code, count] of totals) details.append(element('li', diagnosticLabels[code] + ' · ' + count));
            const differences = inspected.filter(row => row.imported && ['receipt', 'ozon-receipt'].includes(row.evidence.quantitySource)
                && row.quantity !== row.evidence.quantity);
            if (differences.length) details.append(element('li', 'Количество по чеку отличается от закупки · ' + differences.length));
            const sources = [
                ['Артикул из карточки', row => row.articleSource === 'card'],
                ...Object.entries(cardIssues).map(([code, label]) => [label, row => row.cardIssue === code]),
                ['Без артикула', row => !row.product_id],
                ['Артикул по фото', row => row.fromImage],
                ['Количество из чека Ozon', row => row.quantitySource === 'ozon-receipt'],
                ['Расхождение с чеком WB', row => row.receiptConflict],
                ['Без явного количества', row => row.quantity == null || row.quantitySource === 'delivery'],
                ['Без варианта AliExpress', row => shop === 'aliexpress' && !row.variant],
                ['Противоречивые поля', row => row.uncertain],
            ];
            for (const [label, matches] of sources) {
                const count = result.rows.filter(matches).length;
                if (count) details.append(element('li', label + ' · ' + count));
            }
            const list = element('details', '');
            const receiptLabels = new Map();
            list.append(element('summary', 'Строки заказов'));
            for (const { row, code } of diagnostics) {
                const count = ['ready', 'permission'].includes(code) ? ' · ' + row.quantity * row.rule.units_per_pack + ' шт.' : '';
                const line = element('div', '', 'purchase-line');
                line.append(element('strong', row.title), element('div', diagnosticLabels[code] + count + ' · ' + purchaseEvidence(row.evidence), 'hint'));
                if (differences.includes(row)) line.append(element('div', 'В учёте — ' + row.quantity + ' уп. Проверьте закупку.', 'hint'));
                if (shop === 'ozon') {
                    receiptLabels.set(row, element('div', '', 'hint'));
                    line.append(receiptLabels.get(row));
                }
                if (row.manualReference && (row.imported || row.possible || row.match) && !row.ignored) line.append(referenceControls(row));
                list.append(line);
            }
            review.append(details);
            if (shop === 'ozon' && inspected.length) review.append(receiptControls(inspected, receiptLabels));
            review.append(list, button('Закрыть', () => { preview.hidden = true; }));
            return;
        }
        rows = inspected;
        const added = await reconcile(root, catalog, rows, result.rows, async targets => {
            const checked = await checkAccount(section, key, false, { targets });
            if (checked.key !== key || !checked.rows || !account.isConnected) throw Error('Аккаунт не подтверждён.');
            return checked.rows;
        });
        tracker?.refreshSummary();
        active = rows.some(row => group(row) === 'found') ? 'found' :
            rows.some(row => group(row) === 'possible') ? 'possible' : 'found';
        const warning = result.skipped ? ' Пропущено заказов или строк: ' + result.skipped + '.' : '';
        show('Прочитано позиций: ' + rows.length + '.' + (added ? ' Автоматически добавлено партий — ' + added + '.' : '') + warning
            + receiptSummary(result), warning || !rows.length || result.receipts === 'conflict' ? 'warning' : 'match');
        draw();
        await tracker?.observe(account, catalog.imported, result.rows);
    });
    sync.onclick = () => read(false);
    dryRun.onclick = () => read(true);

    async function ignoreItem(row) {
        try {
            await setIgnored(row.ignore, !row.ignored);
        } catch {
            show('Не удалось сохранить решение в браузере.', 'warning');
            return;
        }
        draw();
    }

    const openSettings = () => run(async () => {
        const catalog = await request(sync.dataset.sync);
        if (catalog.key !== key || !account.isConnected) throw Error('Обновите панель маркетплейсов.');
        show('Настройки подключения «' + account.querySelector('strong').textContent + '»');
        const close = button('Закрыть', () => { preview.hidden = true; });
        review.replaceChildren(close, element('h3', 'Повторные заказы'));
        models = new Map(catalog.models.map(model => [model.id, model.title + (model.archived_at ? ' · В архиве' : '')]));
        if (!catalog.rules.length) review.append(element('p', 'Нет подтверждённых сопоставлений.'));
        for (const rule of catalog.rules) {
            const line = element('div', '', 'purchase-line');
            line.append(element('strong', models.get(rule.device_model_id) || rule.title));
            const details = [rule.title, 'Арт. ' + rule.product_id, rule.variant && 'Вариант ' + rule.variant,
                rule.seller, rule.units_per_pack + ' шт./уп.', rule.trusted ? (rule.eligible ? 'Разрешено' : 'Приостановлено')
                    : rule.eligible ? 'Вручную' : 'Нужна сверка каталога или комплектности'];
            line.append(element('p', details.filter(Boolean).join(' · ')));
            if (rule.manage && (rule.trusted || rule.eligible)) {
                const form = element('form', '', 'inline-form');
                form.action = rule.manage;
                form.method = 'post';
                for (const [name, value] of Object.entries({
                    _token: document.querySelector('#workspace input[name="_token"]').value,
                    source: rule.source, enabled: Number(!rule.trusted), from_marketplaces: 1,
                })) {
                    const input = element('input', '');
                    Object.assign(input, { name, value, type: 'hidden' });
                    form.append(input);
                }
                const toggle = element('button', rule.trusted ? 'Отключить' : 'Разрешить');
                toggle.className = 'btn';
                form.append(toggle);
                line.append(form);
            }
            review.append(line);
        }
        review.append(element('h3', 'Исключения в этом браузере'));
        const known = new Map(lastRead.map(row => [row.ignore, row]));
        const keys = new Set([...(await exceptions()), ...lastRead.map(row => row.ignore)]);
        const hidden = [...keys].filter(key => localStorage.getItem(key));
        if (!hidden.length) review.append(element('p', 'Нет видимых исключений. Пробный прогон покажет исключения из прежних версий.'));
        for (const key of hidden) {
            const row = known.get(key);
            const line = element('div', '', 'market-row');
            line.append(element('span', row?.title || 'Исключение ' + key.slice(-8)), button('Вернуть к сверке', async () => {
                try { await setIgnored(key, false); await openSettings(); }
                catch { show('Не удалось обновить исключение.', 'warning'); }
            }));
            review.append(line);
        }
        review.append(element('h3', 'Последние автопроверки'));
        if (!catalog.runs.length) review.append(element('p', 'Журнал пока пуст.'));
        const failures = { extension: 'Расширение недоступно', account: 'Аккаунт не подтверждён',
            read: 'Не удалось прочитать заказы', reconcile: 'Не удалось сверить покупки', tracking: 'Не удалось обновить статусы' };
        for (const entry of catalog.runs) {
            const time = new Date(entry.created_at.replace(' ', 'T') + 'Z').toLocaleString('ru-RU');
            review.append(element('p', [time, entry.discover ? 'Поиск заказов' : 'Проверка статусов', 'проверено ' + entry.checked,
                'статусов изменено ' + entry.changed, 'партий добавлено ' + entry.added, 'пропущено при чтении ' + entry.skipped,
                failures[entry.failure]].filter(Boolean).join(' · ')));
        }
    });
    settings.onclick = openSettings;

    function save() {
        const selected = selectedRows(rows);
        if (!selected.length || selected.length > 100) return;
        const name = account.querySelector('strong').textContent;
        if (!confirm('Импортировать из «' + name + '» отмеченные позиции во всех вкладках сверки (' + selected.length + ')?')) return;
        run(async () => {
            show('Проверяем аккаунт перед импортом…');
            const result = await checkAccount(section, key);
            if (result.key !== key || !account.isConnected) throw Error(result.error || 'Аккаунт не подтверждён.');
            const saved = await request(sync.dataset.sync, { connection_key: key, rows: selected });
            for (const row of rows.filter(item => item.selected)) {
                row.imported = row.model;
                row.selected = false;
            }
            root.querySelector('[data-history]').innerHTML = saved.history;
            tracker?.refreshSummary();
            show('Добавлено позиций: ' + saved.added + '. Ранее импортировано: ' + (selected.length - saved.added) + '.', 'match');
            active = 'imported';
            draw();
        });
    }

    function draw() {
        tracker?.reviewed(account, suggestions(rows));
        const tabs = element('div', '', 'market-row');
        for (const [id, label] of Object.entries(filters)) {
            const count = rows.filter(row => group(row) === id).length;
            const tab = button(label + ' · ' + count, () => { active = id; draw(); });
            tab.setAttribute('aria-pressed', String(id === active));
            tabs.append(tab);
        }
        const submit = button('', save, true);
        const matches = new Map();
        const availableMatches = () => [...matches].filter(([row, checkbox]) =>
            !checkbox.disabled && canMarkMatch(index, row));
        const mark = button('', () => {
            for (const [row, checkbox] of availableMatches()) {
                row.selected = checkbox.checked = true;
            }
            update();
        });
        function update() {
            const count = selectedRows(rows).length;
            submit.textContent = count > 100 ? 'Выберите до 100 позиций' : 'Импортировать выбранные · ' + count;
            submit.disabled = !count || count > 100;
            const available = availableMatches().length;
            mark.hidden = !available;
            mark.disabled = count + available > 100;
            mark.textContent = 'Отметить совпадения в группе · ' + available;
        }
        const close = button('Закрыть', () => {
            rows = [];
            review.replaceChildren();
            preview.hidden = true;
        });
        const actions = element('div', '', 'market-row');
        actions.append(mark, submit, close);
        review.replaceChildren(tabs, element('p', 'Для ручного импорта отметьте позиции. Игнорирование действует в этом браузере.', 'hint'), actions);
        if (shop === 'ozon' && rows.length) review.append(receiptControls(rows));
        if (active === 'possible') {
            review.append(element('p', 'Подсказка по названию. Сверьте исполнение, протокол и комплектность по карточке товара.', 'hint'));
        }
        if (shop === 'ozon' && ['unknown', 'possible'].includes(active)) {
            review.append(element('p', 'Сверьте число упаковок по заказу. Для поиска модели можно вставить прямую ссылку или артикул товара Ozon.', 'hint'));
        }
        const visible = rows.filter(row => group(row) === active);
        if (!visible.length) review.append(element('p', 'В этой группе нет позиций.', 'hint'));
        for (const row of visible) {
            const line = element('div', '', 'purchase-line');
            line.append(element('strong', row.title));
            const info = [
                row.order_number && '№ ' + row.order_number, row.status, row.seller,
                row.product_id && 'Арт. ' + row.product_id + (row.fromImage ? ' (по фото)' : ''),
                row.variant && 'Вариант ' + row.variant, row.amount && row.amount + ' ₽',
                row.price && row.price + ' ₽/уп.',
            ];
            line.append(element('div', info.filter(Boolean).join(' · '), 'hint'));
            line.append(element('div', purchaseEvidence(row.evidence), 'hint'));
            if (row.receiptQuantity) line.append(element('div', 'Упаковок по чеку · ' + row.receiptQuantity, 'hint'));
            review.append(line);
            if (row.imported) {
                line.append(element('div', models.get(row.imported) + ' · ' + (row.quantity || '—') + ' уп.'));
                continue;
            }
            if (row.ignored) {
                line.append(button('Вернуть', () => ignoreItem(row)));
                continue;
            }
            if (row.titleHint) line.append(element('p', 'В прошлой закупке с этим названием и продавцом — '
                + models.get(row.titleHint.device_model_id) + ', арт. ' + row.titleHint.product_id + '. Сверьте карточку заказа.', 'hint'));
            if (row.rule) line.append(element('p', row.rule.conflict ? 'Расхождение с прошлыми закупками. Проверьте модель и упаковку.' :
                'По прошлой закупке — ' + row.rule.units_per_pack + ' шт. в упаковке.', 'hint'));
            const controls = element('div', '', 'market-row');
            const select = element('select', '');
            select.setAttribute('aria-label', 'Модель в каталоге');
            select.add(new Option('Выберите модель', ''));
            for (const [id, title] of models) select.add(new Option(title + ' · №' + id, id));
            select.value = row.model || '';
            const quantity = element('input', '');
            Object.assign(quantity, { type: 'number', min: 1, max: 10000, required: true, placeholder: 'Кол-во', value: row.quantity ?? '' });
            const packs = element('label', 'Упаковок');
            packs.append(quantity);
            const choose = element('input', '');
            choose.type = 'checkbox';
            choose.checked = Boolean(row.selected);
            matches.set(row, choose);
            const label = element('label', 'Выбрать');
            label.prepend(choose);
            let invalidReference = Boolean(row.referenceInput?.trim() && !purchaseReference(shop, row.referenceInput));
            function validate() {
                row.model = Number(select.value) || null;
                row.quantity = Number.isNaN(quantity.valueAsNumber) ? null : quantity.valueAsNumber;
                choose.disabled = !row.model || !quantity.checkValidity() || invalidReference;
                if (choose.disabled) choose.checked = false;
                row.selected = choose.checked;
            }
            select.onchange = quantity.oninput = choose.onchange = () => {
                validate();
                update();
            };
            validate();
            controls.append(select, packs, label, button(row.evidence.product_id ? 'Игнорировать товар' : 'Игнорировать строку', () => ignoreItem(row)));
            if (row.manualReference) {
                line.append(referenceControls(row, ({ reference, invalid, model }, value) => {
                    row.referenceInput = value;
                    invalidReference = invalid;
                    row.product_id = reference?.product_id ?? row.evidence.product_id ?? null;
                    row.variant = reference ? reference.variant : row.evidence.variant;
                    select.value = model || '';
                    choose.checked = false;
                    validate();
                    update();
                }));
            }
            line.append(controls);
        }
        update();
    }
}
