import { numberQr } from '../../resources/js/instances.js';

// Имитируем кадр с этикеткой из Pro без камеры и записи изображения на диск.
export function labelFrame(number) {
    const qr = numberQr(number);
    const width = (qr.getModuleCount() + 8) * 5;
    const data = new Uint8ClampedArray(width * width * 4).fill(255);
    for (let y = 20; y < width - 20; y++) {
        for (let x = 20; x < width - 20; x++) {
            if (!qr.isDark(Math.floor(y / 5) - 4, Math.floor(x / 5) - 4)) continue;
            const pos = (y * width + x) * 4;
            data.fill(0, pos, pos + 3);
        }
    }
    return { width, height: width, data };
}
