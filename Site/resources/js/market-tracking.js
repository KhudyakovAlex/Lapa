import { loadMatching, request } from './market-api.js';

const interval = 24 * 60 * 60 * 1000;

export function observations(imported, rows) {
    const matches = new Map();
    for (const { line_key, status, uncertain, product_id, articleSource } of rows) {
        if (!Object.hasOwn(imported, line_key) || !status || uncertain) continue;
        if (articleSource === 'card' && imported[line_key].product_id && imported[line_key].product_id !== product_id) continue;
        const previous = matches.get(line_key);
        if (previous === null || (previous && previous.status !== status)) {
            matches.set(line_key, null);
            continue;
        }
        matches.set(line_key, { line_key, status_revision: imported[line_key].status_revision, status });
    }
    return [...matches.values()].filter(Boolean);
}

export function trackPurchases(shell, base, checkAccount, notify) {
    const popup = shell.querySelector('#market-alerts');
    if (!popup || !base) return;
    const badge = shell.querySelector('#market-alert-count');
    const user = shell.dataset.user;
    const prefix = 'lapa.watch.' + user + '.';
    const signal = prefix + 'alerts';
    const accounts = () => Object.keys(localStorage).filter(key => key.startsWith(prefix))
        .map(key => key.slice(prefix.length)).filter(id => /^\d+$/.test(id));
    const visible = id => shell.querySelector('[data-account-id="' + id + '"]');
    const endpoint = id => base + '/' + id + '/tracking';
    const last = new Map();
    let sequence = 0;
    let summaryVersion = 0;

    async function refreshSummary() {
        const node = shell.querySelector('[data-summary]');
        if (!node) return;
        const version = ++summaryVersion;
        try {
            const result = await request(node.dataset.summary);
            if (node.isConnected && version === summaryVersion && String(result.user) === user) node.innerHTML = result.html;
        } catch {
            if (node.isConnected && version === summaryVersion) notify('Не удалось обновить сводку закупок.', true);
        }
    }

    function renderSettings(row) {
        const saved = setting(row.dataset.accountId);
        const active = saved?.key === row.dataset.connection;
        row.querySelector('[data-automatic]').checked = active;
        row.querySelector('[data-discover]').checked = active && !!saved.discover;
        const button = row.querySelector('[data-suggestions]');
        const count = active && saved.discover ? saved.pending?.length : 0;
        button.hidden = !count;
        button.textContent = 'К сверке · ' + (count || 0);
    }

    // В браузере сохраняем только отпечатки предложенных строк внутри подключения.
    function reviewed(id, key, rows, announce = false) {
        const saved = setting(id);
        if (!saved?.discover || saved.key !== key) return;
        const pending = rows.map(row => row.line_key);
        const fresh = pending.filter(hash => !saved.pending?.includes(hash));
        localStorage.setItem(prefix + id, JSON.stringify({ ...saved, pending }));
        const row = visible(id);
        if (row) renderSettings(row);
        if (announce && fresh.length) notify('Мои маркетплейсы · новых позиций для сверки — ' + fresh.length);
    }

    function setting(id) {
        try { return JSON.parse(localStorage.getItem(prefix + id)); }
        catch { return null; }
    }

    async function alerts(ids) {
        const version = ++sequence;
        const data = await request(popup.dataset.url, ids ? { ids } : undefined);
        if (version !== sequence) return;
        if (String(data.user) !== user) {
            badge.hidden = true;
            popup.replaceChildren();
            popup.hidePopover();
            return;
        }
        if (ids) localStorage.setItem(signal, String(Date.now()));
        badge.hidden = !data.count;
        badge.textContent = 'Закупки · ' + data.count;
        popup.replaceChildren();
        if (!data.count) {
            popup.hidePopover();
            return;
        }
        const title = document.createElement('strong');
        title.textContent = 'Изменения заказов · ' + data.count;
        popup.append(title);
        for (const event of data.events) {
            const entry = document.createElement('div');
            const name = document.createElement(popup.dataset.stock === '1' ? 'a' : 'strong');
            if (name.tagName === 'A') {
                name.href = base + '/purchases/' + event.purchase;
                name.onclick = () => popup.hidePopover();
            }
            name.textContent = '№' + event.purchase + ' · ' + event.title + (event.archived_at ? ' · В архиве' : '');
            const source = document.createElement('small');
            const time = new Date(event.created_at.replace(' ', 'T') + 'Z').toLocaleString('ru-RU');
            source.textContent = [event.shop, event.account_name, time].join(' · ');
            entry.append(name, source, (event.previous_status || 'Нет данных') + ' → ' + event.status);
            popup.append(entry);
        }
        const read = document.createElement('button');
        read.type = 'button';
        read.textContent = 'Отметить показанные прочитанными';
        read.onclick = async () => {
            read.disabled = true;
            try { await alerts(data.events.map(event => event.id)); }
            catch { notify('Не удалось отметить уведомления.', true); }
            finally { read.disabled = false; }
        };
        popup.append(read);
    }

    function show(id, text, warning = false) {
        last.set(id, { text, warning });
        const output = visible(id)?.querySelector('[data-track-result]');
        if (!output) return;
        output.textContent = text;
        output.dataset.result = warning ? 'warning' : 'match';
    }

    async function record(id, key, imported, rows, report) {
        const updates = observations(imported, rows);
        const total = Object.keys(imported).length;
        if (!total) return show(id, 'Пока нет импортированных позиций.');
        let checked = 0, changed = 0, moved = 0;
        for (let i = 0; i < updates.length; i += 500) {
            const result = await request(endpoint(id), { connection_key: key, rows: updates.slice(i, i + 500) });
            for (const [purchase, status] of Object.entries(result.checked)) {
                const label = shell.querySelector('[data-observed="' + purchase + '"]');
                if (label && label.textContent !== status) {
                    label.textContent = status;
                    const notice = label.closest('[data-purchase]')?.querySelector('[data-stage-notice]');
                    if (notice) notice.hidden = false;
                }
                checked++;
            }
            changed += result.changed;
            if (report) Object.assign(report, { checked, changed });
            for (const [purchase, count] of Object.entries(result.moved || {})) {
                moved += count;
                const card = shell.querySelector('[data-purchase="' + purchase + '"]');
                if (card) {
                    card.querySelector('[data-stage-notice]').hidden = false;
                }
            }
        }
        const time = new Date().toLocaleTimeString('ru-RU');
        const missing = checked < total ? ' Остальные статусы не подтверждены.' : '';
        const message = moved ? ' Переведено в путь — ' + moved + ' шт.' : '';
        show(id, time + ' · Проверено ' + checked + ' из ' + total + '. Изменений — ' + changed + '.' + message + missing, !!missing);
        if (checked) await refreshSummary();
        if (moved) notify('В пути на склад — ещё ' + moved + ' шт.');
        if (changed) {
            notify('Изменились статусы закупок · ' + changed);
            localStorage.setItem(signal, String(Date.now()));
            await alerts();
        }
    }

    async function scan(id, key, auto) {
        const button = visible(id)?.querySelector('[data-track]');
        if (button) button.disabled = true;
        let report, journal;
        try {
            await navigator.locks.request(prefix + id, { ifAvailable: true }, async lock => {
                if (!lock) return show(id, 'Проверка уже запущена.');
                const saved = setting(id);
                if (auto && (saved?.key !== key || saved.next > Date.now())) return;
                const discover = auto && saved.discover;
                if (saved?.key === key && (auto || !saved.discover)) {
                    localStorage.setItem(prefix + id, JSON.stringify({ ...saved, next: Date.now() + interval }));
                }
                show(id, discover ? 'Ищем новые позиции и проверяем статусы…' : 'Проверяем статусы в магазине…');
                const data = await request(endpoint(id));
                if (data.key !== key || String(data.user) !== user) throw Error('Обновите подключение в Pro.');
                if (auto && data.journal) {
                    journal = data.journal;
                    report = { discover: Boolean(discover), checked: 0, changed: 0, added: 0, skipped: 0, failure: null };
                }
                const stage = value => { if (report) report.failure = value; };
                stage('extension');
                if (!document.documentElement.dataset.lapaTracking) throw Error('Обновите расширение Лапы до 1.7.0 и перезагрузите Pro.');
                stage(null);
                if (!data.targets.length && !discover) return show(id, 'Пока нет импортированных позиций.');
                if (auto && setting(id)?.key !== key) return;
                stage('extension');
                if (discover && !document.documentElement.dataset.lapaDiscovery) throw Error('Для поиска обновите расширение Лапы до 1.8.0 и перезагрузите Pro.');
                stage('read');
                const result = await checkAccount(shell, key, !!discover, discover ? { shop: data.shop } : { shop: data.shop, targets: data.targets });
                stage(null);
                if (auto && setting(id)?.key !== key) return;
                if (result.key !== key || !result.rows) {
                    stage(result.key && result.key !== key ? 'account' : 'read');
                    throw Error(result.error || 'Аккаунт не подтверждён.');
                }
                if (report) report.skipped = result.skipped || 0;
                const account = visible(id);
                const label = account?.closest('[data-shop]')?.querySelector('[data-account-status]');
                if (label) {
                    label.dataset.result = 'match';
                    label.textContent = 'Распознан аккаунт «' + account.querySelector('strong').textContent + '» · ' + new Date().toLocaleTimeString('ru-RU');
                }
                if (discover) {
                    stage('reconcile');
                    const [catalog, { catalogIndex, reviewRows, suggestions, reconcile }] = await Promise.all([
                        request(base + '/' + id + '/purchases'), loadMatching(),
                    ]);
                    if (catalog.key !== key || !setting(id)?.discover) return;
                    const rows = await reviewRows([user, data.shop, key], catalogIndex(data.shop, catalog.offers), catalog.imported, result.rows, localStorage, catalog.rules);
                    if (catalog.reconcile) {
                        const added = await reconcile(shell, catalog, rows, result.rows, async targets => {
                            const checked = await checkAccount(shell, key, false, { shop: data.shop, targets });
                            if (checked.key !== key || !checked.rows || setting(id)?.key !== key || !setting(id)?.discover) throw Error('Повторная проверка не пройдена.');
                            return checked.rows;
                        }, count => { if (report) report.added = count; });
                        if (added) notify('Автоматически добавлено партий — ' + added);
                        await refreshSummary();
                    }
                    reviewed(id, key, suggestions(rows), true);
                    // При неполном списке отдельно проверяем пропущенные старые заказы.
                    const seen = new Set(rows.map(row => row.line_key));
                    const missing = data.targets.filter(item => !seen.has(item.line_key));
                    if (result.skipped && missing.length && data.shop !== 'wb') {
                        const extra = await checkAccount(shell, key, false, { shop: data.shop, targets: missing });
                        if (extra.key === key && extra.rows) result.rows.push(...extra.rows);
                    }
                    stage(null);
                    if (setting(id)?.key !== key || !setting(id)?.discover) return;
                }
                stage('tracking');
                await record(id, key, Object.fromEntries(data.targets.map(item => [item.line_key, item])), result.rows, report);
                stage(null);
                if (discover && result.skipped) show(id, last.get(id).text + ' Пропущено заказов или строк — ' + result.skipped + '.', true);
            });
        } catch (error) {
            show(id, error instanceof TypeError ? 'Проверьте вход в Pro и соединение.' : error.message, true);
        } finally {
            if (button) button.disabled = false;
            if (report) {
                try { await request(journal, { connection_key: key, ...report }); }
                catch { notify('Не удалось записать результат автопроверки.', true); }
            }
        }
    }

    async function poll() {
        for (const id of accounts()) {
            const saved = setting(id);
            if (saved?.key && saved.next <= Date.now()) await scan(id, saved.key, true);
        }
    }

    const inbox = () => alerts().catch(() => {});
    window.addEventListener('storage', event => {
        if (event.key === signal) inbox();
        else if (event.key?.startsWith(prefix)) {
            const id = event.key.slice(prefix.length);
            if (!/^\d+$/.test(id)) return;
            const row = visible(id);
            if (row?.querySelector('[data-automatic]')) renderSettings(row);
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            inbox();
            poll();
        }
    });
    inbox();
    poll();
    setInterval(poll, 60000);
    setInterval(() => {
        if (!document.hidden && !popup.matches(':popover-open')) inbox();
    }, 300000);

    return {
        refreshSummary,
        reviewed(account, rows) {
            reviewed(account.dataset.accountId, account.dataset.connection, rows);
        },
        bind(account) {
            const { accountId: id, connection: key } = account.dataset;
            const toggle = account.querySelector('[data-automatic]');
            const discovery = account.querySelector('[data-discover]');
            renderSettings(account);
            discovery.onchange = () => {
                toggle.checked = true;
                localStorage.setItem(prefix + id, JSON.stringify({ key, next: 0, discover: discovery.checked }));
                renderSettings(account);
                scan(id, key, true);
            };
            toggle.onchange = () => {
                if (!toggle.checked) {
                    localStorage.removeItem(prefix + id);
                    renderSettings(account);
                    show(id, 'Автопроверка отключена.');
                    return;
                }
                localStorage.setItem(prefix + id, JSON.stringify({ key, next: 0 }));
                scan(id, key, true);
            };
            account.querySelector('[data-track]').onclick = () => scan(id, key, false);
            const state = last.get(id);
            if (state) show(id, state.text, state.warning);
        },
        forget(key) {
            for (const id of accounts()) if (setting(id)?.key === key) localStorage.removeItem(prefix + id);
        },
        async observe(account, imported, rows) {
            const { accountId: id, connection: key } = account.dataset;
            if (!Object.keys(imported).length) return;
            try { await record(id, key, imported, rows); }
            catch { show(id, 'Не удалось обновить статусы. Повторите проверку.', true); }
        },
    };
}
