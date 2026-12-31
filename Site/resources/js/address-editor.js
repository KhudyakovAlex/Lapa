import { readCurrent, readJson } from './address-map/json.js';

export function addressChoices(result) {
    const inside = result.inside.flatMap(hit => hit.addresses);
    const items = inside.length ? inside : result.nearby.flatMap(hit => hit.addresses.map(address =>
        ({ ...address, distance: hit.distance })));
    return [...new Map(items.map(item => [item.key, item])).values()].slice(0, 5);
}

// Версия фиксируется на время выбора дома. Введённые адреса не сохраняются в браузере.
export function addressLookup(base, token) {
    const suggestions = new Map();
    let current = readCurrent(base);
    current.catch(() => { current = null; });

    return async (operation, data, signal) => {
        const { version } = await (current ??= readCurrent(base).catch(error => {
            current = null;
            throw error;
        }));
        signal.throwIfAborted();
        const body = JSON.stringify({ ...data, version });
        if (operation === 'suggest' && suggestions.has(body)) return suggestions.get(body);
        const result = await readJson('/pro/address-map/' + operation, {
            method: 'POST', signal, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body,
        });
        signal.throwIfAborted();
        if (operation === 'suggest') {
            if (suggestions.size >= 24) suggestions.delete(suggestions.keys().next().value);
            suggestions.set(body, result);
        }
        return result;
    };
}

const extras = ['unit_type', 'unit_number', 'entrance', 'floor', 'intercom', 'address_note'];

export function addressText(label, type, number) {
    return number ? label + (type === 'office' ? ', офис ' : ', кв. ') + number : label;
}

// Изменение помещения в том же здании не сдвигает вручную установленную точку.
export function addressPosition(previous, selected, dropped) {
    if (dropped) return dropped;
    if (previous === selected.key) return undefined;
    return selected.point ?? null;
}

export function bindAddressField(root, onApply) {
    const trigger = root.querySelector('[data-address-open]');
    if (!trigger) return;
    const field = name => root.querySelector('[name="' + name + '"]');
    const dialog = root.querySelector('[data-address-editor]').content.firstElementChild.cloneNode(true);
    document.body.append(dialog);
    const query = dialog.querySelector('[data-query]');
    const status = dialog.querySelector('[role=status]');
    const results = dialog.querySelector('[data-results]');
    const apply = dialog.querySelector('[data-apply]');
    const manual = dialog.querySelector('[data-manual]');
    const detail = name => dialog.querySelector('[name="' + name + '"]');
    let selected, dropped, pending, timer, lookup, suggest;

    function stop() {
        clearTimeout(timer);
        suggest = null;
        pending?.abort();
    }

    function reset(message) {
        stop();
        selected = null;
        apply.disabled = true;
        results.replaceChildren();
        status.removeAttribute('data-selected');
        status.textContent = message;
    }

    async function search(operation, data, accept) {
        reset('Поиск адреса…');
        const controller = pending = new AbortController();
        try {
            const response = await lookup(operation, data, controller.signal);
            if (!controller.signal.aborted) accept(response);
        } catch (error) {
            if (!controller.signal.aborted) reset(error.status === 409
                ? 'Карта обновилась. Закройте окно и откройте адрес заново.'
                : 'Поиск сейчас недоступен. Повторите попытку.');
        }
    }

    function select(item) {
        stop();
        selected = item;
        if (manual) manual.disabled = true;
        query.value = item.label;
        results.replaceChildren();
        status.toggleAttribute('data-selected', true);
        status.textContent = !item.key ? 'Адрес введён вручную.' : item.point === null && !dropped
            ? 'Здание выбрано. Для него нужно уточнить точку на карте.'
            : 'Здание выбрано · ' + item.label;
        apply.disabled = false;
    }

    function choices(items, message) {
        status.textContent = items.length ? message : 'Дом не найден. Уточните город, улицу и номер.';
        for (const item of items) {
            const option = document.createElement('button');
            option.type = 'button';
            option.textContent = item.label + (item.distance != null ? ' · ≈ ' + item.distance + ' м' : '');
            option.onclick = () => search('address', { key: item.key }, building => {
                if ((manual && !item.fromPoint) || (item.distance != null && building.point)) dropped = null;
                select(building);
                detail('unit_number').focus();
            });
            results.append(option);
        }
    }

    function open(point = null) {
        reset('Укажите город, улицу и номер дома.');
        lookup = addressLookup(new URL('/address-map/', location.href), document.querySelector('#workspace input[name="_token"]').value);
        dropped = point;
        const key = field('address_key').value;
        const version = field('address_version').value;
        query.value = '';
        if (manual) manual.disabled = true;
        for (const name of extras) detail(name).value = field(name).value || (name === 'unit_type' ? 'apartment' : '');
        if (point) {
            if (manual) {
                query.value = field('address_label').value;
                manual.disabled = !query.value;
            }
            search('point', { lon: point[0], lat: point[1] }, response => {
                const items = addressChoices(response).map(item => ({ ...item, fromPoint: true }));
                choices(items, items[0]?.distance != null ? 'Дома поблизости. Выберите нужное здание.' : 'Выберите адрес здания под булавкой.');
            });
        } else if ((key && version) || (manual && field('address_label').value)) {
            select({ key, version, label: field('address_label').value });
        }
        dialog.showModal();
        query.focus();
        query.select();
    }

    trigger.onclick = () => open();
    dialog.onclose = () => { stop(); lookup = null; };
    for (const cancel of dialog.querySelectorAll('[data-cancel]')) cancel.onclick = () => dialog.close();
    query.oninput = event => {
        if (!manual) dropped = null;
        const text = query.value.trim();
        if (manual) manual.disabled = !text;
        reset(text.length < 2 ? 'Укажите город, улицу и номер дома.' : 'Ищем здание…');
        if (text.length >= 2 && !event.isComposing) {
            suggest = () => search('suggest', { query: text },
                response => choices(response.items, 'Выберите здание из списка.'));
            if (event.inputType === 'insertFromPaste') suggest();
            else timer = setTimeout(suggest, 140);
        }
    };
    dialog.onkeydown = event => {
        if (event.key === 'Enter' && event.target === query) {
            event.preventDefault();
            if (selected) apply.click();
            else if (suggest) suggest();
            else results.firstElementChild?.focus();
        }
        if (event.key === 'ArrowDown' && (event.target === query || results.contains(event.target))) {
            event.preventDefault();
            (event.target === query ? results.firstElementChild : event.target.nextElementSibling)?.focus();
        }
        if (event.key === 'ArrowUp' && results.contains(event.target)) {
            event.preventDefault();
            (event.target.previousElementSibling || query).focus();
        }
    };
    if (manual) manual.onclick = () => {
        const label = query.value.trim();
        if (label) select({ key: '', version: '', label });
    };
    apply.onclick = () => {
        if (!selected || query.value !== selected.label) return;
        const changedManual = !selected.key && selected.label !== field('address_label').value;
        const point = changedManual ? dropped : addressPosition(field('address_key').value, selected, dropped);
        field('address_key').value = selected.key;
        field('address_version').value = selected.version;
        field('address_label').value = selected.label;
        for (const name of extras) field(name).value = detail(name).value.trim();
        const text = addressText(selected.label, field('unit_type').value, field('unit_number').value);
        field('address').value = text;
        root.querySelector('[data-address-value]').textContent = text;
        root.querySelector('[data-address-missing]').hidden = true;
        dialog.close();
        field('address').dispatchEvent(new Event('input', { bubbles: true }));
        onApply?.({ point, building: selected, fromMap: !!dropped });
    };
    return {
        open, hasBuilding: () => !!field(manual ? 'address_label' : 'address_key').value,
        destroy() {
            stop();
            dialog.close();
            dialog.remove();
        },
    };
}
