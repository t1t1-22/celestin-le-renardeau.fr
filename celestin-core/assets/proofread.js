(() => {
    const section = document.querySelector('.draft-proofread');
    const anchors = window.CelestinProofreadAnchors;
    if (!section || !anchors) return;

    const field = section.querySelector('#cel_draft_original');
    const start = section.querySelector('.draft-proofread-start');
    const reformulate = section.querySelector('.draft-proofread-reformulate');
    const buttons = [start, reformulate];
    let activeButton = start;
    const sidebar = section.querySelector('.draft-proofread-comments');
    const status = section.querySelector('.draft-proofread-status');
    const list = section.querySelector('.draft-proofread-list');
    const close = section.querySelector('.draft-proofread-close');
    const getEditor = () => window.tinymce?.get(field.id);
    const editorEvents = 'input change SetContent Undo Redo';
    const changedMessage = 'Le texte a changé depuis la relecture. Relance la vérification pour actualiser les commentaires.';
    let request;
    let snapshot;
    let watchedEditor;
    let comments = [];
    let activeComment;
    let stale = false;
    let applying = false;

    function clearReview() {
        snapshot?.clear();
        snapshot = undefined;
        watchedEditor?.off(editorEvents, checkReview);
        watchedEditor = undefined;
        activeComment = undefined;
        stale = false;
        comments = [];
        list.replaceChildren();
    }

    function checkReview() {
        if (applying || !snapshot || snapshot.isCurrent()) return;
        snapshot.clear();
        snapshot = undefined;
        activeComment?.card.classList.remove('is-active');
        activeComment = undefined;
        if (comments.length) {
            stale = true;
            status.textContent = changedMessage;
        }
    }

    function highlightPassages() {
        if (snapshot?.isCurrent()) {
            snapshot.highlight(comments.map(comment => comment.anchor).filter(Boolean), activeComment?.anchor);
        }
    }

    function updateStatus() {
        const count = comments.length;
        status.textContent = !count
            ? 'Tous les commentaires sont résolus.'
            : stale ? changedMessage
                : count === 1 ? '1 suggestion proposée.' : `${count} suggestions proposées.`;
    }

    function showPassage(comment) {
        checkReview();
        const anchor = snapshot ? comment.anchor : anchors.capture(getEditor(), field, {whole: true})
            .locate(comment.correction, undefined, {strictContext: true});
        if (!anchor?.reveal()) {
            status.textContent = 'Ce passage ne peut plus être repéré avec certitude. Relance la vérification si besoin.';
            return;
        }
        activeComment?.card.classList.remove('is-active');
        activeComment = comment;
        comment.card.classList.add('is-active');
        highlightPassages();
        updateStatus();
    }

    function resolveComment(comment) {
        const index = comments.indexOf(comment);
        comments.splice(index, 1);
        comment.card.remove();
        if (activeComment === comment) activeComment = undefined;
        highlightPassages();
        updateStatus();
        (comments[index]?.resolve || comments[index - 1]?.resolve || close).focus();
    }

    function acceptComment(comment) {
        checkReview();
        const anchor = snapshot?.isCurrent() ? comment.anchor : anchors.capture(getEditor(), field, {whole: true})
            .locate(comment.correction, undefined, {strictContext: true});
        applying = true;
        let accepted = false;
        try {
            accepted = !!anchor?.replace(comment.correction.replacement);
        } finally {
            applying = false;
        }
        if (!accepted) {
            status.textContent = 'Ce passage ne peut pas être remplacé sans risque (texte modifié, plusieurs mises en forme ou passage ambigu). Utilise Voir le passage pour le modifier manuellement.';
            return;
        }
        snapshot?.clear();
        snapshot = undefined;
        activeComment?.card.classList.remove('is-active');
        activeComment = undefined;
        const fresh = anchors.capture(getEditor(), field, {whole: true});
        const used = new Set();
        for (const other of comments) {
            if (other !== comment) other.anchor = fresh.locate(other.correction, used, {strictContext: true});
        }
        snapshot = fresh;
        stale = comments.some(other => other !== comment && !other.anchor);
        resolveComment(comment);
    }

    function addComment(correction, used) {
        const card = document.createElement('li');
        card.className = 'draft-proofread-card';
        const category = document.createElement('span');
        category.className = 'draft-proofread-category';
        category.textContent = correction.category === 'style' ? 'Reformulation' : 'Correction';
        category.style.cssText = 'font-size:11px;font-weight:600;color:' + (correction.category === 'style' ? '#546e96' : '#8b5e32');

        const excerpt = document.createElement('q');
        excerpt.className = 'draft-proofread-excerpt';
        excerpt.textContent = correction.excerpt;

        const replacement = document.createElement('strong');
        replacement.className = 'draft-proofread-replacement';
        replacement.textContent = correction.replacement;

        const actions = document.createElement('div');
        actions.className = 'draft-proofread-card-actions';

        const locate = document.createElement('button');
        locate.type = 'button';
        locate.className = 'button-link';
        locate.textContent = 'Voir le passage';
        locate.setAttribute('aria-label', `Voir le passage « ${correction.excerpt} »`);

        const resolve = document.createElement('button');
        resolve.type = 'button';
        resolve.className = 'button-link';
        resolve.textContent = 'Résoudre';
        resolve.setAttribute('aria-label', `Résoudre la correction de « ${correction.excerpt} »`);

        const accept = document.createElement('button');
        accept.type = 'button';
        accept.className = 'button button-primary';
        accept.textContent = 'Accepter le changement';
        accept.setAttribute('aria-label', `Accepter le changement pour « ${correction.excerpt} »`);
        resolve.title = 'Retirer le commentaire sans modifier le texte';
        const comment = {correction, card, resolve, anchor: snapshot?.locate(correction, used)};
        accept.addEventListener('click', () => acceptComment(comment));
        locate.addEventListener('click', () => showPassage(comment));
        resolve.addEventListener('click', () => resolveComment(comment));
        actions.append(locate, resolve, accept);
        card.append(category, excerpt, replacement, actions);
        list.append(card);
        comments.push(comment);
    }

    close.addEventListener('click', () => {
        request?.abort();
        request = undefined;
        buttons.forEach(button => button.removeAttribute('aria-disabled'));
        clearReview();
        section.classList.remove('is-reviewing');
        activeButton.setAttribute('aria-expanded', 'false');
        sidebar.hidden = true;
        activeButton.focus();
    });

    // Keep the original button (and its handlers) inside the editor's sticky toolbar.
    const originalToolbar = start.closest('.draft-proofread-toolbar');
    const workspace = field.closest('.draft-writing-workspace');
    function dockProofread() {
        const wrap = field.closest('.wp-editor-wrap');
        if (!wrap || !workspace) return;
        const target = wrap.classList.contains('html-active')
            ? wrap.querySelector('.quicktags-toolbar')
            : wrap.querySelector('.mce-top-part .mce-toolbar-grp');
        if (!target) return;
        let dock = target.querySelector('.draft-proofread-dock');
        if (!dock) {
            dock = document.createElement('span');
            dock.className = 'draft-proofread-dock';
            dock.style.cssText = 'display:inline-flex;align-items:center;padding:4px 6px;max-width:100%;box-sizing:border-box;';
            target.append(dock);
        }
        if (start.parentElement !== dock) dock.append(...buttons);
        if (originalToolbar) originalToolbar.style.marginTop = '0';
    }
    if (workspace) {
        const toolbarObserver = new MutationObserver(dockProofread);
        toolbarObserver.observe(workspace, {childList:true,subtree:true,attributes:true,attributeFilter:['class']});
        dockProofread();
    }

    field.addEventListener('input', checkReview);
    const editorWrap = field.closest('.wp-editor-wrap');
    if (editorWrap) {
        const modeObserver = new MutationObserver(checkReview);
        modeObserver.observe(editorWrap, {attributes: true, attributeFilter: ['class']});
    }

    async function runReview(button) {
        if (request) return;
        clearReview();
        const editor = getEditor();
        const rewrite = button === reformulate;
        const review = anchors.capture(editor, field, {selectionOnly: rewrite});
        const passage = review?.text;

        sidebar.hidden = false;
        section.classList.add('is-reviewing');
        activeButton.setAttribute('aria-expanded', 'false');
        activeButton = button;
        activeButton.setAttribute('aria-expanded', 'true');
        if (!passage) {
            status.textContent = rewrite ? 'Sélectionne la phrase à reformuler dans le texte.' : 'Écris quelques lignes avant de lancer la vérification.';
            return;
        }
        if ([...passage].length > 15000) {
            status.textContent = 'Sélectionne un passage de 15 000 caractères maximum.';
            return;
        }

        const controller = new AbortController();
        request = controller;
        buttons.forEach(control => control.setAttribute('aria-disabled', 'true'));
        status.textContent = rewrite ? 'Choupinou reformule la phrase…' : 'Choupinou relit le texte…';
        try {
            const response = await fetch(window.ajaxurl, {
                method: 'POST',
                body: new URLSearchParams({
                    action: 'cel_draft_proofread',
                    nonce: section.dataset.nonce,
                    text: passage,
                    mode: rewrite ? 'reformulate' : 'review',
                }),
                signal: controller.signal,
            });
            const payload = await response.json();
            if (request !== controller) return;
            if (!response.ok || !payload.success) {
                status.textContent = typeof payload.data === 'string'
                    ? payload.data : 'La vérification a échoué. Réessaie dans un instant.';
                return;
            }
            if (!Array.isArray(payload.data?.corrections)) {
                throw new Error('Invalid proofreading response');
            }
            if (!review.isCurrent()) {
                status.textContent = changedMessage;
                return;
            }
            if (!payload.data.corrections.length) {
                status.textContent = rewrite ? 'Aucune reformulation proposée pour cette sélection.' : 'Aucune correction ni reformulation utile repérée.';
                return;
            }

            snapshot = review;
            watchedEditor = editor;
            watchedEditor?.on(editorEvents, checkReview);
            const used = new Set();
            payload.data.corrections.forEach(correction => addComment(correction, used));
            highlightPassages();
            updateStatus();
        } catch {
            if (request === controller) {
                status.textContent = 'La vérification a échoué. Réessaie dans un instant.';
            }
        } finally {
            if (request === controller) {
                request = undefined;
                buttons.forEach(button => button.removeAttribute('aria-disabled'));
            }
        }
    }

    for (const button of buttons) {
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => runReview(button));
    }
})();
