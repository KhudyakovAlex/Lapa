import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const reader = readFileSync(new URL('../../extension/order-reader.js', import.meta.url), 'utf8');

export function block(text, children = [], fields = {}) {
    const descendants = children.flatMap(child => [child, ...child.querySelectorAll('*')]);
    const node = {
        innerText: [text, ...children.map(child => child.innerText)].filter(Boolean).join('\n'),
        attributes: [], getClientRects: () => [1],
        querySelectorAll(selector) {
            if (selector === '*') return descendants;
            if (selector.startsWith('a[')) return descendants.filter(child => child.href && selector.includes(child.path));
            if (selector.startsWith('img')) return descendants.filter(child => child.alt);
            return descendants.filter(child => child.menu);
        },
        querySelector(selector) { return this.querySelectorAll(selector)[0]; },
        ...fields,
    };
    for (const child of children) child.parentElement = node;
    return node;
}

export function read(href, body, markers = []) {
    const document = {
        body, querySelectorAll: selector => body.querySelectorAll(selector),
        createTreeWalker() {
            return {
                nextNode() {
                    const parentElement = markers.shift();
                    if (!parentElement) return false;
                    this.currentNode = { parentElement, data: parentElement.innerText };
                    return true;
                },
            };
        },
    };
    return runInNewContext(reader, {
        document, location: { href }, URL, NodeFilter: { SHOW_TEXT: 4 },
        getComputedStyle: () => ({ visibility: 'visible' }),
    });
}
