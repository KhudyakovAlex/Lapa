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

    const preview = form.querySelector('.offer-preview');
    const status = preview.querySelector('[role=status]');
    const url = form.elements.url;
    const text = preview.querySelector('textarea');
    const button = preview.querySelector('button');
    const extension = () => document.documentElement.dataset.lapaOffers === '1';
    let retry = false;
    function updateButton() {
        button.hidden = !extension();
        button.disabled = !url.value || !url.validity.valid;
        button.textContent = retry ? 'Считать ещё раз' : 'Открыть карточку';
    }
    updateButton();
    document.addEventListener('DOMContentLoaded', updateButton, { once: true });
    const fields = ['shop', 'price', 'delivery_from', 'delivery_to'];
    const automatic = new Set();
    const manual = new Set();
    let timer;
    let pending;

    for (const name of fields) {
        const input = form.elements[name];
        if (input.value) manual.add(name);
        input.addEventListener('input', () => {
            automatic.delete(name);
            manual.add(name);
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
            form.elements[name].value = '';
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
            for (const name of fields) {
                if (manual.has(name) || result[name] == null) continue;
                form.elements[name].value = result[name];
                automatic.add(name);
            }

            const missing = [];
            if (!form.elements.price.value) missing.push('цену');
            if (!form.elements.delivery_from.value || !form.elements.delivery_to.value) missing.push('доставку');
            status.textContent = result.message || (missing.length
                ? 'Укажите ' + missing.join(' и ') + ' или вставьте текст карточки.'
                : 'Проверьте цену и срок доставки.');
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
