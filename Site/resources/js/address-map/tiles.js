import { addProtocol } from 'maplibre-gl';
import { PMTiles, Protocol } from 'pmtiles';

const releases = new Map();
const inFlight = new Map();
const pmtiles = new Protocol();
let registered = false;

export async function readJson(url, options) {
    const response = await fetch(url, { credentials: 'same-origin', ...options });
    if (!response.ok) {
        const error = new Error(response.status === 409
            ? 'Выпуск больше недоступен. Обновите карту или повторите поиск.' : 'Сервис временно недоступен.');
        error.status = response.status;
        throw error;
    }
    return response.json();
}

function sharedRead(url, options) {
    const key = url.href;
    if (!inFlight.has(key)) {
        inFlight.set(key, readJson(url, options).finally(() => inFlight.delete(key)));
    }
    return inFlight.get(key);
}

export function readCurrent(base) {
    return sharedRead(new URL('current.json', base), { cache: 'no-cache' });
}

function register() {
    if (registered) return;
    addProtocol('pmtiles', pmtiles.tile);
    addProtocol('lapa-address', async ({ url }, controller) => {
        const { hostname, pathname } = new URL(url);
        const [z, x, y] = pathname.slice(1).split('/').map(Number);
        const release = releases.get(hostname);
        if (!release) throw new Error('Выпуск недоступен');
        const tile = await readDetailTile(release, z, x, y, controller.signal);
        return { data: tile?.data ?? new Uint8Array(), cacheControl: tile?.cacheControl, expires: tile?.expires };
    });
    registered = true;
}

async function readDetailTile(release, z, x, y, signal) {
    const archive = release.owners[tileRoot(z, x, y)];
    if (!archive) return;
    const reader = release.archives.get(archive);
    if (!reader) throw new Error('Региональный архив не описан в выпуске');
    return reader.getZxy(z, x, y, signal);
}

function tileRoot(z, x, y) {
    const factor = 2 ** (z - 10);
    return `${Math.floor(x / factor)}/${Math.floor(y / factor)}`;
}

function detailCell([lon, lat]) {
    const phi = Math.max(-85.051128, Math.min(85.051128, lat)) * Math.PI / 180;
    const x = ((((lon + 180) % 360) + 360) % 360) / 360 * 1024;
    const y = (1 - Math.asinh(Math.tan(phi)) / Math.PI) * 512;
    return `${Math.floor(x)}/${Math.floor(y)}`;
}

export async function openRelease(base, version, signal) {
    register();
    const root = new URL(base, location.href);
    signal.throwIfAborted();
    if (!version) ({ version } = await readCurrent(root));
    if (!/^[a-z0-9][a-z0-9-]{0,47}$/.test(version)) throw new Error('Недопустимый выпуск');
    const folder = new URL(`releases/${version}/`, root);
    const manifest = await sharedRead(new URL('manifest.json', folder));
    if (manifest.version !== version) throw new Error('Версии выпуска не совпадают');
    const owners = await sharedRead(new URL(manifest.index, folder));
    signal.throwIfAborted();
    const key = encodeURIComponent(folder.href).replaceAll('%', '_');
    // URL схемы использует стабильное для хоста имя и освобождается вместе с последней картой.
    const token = [...releases.entries()].find(([, value]) => value.key === key)?.[0]
        ?? `m${++releaseCounter}`;
    let shared = releases.get(token);
    if (!shared) {
        shared = {
            key, owners, users: 0,
            archives: new Map(Object.entries(manifest.archives)
                .map(([code, name]) => [code, new PMTiles(new URL(name, folder).href)])),
        };
        releases.set(token, shared);
    }
    shared.users++;
    return {
        manifest, version,
        overviewUrl: `pmtiles://${new URL(manifest.overview, folder).href}`,
        detailUrl: `lapa-address://${token}/{z}/{x}/{y}`,
        readDetail: (z, x, y, signal) => readDetailTile(shared, z, x, y, signal),
        glyphs: new URL('glyphs/{fontstack}/{range}.pbf', root).href.replaceAll('%7B', '{').replaceAll('%7D', '}'),
        region: coordinates => shared.owners[detailCell(coordinates)],
        close() {
            if (--shared.users === 0) releases.delete(token);
        },
    };
}

let releaseCounter = 0;
