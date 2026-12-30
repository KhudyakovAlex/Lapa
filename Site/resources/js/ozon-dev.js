function mergeOfferRows(section, doc) {
    const group = section.querySelector('.offer-create');
    const rows = [...section.querySelectorAll('[data-offer-id]')];
    const updated = [...doc.querySelectorAll('[data-offer-id]')];
    for (const row of updated) {
        const old = rows.find(item => item.dataset.offerId === row.dataset.offerId);
        if (old) {
            if (!old.open && !old.querySelector('[data-changed]')) old.replaceWith(row);
        } else {
            row.open = false;
            group.before(row);
        }
    }
    section.querySelector('[data-empty-offers]')?.remove();
}

// Запросы в Laravel выполняются внутри Pro. В расширение уходят только модели и результат.
export function bindOzonDev(shell, panels, pendingOffers, modelCards) {
    if (!['http://localhost:8080', 'http://127.0.0.1:8080'].includes(location.origin)) return;

    const selected = () => Number(panels.get('offers')?.querySelector('[data-offers]')?.dataset.modelId
        || panels.get('model')?.querySelector('#model-save')?.dataset.modelId || 0);

    async function handle({ action, model, offer }) {
        const save = action === 'save';
        if (save && (!Number.isSafeInteger(model?.id) || model.id < 1)) throw Error();
        const response = await fetch('/pro/catalog/dev/ozon' + (save ? '/' + model.id : ''), {
            method: save ? 'POST' : 'GET',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
            body: save ? JSON.stringify({ ...offer, model, _token: shell.querySelector('header [name=_token]').value }) : undefined,
            redirect: 'error',
            cache: 'no-store',
        });
        if (!response.ok) {
            if (response.status === 409) return { error: 'Модель изменилась. Откройте окно добавления заново.' };
            if (response.status === 422) return { error: 'Проверьте цену, ссылку и срок доставки.' };
            return { error: 'Проверьте вход в Pro DEV и права на изменение каталога.' };
        }
        const data = await response.json();
        if (!save) return { models: data.models, selected: selected() };
        modelCards.delete(String(model.id));

        const section = panels.get('offers')?.querySelector('[data-offers]');
        const modelLink = panels.get('model')?.querySelector('[data-open-offers]');
        const doc = new DOMParser().parseFromString(data.panel, 'text/html');
        if (Number(section?.dataset.modelId) === model.id) {
            mergeOfferRows(section, doc);
        }
        if (modelLink && new URL(modelLink.href).searchParams.get('model') === String(model.id)) {
            pendingOffers.delete(modelLink);
            modelLink.textContent = 'Предложения (' + doc.querySelectorAll('[data-offer-id]').length + ')';
        }
        return { id: data.id, created: data.created };
    }

    document.addEventListener('lapa:ozon-dev', async event => {
        const { id } = event.detail;
        const result = await handle(event.detail).catch(() => ({ error: 'Нет ответа от Pro DEV. Проверьте список предложений.' }));
        document.dispatchEvent(new CustomEvent('lapa:ozon-result', { detail: { id, result } }));
    });
}
