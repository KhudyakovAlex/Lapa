// Изолированная панель расширения. Сайт магазина не получает данные вкладки Pro.
(() => {
    const host = document.createElement('div');
    const shadow = host.attachShadow({ mode: 'closed' });
    shadow.innerHTML = `
        <style>
            :host { all:initial; position:fixed; right:22px; bottom:24px; z-index:2147483647;
                font:14px/1.45 system-ui,sans-serif; color:#f1f4fa; color-scheme:dark; }
            * { box-sizing:border-box; }
            [hidden] { display:none !important; }
            button, select, input { font:inherit; border:1px solid #444d5e; border-radius:8px;
                background:#15191f; color:inherit; padding:9px 11px; min-width:0; }
            button { cursor:pointer; font-weight:650; }
            button:hover { filter:brightness(1.1); }
            button:disabled { opacity:.5; cursor:default; }
            #actions button, section { box-shadow:0 6px 26px #0005; background:#1c2129; }
            #actions button { border-radius:24px; padding:11px 16px; }
            #actions #update { background:#ff8a59; color:#211611; }
            #diff { margin-top:10px; white-space:pre-line; color:#9fe1ce; font-size:13px; overflow-wrap:anywhere; }
            b { font-size:11px; color:#ff955f; letter-spacing:1px; margin-left:6px; }
            section { border:1px solid #424a56; border-radius:15px; padding:17px;
                width:min(356px,calc(100vw - 44px)); max-height:calc(100vh - 48px); overflow:auto; }
            header, .row { display:flex; align-items:center; gap:9px; }
            header { justify-content:space-between; font-size:17px; font-weight:700; }
            #close { padding:0 6px; border:0; background:none; font-size:22px; }
            small, label { color:#b5c0d0; font-size:13px; }
            label { display:block; margin-top:12px; flex:1; min-width:0; }
            select, input:not([type=checkbox]) { display:block; width:100%; margin-top:4px; color:#fff; font-size:14px; }
            #match, #status { margin-top:10px; color:#ffbc83; }
            #match.ok, #status.ok { color:#87dfb4; }
            #save { margin-top:14px; background:#ff8a59; color:#211611; border:none; width:100%; }
            #status:empty { display:none; }
        </style>
        <div id="actions" class="row">
            <button id="launch">＋ В Лапу <b>DEV</b></button>
            <button id="update" hidden>Обновить в Лапе</button>
        </div>
        <section hidden aria-label="Предложение в Лапе">
            <header><span>Лапа Pro <b>DEV</b></span><button id="close" aria-label="Закрыть">×</button></header>
            <small id="source"></small>
            <form hidden>
                <label>Модель<select id="model" required></select></label>
                <label id="existing" hidden>Предложение<select id="offer"></select></label>
                <small id="spec"></small>
                <div id="match"></div>
                <label id="manual"><input type="checkbox" id="confirm"> Проверил соответствие модели по карточке</label>
                <label>Цена за штуку, ₽<input type="number" step="0.01" min="0.01" max="99999999.99" id="price" required></label>
                <div class="row">
                    <label>Доставка от, дней<input type="number" min="0" max="3650" id="from"></label>
                    <label>До, дней<input type="number" min="0" max="3650" id="to"></label>
                </div>
                <div class="row">
                    <label>Товар, ★<input type="number" step="0.01" min="0" max="5" id="rating"></label>
                    <label>Отзывов<input type="number" min="0" id="reviews_count"></label>
                    <label>Продаж<input type="number" min="0" id="sales_count"></label>
                </div>
                <div class="row">
                    <label>Продавец<input maxlength="255" id="seller"></label>
                    <label>Продавец, ★<input type="number" step="0.01" min="0" max="5" id="seller_rating"></label>
                </div>
                <small id="city"></small>
                <div id="diff" aria-live="polite"></div>
                <label id="full"><input type="checkbox" id="verified"> Проверил товар, наличие, цену, доставку в Ярославль и остальные доступные данные. Обновить дату проверки.</label>
                <button id="save">Добавить в DEV</button>
            </form>
            <div id="status" role="status"></div>
        </section>`;
    const $ = selector => shadow.querySelector(selector);
    const launch = $('#actions'), panel = $('section'), form = $('form'), select = $('#model');
    const status = $('#status'), save = $('#save');
    const details = ['rating', 'reviews_count', 'sales_count', 'seller', 'seller_rating'];
    const labels = { price: 'Цена, ₽', delivery_from: 'Доставка от', delivery_to: 'Доставка до',
        rating: 'Товар, ★', reviews_count: 'Отзывы', sales_count: 'Продажи', seller: 'Продавец', seller_rating: 'Продавец, ★' };
    let path, context, version = 0, saving = false;

    function close() {
        version++;
        context = null;
        panel.hidden = true;
        launch.hidden = false;
    }

    // Ozon меняет товар без полной перезагрузки страницы.
    function syncPage() {
        const changed = path !== location.pathname;
        if (changed) {
            close();
            path = location.pathname;
            $('#update').hidden = true;
        }
        if (!/^\/product\/(?:[a-z0-9_-]+-)?\d+\/?$/i.test(path)) host.remove();
        else if (!host.isConnected) document.body.append(host);
        if (changed) checkExisting();
    }
    async function checkExisting() {
        const current = path;
        if (!host.isConnected || !panel.hidden || !chrome.runtime?.id) return;
        try {
            const result = await chrome.runtime.sendMessage({ action: 'models', check: true });
            if (current === path) $('#update').hidden = !result?.exists;
        } catch {
            // Pro может быть ещё не открыт.
        }
    }
    syncPage();
    window.addEventListener('focus', checkExisting);
    setInterval(syncPage, 750);
    $('#close').onclick = close;
    panel.onkeydown = event => {
        if (event.key === 'Escape') close();
    };

    function matchModel(model) {
        const text = document.body.innerText;
        const specs = text.split(/Характеристики\s+Артикул/i)[1]?.split(/Информация о технических|Подборки товаров|Рекомендуем также/i)[0] || '';
        const title = document.querySelector('h1')?.innerText || '';
        const data = (title + '\n' + specs).toLowerCase().replaceAll('ё', 'е');
        const missing = [], conflicts = [];
        function compare(label, expected, actual) {
            if (!expected) return;
            if (!actual) missing.push(label);
            else if (expected !== actual) conflicts.push(label + ' — ' + actual);
        }

        const keys = value => value.match(/(?:количество клавиш\s*|^)([1-4])(?:\s|$)/)?.[1]
            || value.match(/([1-4])[- ]*клавиш/)?.[1]
            || ['одноклавиш', 'двухклавиш', 'трехклавиш', 'четырехклавиш'].reduce(
                (n, word, i) => value.includes(word) ? String(i + 1) : n, '');
        const expected = keys(model.title.toLowerCase().replaceAll('ё', 'е'));
        if (expected) compare('клавиш', expected, keys(data));
        else missing.push('модель');
        const wifi = /wi[-‑ ]?fi/.test(data);
        const protocol = /zig\s*bee/.test(data) ? 'Zigbee' : /matter/.test(data) && wifi
            ? 'Matter по Wi-Fi' : wifi ? 'Wi-Fi' : null;
        if (model.protocol !== '— ничего —') compare('протокол', model.protocol, protocol);
        const neutral = value => /без (нуля|нулевого|нейтрали)/.test(value) ? 'без нуля'
            : /[сc] (нулем|нулевым|нейтралью)/.test(value) ? 'с нулём' : null;
        compare('подключение', neutral((model.category || '').toLowerCase().replaceAll('ё', 'е')), neutral(data));
        if (!/^((одно|двух|трех|трёх|четырех)клавишный|[1-4][- ]*клавишный)$/i.test(model.title)) missing.push('название модели');
        return { conflicts, missing };
    }

    function currentOffer() {
        return context?.matches?.find(item => item.id === Number($('#offer').value));
    }

    function values() {
        return { price: $('#price').value, delivery_from: $('#from').value || null, delivery_to: $('#to').value || null,
            ...Object.fromEntries(details.map(key => [key, $('#' + key).value.trim() || null])) };
    }

    function compareOffer(old) {
        const next = values();
        const lines = [];
        for (const [key, label] of Object.entries(labels)) {
            if (next[key] == null && !(key.startsWith('delivery_') && (next.delivery_from || next.delivery_to))) continue;
            const before = old[key], after = next[key];
            const percent = key === 'seller_rating' && old.seller_rating_percent;
            if (before === after || (!percent && key !== 'seller' && before != null && after != null && Number(before) === Number(after))) continue;
            lines.push(label + '  ' + (before ?? '—') + (percent ? '%' : '') + ' → ' + (after ?? '—'));
        }
        $('#diff').textContent = (lines.join('\n') || 'Значения не изменились.') +
            '\nПоследняя проверка · ' + (old.checked_on ?? '—') + ($('#verified').checked ? ' → сегодня' : '');
        return lines.length > 0;
    }

    function review() {
        const model = context.models.find(item => item.id === Number(select.value));
        if (!model) {
            $('#manual').hidden = save.disabled = true;
            $('#spec').textContent = $('#match').textContent = '';
            return;
        }
        const { conflicts, missing } = matchModel(model);
        const old = currentOffer();
        const changed = old && compareOffer(old);
        const seller = $('#seller').value.trim();
        if (old?.seller && seller && seller.toLowerCase() !== old.seller.toLowerCase()) conflicts.push('продавец');
        if (old && context.product.seller && old.seller && context.product.seller.toLowerCase() !== old.seller.toLowerCase()) {
            conflicts.push('магазин на странице');
        }
        if (!old && context.matches?.some(item => item.device_model_id === model.id)) {
            conflicts.push('артикул уже есть, выберите «Обновить в Лапе»');
        }
        $('#spec').textContent = [model.category, model.protocol].filter(Boolean).join(' · ');
        $('#match').classList.toggle('ok', !conflicts.length && !missing.length);
        $('#match').textContent = conflicts.length ? 'Не совпадает: ' + conflicts.join(', ')
            : missing.length ? 'Проверьте вручную: ' + missing.join(', ') : '✓ Характеристики совпадают';
        $('#manual').hidden = Boolean(conflicts.length || !missing.length);
        save.disabled = saving || Boolean(conflicts.length) || (!$('#manual').hidden && !$('#confirm').checked)
            || (old && !changed && !$('#verified').checked);
        return model;
    }

    select.onchange = () => {
        $('#confirm').checked = false;
        status.textContent = '';
        review();
    };
    $('#confirm').onchange = review;

    $('#offer').onchange = () => {
        const old = currentOffer();
        select.value = old ? String(old.device_model_id) : '';
        $('#confirm').checked = $('#verified').checked = false;
        $('#diff').textContent = '';
        review();
    };
    form.oninput = () => { if (context && !saving) review(); };
    $('#launch').onclick = $('#update').onclick = async event => {
        if (!event.isTrusted || saving) return;
        const updating = event.currentTarget.id === 'update';
        const current = ++version;
        panel.hidden = false;
        launch.hidden = form.hidden = true;
        status.className = '';
        status.textContent = 'Читаю карточку и проверяю Pro DEV…';
        $('#source').textContent = 'Ozon · ' + path.match(/(\d+)\/?$/)[1];
        try {
            const [result, product] = await Promise.all([
                chrome.runtime.sendMessage({ action: 'models' }), readOffer('ozon', path, true),
            ]);
            if (version !== current || location.pathname !== path) return;
            if (result.error || !result.models?.length) {
                status.textContent = result.error || 'Сначала добавьте модель в каталог Pro DEV.';
                return;
            }
            const matches = result.matches ?? [];
            $('#update').hidden = !matches.length;
            if (updating && !matches.length) {
                status.textContent = 'Предложение больше не найдено. Обновите Pro и карточку товара.';
                return;
            }
            context = { ...result, product };
            $('#source').textContent += ' → ' + new URL(result.origin).host;
            select.replaceChildren(new Option('Выберите модель', ''),
                ...result.models.map(item => new Option(item.title + (item.archived ? ' · В архиве' : '') + ' · №' + item.id, item.id)));
            if (result.selected) select.value = String(result.selected);
            if (!select.value) select.selectedIndex = 0;
            select.disabled = updating;
            $('#existing').hidden = !updating;
            $('#offer').replaceChildren(new Option('Выберите предложение', ''),
                ...matches.map(item => new Option('№' + item.id + ' · ' +
                    result.models.find(m => m.id === item.device_model_id)?.title + ' · ' + (item.seller || 'без продавца'), item.id)));
            if (updating) {
                const match = matches.length === 1 ? matches[0] : null;
                $('#offer').value = match ? String(match.id) : '';
                select.value = match ? String(match.device_model_id) : '';
            }
            save.textContent = updating ? 'Сохранить изменения в DEV' : 'Добавить в DEV';
            $('#verified').checked = false;
            $('#diff').textContent = '';
            $('#city').textContent = product.message || 'Проверьте срок для Ярославля.';
            $('#price').value = product.price ?? '';
            $('#from').value = product.delivery_from ?? '';
            $('#to').value = product.delivery_to ?? '';
            for (const key of details) $('#' + key).value = product[key] ?? '';
            $('#confirm').checked = false;
            form.hidden = false;
            review();
            status.textContent = !product.price ? 'Укажите цену с карточки.' :
                updating ? 'Пустые поля сохранят прежние данные. Срок заменяется целиком.' : '';
        } catch {
            if (version === current) status.textContent = 'Обновите вкладки Ozon и Pro DEV.';
        }
    };

    form.onsubmit = async event => {
        event.preventDefault();
        if (!event.isTrusted || !context || saving || path !== location.pathname) return;
        const model = review();
        if (save.disabled) return;
        const from = $('#from').value, to = $('#to').value;
        const old = currentOffer();
        const verified = $('#verified').checked;
        if (verified && !from && !to) {
            status.textContent = 'Для полной проверки укажите срок доставки в Ярославль.';
            return;
        }
        if (from && to && Number(to) < Number(from)) {
            status.textContent = 'Проверьте границы срока доставки.';
            return;
        }
        const current = version;
        save.disabled = select.disabled = $('#offer').disabled = saving = true;
        status.textContent = 'Сохраняю в DEV…';
        try {
            const result = await chrome.runtime.sendMessage({
                action: 'save', tabId: context.tabId, model,
                offer: { url: location.origin + path, ...values(), verified,
                    ...(old ? { offer_id: old.id, revision: old.revision } : {}) },
            });
            if (current !== version) return;
            if (result.error) {
                status.textContent = result.error;
                return;
            }
            form.hidden = true;
            status.className = 'ok';
            $('#update').hidden = false;
            status.textContent = (result.updated ? 'Обновлено в DEV' : result.created ? 'Добавлено в DEV' : 'Уже есть в DEV') + ' · №' + result.id + ' · ' + model.title;
        } catch {
            status.textContent = 'Проверьте список предложений в Pro DEV.';
        } finally {
            $('#offer').disabled = saving = false;
            select.disabled = Boolean(old);
            if (context) review();
        }
    };
})();
