// PDF.js использует локальный обработчик внутри изолированного контекста вкладки заказа.
import 'pdfjs-dist/build/pdf.worker.mjs';
import { matchReceipt } from './purchase-receipt.js';
import { receiptLimit, receiptText } from './receipt-text.js';

async function documentFile(url) {
    const response = await fetch(url, {
        credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: AbortSignal.timeout(6000),
    });
    if (!response.ok || Number(response.headers.get('Content-Length')) > receiptLimit) throw Error();
    const reader = response.body.getReader();
    const chunks = [];
    let size = 0;
    try {
        while (true) {
            const { done, value } = await reader.read();
            if (done) break;
            size += value.byteLength;
            if (size > receiptLimit) throw Error();
            chunks.push(value);
        }
    } finally {
        await reader.cancel();
    }
    const file = new Blob(chunks, { type: 'application/pdf' });
    if (await file.slice(0, 5).text() !== '%PDF-') throw Error();
    return file;
}

export async function check(orderUrl, link, rows) {
    if (!document.hidden || location.href !== orderUrl) return { issue: 'changed' };
    const url = new URL(link);
    if (url.origin !== 'https://www.ozon.ru' || url.origin !== location.origin || url.username || url.password
        || url.pathname !== '/_action/downloadChequeV2' || !url.searchParams.get('id')) return { issue: 'link' };
    let file;
    try {
        file = await documentFile(url);
    } catch {
        return { issue: 'download' };
    }
    try {
        const matches = matchReceipt(rows, await receiptText(file));
        if (!document.hidden || location.href !== orderUrl) return { issue: 'changed' };
        if (matches.length !== rows.length) return { issue: 'mismatch' };
        return { quantities: matches.map(item => item.quantity) };
    } catch {
        return { issue: 'format' };
    }
}
