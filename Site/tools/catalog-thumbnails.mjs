import { createCanvas, loadImage } from '@napi-rs/canvas';
import { mkdir, readFile, readdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

// Vite очищает build перед сборкой. Закрытые снимки экземпляров сюда не попадают.
const input = 'public/uploads/catalog';
const output = 'public/build/catalog';
const files = await readdir(input, { withFileTypes: true }).catch(error => {
    if (error.code === 'ENOENT') return [];
    throw error;
});
const size = 64;
const canvas = createCanvas(size, size);
const ctx = canvas.getContext('2d');
ctx.imageSmoothingQuality = 'high';
let count = 0;
await mkdir(output, { recursive: true });
for (const file of files) {
    if (!file.isFile() || !/^[\w-]+\.(jpe?g|png|webp)$/i.test(file.name)) continue;
    let image;
    try {
        image = await loadImage(await readFile(join(input, file.name)));
    } catch {
        console.warn('Не удалось создать миниатюру для', file.name);
        continue;
    }
    // Как object-fit: cover у квадратного превью. По наведению показываем оригинал.
    const side = Math.min(image.width, image.height);
    ctx.clearRect(0, 0, size, size);
    ctx.drawImage(image, (image.width - side) / 2, (image.height - side) / 2, side, side, 0, 0, size, size);
    await writeFile(join(output, file.name + '.webp'), canvas.toBuffer('image/webp', 82));
    count++;
}
console.log('Миниатюр каталога собрано:', count);
