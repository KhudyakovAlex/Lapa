import { createDockview, themeDark } from 'dockview';
import 'dockview/dist/styles/dockview.css';
import '../css/pro.css';
import { createIcons, createElement as createIcon, PawPrint, PanelLeft, CircleUser, LogOut, FolderTree, Boxes, Users,
    ShieldCheck, Columns3, PanelsTopLeft, Plus, Maximize, Minimize, X } from 'lucide';
import { bindModel } from './model';
import { bindOfferPreview } from './offer-preview';
import { bindOzonDev } from './ozon-dev';
import { restoredPanelLayout } from './panel-space';

const shell = document.querySelector('#workspace');
const nav = shell.querySelector('nav');
const links = Object.fromEntries([...nav.querySelectorAll('a')].map(a => [a.dataset.key, a.href]));
const titles = { tree: 'Категории', models: 'Модели устройств', model: 'Карточка модели',
    offers: 'Предложения', category: 'Категория', users: 'Пользователи', user: 'Пользователь',
    roles: 'Роли и права', role: 'Роль', dashboard: 'Сводка' };
const parents = { models: 'tree', model: 'models', offers: 'model', category: 'tree',
    user: 'users', role: 'roles', roles: 'users' };
const panels = new Map();
bindOzonDev(shell, panels);
const key = 'lapa.pro.v1.' + shell.dataset.user;
let expandedSpace = null;
const dock = createDockview(document.querySelector('#dock'), {
    theme: { ...themeDark, gap: 8 },
    createComponent({ id }) {
        const element = document.createElement('section');
        element.className = 'pane';
        element.dataset.panel = id;
        element.tabIndex = -1;
        element.addEventListener('input', event => {
            element.dataset.dirty = '1';
            if (event.target.form) event.target.form.dataset.changed = '1';
        });
        panels.set(id, element);
        return { element, init() {}, dispose() { panels.delete(id); } };
    },
    defaultTabComponent: 'tab',
    createTabComponent({ id }) {
        const element = document.createElement('div');
        element.className = 'pro-tab';
        const title = document.createElement('span');
        title.textContent = titles[id];
        title.title = titles[id];
        const expand = dockButton('На всё пространство', Maximize);
        expand.className = 'expand-panel';
        expand.append(createIcon(Minimize, { class: 'restore-icon', 'aria-hidden': 'true' }));
        const close = dockButton('Закрыть вкладку', X);
        element.append(title, expand, close);
        return { element, init({ api }) {
            expand.onclick = event => {
                event.stopPropagation();
                run(() => togglePanelSpace(id));
            };
            close.onclick = event => {
                event.stopPropagation();
                if (!busy && discard([id])) api.close();
            };
        } };
    },
    createRightHeaderActionComponent(group) {
        const element = document.createElement('div');
        element.className = 'group-actions';
        const close = dockButton('Закрыть все вкладки', X);
        close.onclick = event => {
            event.stopPropagation();
            if (!busy && discard(group.panels.map(panel => panel.id))) group.api.close();
        };
        element.append(close);
        return { element, init() {}, dispose() {} };
    },
});
createIcons({ icons: { PawPrint, PanelLeft, CircleUser, LogOut, FolderTree, Boxes, Users,
    ShieldCheck, Columns3, PanelsTopLeft, Plus } });
document.querySelector('#toggle').onclick = () => shell.classList.toggle('collapsed');

let timer;
function notify(text, error = false) {
    const status = document.querySelector('#notice');
    status.textContent = text;
    status.classList.toggle('warning', error);
    clearTimeout(timer);
    timer = setTimeout(() => status.textContent = '', 5500);
}

function discard(ids) {
    return !ids.some(id => panels.get(id)?.dataset.dirty) || confirm('Отменить несохранённые изменения?');
}

function dockButton(label, icon) {
    const button = document.createElement('button');
    button.type = 'button';
    button.title = label;
    button.setAttribute('aria-label', label);
    button.append(createIcon(icon, { 'aria-hidden': 'true' }));
    button.onmousedown = event => event.stopPropagation();
    return button;
}

function togglePanelSpace(id) {
    if (expandedSpace) {
        const { width, height, sizes } = expandedSpace;
        const layout = workspaceLayout();
        expandedSpace = null;
        dock.fromJSON(layout, { reuseExistingPanels: true });
        const gridGroups = dock.groups.filter(group => group.api.location.type === 'grid');
        if (width === dock.width && height === dock.height &&
            gridGroups.length === sizes.size && gridGroups.every(group => sizes.has(group.id))) {
            // Dockview округляет размеры зазоров при восстановлении вложенных групп.
            for (const group of gridGroups) {
                const size = sizes.get(group.id);
                if (group.api.width !== size.width || group.api.height !== size.height) group.api.setSize(size);
            }
        }
        return;
    }

    const target = dock.getPanel(id);
    if (!target || (target.group.api.location.type === 'grid' && dock.groups.length < 2)) return;
    if (dock.hasMaximizedGroup()) dock.exitMaximizedGroup();
    expandedSpace = {
        layout: dock.toJSON(),
        width: dock.width,
        height: dock.height,
        sizes: new Map(dock.groups.filter(group => group.api.location.type === 'grid')
            .map(group => [group.id, { width: group.api.width, height: group.api.height }])),
    };
    const group = target.group.api.location.type === 'grid' ? target.group :
        dock.groups.find(group => group.api.location.type === 'grid') || dock.addGroup();
    for (const panel of [...dock.panels]) {
        if (panel.group !== group) panel.api.moveTo({ group, skipSetActive: true });
    }
    target.api.setActive();
}

window.addEventListener('beforeunload', event => {
    if ([...panels.values()].some(p => p.dataset.dirty)) event.preventDefault();
});

function open(id, activate = true) {
    if (!dock.getPanel(id)) {
        const ref = dock.getPanel(parents[id]);
        const split = !expandedSpace && ref && innerWidth >= 820;
        const narrowTree = id === 'models' && split && dock.groups.length === 1;
        const direction = id === 'offers' || id === 'category' ? 'below' : 'right';
        dock.addPanel({
            id, title: titles[id], component: id,
            position: split ? { referencePanel: ref, direction } : undefined,
            inactive: !activate,
            initialHeight: id === 'offers' ? Math.max(210, innerHeight - 595) : undefined,
        });
        if (narrowTree) ref.group.api.setSize({ width: 250 });
    } else if (activate) dock.getPanel(id).api.setActive();
    return panels.get(id);
}

function render(id, content, url, activate = true) {
    const pane = open(id, activate);
    pane.dataset.url = url;
    delete pane.dataset.dirty;
    if (id === 'tree') {
        const closed = new Set([...pane.querySelectorAll('details[data-category]:not([open])')]
            .map(branch => branch.dataset.category));
        for (const branch of content.querySelectorAll('details[data-category]')) {
            branch.open = !closed.has(branch.dataset.category);
        }
    }
    pane.replaceChildren(content);
    if (id === 'model') bindModel(pane.firstElementChild);
    if (id === 'offers') bindOfferPreview(pane);
    if (pane.querySelector('.errors')) pane.dataset.dirty = '1';
}

function route(main) {
    const [, module, sub, action] = main.dataset.route.split('.');
    if (module === 'catalog') {
        if (sub === 'index') return 'tree';
        if (sub === 'categories') return 'category';
        return action === 'index' ? 'models' : 'model';
    }
    return sub && sub !== 'index' ? module.slice(0, -1) : module;
}

function highlight() {
    const selected = panels.get('models')?.dataset.url;
    for (const a of panels.get('tree')?.querySelectorAll('.cat-title') || []) {
        const current = !!selected && new URL(a.href).searchParams.get('category')
            === new URL(selected).searchParams.get('category');
        (a.closest('summary') || a).classList.toggle('current', current);
        if (current) a.setAttribute('aria-current', 'location');
        else a.removeAttribute('aria-current');
    }
}

async function request(url, options = {}) {
    const res = await fetch(url, { ...options, headers: { 'X-Pro-Panel': '1' } });
    if (res.status === 419 || new URL(res.url).pathname === '/pro/login') {
        location.assign('/pro/login');
        throw Error('Войдите заново');
    }
    if (!res.ok) throw Error(res.status === 403 ? 'Нет доступа к панели' : 'Ошибка загрузки · ' + res.status);
    const main = new DOMParser().parseFromString(await res.text(), 'text/html').querySelector('main[data-route]');
    if (!main) throw Error('Не удалось загрузить панель');
    return [main, res.url];
}

function display(main, url, only = null, activate = true) {
    const id = route(main);
    const card = main.querySelector('[data-model]');
    const offers = card?.querySelector('[data-offers]');
    offers?.remove();
    card?.remove();
    const status = main.querySelector('.ok');
    if (status) { notify(status.textContent); status.remove(); }
    const error = main.querySelector('.errors') || card?.querySelector('.errors') || offers?.querySelector('.errors');
    if (error) notify(error.textContent, true);
    if (!only || only === id) render(id, main, url, activate);
    if (card && (!only || only === 'model')) render('model', card, url, activate);
    else if (!card && id === 'models' && (!only || only === 'model') && panels.has('model')) {
        emptyPanel('model', url, 'Выберите модель в списке.');
    }
    if (only === 'offers' || (!only && panels.has('offers'))) {
        if (offers) render('offers', offers, url, only === 'offers' && activate);
        else if (['models', 'model'].includes(id)) {
            emptyPanel('offers', url, id === 'model' ? 'Сначала сохраните модель.' : 'Выберите модель в списке.');
        }
    }
    if (only && !panels.get(only)?.dataset.url) dock.getPanel(only)?.api.close();
    if (activate && card && !only) dock.getPanel('model')?.api.setActive();
    highlight();
}

function emptyPanel(id, url, text) {
    const hint = document.createElement('p');
    hint.className = 'hint';
    hint.textContent = text;
    render(id, hint, url, false);
}

async function refresh(id, url = links[id]) {
    if (!url || panels.get(id)?.dataset.dirty) return;
    display(...await request(url), id, false);
}

function closeCards(...ids) {
    for (const id of ids) dock.getPanel(id)?.api.close();
}

async function navigate(main, url, source, submitted = false) {
    const id = route(main);
    const hasCard = main.querySelector('[data-model]');
    const invalid = main.querySelector('.errors');
    const affected = id === 'models' || id === 'model' ? ['model', 'offers'] : [id];
    if (parents[source] === id && source !== 'models') affected.push(source);
    if (!submitted && !discard(affected)) return;
    if (id === 'models' && !panels.has('tree')) await refresh('tree');
    if (parents[source] === id && !['models', 'model'].includes(source) && !hasCard) closeCards(source);
    display(main, url);
    if (source === 'offers' && hasCard) dock.getPanel('offers')?.api.setActive();
    if (!submitted || invalid) return;
    if (id === 'tree' && panels.has('models')) await refresh('models', panels.get('models').dataset.url);
    if (id === 'models' && source !== 'offers' && panels.has('tree')) await refresh('tree');
    if (['roles', 'role', 'users'].includes(id)) {
        for (const other of ['roles', 'users']) if (other !== id && panels.has(other)) await refresh(other);
    }
}

// Последовательные запросы сохраняют порядок переходов и Laravel flash-сообщений.
let busy = false;
async function run(action) {
    if (busy) return;
    busy = true;
    shell.setAttribute('aria-busy', 'true');
    try { await action(); persist(); }
    catch (err) { notify(err.message, true); }
    finally { busy = false; shell.removeAttribute('aria-busy'); }
}

shell.addEventListener('click', event => {
    const a = event.target.closest('a');
    if (!a || a.target || event.ctrlKey || event.metaKey || event.shiftKey || a.origin !== location.origin) return;
    event.preventDefault();
    if (innerWidth <= 760) shell.classList.remove('collapsed');
    const source = a.closest('.pane')?.dataset.panel;
    if (a.dataset.key && dock.getPanel(a.dataset.key)) {
        dock.getPanel(a.dataset.key).api.setActive();
        return;
    }
    if (a.classList.contains('brand')) return run(() => layout(links.tree ? 'catalog' : 'access'));
    if (a.closest('.category-actions')) a.closest('.category-actions').hidePopover();
    if (a.hasAttribute('data-open-offers')) {
        if (panels.has('offers')) dock.getPanel('offers').api.setActive();
        else run(async () => display(...await request(a.href), 'offers'));
        return;
    }
    run(async () => navigate(...await request(a.href), source));
});

shell.addEventListener('submit', event => {
    const form = event.target;
    const pane = form.closest('.pane');
    if (!pane || event.defaultPrevented) return;
    event.preventDefault();
    const id = pane.dataset.panel;
    const body = new FormData(form);
    const affected = ['models', 'model', 'offers'].includes(id) ? ['model', 'offers'] : [id];
    const editing = form.id === 'model-save' || form.id.startsWith('offer-') ||
        (!form.classList.contains('inline-form') && body.get('_method') !== 'delete');
    const otherChanges = [...pane.querySelectorAll('form[data-changed]')].some(item => item !== form);
    if (!discard(affected.filter(other => other !== id || !editing || otherChanges))) return;
    run(async () => {
        const result = await request(form.action, { method: 'POST', body, referrer: pane.dataset.url });
        await navigate(...result, id, true);
    });
});

function workspaceLayout() {
    const current = dock.toJSON();
    return expandedSpace ? restoredPanelLayout(expandedSpace.layout, current, dock.activePanel?.id) : current;
}
function snapshot() {
    return { layout: workspaceLayout(), urls: Object.fromEntries([...panels].map(([id, p]) => [id, p.dataset.url])) };
}
function read(name) {
    try { return JSON.parse(localStorage.getItem(key + name)); } catch { return null; }
}
function save(name, value) {
    try { localStorage.setItem(key + name, JSON.stringify(value)); }
    catch { notify('Не удалось сохранить раскладку', true); }
}
function persist() {
    if (!panels.size) expandedSpace = null;
    shell.classList.toggle('space-expanded', !!expandedSpace);
    for (const button of shell.querySelectorAll('.expand-panel')) {
        const label = expandedSpace ? 'Вернуть раскладку' : 'На всё пространство';
        button.title = label;
        button.setAttribute('aria-label', label);
        button.disabled = !expandedSpace && dock.groups.length === 1 && dock.groups[0].api.location.type === 'grid';
    }
    for (const a of nav.querySelectorAll('a')) {
        a.classList.toggle('opened', panels.has(a.dataset.key));
        a.classList.toggle('active', dock.activePanel?.id === a.dataset.key);
    }
    if ([...panels.values()].every(p => p.dataset.url)) save('', snapshot());
}
dock.onDidLayoutChange(() => { if (!busy) persist(); });

async function layout(name) {
    if (!discard([...panels.keys()])) return;
    expandedSpace = null;
    if (innerWidth <= 760) shell.classList.remove('collapsed');
    dock.clear();
    const ids = name === 'catalog' ? ['tree', 'models'] : ['users', 'roles'];
    for (const id of ids) if (links[id]) await refresh(id);
    if (!panels.size) await refresh('dashboard', location.origin + '/pro');
}

async function restore(state) {
    if (!discard([...panels.keys()])) return;
    expandedSpace = null;
    if (innerWidth <= 760) shell.classList.remove('collapsed');
    const cache = new Map();
    dock.fromJSON(state.layout);
    for (const id of [...panels.keys()]) {
        const url = state.urls[id];
        const root = ['category', 'tree'].includes(id) ? 'tree' :
            ['model', 'offers'].includes(id) ? 'models' : links[id] ? id : parents[id];
        if (!links[root] || typeof url !== 'string' || !(url === links[root] || url.startsWith(links[root] + '/') ||
            url.startsWith(links[root] + '?'))) {
            closeCards(id);
            continue;
        }
        try {
            if (!cache.has(url)) cache.set(url, await request(url));
            const [main, href] = cache.get(url);
            display(main.cloneNode(true), href, id, false);
        } catch (err) { closeCards(id); notify(err.message, true); }
    }
    if (!panels.size) await layout(links.tree ? 'catalog' : 'access');
}

const presets = new Map(read('.presets') || []);
function showPresets() {
    const list = document.querySelector('#presets');
    list.replaceChildren();
    for (const [name, state] of presets) {
        const row = document.createElement('div');
        const apply = document.createElement('button');
        apply.textContent = name;
        apply.onclick = () => run(() => restore(state));
        const remove = document.createElement('button');
        remove.textContent = '×';
        remove.title = 'Удалить раскладку';
        remove.onclick = () => {
            if (confirm('Удалить раскладку «' + name + '»?')) {
                presets.delete(name);
                showPresets();
            }
        };
        row.append(apply, remove);
        list.append(row);
    }
    save('.presets', [...presets]);
}
showPresets();
document.querySelector('#save').onclick = () => {
    const name = prompt('Название раскладки')?.trim();
    if (!name || !panels.size || busy) return;
    if (presets.has(name) && !confirm('Заменить раскладку?')) return;
    presets.set(name, snapshot());
    showPresets();
};
for (const button of nav.querySelectorAll('[data-layout]')) {
    button.onclick = () => run(() => layout(button.dataset.layout));
}

const initial = document.querySelector('body > main');
initial.remove();
document.title = 'Lapa Pro';
const saved = read('');
run(async () => {
    if (route(initial) === 'dashboard') {
        if (saved?.layout) {
            try { await restore(saved); return; } catch { dock.clear(); }
        }
        await layout(links.tree ? 'catalog' : 'access');
    } else {
        const url = location.href;
        history.replaceState(null, '', '/pro');
        const offers = new URL(url).hash === '#offers' ? initial.cloneNode(true) : null;
        await navigate(initial, url);
        if (offers) display(offers, url, 'offers');
    }
});
