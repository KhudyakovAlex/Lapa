import { defineConfig } from 'vite';

// Один локальный скрипт для изолированного контекста Chrome, без загрузки модулей с сайта.
export default defineConfig({
    // В браузерной сборке для чтения текста не нужны модули Node и загрузчик WASM.
    define: { 'import.meta.url': 'undefined' },
    build: {
        outDir: 'extension/build',
        emptyOutDir: false,
        lib: {
            entry: 'resources/js/extension-receipt.js',
            name: 'lapaReceipt',
            formats: ['iife'],
            fileName: () => 'receipt.js',
        },
    },
});
