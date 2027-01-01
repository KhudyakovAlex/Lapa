import { createCanvas, loadImage } from '@napi-rs/canvas';
import { mkdir, writeFile } from 'node:fs/promises';

const logo = await loadImage('public/images/lapa_logo_s.png');
const output = 'public/build/client';
await mkdir(output, { recursive: true });
for (const size of [192, 512]) {
    const canvas = createCanvas(size, size);
    canvas.getContext('2d').drawImage(logo, 0, 0, size, size);
    await writeFile(`${output}/icon-${size}.png`, canvas.toBuffer('image/png'));
}
