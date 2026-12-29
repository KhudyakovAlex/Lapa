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
            #launch, section { box-shadow:0 6px 26px #0005; background:#1c2129; }
            #launch { border-radius:24px; padding:11px 18px; }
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
        <button id="launch">＋ В Лапу <b>DEV</b></button>
        <section hidden aria-label="Добавить предложение в Лапу">
            <header><span>Лапа Pro <b>DEV</b></span><button id="close" aria-label="Закрыть">×</button></header>
            <small id="source"></small>
            <form hidden>
                <label>Модель<select id="model" required></select></label>
                <small id="spec"></small>
                <div id="match"></div>
                <label id="manual"><input type="checkbox" id="confirm"> Проверил соответствие модели по карточке</label>
                <label>Цена за штуку, ₽<input type="number" step="0.01" min="0.01" max="99999999.99" id="price" required></label>
                <div class="row">
                    <label>Доставка от, дней<input type="number" min="0" max="3650" id="from"></label>
                    <label>До, дней<input type="number" min="0" max="3650" id="to"></label>
                </div>
                <button id="save">Добавить в DEV</button>
            </form>
            <div id="status" role="status"></div>
        </section>`;
    const $ = selector => shadow.querySelector(selector);
    const launch = $('#launch'), panel = $('section'), form = $('form'), select = $('#model');
    const status = $('#status'), save = $('#save');
    let path, context, version = 0, saving = false;

    function close() {
        version++;
        context = null;
        panel.hidden = true;
        launch.hidden = false;
    }

    // Ozon меняет товар без полной перезагрузки страницы.
    function syncPage() {
        if (path !== location.pathname) {
            close();
            path = location.pathname;
        }
        if (!/^\/product\/(?:[a-z0-9_-]+-)?\d+\/?$/i.test(path)) host.remove();
        else if (!host.isConnected) document.body.append(host);
    }
    syncPage();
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

    function review() {
        const model = context.models.find(item => item.id === Number(select.value));
        if (!model) {
            $('#manual').hidden = save.disabled = true;
            $('#spec').textContent = $('#match').textContent = '';
            return;
        }
        const { conflicts, missing } = matchModel(model);
        $('#spec').textContent = [model.category, model.protocol].filter(Boolean).join(' · ');
        $('#match').classList.toggle('ok', !conflicts.length && !missing.length);
        $('#match').textContent = conflicts.length ? 'Не совпадает: ' + conflicts.join(', ')
            : missing.length ? 'Проверьте вручную: ' + missing.join(', ') : '✓ Характеристики совпадают';
        $('#manual').hidden = Boolean(conflicts.length || !missing.length);
        save.disabled = saving || Boolean(conflicts.length) || (!$('#manual').hidden && !$('#confirm').checked);
        return model;
    }

    select.onchange = () => {
        $('#confirm').checked = false;
        status.textContent = '';
        review();
    };
    $('#confirm').onchange = review;

    launch.onclick = async event => {
        if (!event.isTrusted || saving) return;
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
            context = result;
            $('#source').textContent += ' → ' + new URL(result.origin).host;
            select.replaceChildren(new Option('Выберите модель', ''),
                ...result.models.map(item => new Option(item.title + ' · №' + item.id, item.id)));
            if (result.selected) select.value = String(result.selected);
            if (!select.value) select.selectedIndex = 0;
            $('#price').value = product.price ?? '';
            $('#from').value = product.delivery_from ?? '';
            $('#to').value = product.delivery_to ?? '';
            $('#confirm').checked = false;
            form.hidden = false;
            review();
            status.textContent = !product.price ? 'Укажите цену с карточки.' :
                product.delivery_from == null ? 'Срок не найден. Проверьте доставку.' : '';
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
        if (from && to && Number(to) < Number(from)) {
            status.textContent = 'Проверьте границы срока доставки.';
            return;
        }
        const current = version;
        save.disabled = select.disabled = saving = true;
        status.textContent = 'Сохраняю в DEV…';
        try {
            const result = await chrome.runtime.sendMessage({
                action: 'save', tabId: context.tabId, model,
                offer: { url: location.origin + path, price: $('#price').value,
                    delivery_from: from || null, delivery_to: to || null },
            });
            if (current !== version) return;
            if (result.error) {
                status.textContent = result.error;
                return;
            }
            form.hidden = true;
            status.className = 'ok';
            status.textContent = (result.created ? 'Добавлено в DEV' : 'Уже есть в DEV') + ' · №' + result.id + ' · ' + model.title;
        } catch {
            status.textContent = 'Проверьте список предложений в Pro DEV.';
        } finally {
            select.disabled = saving = false;
            if (context) review();
        }
    };
})();
