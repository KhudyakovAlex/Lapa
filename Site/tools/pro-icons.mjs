import { createCanvas, Path2D } from '@napi-rs/canvas';
import { mkdir, writeFile } from 'node:fs/promises';
import { PawPrint } from 'lucide';

// Та же лапа, что в шапке Pro. У адаптивного значка оставляем поля под маску телефона.
const output = 'public/build/pro';
await mkdir(output, { recursive: true });
for (const [name, size, scale] of [['icon', 180, .78], ['icon', 192, .78], ['icon', 512, .78], ['maskable', 512, .66]]) {
    const canvas = createCanvas(size, size);
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#111419';
    ctx.fillRect(0, 0, size, size);
    ctx.translate(size / 2, size / 2);
    ctx.scale(size * scale / 24, size * scale / 24);
    ctx.translate(-12, -12);
    ctx.lineWidth = 2;
    ctx.strokeStyle = '#ff845d';
    for (const [type, shape] of PawPrint) {
        if (type === 'path') ctx.stroke(new Path2D(shape.d));
        else if (type === 'circle') {
            ctx.beginPath();
            ctx.arc(+shape.cx, +shape.cy, +shape.r, 0, Math.PI * 2);
            ctx.stroke();
        }
    }
    await writeFile(`${output}/${name}-${size}.png`, canvas.toBuffer('image/png'));
}
