import { getDocument } from 'pdfjs-dist';

// Файл остаётся в памяти вкладки. Не рендерим вложения, ссылки и формы.
export const receiptLimit = 5 * 1024 * 1024;

export async function receiptText(file) {
    if (!file.size || file.size > receiptLimit) throw Error();
    const task = getDocument({ data: new Uint8Array(await file.arrayBuffer()), stopAtErrors: true,
        useWasm: false, useWorkerFetch: false, verbosity: 0 });
    try {
        const pdf = await task.promise;
        if (pdf.numPages > 10) throw Error();
        const pages = [];
        for (let i = 1; i <= pdf.numPages; i++) {
            const page = await pdf.getPage(i);
            const content = await page.getTextContent();
            pages.push(content.items.map(item => item.str + (item.hasEOL ? '\n' : '')).join(''));
        }
        return pages.join('\n');
    } finally {
        await task.destroy();
    }
}
