import { BrowserQRCodeReader } from '@zxing/browser';

const root = document.querySelector('[data-gift-card-scanner]');
if (root) {
    const startButton = root.querySelector('[data-scan-start]');
    const stopButton = root.querySelector('[data-scan-stop]');
    const video = root.querySelector('[data-scan-video]');
    const status = root.querySelector('[data-scan-status]');
    const form = root.querySelector('[data-scan-form]');
    const codeInput = root.querySelector('[data-scan-code]');
    const reader = new BrowserQRCodeReader();
    let controls = null;
    let submitted = false;

    const stopCamera = () => {
        controls?.stop();
        controls = null;
        video?.pause();
        if (video) video.srcObject = null;
        if (video) video.hidden = true;
        if (stopButton) stopButton.hidden = true;
        if (startButton) startButton.hidden = false;
    };

    startButton?.addEventListener('click', async () => {
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            status.textContent = 'La cámara requiere HTTPS. Puedes ingresar el código manualmente.';
            return;
        }

        submitted = false;
        startButton.disabled = true;
        status.textContent = 'Solicitando acceso a la cámara…';
        try {
            controls = await reader.decodeFromConstraints(
                { audio: false, video: { facingMode: { ideal: 'environment' } } },
                video,
                result => {
                    if (!result || submitted) return;
                    submitted = true;
                    codeInput.value = result.getText();
                    status.textContent = 'Código leído. Consultando la tarjeta…';
                    stopCamera();
                    form.requestSubmit();
                },
            );
            if (submitted) {
                controls.stop();
                controls = null;
                return;
            }
            startButton.hidden = true;
            stopButton.hidden = false;
            video.hidden = false;
            status.textContent = 'Apunta la cámara al QR de la Gift Card.';
        } catch {
            stopCamera();
            status.textContent = 'No fue posible abrir la cámara. Revisa el permiso o ingresa el código manualmente.';
        } finally {
            startButton.disabled = false;
        }
    });

    stopButton?.addEventListener('click', () => {
        stopCamera();
        status.textContent = 'Escaneo detenido. Puedes ingresar el código manualmente.';
    });

    window.addEventListener('pagehide', stopCamera, { once: true });
}
