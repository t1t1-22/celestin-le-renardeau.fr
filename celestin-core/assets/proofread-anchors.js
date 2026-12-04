(() => {
    const blockTags = new Set(('address article aside blockquote dd div dl dt figcaption figure footer form h1 h2 h3 h4 h5 h6 header hr li main nav ol p pre section table td th tr ul').split(' '));
    const highlightName = 'cel-draft-proofread';
    const activeName = 'cel-draft-proofread-active';

    function collect() {
        const chunks = [];
        let length = 0;

        return {
            append(text, point) {
                if (!text) return;
                chunks.push({text, point, start: length});
                length += text.length;
            },
            lineBreak() {
                if (length && !chunks.at(-1).text.endsWith('\n')) this.append('\n');
            },
            finish() {
                const raw = chunks.map(chunk => chunk.text).join('').replace(/\u00a0/g, ' ');
                const trimStart = raw.length - raw.trimStart().length;
                return {
                    text: raw.trim(),
                    span(start, end) {
                        const first = chunks.find(chunk => chunk.point && start + trimStart < chunk.start + chunk.text.length);
                        const last = chunks.findLast(chunk => chunk.point && end + trimStart > chunk.start);
                        if (!first || !last || first.start > last.start) return null;
                        return {
                            start: first.point(Math.max(0, start + trimStart - first.start)),
                            end: last.point(Math.min(last.text.length, end + trimStart - last.start)),
                        };
                    },
                };
            },
        };
    }

    function visualText(body, selection) {
        const source = collect();
        function walk(node) {
            if (selection && !selection.intersectsNode(node)) return;
            if (node.nodeType === Node.TEXT_NODE) {
                const first = node === selection?.startContainer ? selection.startOffset : 0;
                const end = node === selection?.endContainer ? selection.endOffset : node.length;
                source.append(node.data.slice(first, end), offset => ({node, offset: first + offset}));
                return;
            }

            if (node.nodeType !== Node.ELEMENT_NODE) return;
            const tag = node.localName;
            if (node.matches('[data-mce-bogus="all"], [data-mce-type="bookmark"], script, style, template, [hidden]')) return;
            const block = blockTags.has(tag);
            if (block || tag === 'br') source.lineBreak();
            node.childNodes.forEach(walk);
            if (block) source.lineBreak();
        }

        walk(body);
        return source.finish();
    }

    function codeText(html, first, end, document) {
        const source = collect();
        const decoder = document.createElement('textarea');
        const tokens = /<!--[\s\S]*?(?:-->|$)|<![^>]*>|<(\/?)([a-z][\w:-]*)(?=[\s/>])(?:[^"'<>]|"[^"]*"|'[^']*')*>|&(?:#x[\da-f]+|#\d+|[a-z][\da-z]+);/gi;
        let cursor = 0;
        let ignoredTag = '';

        function appendLiteral(from, to) {
            from = Math.max(first, from);
            to = Math.min(end, to);
            if (!ignoredTag && from < to) source.append(html.slice(from, to), offset => from + offset);
        }

        for (const token of html.matchAll(tokens)) {
            const from = token.index;
            const to = from + token[0].length;
            appendLiteral(cursor, from);
            cursor = to;

            const tag = token[2]?.toLowerCase();
            if (ignoredTag) {
                if (token[1] && tag === ignoredTag) ignoredTag = '';
                continue;
            }

            if (!token[1] && (tag === 'script' || tag === 'style' || tag === 'template')) ignoredTag = tag;
            if (to <= first || from >= end) continue;
            if (blockTags.has(tag) || tag === 'br') source.lineBreak();
            if (token[0][0] === '&' && from >= first && to <= end) {
                decoder.innerHTML = token[0];
                const decoded = decoder.value;
                if (decoded === token[0]) {
                    appendLiteral(from, to);
                } else {
                    source.append(decoded, offset => offset ? to : from);
                }
            }
        }

        appendLiteral(cursor, html.length);
        return source.finish();
    }

    function positions(text, phrase) {
        const matches = [];
        for (let start = text.indexOf(phrase); start !== -1; start = text.indexOf(phrase, start + 1)) {
            matches.push(start);
        }
        return matches;
    }

    function capture(editor, field, {whole = false, selectionOnly = false} = {}) {
        const body = editor && !editor.isHidden() ? editor.getBody() : null;
        const document = body?.ownerDocument ?? field.ownerDocument;
        const window = document.defaultView;
        const html = body?.innerHTML ?? field.value;
        const selection = body && !whole ? editor.selection.getRng() : null;
        const visualSelection = selection && !selection.collapsed && body.contains(selection.commonAncestorContainer)
            ? selection : null;
        const codeSelection = !whole && field.selectionStart !== field.selectionEnd;
        if (selectionOnly && !(body ? visualSelection : codeSelection)) return null;
        const source = body
            ? visualText(body, visualSelection)
            : codeText(html, codeSelection ? field.selectionStart : 0,
                codeSelection ? field.selectionEnd : html.length, document);

        function isCurrent() {
            const currentEditor = field.ownerDocument.defaultView.tinymce?.get(field.id) ?? editor;
            const currentBody = currentEditor && !currentEditor.isHidden() ? currentEditor.getBody() : null;
            return currentBody === body && (currentBody?.innerHTML ?? field.value) === html;
        }

        function visualAnchor(start, end, excerpt) {
            const frame = editor.iframeElement || editor.getContainer()?.querySelector('iframe');
            function range() {
                if (!body.contains(start.node) || !body.contains(end.node)
                    || start.offset > start.node.length || end.offset > end.node.length) return null;
                const range = document.createRange();
                range.setStart(start.node, start.offset);
                range.setEnd(end.node, end.offset);
                return range;
            }
            function top() {
                const current = range();
                if (!frame?.offsetWidth || !current?.getClientRects().length) return null;
                const frameRect = frame.getBoundingClientRect();
                return frameRect.top + current.getBoundingClientRect().top * frameRect.width / frame.offsetWidth;
            }
            return {
                range,
                top,
                replace(replacement) {
                    if (!isCurrent() || typeof replacement !== 'string' || /[\r\n]/.test(replacement)) return false;
                    const current = range();
                    if (!current || current.toString().replace(/\u00a0/g, ' ') !== excerpt
                        || start.node !== end.node || /[\r\n]/.test(excerpt)) return false;
                    editor.undoManager.transact(() => {
                        start.node.replaceData(start.offset, end.offset - start.offset, replacement);
                        const caret = document.createRange();
                        caret.setStart(start.node, start.offset + replacement.length);
                        caret.collapse(true);
                        editor.selection.setRng(caret);
                    });
                    editor.nodeChanged();
                    editor.fire('change');
                    editor.save();
                    return true;
                },
                reveal() {
                    if (!isCurrent()) return false;
                    const current = range();
                    if (!current) return false;
                    const viewport = field.ownerDocument.defaultView;
                    editor.focus();
                    editor.selection.setRng(current);
                    const offset = top();
                    if (offset !== null && (offset < 140 || offset > viewport.innerHeight - 80)) {
                        viewport.scrollTo({top: viewport.scrollY + offset - 160, behavior: 'smooth'});
                    }
                    return true;
                },
            };
        }

        function locate({excerpt, context}, used, {strictContext = false} = {}) {
            if (typeof excerpt !== 'string' || !excerpt.trim()) return null;
            let matches = positions(source.text, excerpt);
            const hasContext = typeof context === 'string' && context !== excerpt && context.includes(excerpt);
            if (strictContext && !hasContext) return null;
            if (hasContext && (strictContext || matches.length > 1)) {
                const offsets = positions(context, excerpt);
                const starts = positions(source.text, context);
                const contextualMatches = new Set(starts.flatMap(start => offsets.map(offset => start + offset)));
                if (strictContext || contextualMatches.size) matches = matches.filter(index => contextualMatches.has(index));
            }
            if (matches.length !== 1) return null;
            const [index] = matches;
            const key = `${index}:${index + excerpt.length}`;
            if (used?.has(key)) return null;
            const span = source.span(index, index + excerpt.length);
            if (!span) return null;
            used?.add(key);
            if (body) return visualAnchor(span.start, span.end, excerpt);
            return {
                top: () => null,
                replace(replacement) {
                    if (!isCurrent() || typeof replacement !== 'string' || /[\r\n]/.test(replacement)) return false;
                    const raw = field.value.slice(span.start, span.end);
                    if (/[<>]/.test(raw) || /[\r\n]/.test(raw)) return false;
                    const decoder = document.createElement('textarea');
                    decoder.innerHTML = raw;
                    if (decoder.value.replace(/\u00a0/g, ' ') !== excerpt) return false;
                    const escaped = replacement.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    field.setRangeText(escaped, span.start, span.end, 'end');
                    field.dispatchEvent(new Event('input', {bubbles:true}));
                    field.dispatchEvent(new Event('change', {bubbles:true}));
                    return true;
                },
                reveal() {
                    if (!isCurrent()) return false;
                    field.focus();
                    field.setSelectionRange(span.start, span.end);
                    return true;
                },
            };
        }

        function clear() {
            if (!body) return;
            window.CSS?.highlights?.delete(highlightName);
            window.CSS?.highlights?.delete(activeName);
        }

        function highlight(anchors, activeAnchor) {
            if (!body || !window.CSS?.highlights || !window.Highlight) return;
            if (!isCurrent()) {
                clear();
                return;
            }
            const styleId = 'cel-draft-proofread-highlight';
            if (!document.getElementById(styleId)) {
                const style = document.createElement('style');
                style.id = styleId;
                style.textContent = `::highlight(${highlightName}){background:#ffedb5;color:inherit;text-decoration:underline #b78025}
                    ::highlight(${activeName}){background:#ffce72;color:inherit;text-decoration:underline #97581e}`;
                document.head.append(style);
            }
            const ranges = anchors.filter(anchor => anchor && anchor !== activeAnchor).map(anchor => anchor.range()).filter(Boolean);
            window.CSS.highlights.set(highlightName, new window.Highlight(...ranges));
            const active = activeAnchor?.range();
            if (active) window.CSS.highlights.set(activeName, new window.Highlight(active));
            else window.CSS.highlights.delete(activeName);
        }

        return {text: source.text, locate, isCurrent, highlight, clear};
    }

    window.CelestinProofreadAnchors = {capture};
})();
