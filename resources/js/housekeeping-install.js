const panel = document.querySelector('[data-housekeeping-install]');

if (panel) {
    const installButton = panel.querySelector('[data-install-button]');
    const dismissButton = panel.querySelector('[data-install-dismiss]');
    const guidance = panel.querySelector('[data-install-guidance]');
    const help = panel.querySelector('[data-install-help]');
    const iosSteps = panel.querySelector('[data-ios-steps]');
    const status = panel.querySelector('[data-install-status]');
    const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const userAgent = navigator.userAgent || '';
    const isIOS = /iPad|iPhone|iPod/.test(userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isAndroid = /Android/i.test(userAgent) || navigator.userAgentData?.platform === 'Android';
    let installPrompt = null;

    if (!standalone && (isIOS || isAndroid)) {
        panel.hidden = false;

        if (isIOS) {
            installButton.addEventListener('click', () => {
                help.hidden = true;
                iosSteps.hidden = false;
                guidance.hidden = false;
                status.hidden = true;
            });
        } else {
            help.textContent = 'Si el navegador no ofrece la instalación directa, abre el menú ⋮ y elige “Instalar aplicación” o “Añadir a pantalla de inicio”.';

            window.addEventListener('beforeinstallprompt', (event) => {
                event.preventDefault();
                installPrompt = event;
                guidance.hidden = true;
                status.hidden = true;
            });

            installButton.addEventListener('click', async () => {
                if (!installPrompt) {
                    iosSteps.hidden = true;
                    guidance.hidden = false;
                    status.hidden = true;
                    return;
                }

                const prompt = installPrompt;
                installPrompt = null;
                await prompt.prompt();
                const choice = await prompt.userChoice;

                if (choice.outcome === 'accepted') {
                    status.textContent = 'Instalación iniciada. Housekeeping se ocultará cuando el navegador confirme que quedó instalada.';
                    status.hidden = false;
                    guidance.hidden = true;
                } else {
                    status.textContent = 'La instalación se canceló. Puedes intentarlo otra vez o usar el menú del navegador.';
                    status.hidden = false;
                    help.hidden = false;
                    guidance.hidden = false;
                }
            });

            window.addEventListener('appinstalled', () => {
                installPrompt = null;
                panel.hidden = true;
            });
        }

        dismissButton.addEventListener('click', () => {
            panel.hidden = true;
        });
    }
}
