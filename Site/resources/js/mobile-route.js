const panels = new Map([
    ['map', 'Карта'], ['catalog', 'Категории'], ['catalog/models', 'Каталог'],
    ['orders', 'Заказы'], ['employees', 'Сотрудники'], ['warehouses', 'Склады'],
    ['hub-models', 'Модели хабов'], ['hubs', 'Хабы'], ['kits', 'Комплекты'],
    ['users', 'Пользователи'], ['roles', 'Роли и права'],
    ['directories/protocols', 'Протоколы'], ['directories/marketplaces', 'Маркетплейсы'],
    ['directories/firmware-versions', 'Версии прошивки'],
]);
const cards = {
    orders: 'Заказ', employees: 'Сотрудник', warehouses: 'Склад', hubs: 'Хаб',
    'hub-models': 'Модель хаба', kits: 'Комплект', users: 'Пользователь', roles: 'Роль',
    'catalog/categories': 'Категория', 'catalog/models': 'Модель',
};

// Допускаем только экраны Pro. Файлы, JSON и служебные маршруты сюда не входят.
export function mobilePage(path) {
    if (typeof path !== 'string') return null;
    const name = path.split('?')[0];
    if (name === 'sections' || name === '/pro/app') return ['sections', 'Lapa Pro'];
    if (name === 'profile') return ['profile', 'Профиль'];
    if (name === 'scan') return ['scan', 'Сканер'];
    if (name === '/pro/instances') return [name, 'Склад'];
    if (name === '/pro/instances/create') return ['/pro/instances', 'Добавление'];
    if (/^\/pro\/instances\/\d+$/.test(name)) return ['/pro/instances', 'Экземпляр'];
    if (/^\/pro\/instances\/\d+\/issues$/.test(name)) return ['/pro/instances', 'Проблемы'];
    if (name === '/pro/marketplaces') return new URLSearchParams(path.split('?')[1]).get('accounts') === '1'
        ? [name + '?accounts=1', 'Мои маркетплейсы'] : [name, 'Закупки'];
    if (/^\/pro\/marketplaces\/purchases\/\d+$/.test(name)) return ['/pro/marketplaces', 'Закупка'];
    if (!name.startsWith('/pro/')) return null;
    const key = name.slice(5);
    if (key === 'catalog/models' && new URLSearchParams(path.split('?')[1]).has('model')) return [name, 'Модель'];
    if (panels.has(key)) return [name, panels.get(key)];
    const card = /^([a-z/-]+)\/(create|\d+(?:\/edit)?)$/.exec(key);
    if (card && Object.hasOwn(cards, card[1])) {
        const list = card[1] === 'catalog/categories' ? 'catalog' : card[1];
        return ['/pro/' + list, cards[card[1]]];
    }
    return null;
}

export function lastScreen(storage, key, links) {
    try {
        const saved = JSON.parse(storage.getItem(key));
        if (links.includes(mobilePage(saved?.path)?.[0])) return saved;
    } catch { /* Хранилище недоступно или содержит старый формат. */ }
    return { path: links[0] ?? 'sections' };
}

export function instancePath(number) {
    const match = /^(?:LAPA-)?(\d{1,15})$/i.exec(number.trim());
    return Number(match?.[1]) > 0 ? '/pro/instances/' + Number(match[1]) : null;
}
