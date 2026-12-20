(() => {
    const messages = document.querySelector('[data-crawler-copy-messages]');
    if (!messages) return;
    const timers = new WeakMap();
    let lastMessage = '';

    async function copy(button, target) {
        const text = target.matches('input, textarea') ? target.value : target.innerText;
        let message;
        try {
            await navigator.clipboard.writeText(text);
            message = messages.dataset.success;
        } catch {
            message = messages.dataset.failure;
        }
        const status = button.parentElement.querySelector('[data-copy-status]');
        clearTimeout(timers.get(button));
        if (message === lastMessage) message += '\u00a0';
        lastMessage = message;
        status.textContent = message;
        timers.set(button, setTimeout(() => { status.textContent = ''; }, 5000));
    }

    if ('CommandEvent' in window) {
        document.addEventListener('command', (event) => {
            if (event.command === '--copy' && event.source.closest('[data-crawler-deployment]')) {
                copy(event.source, event.target);
            }
        }, true);
    } else {
        document.addEventListener('click', (event) => {
            if (event.defaultPrevented || !(event.target instanceof Element)) return;
            const button = event.target.closest('[data-crawler-deployment] button[command="--copy"]');
            if (!button) return;
            const target = document.getElementById(button.getAttribute('commandfor'));
            if (target) copy(button, target);
        });
    }
})();
