function readTab(form, signal, retry) {
    return new Promise(resolve => {
        const id = crypto.randomUUID();
        const timeout = setTimeout(() => finish({ message: 'Вкладка не ответила. Повторите попытку.' }), 24000);
        const receive = event => {
            if (event.detail.id === id) finish(event.detail.result);
        };
        function finish(result) {
            clearTimeout(timeout);
            form.removeEventListener('lapa:offer-response', receive);
            resolve(result);
        }
        signal.addEventListener('abort', () => finish(null), { once: true });
        form.addEventListener('lapa:offer-response', receive);
        form.dispatchEvent(new CustomEvent('lapa:offer-request', { bubbles: true, detail: { id, retry } }));
    });
}

export function bindOfferPreview(root) {
    const form = root.querySelector('#offer-create');
    if (!form) return;

    const toggle = root.querySelector('[aria-controls="offer-create"]');
    toggle.onclick = () => {
        form.hidden = !form.hidden;
        toggle.setAttribute('aria-expanded', String(!form.hidden));
    };

    for (const preview of root.querySelectorAll('.offer-preview')) {
        if (preview.dataset.bound) continue;
        preview.dataset.bound = '1';
        bindPreview(preview.closest('form'), preview);
    }
}

function bindPreview(form, preview) {
    const editing = form.id !== 'offer-create';
    const status = preview.querySelector('[role=status]');
    const url = form.elements.url;
    const text = preview.querySelector('textarea');
    const button = preview.querySelector('button');
    const extension = () => document.documentElement.dataset.lapaOffers === '1';
    let retry = false;
    function updateButton() {
        button.hidden = !editing && !extension();
        button.disabled = !url.value || !url.validity.valid;
        button.title = retry ? 'Считать ещё раз' : editing ? 'Обновить из карточки' : 'Открыть карточку';
        button.setAttribute('aria-label', button.title);
    }
    updateButton();
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', updateButton, { once: true });
    const fields = ['shop', 'price', 'delivery_from', 'delivery_to', 'rating', 'reviews_count',
        'sales_count', 'seller', 'seller_rating', 'seller_rating_percent'];
    const original = new Map(fields.map(name => [name, form.elements[name].value]));
    const automatic = new Set();
    const manual = new Set();
    let timer;
    let pending;

    for (const name of fields) {
        const input = form.elements[name];
        if (!editing && input.value && name !== 'seller_rating_percent') manual.add(name);
        input.addEventListener('input', () => {
            automatic.delete(name);
            manual.add(name);
            if (name.startsWith('delivery_')) {
                for (const bound of ['delivery_from', 'delivery_to']) {
                    manual.add(bound);
                    automatic.delete(bound);
                }
            }
            if (name.startsWith('seller_rating')) {
                automatic.delete('seller_rating');
                automatic.delete('seller_rating_percent');
                manual.add('seller_rating');
                manual.add('seller_rating_percent');
            }
        });
    }

    function schedule(event) {
        clearTimeout(timer);
        pending?.abort();
        status.textContent = '';
        if (event.target === url) {
            text.value = '';
            retry = false;
        }
        updateButton();
        for (const name of automatic) {
            if (event.target === text && name === 'shop') continue;
            form.elements[name].value = original.get(name);
            automatic.delete(name);
        }
        if (!url.value || !url.validity.valid) return;
        if (extension() && !text.value.trim() && event.inputType !== 'insertFromPaste') return;
        timer = setTimeout(lookup, 450);
    }

    async function lookup() {
        if (!form.isConnected) return;
        const request = new AbortController();
        pending = request;
        const useTab = extension() && !text.value.trim();
        status.textContent = useTab ? 'Читаю вкладку товара…' : text.value.trim() ? 'Разбираю текст…' : 'Загружаю карточку…';
        try {
            let result;
            if (useTab) {
                button.disabled = true;
                result = await readTab(form, request.signal, retry);
                if (!request.signal.aborted) retry = true;
            } else {
                const response = await fetch(preview.dataset.endpoint, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ url: url.value, text: text.value.trim(), _token: form.elements._token.value }),
                    signal: request.signal,
                });
                if (request.signal.aborted) return;
                if (!response.ok) {
                    status.textContent = response.status === 429 ? 'Слишком много запросов. Повторите через минуту.'
                        : 'Не удалось заполнить поля. Проверьте ссылку или введите данные вручную.';
                    return;
                }
                result = await response.json();
            }
            if (request.signal.aborted) return;
            const found = [];
            if (result.seller && result.seller !== form.elements.seller.value) {
                if (manual.has('seller')) {
                    delete result.seller_rating;
                    delete result.seller_rating_percent;
                } else if (result.seller_rating == null) {
                    result.seller_rating = '';
                    result.seller_rating_percent = 0;
                }
            }
            for (const name of fields) {
                const openBound = name.startsWith('delivery_') && Object.hasOwn(result, name) &&
                    (result.delivery_from != null || result.delivery_to != null);
                if (manual.has(name) || (result[name] == null && !openBound)) continue;
                form.elements[name].value = result[name] ?? '';
                automatic.add(name);
                if (name !== 'shop') found.push(name);
            }
            if (editing && found.length) {
                form.dispatchEvent(new Event('input', { bubbles: true }));
                form.dataset.changed = '1';
            }

            const missing = [];
            if (!form.elements.price.value) missing.push('цену');
            if (!form.elements.delivery_from.value && !form.elements.delivery_to.value) missing.push('доставку');
            status.textContent = result.message || (missing.length
                ? 'Укажите ' + missing.join(' и ') + ' или вставьте текст карточки.'
                : found.length ? 'Проверьте данные перед сохранением.' : 'Новые данные не найдены.');
            if (editing && found.length) status.textContent += ' Дату измените вручную после полной сверки.';
            if (!extension() && missing.length && !text.value.trim()) {
                status.textContent += ' Для чтения вкладки установите расширение «Лапа Pro» и обновите страницу.';
            }
        } catch (error) {
            if (!request.signal.aborted) status.textContent = 'Ошибка загрузки. Можно заполнить поля вручную.';
        } finally {
            if (!request.signal.aborted) updateButton();
        }
    }

    url.addEventListener('input', schedule);
    text.addEventListener('input', schedule);
    button.addEventListener('click', () => {
        clearTimeout(timer);
        pending?.abort();
        text.value = '';
        lookup();
    });
    form.addEventListener('submit', () => {
        clearTimeout(timer);
        pending?.abort();
    });
}
