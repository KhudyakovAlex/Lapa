// Декодер подгружаем из сборки Pro только после явного действия пользователя.
export async function decodeQr(image) {
    const { default: decode } = await import('jsqr');
    return decode(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' })?.data;
}

function frame(source, width, height, limit) {
    const canvas = document.createElement('canvas');
    const scale = Math.min(1, limit / Math.max(width, height));
    canvas.width = Math.round(width * scale);
    canvas.height = Math.round(height * scale);
    const context = canvas.getContext('2d', { willReadFrequently: true });
    context.drawImage(source, 0, 0, canvas.width, canvas.height);
    return context.getImageData(0, 0, canvas.width, canvas.height);
}

export function bindReceiptCamera(scanner, accept) {
    const button = scanner.querySelector('[data-camera]');
    const photo = scanner.querySelector('[data-qr-photo]');
    const video = scanner.querySelector('[data-viewfinder]');
    const feedback = scanner.querySelector('[role=status]');
    let active = null;
    function say(text, warning = false) {
        feedback.textContent = text;
        feedback.dataset.result = warning ? 'warning' : '';
    }

    function stop() {
        if (!active) return;
        active.abort();
        active = null;
        video.srcObject?.getTracks().forEach(track => track.stop());
        video.srcObject = null;
        video.hidden = true;
        button.textContent = 'Камера';
        say('Камера выключена.');
    }

    function begin() {
        stop();
        active = new AbortController();
        const { signal } = active;
        window.addEventListener('pagehide', stop, { signal });
        document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); }, { signal });
        const observer = new MutationObserver(() => {
            if (!scanner.isConnected || !scanner.getClientRects().length) stop();
        });
        observer.observe(document.body, { childList: true, subtree: true });
        signal.addEventListener('abort', () => observer.disconnect());
        return signal;
    }

    button.onclick = async () => {
        if (active) return stop();
        if (!navigator.mediaDevices?.getUserMedia) {
            return say('Для прямого доступа к камере нужен HTTPS или localhost. Используйте «Фото QR».', true);
        }
        const signal = begin();
        button.textContent = 'Выключить камеру';
        say('Наведите камеру на одну этикетку LAPA.');
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' } } });
            if (signal.aborted) {
                stream.getTracks().forEach(track => track.stop());
                return;
            }
            video.srcObject = stream;
            video.hidden = false;
            await video.play();
            while (!signal.aborted) {
                if (!video.getClientRects().length || !stream.active) return stop();
                if (video.readyState >= 2 && video.videoWidth) {
                    const value = await decodeQr(frame(video, video.videoWidth, video.videoHeight, 960));
                    if (signal.aborted) return;
                    if (value) {
                        stop();
                        accept(value);
                        return;
                    }
                }
                await new Promise(resolve => setTimeout(resolve, 220));
            }
        } catch {
            if (signal.aborted) return;
            stop();
            say('Камера недоступна. Проверьте разрешение или используйте «Фото QR».', true);
        }
    };

    scanner.querySelector('[data-photo]').onclick = () => {
        stop();
        photo.click();
    };
    photo.onchange = async () => {
        const file = photo.files[0];
        photo.value = '';
        if (!file) return;
        const signal = begin();
        const url = URL.createObjectURL(file);
        try {
            const image = new Image();
            image.src = url;
            await image.decode();
            if (signal.aborted) return;
            const value = await decodeQr(frame(image, image.naturalWidth, image.naturalHeight, 1600));
            if (signal.aborted) return;
            stop();
            if (value) accept(value);
            else say('QR не найден. Снимите одну этикетку крупнее.', true);
        } catch {
            if (signal.aborted) return;
            stop();
            say('Не удалось прочитать фото. Введите номер вручную.', true);
        } finally {
            URL.revokeObjectURL(url);
        }
    };
    return stop;
}
