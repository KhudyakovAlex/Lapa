import { createDockview, themeDark } from 'dockview';
import 'dockview/dist/styles/dockview.css';
import '../css/pro.css';
import '../css/stock-print.css';
import '../css/address-field.css';
import { createIcons, createElement as createIcon, PawPrint, PanelLeft, CircleUser, LogOut, FolderTree, Boxes, Users, Warehouse, ContactRound, ClipboardList,
    ShieldCheck, Columns3, PanelsTopLeft, Plus, Maximize, Minimize, X, Package, PackageOpen, Router, Store, Save, Upload,
    List, Map as MapIcon } from 'lucide';
import { bindTree, bindHub, bindOrder } from './panel-forms';
import { bindModel } from './model';
import { bindModelActions } from './model-actions';
import { bindOfferPreview } from './offer-preview';
import { bindOzonDev } from './ozon-dev';
import { restoredPanelLayout } from './panel-space';
import { panelPrefetch } from './panel-prefetch';
import { fetchProPage } from './pro-page';
import { bindTableSort } from './table-sort';
import { bindTableWindow, disposeTableWindow, updateTableWindow } from './table-window';
import { bindInstances } from './instances';
import { checkAccount } from './market-api';
import { trackPurchases } from './market-tracking';
import { renderServiceIcons } from './service-icons';
import { bindMapPlacement } from './map-placement';
import { bindClientMaintenance } from './client-maintenance';

const shell = document.querySelector('#workspace');
const nav = shell.querySelector('nav');
for (const group of nav.querySelectorAll('details[data-nav-group]')) {
    const storageKey = 'lapa.pro.nav.' + shell.dataset.user + '.' + group.dataset.navGroup;
    try { group.open = localStorage.getItem(storageKey) === 'open'; }
    catch { /* Группа остаётся свёрнутой без сохранённого состояния. */ }
    group.addEventListener('toggle', () => {
        try { localStorage.setItem(storageKey, group.open ? 'open' : 'closed'); }
        catch { /* Меню работает и без хранилища. */ }
    });
}
const scaleSelect = shell.querySelector('#pro-scale');
const scaleKey = 'lapa.pro.scale';
function applyScale() {
    shell.style.setProperty('--pro-scale', Number(scaleSelect.value) / 100);
}
try {
    const savedScale = localStorage.getItem(scaleKey);
    if ([...scaleSelect.options].some(option => option.value === savedScale)) scaleSelect.value = savedScale;
} catch { /* Хранилище браузера может быть недоступно. */ }
applyScale();
scaleSelect.addEventListener('change', () => {
    applyScale();
    try { localStorage.setItem(scaleKey, scaleSelect.value); }
    catch { /* Масштаб применяется и без сохранения. */ }
});

const links = Object.fromEntries([...nav.querySelectorAll('a')].map(a => [a.dataset.key, a.href]));
const inventoryPanel = ['instances', 'hubs', 'hub-models', 'kits', 'warehouses', 'employees', 'orders'].find(id => links[id]);
const mapObjects = ['warehouse', 'employee', 'order'];
const defaultLayout = links.tree ? 'catalog' : inventoryPanel ? 'inventory' : 'access';
const titles = { tree: 'Категории', models: 'Модели', model: 'Карточка модели',
    marketplaces: 'Мои маркетплейсы', protocols: 'Протоколы', 'marketplace-directory': 'Маркетплейсы',
    'hub-models': 'Модели хабов', 'hub-model': 'Модель хаба', 'firmware-versions': 'Версии прошивки',
    instances: 'Экземпляры', instance: 'Карточка экземпляра', issues: 'Проблемы экземпляра',
    employees: 'Сотрудники', employee: 'Сотрудник', orders: 'Заказы', order: 'Заказ',
    warehouses: 'Склады', warehouse: 'Склад', hubs: 'Хабы', hub: 'Хаб', kits: 'Комплекты', kit: 'Комплект',
    offers: 'Предложения', category: 'Категория', users: 'Пользователи', user: 'Пользователь',
    roles: 'Роли и права', role: 'Роль', dashboard: 'Сводка', map: 'Карта' };
const parents = { models: 'tree', model: 'models', offers: 'model', category: 'tree',
    instance: 'instances', issues: 'instance', order: 'orders',
    employee: 'employees', warehouse: 'warehouses', hub: 'hubs', 'hub-model': 'hub-models', kit: 'kits',
    user: 'users', role: 'roles', roles: 'users' };
const panels = new Map();
const maps = new WeakMap();
const locationEditors = new WeakMap();
const pendingOffers = new WeakMap();
const modelCards = new Map();
const modelListTags = new WeakMap();
const selectedModels = new WeakMap();
let modelActions;
bindOzonDev(shell, panels, pendingOffers, modelCards, refresh);
const key = 'lapa.pro.v1.' + shell.dataset.user;
let expandedSpace = null;

// При переключении вкладок Dockview отсоединяет неактивную панель от документа.
function keepTableScroll(pane, api) {
    const positions = new WeakMap();
    pane.addEventListener('scroll', () => {
        if (pane.clientHeight && pane.firstElementChild) {
            positions.set(pane.firstElementChild, { top: pane.scrollTop, left: pane.scrollLeft });
        }
    }, { passive: true });
    return api.onDidVisibilityChange(({ isVisible }) => {
        if (!isVisible) return;
        queueMicrotask(() => {
            const position = positions.get(pane.firstElementChild);
            if (pane.isConnected && position) pane.scrollTo(position);
        });
    });
}

const dock = createDockview(document.querySelector('#dock'), {
    theme: { ...themeDark, gap: 8 },
    createComponent({ id }) {
        const element = document.createElement('section');
        element.className = 'pane';
        element.dataset.panel = id;
        element.tabIndex = -1;
        element.addEventListener('input', event => {
            if (id === 'instances' || id === 'map' || event.target.matches('[data-automatic], [data-discover], [data-segment-filter], [data-archive-filter], [data-scan], [data-receipt] input, [data-movement] input[type=checkbox]') || event.target.closest('[data-preview]')) return;
            if (event.target.closest('[data-pro-map]')) return;
            element.dataset.dirty = '1';
            if (event.target.form) event.target.form.dataset.changed = '1';
        });
        panels.set(id, element);
        let visibility;
        return { element, init({ api }) {
            if (id === 'models' || id === 'instances') visibility = keepTableScroll(element, api);
        }, dispose() {
            visibility?.dispose();
            disposeTableWindow(element);
            if (id === 'models') {
                modelActions?.disconnect();
                modelActions = null;
            }
            detachMapContent(element);
            panels.delete(id);
        } };
    },
    defaultTabComponent: 'tab',
    createTabComponent({ id }) {
        const element = document.createElement('div');
        element.className = 'pro-tab';
        const title = document.createElement('span');
        title.textContent = titles[id];
        title.title = titles[id];
        const expand = dockButton('На всё пространство', Maximize);
        expand.classList.add('expand-panel');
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
createIcons({ icons: { PawPrint, PanelLeft, CircleUser, LogOut, FolderTree, Boxes, Users, Warehouse, ContactRound, ClipboardList,
    ShieldCheck, Columns3, PanelsTopLeft, Plus, Package, PackageOpen, Router, Store, Save, List, Map: MapIcon } });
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
    button.className = 'service-action';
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

function open(id, activate = true, parent = parents[id]) {
    if (!dock.getPanel(id)) {
        const ref = dock.getPanel(parent);
        const split = !expandedSpace && ref && innerWidth >= 820;
        const narrowTree = id === 'models' && split && dock.groups.length === 1;
        const direction = ['offers', 'category', 'issues'].includes(id) ? 'below' : 'right';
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
    const previousStock = id === 'instances' && !activate && pane.dataset.url === url ? pane.querySelector('[data-stock]') : null;
    pane.dataset.url = url;
    delete pane.dataset.dirty;
    if (id === 'tree') {
        const expanded = new Set([...pane.querySelectorAll('details[data-category][open]')]
            .map(branch => branch.dataset.category));
        for (const branch of content.querySelectorAll('details[data-category]')) {
            branch.open = expanded.has(branch.dataset.category);
        }
        bindTree(content);
    }
    const previousSort = pane.querySelector('th[aria-sort]');
    const segment = pane.querySelector('[data-segment-filter]')?.value;
    const archive = pane.querySelector('[data-archive-filter]')?.value;
    disposeTableWindow(pane);
    detachMapContent(pane);
    pane.replaceChildren(content);
    renderServiceIcons(pane);
    bindTableSort(pane, previousSort);
    if (id === 'instances' || id === 'instance') bindInstances(pane, previousStock);
    if (id === 'hub' || id === 'hub-model') bindHub(pane, id);
    if (id === 'marketplaces') {
        content.inert = true;
        import('./marketplaces').then(({ bindMarketplaces }) => {
            if (content.parentNode !== pane) return;
            bindMarketplaces(pane, tracker);
            content.inert = false;
        }).catch(() => notify('Не удалось загрузить закупки. Откройте панель заново.', true));
    }
    if (id === 'models') {
        modelActions?.disconnect();
        selectedModels.set(pane, pane.querySelector('tr.selected'));
        pane.toggleAttribute('data-part-counts', !!pane.querySelector('[data-part-counts]'));
        bindModelFilters(pane, segment, archive);
        modelActions = bindModelActions(pane);
    }
    if (id === 'models') bindTableWindow(pane, modelActions?.show);
    if (id === 'instances') bindTableWindow(pane);
    if (id === 'model') bindModel(pane.firstElementChild);
    if (id === 'offers') bindOfferPreview(pane);
    if (id === 'map') maps.set(pane, attachMap(pane));
    if (id === 'order') bindOrder(pane.querySelector('[data-order-form]'));
    if (mapObjects.includes(id)) {
        const editor = bindMapPlacement(pane, id, () => placementMap(id), notify);
        locationEditors.set(pane, editor);
        maps.get(panels.get('map'))?.then(map => editor?.attach(map));
    }
    if (pane.querySelector('.errors')) pane.dataset.dirty = '1';
}

function detachMapContent(pane) {
    locationEditors.get(pane)?.destroy();
    locationEditors.delete(pane);
    maps.get(pane)?.then(map => map?.destroy());
    maps.delete(pane);
}

async function attachMap(pane) {
    const container = pane.querySelector('[data-pro-map]');
    if (!container) return;
    const isCurrent = () => panels.get(pane.dataset.panel) === pane && pane.contains(container);
    try {
        const [{ mountAddressMap }, { objectMap }] = await Promise.all([
            import('./address-map/index'), import('./object-map'),
        ]);
        if (!isCurrent()) return;
        const map = objectMap(pane, container, mountAddressMap, {
            theme: 'dominion', attributionControl: false,
            regionBoundaries: container.dataset.regionBoundaries,
            regionAreas: container.dataset.regionAreas,
            countryMask: container.dataset.countryMask,
            regionalOverview: container.dataset.regionalOverview,
        });
        for (const kind of mapObjects) locationEditors.get(panels.get(kind))?.attach(map);
        return map;
    } catch {
        if (isCurrent()) container.textContent = 'Не удалось загрузить карту. Откройте вкладку заново.';
    }
}

function bindModelFilters(pane, segment = '', archive = '') {
    const filter = pane.querySelector('[data-segment-filter]');
    const state = pane.querySelector('[data-archive-filter]');
    if (!filter || !state) return;
    const rows = pane.querySelectorAll('tr[data-segment]');
    const empty = pane.querySelector('[data-segment-empty]');
    filter.value = segment;
    state.value = archive;
    function apply() {
        let visible = 0;
        for (const row of rows) {
            const hidden = (!!filter.value && row.dataset.segment !== filter.value)
                || (!!state.value && row.dataset.archive !== state.value);
            if (row.hidden !== hidden) row.hidden = hidden;
            if (!hidden) visible++;
        }
        empty.hidden = !rows.length || visible > 0;
        pane.classList.toggle('segment-filtered', !!filter.value || !!state.value);
        updateTableWindow(pane);
    }
    filter.addEventListener('change', apply);
    state.addEventListener('change', apply);
    // Новая таблица уже показывает все строки, если фильтры не заданы.
    if (filter.value || state.value) apply();
    else pane.classList.remove('segment-filtered');
}

function route(main) {
    const [, module, sub, action] = main.dataset.route.split('.');
    if (module === 'marketplaces') return module;
    if (module === 'instances' && sub === 'issues') return 'issues';
    if (module === 'catalog') {
        if (sub === 'index') return 'tree';
        if (sub === 'categories') return 'category';
        return action === 'index' ? 'models' : 'model';
    }
    return sub && sub !== 'index' ? module.slice(0, -1) : module;
}

function highlight() {
    const selected = panels.get('models')?.dataset.url;
    const category = selected && new URL(selected).searchParams.get('category');
    for (const a of panels.get('tree')?.querySelectorAll('.cat-title') || []) {
        const current = !!selected && new URL(a.href).searchParams.get('category') === category;
        (a.closest('summary') || a).classList.toggle('current', current);
        if (current) a.setAttribute('aria-current', 'location');
        else a.removeAttribute('aria-current');
    }
}

async function request(url, { panel = '1', reuseList, ...options } = {}) {
    const tag = reuseList && reuseList.dataset.url === url && modelListTags.get(reuseList.firstElementChild);
    const page = await fetchProPage(url, { ...options, panel, tag });
    if (!page) return null;
    const { main } = page;
    if (panel === '1' && main.dataset.route === 'pro.catalog.models.index'
        && !main.querySelector('[data-model],.errors,.ok')) modelListTags.set(main, page.tag);
    return [main, page.url];
}

function rememberCard(card, options = null) {
    const id = card.querySelector('#model-save')?.dataset.modelId;
    if (!id || card.querySelector('.errors')) return;
    if (modelCards.size >= 12) modelCards.delete(modelCards.keys().next().value);
    // Карточки из template уже отделены от документа, список категорий у них общий.
    modelCards.set(id, { card: options ? card : card.cloneNode(true), options, expires: Date.now() + 120000 });
}

async function loadModel(link, list) {
    const id = new URL(link.href).searchParams.get('model');
    const saved = modelCards.get(id);
    if (!saved || saved.expires <= Date.now()) {
        const result = await request(link.href, { panel: 'model' });
        const card = result[0].querySelector('[data-model]');
        if (card) rememberCard(card);
        return result;
    }
    const main = list.querySelector('main[data-route]').cloneNode(false);
    const card = saved.card.cloneNode(true);
    if (saved.options) {
        const select = card.querySelector('select[data-category-id]');
        select.append(saved.options.cloneNode(true));
        const current = [...select.options].find(option => option.value === select.dataset.categoryId);
        if (current) current.defaultSelected = current.selected = true;
    }
    main.append(card);
    return [main, link.href];
}

function display(main, url, only = null, activate = true) {
    const id = route(main);
    const card = main.querySelector('[data-model]');
    if (id === 'models' && (!only || only === 'models')) {
        modelCards.clear();
        const options = main.querySelector('template[data-category-options]');
        options?.remove();
        for (const template of main.querySelectorAll('template[data-card]')) {
            rememberCard(template.content.querySelector('[data-model]'), options?.content);
            template.remove();
        }
        if (card && !main.querySelector('.errors')) rememberCard(card);
    }
    const offers = card?.querySelector('[data-offers]');
    offers?.remove();
    card?.remove();
    const status = main.querySelector('.ok');
    if (status) { notify(status.textContent); status.remove(); }
    const error = main.querySelector('.errors') || card?.querySelector('.errors') || offers?.querySelector('.errors');
    if (error) notify(error.textContent, true);
    if (!only || only === id) render(id, main, url, activate);
    if (offers && !panels.has('offers') && (!only || only === 'model')) {
        const link = card.querySelector('[data-open-offers]');
        if (link) pendingOffers.set(link, offers);
    }
    if (card && (!only || only === 'model')) render('model', card, url, activate);
    else if (!card && id === 'models' && (!only || only === 'model') && panels.has('model')) {
        emptyPanel('model', url, 'Выберите модель в списке.');
    }
    const selectingModel = only === 'model' && activate;
    if (only === 'offers' || ((!only || selectingModel) && panels.has('offers'))) {
        if (offers) render('offers', offers, url, only === 'offers' && activate);
        else if (['models', 'model'].includes(id)) {
            emptyPanel('offers', url, id === 'model' ? 'Сначала сохраните модель.' : 'Выберите модель в списке.');
        }
    }
    if (only && !panels.get(only)?.dataset.url) dock.getPanel(only)?.api.close();
    if (activate && card && !only) dock.getPanel('model')?.api.setActive();
    if (!selectingModel) highlight();
}

function emptyPanel(id, url, text) {
    const hint = document.createElement('p');
    hint.className = 'hint';
    hint.textContent = text;
    render(id, hint, url, false);
}

function panelRequest(ids, url) {
    const target = new URL(url, location.href);
    const cardOnly = links.models && ids.every(id => id === 'model' || id === 'offers')
        && target.pathname === new URL(links.models).pathname && target.searchParams.has('model');
    return request(url, { panel: cardOnly ? 'model' : '1' });
}

async function refresh(id, url = links[id]) {
    if (!url) return;
    if (panels.get(id)?.dataset.dirty) {
        // После создания аккаунта сохраняем уже введённые ФИО, тип и адрес.
        if (id === 'employee') {
            const select = panels.get(id).querySelector('select[name="user_id"]');
            const [main] = await request(url);
            const fresh = main.querySelector('select[name="user_id"]');
            if (select?.isConnected && fresh) {
                fresh.value = select.value;
                select.replaceWith(fresh);
            }
        }
        return;
    }
    const result = await panelRequest([id], url);
    if (id === 'map') {
        const map = await maps.get(panels.get(id));
        if (map) return map.replaceObjects(result[0]);
    }
    display(...result, id, false);
}

function closeCards(...ids) {
    for (const id of ids) dock.getPanel(id)?.api.close();
}

async function navigate(main, url, source, submitted = false) {
    const id = route(main);
    const hasCard = main.querySelector('[data-model]');
    const invalid = main.querySelector('.errors');
    const affected = id === 'models' || id === 'model' ? ['model', 'offers'] : [id];
    if (id === 'instance') affected.push('issues');
    if (parents[source] === id && source !== 'models') affected.push(source);
    if (!submitted && !discard(affected)) return;
    if (id === 'models' && !panels.has('tree')) await refresh('tree');
    if (parents[source] === id && !['models', 'model'].includes(source) && !hasCard) closeCards(source);
    display(main, url);
    if (id === 'instance' && !submitted) {
        const link = main.querySelector('[data-open-panel="issues"]');
        const showIssues = new URL(url).searchParams.has('issues');
        if (!link) closeCards('issues');
        else if (showIssues || panels.has('issues')) {
            if (panels.has('issues')) emptyPanel('issues', link.href, 'Загрузка…');
            display(...await request(link.href), 'issues', showIssues);
        }
    }
    if (source === 'offers' && hasCard) dock.getPanel('offers')?.api.setActive();
    if (!submitted || invalid) return;
    const related = {
        employee: ['employees', 'map', 'orders', 'order'], users: ['employees', 'employee', 'order'],
        order: ['orders', 'map', 'hub', 'hubs', 'kit', 'instance', 'instances', 'warehouse'],
        issues: ['hub', 'kit', 'instance'],
        warehouse: ['warehouses', 'map', 'hub', 'hubs', 'instances', 'instance', 'marketplaces'],
        hub: ['hubs', 'kits', 'kit', 'instance', 'instances', 'warehouse'], instance: ['hub', 'warehouse'], marketplaces: ['hub', 'warehouse'],
        kit: ['kits', 'hub', 'order', 'instance'], protocols: ['models', 'model'],
        'marketplace-directory': ['models', 'model', 'offers', 'marketplaces'],
        'hub-model': ['hub-models', 'hubs', 'hub'], 'firmware-versions': ['hubs', 'hub'],
        models: ['hub-model', 'hub'],
    }[id] || [];
    if (['hub', 'instance', 'marketplaces', 'issues', 'order'].includes(id) && panels.get('models')?.hasAttribute('data-part-counts')) {
        related.push('models');
    }
    if (['instance', 'issues', 'marketplaces'].includes(id)) related.push('instances');
    if (id === 'instance' && panels.get('marketplaces')?.querySelector('[data-purchase]')) {
        related.push('marketplaces');
    }
    if (id === 'marketplaces' && main.querySelector('[data-purchase]') && panels.has('instance')) {
        related.push('instance');
    }
    if (id === 'instance' && panels.has('issues')) {
        const issuesUrl = main.querySelector('[data-open-panel="issues"]')?.href;
        if (issuesUrl === panels.get('issues').dataset.url) related.push('issues');
    }
    if (id === 'tree') related.push('models');
    const defaults = [];
    if (id === 'models' && (source !== 'offers' || !hasCard)) defaults.push('tree');
    if (['roles', 'role', 'users'].includes(id)) {
        for (const other of ['roles', 'users']) if (other !== id) defaults.push(other);
    }
    await Promise.all([
        ...related.filter(other => panels.get(other)?.dataset.url).map(other => refresh(other, panels.get(other).dataset.url)),
        ...defaults.filter(other => panels.has(other)).map(other => refresh(other)),
    ]);
}

// Не смешиваем переходы и отправку форм. Внутри раскладки независимые GET идут параллельно.
let busy = false;
const takePrefetch = panelPrefetch(nav, link =>
    !busy && !navigator.connection?.saveData && !panels.has(link.dataset.key)
    && ['tree', 'models', 'instances'].includes(link.dataset.key)
    && !shell.querySelector('.pane[data-dirty]'),
    (url, signal) => request(url, { signal, priority: 'low', speculative: true }));

async function menuRequest(url) {
    const pending = takePrefetch(url);
    return (pending && await pending) || request(url);
}

async function run(action) {
    if (busy) return;
    busy = true;
    shell.setAttribute('aria-busy', 'true');
    try { await action(); persist(); }
    catch (err) { notify(err.message, true); }
    finally { busy = false; shell.removeAttribute('aria-busy'); }
}

// Для перетаскивания карточка и основная карта должны быть видны одновременно.
async function placementMap(kind) {
    try {
        if (expandedSpace) togglePanelSpace(kind);
        const card = dock.getPanel(kind);
        if (!card) return;
        if (!panels.has('map')) {
            open('map', true, kind);
            await loadPanels(['map'], 'map');
        }
        const panel = dock.getPanel('map');
        if (!panel || !dock.getPanel(kind)) return;
        if (panel.group === card.group) {
            panel.api.moveTo({ group: card.group, position: innerWidth < 820 ? 'bottom' : 'left' });
        }
        card.api.setActive();
        panel.api.setActive();
        persist();
        const pane = panels.get('map');
        const map = await maps.get(pane);
        const canvas = pane?.querySelector('.am-canvas');
        if (map && canvas) return { map, canvas };
        notify('Не удалось открыть карту.', true);
    } catch {
        notify('Не удалось расположить карту рядом с карточкой.', true);
    }
}

async function showOnMap(kind, id) {
    if (!panels.has('map')) await loadPanels(['map'], 'map');
    else dock.getPanel('map').api.setActive();
    const pane = panels.get('map');
    if (!pane) return;
    const map = await maps.get(pane);
    if (!map) throw Error('Не удалось открыть карту.');
    if (!map.focusObject(kind, id)) throw Error('Нет точки на карте. Обновите панель «Карта».');
}

shell.addEventListener('click', event => {
    for (const kind of mapObjects) {
        const attr = 'data-show-' + kind;
        const pin = event.target.closest('[' + attr + ']');
        if (pin) return run(() => showOnMap(kind, pin.getAttribute(attr)));
    }
    const a = event.target.closest('a');
    if (!a || a.target || event.ctrlKey || event.metaKey || event.shiftKey || a.origin !== location.origin) return;
    event.preventDefault();
    if (innerWidth <= 760) shell.classList.remove('collapsed');
    const source = a.closest('.pane')?.dataset.panel;
    if (a.dataset.key && dock.getPanel(a.dataset.key)) {
        dock.getPanel(a.dataset.key).api.setActive();
        return;
    }
    if (a.classList.contains('brand')) return run(() => layout(defaultLayout));
    if (a.closest('.category-actions')) a.closest('.category-actions').hidePopover();
    const offers = a.hasAttribute('data-open-offers');
    if (offers && panels.has('offers')) {
        dock.getPanel('offers').api.setActive();
        return;
    }
    run(async () => {
        const id = offers ? 'offers' : a.dataset.key || a.dataset.openPanel;
        if (offers && pendingOffers.has(a)) {
            render('offers', pendingOffers.get(a), panels.get('model').dataset.url);
            pendingOffers.delete(a);
            return;
        }
        if (id === 'model' && ['models', 'instances'].includes(source) && new URL(a.href).searchParams.has('model')) {
            if (!discard(['model', 'offers'])) return;
            const pane = open('model');
            try {
                if (!pane.dataset.url) pane.textContent = 'Загрузка…';
                const list = source === 'models' ? panels.get('models') : null;
                const [main, url] = list ? await loadModel(a, list) : await request(a.href, { panel: 'model' });
                if (list) {
                    selectedModels.get(list)?.classList.remove('selected');
                    const row = a.closest('tr');
                    row.classList.add('selected');
                    selectedModels.set(list, row);
                    list.dataset.url = url;
                }
                display(main, url, 'model');
            } finally { if (!pane.dataset.url) closeCards('model'); }
            return;
        }
        if (!id || panels.has(id)) {
            const reuseList = source === 'tree' && id === 'models' && !panels.has('model') && !panels.has('offers')
                && panels.get('models');
            const result = await request(a.href, { reuseList });
            if (!result) return dock.getPanel('models').api.setActive();
            return navigate(...result, source);
        }
        if (a.dataset.key === 'models' && !panels.has('tree') && links.tree) {
            if (!discard(['model', 'offers'])) return;
            return loadPanels(['tree', 'models'], id);
        }
        const pane = open(id, true, source === 'map' && mapObjects.includes(id) ? source : parents[id]);
        pane.textContent = 'Загрузка…';
        try {
            const result = a.dataset.key ? await menuRequest(a.href) : await request(a.href, { panel: offers ? 'model' : '1' });
            if (offers) display(...result, 'offers');
            else await navigate(...result, source);
        }
        finally { if (!pane.dataset.url) closeCards(id); }
    });
});

shell.addEventListener('submit', event => {
    const form = event.target;
    const pane = form.closest('.pane');
    if (!pane || event.defaultPrevented) return;
    event.preventDefault();
    const id = pane.dataset.panel;
    if (form.querySelector('[data-hub-status]')?.value === 'retired'
        && !confirm('Списать хаб? Вернуть его в работу после списания нельзя.')) return;
    const body = new FormData(form, event.submitter);
    const affected = ['models', 'model', 'offers'].includes(id) ? ['model', 'offers'] : [id];
    const editing = form.id === 'model-save' || form.id.startsWith('offer-') ||
        (!form.classList.contains('inline-form') && body.get('_method') !== 'delete');
    const otherChanges = [...pane.querySelectorAll('form[data-changed]')].some(item => item !== form);
    if (!discard(affected.filter(other => other !== id || !editing || otherChanges))) return;
    run(async () => {
        modelCards.clear();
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
    await layoutsReady;
    const state = defaultLayouts[name];
    if (state) return restore(state, name);
    if (!discard([...panels.keys()])) return;
    await openDefault(name);
}

async function openDefault(name) {
    expandedSpace = null;
    if (innerWidth <= 760) shell.classList.remove('collapsed');
    dock.clear();
    const ids = name === 'catalog' ? ['tree', 'models'] : name === 'inventory' ? [inventoryPanel] : ['users', 'roles'];
    await loadPanels(ids.filter(id => links[id]));
    if (!panels.size) await refresh('dashboard', location.origin + '/pro');
}

async function loadPanels(ids, active = null) {
    // Создаём группы в порядке раскладки независимо от скорости ответов.
    for (const id of ids) open(id, id === active).textContent = 'Загрузка…';
    await Promise.all(ids.map(async id => {
        try {
            const result = id === active ? await menuRequest(links[id]) : await request(links[id]);
            if (id === active) display(...result);
            else display(...result, id, false);
        } catch (err) { closeCards(id); notify(err.message, true); }
    }));
}

function restoreUrl(id, value) {
    const root = ['instance', 'issues'].includes(id) ? 'instances' : ['category', 'tree'].includes(id) ? 'tree' :
        ['model', 'offers'].includes(id) ? 'models' : links[id] ? id : parents[id];
    const base = id === 'dashboard' ? shell.querySelector('.brand').href : links[root];
    if (!base || typeof value !== 'string') return null;
    const url = new URL(value, location.origin).href;
    if (url === base || ['/', '?', '#'].some(separator => url.startsWith(base + separator))) return url;
    return null;
}

async function restore(state, fallback = defaultLayout) {
    if (!discard([...panels.keys()])) return;
    expandedSpace = null;
    if (innerWidth <= 760) shell.classList.remove('collapsed');
    const groups = new Map();
    dock.fromJSON(state.layout);
    for (const id of [...panels.keys()]) {
        try {
            const url = restoreUrl(id, state.urls[id]);
            if (!url) {
                closeCards(id);
                continue;
            }
            panels.get(id).textContent = 'Загрузка…';
            if (!groups.has(url)) groups.set(url, []);
            groups.get(url).push(id);
        } catch (err) { closeCards(id); notify(err.message, true); }
    }
    await Promise.all([...groups].map(async ([url, ids]) => {
        try {
            const [main, href] = await panelRequest(ids, url);
            // Таблица и карточка могут делить URL. Передаём таблицу один раз, без копии всех строк.
            const primary = ids.includes('models') ? 'models' : ids[0];
            for (const id of ids) {
                if (id === primary) continue;
                const card = (id === 'model' || id === 'offers') && main.querySelector('[data-model]');
                const copy = main.cloneNode(!card);
                if (card) copy.append(card.cloneNode(true));
                display(copy, href, id, false);
            }
            display(main, href, primary, false);
        } catch (err) { closeCards(...ids); notify(err.message, true); }
    }));
    if (!panels.size) await openDefault(fallback);
}

const layoutsUrl = shell.dataset.layoutsUrl;
const csrfToken = shell.querySelector('input[name="_token"]').value;
bindClientMaintenance(notify);
const tracker = trackPurchases(shell, links.marketplaces, checkAccount, notify);
const personalLayouts = new Map();
const browserLayouts = new Map(read('.presets') || []);
let defaultLayouts = {};

async function layoutRequest(path = '', method = 'GET', data) {
    const response = await fetch(layoutsUrl + path, {
        method,
        cache: 'no-store',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: JSON.stringify(data),
    });
    if (response.status === 419 || response.redirected) {
        location.assign('/pro/login');
        throw Error('Войдите заново');
    }
    if (!response.ok) {
        const error = await response.json().catch(() => null);
        if (response.status === 422) throw Error('Проверьте название и состав панелей. Название может содержать до 120 символов.');
        throw Error(error?.message || 'Не удалось сохранить раскладку');
    }
    if (response.status !== 204) return response.json();
}

function portableState(state) {
    const urls = Object.fromEntries(Object.entries(state.urls).map(([id, value]) => {
        const url = new URL(value, location.origin);
        return [id, url.pathname + url.search + url.hash];
    }));
    return { layout: state.layout, urls };
}

function layoutRow(name, state) {
    const row = document.createElement('div');
    row.className = 'layout-row';
    const button = document.createElement('button');
    button.textContent = name;
    button.onclick = () => run(() => restore(state));
    row.append(button);
    return row;
}

function layoutAction(label, icon, action) {
    const button = dockButton(label, icon);
    button.classList.add('layout-action');
    button.onclick = action;
    return button;
}

function showLayouts() {
    const list = nav.querySelector('#personal-layouts');
    const browserList = nav.querySelector('#browser-layouts');
    list.replaceChildren();
    browserList.replaceChildren();
    browserList.hidden = !browserLayouts.size;
    for (const { id, name, state } of personalLayouts.values()) {
        const row = layoutRow(name, state);
        row.append(
            layoutAction('Перезаписать «' + name + '»', Save, () => overwriteLayout('/' + id, name, record => {
                personalLayouts.set(id, record);
                showLayouts();
            })),
            layoutAction('Удалить «' + name + '»', X, () => {
                if (!busy && confirm('Удалить раскладку «' + name + '»?')) run(async () => {
                    await layoutRequest('/' + id, 'DELETE');
                    personalLayouts.delete(id);
                    showLayouts();
                    notify('Раскладка удалена');
                });
            }),
        );
        list.append(row);
    }
    for (const [name, state] of browserLayouts) {
        const row = layoutRow(name, state);
        row.append(layoutAction('Перенести в аккаунт «' + name + '»', Upload, () => createLayout(state, name)));
        browserList.append(row);
    }
}

function createLayout(state, browserName = null) {
    if (busy) return;
    const name = prompt('Название раскладки', browserName ?? '')?.trim();
    if (!name) return;
    run(async () => {
        const record = await layoutRequest('', 'POST', { name, state: portableState(state) });
        personalLayouts.set(record.id, record);
        if (browserName !== null) {
            browserLayouts.delete(browserName);
            save('.presets', [...browserLayouts]);
        }
        showLayouts();
        notify('Раскладка сохранена');
    });
}

function overwriteLayout(path, name, onSaved, shared = false) {
    if (!canSaveLayout() || !confirm('Перезаписать раскладку «' + name + '»' + (shared ? ' для всех?' : '?'))) return;
    run(async () => {
        const state = portableState(snapshot());
        const record = await layoutRequest(path, 'PUT', { state });
        onSaved(record ?? state);
        notify('Раскладка перезаписана');
    });
}

function canSaveLayout() {
    if (busy) return false;
    if (panels.size && [...panels.values()].every(panel => panel.dataset.url)) return true;
    notify('Откройте панели для сохранения раскладки', true);
    return false;
}

document.querySelector('#save').onclick = () => {
    if (canSaveLayout()) createLayout(snapshot());
};
for (const button of nav.querySelectorAll('[data-layout]')) {
    button.onclick = () => run(() => layout(button.dataset.layout));
}
for (const button of nav.querySelectorAll('[data-overwrite-default]')) {
    const key = button.dataset.overwriteDefault;
    const name = button.previousElementSibling.textContent.trim();
    button.onclick = () => overwriteLayout('/defaults/' + key, name, state => { defaultLayouts[key] = state; }, true);
}
async function initialLayouts() {
    const data = document.querySelector('#initial-layouts');
    if (!data) return layoutRequest();
    data.remove();
    return JSON.parse(data.textContent);
}

showLayouts();
const layoutsReady = initialLayouts().then(({ personal, defaults }) => {
    defaultLayouts = defaults;
    for (const layout of personal) personalLayouts.set(layout.id, layout);
    showLayouts();
}).catch(() => notify('Не удалось загрузить сохранённые раскладки', true));

const initial = document.querySelector('body > main');
initial.remove();
document.title = 'Lapa Pro';
const saved = read('');
run(async () => {
    if (route(initial) === 'dashboard') {
        if (saved?.layout) {
            try { await restore(saved); return; } catch { dock.clear(); }
        }
        await layout(defaultLayout);
    } else {
        const url = location.href;
        history.replaceState(null, '', shell.querySelector('.brand').href);
        const offers = new URL(url).hash === '#offers' && initial.querySelector('[data-model]')?.cloneNode(true);
        await navigate(initial, url);
        if (offers) {
            const copy = initial.cloneNode(false);
            copy.append(offers);
            display(copy, url, 'offers');
        }
    }
});
