import '../css/pro-mobile.css';
import '../css/stock-print.css';
import { createIcons, ArrowLeft, RefreshCw, Package, ScanLine, ShoppingBag,
    ChevronRight, Plus, Search, Boxes, QrCode, Settings2, Truck, Send, TriangleAlert, Map as MapIcon, FolderTree,
    ClipboardList, ContactRound, Warehouse, Router, PackageOpen, Store, List, Users, ShieldCheck, Printer } from 'lucide';
import { fetchProPage } from './pro-page';
import { bindInstances } from './instances';
import { bindPurchaseUnits } from './purchase-units';
import { bindReceiptCamera } from './receipt-camera';
import { bindMobilePanel } from './mobile-panel';
import { bindClientMaintenance } from './client-maintenance';
import { mobilePage, instancePath, lastScreen } from './mobile-route';

const icons = { ArrowLeft, RefreshCw, Package, ScanLine, ShoppingBag,
    ChevronRight, Plus, Search, Boxes, QrCode, Settings2, Truck, Send, TriangleAlert, Map: MapIcon, FolderTree,
    ClipboardList, ContactRound, Warehouse, Router, PackageOpen, Store, List, Users, ShieldCheck, Printer };
const back = document.querySelector('.back');
const feedback = document.querySelector('#feedback');
const tabs = document.querySelector('.tabs');
let main = document.querySelector('main');
let request;
let saving = false;
let current = '';
let depth = 0;
let timer;
const positions = new Map();
const changed = new Set();

function message(text) {
    clearTimeout(timer);
    feedback.textContent = text;
    feedback.hidden = false;
    timer = setTimeout(() => feedback.hidden = true, 5000);
}

bindClientMaintenance(message);

function bindFilters(path, saved) {
    const filters = main.querySelector('.filters');
    if (!filters) return;
    const search = filters.querySelector('input[type=search]');
    const controls = [...filters.querySelectorAll('[name]')];
    const params = new URL(path, location.origin).searchParams;
    const reset = filters.querySelector('.clear');
    const entries = [...main.querySelectorAll('[data-entry]')].map(row =>
        [row, (row.textContent + ' ' + row.dataset.entry).toLowerCase()]);
    const details = filters.querySelector('details');
    if (details && saved) details.open = saved.open;
    search.value = saved?.query ?? '';
    for (const control of controls) {
        const value = saved?.values?.[control.name] ?? params.get(control.name) ?? '';
        if (control.type === 'checkbox') control.checked = value === '1';
        else if ([...control.options].some(option => option.value === value)) control.value = value;
    }
    function apply() {
        const query = search.value.toLowerCase().trim();
        const values = Object.fromEntries(controls.map(c => [c.name, c.type === 'checkbox' ? (c.checked ? '1' : '') : c.value]));
        const active = Object.entries(values).filter(([, value]) => value);
        let count = 0;
        for (const [row, text] of entries) {
            row.hidden = !text.includes(query) || active.some(([name, value]) => row.dataset[name] !== value);
            if (!row.hidden) count++;
        }
        main.querySelector('[data-count]').textContent = count;
        main.querySelector('.empty').hidden = !!count;
        reset.hidden = !query && !active.length;
        const add = main.querySelector('a[href^="#/pro/instances/create"]');
        if (add) add.setAttribute('href', '#/pro/instances/create' + (values.model ? '?model=' + values.model : ''));
        Object.assign(saved, { query: search.value, values, open: details?.open });
        scheduleSave();
    }
    filters.oninput = apply;
    reset.onclick = () => {
        for (const control of [search, ...controls]) {
            if (control.type === 'checkbox') control.checked = false;
            else control.value = '';
        }
        apply();
    };
    apply();
}

function bindScanner() {
    const lookup = main.querySelector('#lookup');
    if (!lookup) return;
    const open = value => {
        const path = instancePath(value);
        if (!path) {
            main.querySelector('[role=status]').textContent = 'Проверьте номер. Пример — LAPA-00000001.';
            return;
        }
        go(path);
    };
    const stop = bindReceiptCamera(main, open);
    lookup.onsubmit = event => {
        event.preventDefault();
        stop();
        open(lookup.querySelector('input').value);
    };
    return stop;
}

const owner = document.querySelector('.bar [data-user]').dataset.user;
const storageKey = 'lapa.pro.mobile.' + owner;
let storage;
try { storage = window.localStorage; } catch { /* Приватный режим без хранилища. */ }
const links = [...tabs.querySelectorAll('a')].map(a => a.hash.slice(1));
const first = links[0] ?? 'sections';
const last = lastScreen(storage, storageKey, links);
let dispose;
let saveTimer;

function snapshot() {
    const state = positions.get(depth);
    if (!state || !current) return;
    state.y = scrollY;
    state.openGroups = [...main.querySelectorAll('details[data-category][open]')].map(item => item.dataset.category);
    const sort = main.querySelector('th[aria-sort]');
    state.sort = sort && { column: sort.cellIndex, direction: sort.getAttribute('aria-sort') };
    state.x = main.querySelector('.mobile-table')?.scrollLeft;
    return state;
}

function remember() {
    clearTimeout(saveTimer);
    const state = snapshot();
    if (!state || current === 'profile') return;
    try {
        storage?.setItem(storageKey, JSON.stringify({ path: current, state }));
    } catch { /* История текущего запуска остаётся в памяти. */ }
}

function scheduleSave() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(remember, 200);
}

function show(path, content, mode) {
    remember();
    dispose?.();
    dispose = null;
    const [section, title] = mobilePage(path);
    // У восстановленной карточки при новом запуске ещё нет списка в истории Android.
    if (mode === 'start' && !depth && path !== section && links.includes(section)) {
        history.replaceState({ depth, owner }, '', '/pro/app#' + section);
        const restored = positions.get(0);
        positions.delete(0);
        if (restored) positions.set(1, restored);
        depth = 1;
        history.pushState({ depth, owner }, '', '/pro/app#' + path);
    }
    if (mode === 'push') {
        depth++;
        for (const key of positions.keys()) if (key >= depth) positions.delete(key);
    } else if (mode === 'pop') depth = history.state?.depth ?? 0;
    if (mode === 'replace' && current !== path) positions.delete(depth);
    const saved = positions.get(depth) ?? {};
    positions.set(depth, saved);
    const url = path === 'sections' ? '/pro/app' : '/pro/app#' + path;
    history[mode === 'push' ? 'pushState' : 'replaceState']({ depth, owner }, '', url);
    current = path;
    changed.clear();
    document.title = title + ' — Lapa Pro';
    back.hidden = depth === 0 && path === section && path !== 'profile';
    document.querySelector('#screen-title').textContent = title;
    for (const item of tabs.querySelectorAll('[aria-current]')) item.removeAttribute('aria-current');
    for (const item of tabs.querySelectorAll('a')) {
        if (item.hash.slice(1) !== section) continue;
        item.setAttribute('aria-current', 'page');
        item.closest('.panel-menu')?.previousElementSibling.setAttribute('aria-current', 'true');
    }
    if (content !== main) main.replaceWith(content);
    main = content;
    feedback.hidden = true;
    if (Array.isArray(saved.openGroups)) {
        for (const item of main.querySelectorAll('details[data-category]')) {
            item.open = saved.openGroups.includes(item.dataset.category);
        }
    }
    bindFilters(path, saved);
    const stopScanner = bindScanner();
    if (main.querySelector('[data-unit-card]')) bindInstances(main);
    if (main.querySelector('[data-purchase]')) bindPurchaseUnits(main);
    dispose = stopScanner ?? bindMobilePanel(main, path, saved, message, scheduleSave);
    createIcons({ icons });
    window.scrollTo(0, saved.y || 0);
    const error = main.querySelector('.errors');
    if (error) {
        for (const group of main.querySelectorAll('details:has(form):not(.stock-issue)')) group.open = true;
        error.scrollIntoView({ block: 'center' });
    }
    if (main.querySelector('.ok')) window.scrollTo(0, 0);
    remember();
}

function discard(except) {
    return ![...changed].some(form => form !== except) || confirm('Отменить несохранённые изменения?');
}

async function go(path, mode = 'push', form = null, submitter = null) {
    if (!mobilePage(path) || saving || !discard(form)) {
        if (mode === 'pop') history.pushState({ depth, owner }, '', '/pro/app#' + current);
        return;
    }
    request?.abort();
    request = new AbortController();
    const { signal } = request;
    saving = !!form;
    document.body.setAttribute('aria-busy', 'true');
    try {
        const template = ['scan', 'profile'].includes(path) && document.getElementById(path);
        if (template) {
            const content = document.createElement('main');
            content.append(template.content.cloneNode(true));
            show(path, content, mode);
            return;
        }
        const target = path === 'sections' ? '/pro/app' : path;
        if (!target.startsWith('/pro/')) throw Error('Нет доступа к разделу');
        const options = form ? { method: 'POST', body: new FormData(form, submitter), referrer: new URL(target, location.origin).href } : {};
        if (form) main.inert = true;
        const page = await fetchProPage(form?.action || target, { panel: 'mobile', signal, ...options });
        if (signal.aborted) return;
        const url = new URL(page.url);
        const next = url.pathname + url.search;
        if (!mobilePage(next)) throw Error('Не удалось открыть раздел.');
        show(next === '/pro/app' ? 'sections' : next, page.main, mode);
    } catch (error) {
        if (signal.aborted) return;
        if ((!current || mode === 'pop') && path !== first && [403, 404].includes(error.status)) {
            positions.delete(history.state?.depth ?? 0);
            return go(first, mode);
        }
        if (!current) {
            main.querySelector('.empty').textContent = 'Не удалось открыть панель. Выберите раздел внизу.';
            show('sections', main, 'replace');
        } else if (mode === 'pop') history.pushState({ depth, owner }, '', '/pro/app#' + current);
        message(error instanceof TypeError ? 'Не удалось получить ответ. Проверьте соединение и обновите данные.' :
            error.message.endsWith('404') ? 'Запись не найдена. Проверьте номер.' : error.message);
    } finally {
        if (!signal.aborted) {
            main.inert = false;
            saving = false;
            document.body.removeAttribute('aria-busy');
        }
    }
}

document.addEventListener('click', event => {
    if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey) return;
    for (const kind of ['warehouse', 'employee', 'order']) {
        const attr = 'data-show-' + kind;
        const pin = event.target.closest('[' + attr + ']');
        if (pin) return go('/pro/map?' + kind + '=' + pin.getAttribute(attr));
    }
    const control = event.target.closest('a,button,input,label,select,textarea,summary,[contenteditable]');
    const a = event.target.closest('a') ?? (!control && event.target.closest('tr')?.querySelector('a[data-open-panel]'));
    if (!a || a.target) return;
    const local = a.getAttribute('href')?.startsWith('#');
    if (!local && (!main.contains(a) || a.origin !== location.origin)) return;
    const path = local ? a.hash.slice(1) : a.pathname + a.search;
    if (!mobilePage(path)) return;
    event.preventDefault();
    a.closest('.panel-menu')?.hidePopover();
    if (path === current) window.scrollTo(0, 0);
    else go(path);
});
document.addEventListener('input', event => {
    const form = event.target.form;
    if (form?.method === 'post') changed.add(form);
});
document.addEventListener('submit', event => {
    if (event.defaultPrevented || event.target.method !== 'post' || !current.startsWith('/pro/')) return;
    event.preventDefault();
    if (event.target.querySelector('[data-hub-status]')?.value === 'retired'
        && !confirm('Списать хаб? Вернуть его в работу после списания нельзя.')) return;
    go(current, 'replace', event.target, event.submitter);
});
back.onclick = () => {
    if (depth) return history.back();
    const section = mobilePage(current)[0];
    go(links.includes(section) ? section : first, 'replace');
};
document.querySelector('.reload').onclick = () => go(current, 'replace');
window.addEventListener('beforeunload', event => { if (changed.size || saving) event.preventDefault(); });
window.addEventListener('popstate', () => go(location.hash.slice(1) || first, 'pop'));
window.addEventListener('pagehide', remember);
document.addEventListener('visibilitychange', () => { if (document.hidden) remember(); });
document.addEventListener('scroll', scheduleSave, true);
document.addEventListener('toggle', scheduleSave, true);
history.scrollRestoration = 'manual';
const fragment = location.hash.slice(1);
const sameUser = history.state?.owner === owner;
const initial = links.includes(mobilePage(fragment)?.[0]) || fragment === 'profile' ? fragment : last.path;
depth = sameUser ? history.state.depth : 0;
if (initial === last.path && last.state && typeof last.state === 'object') positions.set(depth, last.state);
if (initial === 'sections') show('sections', main, 'start');
else go(initial, 'start');
