// Сравниваем только подтверждённые в текущем прогоне показатели.
import { readFileSync } from 'node:fs';

const read = path => JSON.parse(readFileSync(path, 'utf8').replace(/^\uFEFF/, ''));
const { categories, models } = read(process.argv[2]);
const verified = read(process.argv[3]);
const parents = new Set(categories.map(c => c.parent_id));
const parts = new Set(categories.filter(c => c.hub_part_key).map(c => c.id));
const groups = new Map(categories.filter(c => !parents.has(c.id) && !parts.has(c.id)).map(c => [c.id, []]));
const ids = new Set(models.flatMap(m => m.offers.map(o => o.id)));
const fields = ['price', 'delivery_from'];
const allowed = {};
for (const field of fields) {
    if (!Array.isArray(verified[field]) || verified[field].some(id => !ids.has(id))) {
        throw new Error('Проверьте ID предложений в ' + field);
    }
    allowed[field] = new Set(verified[field]);
}

const other = field => fields.find(key => key !== field);
const article = o => o.url.match(/(?:\/catalog\/|\/item\/|[-/])(\d{6,})(?=[/.?#]|$)/)?.[1] ?? o.url;
const value = (o, field) => allowed[field].has(o.id) && o[field] != null ? Number(o[field]) : Infinity;
const compare = field => (a, b) => value(a, field) - value(b, field)
    || value(a, other(field)) - value(b, other(field))
    || article(a).localeCompare(article(b), 'en', { numeric: true }) || a.id - b.id;

const excluded = { parts: [], parent: [], rating: [], protocol: [], archived: [] };
for (const model of models) {
    const ratings = model.offers.filter(o => o.rating != null).map(o => Number(o.rating));
    if (parts.has(model.category_id)) {
        excluded.parts.push(model.id);
    } else if (model.archived_at) {
        excluded.archived.push(model.id);
    } else if (ratings.length && Math.max(...ratings) < 4) {
        excluded.rating.push(model.id);
    } else if (!groups.has(model.category_id)) {
        excluded.parent.push(model.id);
    } else if (!['zigbee', 'matter_wifi'].includes(model.protocol)) {
        excluded.protocol.push(model.id);
    } else {
        const offers = model.offers.filter(o => /^(www\.)?(ozon\.ru|wildberries\.ru|wb\.ru|aliexpress\.(ru|com))$/.test(new URL(o.url).hostname));
        groups.get(model.category_id).push({ model, offers });
    }
}

function top(entries, field) {
    const best = entries.map(({ model, offers }) => {
        const offer = offers.filter(o => Number.isFinite(value(o, field))).sort(compare(field))[0];
        return offer && { ...offer, model: model.title };
    }).filter(Boolean).sort(compare(field));
    return best.slice(0, 3).map(o => ({
        model_id: o.device_model_id, title: o.model, offer_id: o.id, url: o.url, value: value(o, field),
    }));
}

const results = Array.from(groups, ([id, entries]) => ({
    category_id: id, title: categories.find(c => c.id === id).title,
    cheapest: top(entries, 'price'), fastest: top(entries, 'delivery_from'),
}));
console.log(JSON.stringify({ results, excluded }, null, 2));
