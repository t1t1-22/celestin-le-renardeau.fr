(() => {
    const control = document.querySelector('.draft-proofread');
    if (!control) return;

    const field = document.getElementById('cel_draft_original');
    const start = control.querySelector('.draft-proofread-start');
    const dialog = control.querySelector('dialog');
    const status = control.querySelector('.draft-proofread-status');
    const result = control.querySelector('.draft-proofread-result');
    const send = control.querySelector('.draft-proofread-send');
    const close = control.querySelector('.draft-proofread-close');
    let passage = '';
    let request;

    start.addEventListener('click', () => {
        const editor = window.tinymce?.get(field.id);
        if (editor && !editor.isHidden()) {
            passage = editor.selection.getContent({format: 'text'}).trim() || editor.getContent({format: 'text'}).trim();
        } else {
            const source = field.value.slice(field.selectionStart, field.selectionEnd).trim() || field.value;
            passage = new DOMParser().parseFromString(source, 'text/html').body.textContent.trim();
        }

        result.hidden = true;
        result.textContent = '';
        send.hidden = !passage || [...passage].length > 15000;
        status.textContent = !passage
            ? 'Écris quelques lignes avant de lancer la vérification.'
            : send.hidden
                ? 'Sélectionne un passage de 15 000 caractères maximum.'
                : 'Le texte à relire sera envoyé à OpenAI lorsque tu lanceras la vérification.';
        dialog.showModal();
    });

    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        request?.abort();
        request = undefined;
        send.disabled = false;
    });

    send.addEventListener('click', async () => {
        const controller = new AbortController();
        request = controller;
        send.disabled = true;
        status.textContent = 'Codex relit le texte…';
        try {
            const response = await fetch(window.ajaxurl, {
                method: 'POST',
                body: new URLSearchParams({
                    action: 'cel_draft_proofread',
                    nonce: control.dataset.nonce,
                    text: passage,
                }),
                signal: controller.signal,
            });
            const payload = await response.json();
            if (!response.ok || !payload.success) {
                status.textContent = typeof payload.data === 'string'
                    ? payload.data : 'La vérification a échoué. Réessaie dans un instant.';
                return;
            }
            result.textContent = payload.data;
            result.hidden = false;
            send.hidden = true;
            status.textContent = 'Relecture terminée.';
        } catch {
            if (!controller.signal.aborted) {
                status.textContent = 'La vérification a échoué. Réessaie dans un instant.';
            }
        } finally {
            if (request === controller) {
                request = undefined;
                send.disabled = false;
            }
        }
    });
})();
