/**
 * Visual formatting for the blog post form.
 *
 * The editing surface is what the post will look like. Saving still stores the
 * same small set of formatting the public site already renders.
 */
(function () {
    var LIMIT = 20000;

    function boot() {
        document.querySelectorAll('[data-mgv-editor]').forEach(setup);
    }

    function setup(root) {
        var source = root.querySelector('.mgv-editor__source');
        var surface = root.querySelector('.mgv-editor__surface');
        var form = root.closest('form');

        if (!source || !surface || !form) {
            return;
        }

        var linkBar = root.querySelector('.mgv-editor__link');
        var linkInput = root.querySelector('[data-link-url]');
        var linkError = root.querySelector('[data-link-error]');
        var counter = root.querySelector('[data-editor-count]');
        var savedRange = null;

        surface.innerHTML = markdownToHtml(source.value);
        root.classList.add('is-ready');
        var label = document.querySelector('label[for="field-content"]');

        if (label) {
            label.removeAttribute('for');
            label.addEventListener('click', function () {
                surface.focus();
            });
        }

        sync();

        root.querySelectorAll('[data-command]').forEach(function (button) {
            button.addEventListener('mousedown', function (event) {
                event.preventDefault();
            });
            button.addEventListener('click', function () {
                run(button.getAttribute('data-command'));
            });
        });

        surface.addEventListener('input', sync);
        surface.addEventListener('keyup', refresh);
        surface.addEventListener('mouseup', refresh);
        surface.addEventListener('paste', onPaste);
        surface.addEventListener('drop', onDrop);
        surface.addEventListener('keydown', onKeydown);
        document.addEventListener('selectionchange', refresh);

        linkInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                applyLink();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                closeLink();
            }
        });
        root.querySelector('[data-link-apply]').addEventListener('click', applyLink);
        root.querySelector('[data-link-remove]').addEventListener('click', function () {
            restoreSelection();
            document.execCommand('unlink');
            scrub();
            sync();
            closeLink();
        });
        root.querySelector('[data-link-cancel]').addEventListener('click', closeLink);

        form.addEventListener('submit', function () {
            source.value = serialize(surface);
        });

        function run(command) {
            if (command === 'link') {
                openLink();
                return;
            }

            closeLink();
            surface.focus();
            document.execCommand('styleWithCSS', false, false);

            if (command === 'bold') {
                document.execCommand('bold');
            } else if (command === 'italic') {
                document.execCommand('italic');
            } else if (command === 'h2' || command === 'h3') {
                formatBlock(command);
            } else if (command === 'ul') {
                document.execCommand('insertUnorderedList');
            } else if (command === 'ol') {
                document.execCommand('insertOrderedList');
            }

            scrub();
            sync();
            refresh();
        }

        function formatBlock(tag) {
            var current = currentBlock();
            var next = current && current.tagName.toLowerCase() === tag ? 'p' : tag;

            if (!document.execCommand('formatBlock', false, next)) {
                document.execCommand('formatBlock', false, '<' + next + '>');
            }
        }

        function openLink() {
            var selection = window.getSelection();

            if (!selection || selection.rangeCount === 0 || selection.isCollapsed || !surface.contains(selection.anchorNode)) {
                savedRange = null;
                showLinkError('Select the words you want to link.');
                linkBar.classList.add('is-open');
                return;
            }

            savedRange = selection.getRangeAt(0).cloneRange();
            var existing = selection.anchorNode.parentElement ? selection.anchorNode.parentElement.closest('a') : null;
            linkInput.value = existing ? (existing.getAttribute('href') || '') : '';
            showLinkError('');
            linkBar.classList.add('is-open');
            linkInput.focus();
        }

        function applyLink() {
            if (savedRange === null || savedRange.collapsed) {
                showLinkError('Select the words you want to link.');
                return;
            }

            var url = safeUrl(linkInput.value);

            if (url === null) {
                showLinkError('Use a full address, such as https://example.com, or a site path such as /courses.');
                linkInput.focus();
                return;
            }

            restoreSelection();
            document.execCommand('createLink', false, url);
            scrub();
            sync();
            closeLink();
        }

        function closeLink() {
            linkBar.classList.remove('is-open');
            showLinkError('');
            surface.focus();
        }

        function showLinkError(message) {
            linkError.hidden = message === '';
            linkError.textContent = message;
        }

        function restoreSelection() {
            surface.focus();

            if (!savedRange) {
                return;
            }

            var selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(savedRange);
        }

        function onPaste(event) {
            event.preventDefault();
            var text = (event.clipboardData || window.clipboardData).getData('text/plain');
            insertText(text);
            scrub();
            sync();
        }

        function onDrop(event) {
            event.preventDefault();
            var text = event.dataTransfer ? event.dataTransfer.getData('text/plain') : '';

            if (text) {
                insertText(text);
                scrub();
                sync();
            }
        }

        function onKeydown(event) {
            if (!(event.metaKey || event.ctrlKey)) {
                return;
            }

            var key = event.key.toLowerCase();

            if (key === 'b') {
                event.preventDefault();
                run('bold');
            } else if (key === 'i') {
                event.preventDefault();
                run('italic');
            } else if (key === 'k') {
                event.preventDefault();
                openLink();
            }
        }

        function insertText(text) {
            var selection = window.getSelection();

            if (!selection || selection.rangeCount === 0) {
                surface.focus();
                selection = window.getSelection();
            }

            if (!selection || selection.rangeCount === 0) {
                surface.appendChild(document.createTextNode(text));
                return;
            }

            var range = selection.getRangeAt(0);
            range.deleteContents();
            var node = document.createTextNode(text);
            range.insertNode(node);
            range.setStartAfter(node);
            range.collapse(true);
            selection.removeAllRanges();
            selection.addRange(range);
        }

        function sync() {
            var markdown = serialize(surface);
            source.value = markdown;
            surface.classList.toggle('is-empty', markdown === '');
            counter.textContent = markdown.length.toLocaleString() + ' / ' + LIMIT.toLocaleString();
            counter.classList.toggle('is-over', markdown.length > LIMIT);
        }

        function refresh() {
            var selection = window.getSelection();
            var inside = selection && selection.anchorNode && surface.contains(selection.anchorNode);
            var block = inside ? currentBlock() : null;
            var list = block ? block.closest('ul, ol') : null;
            var node = null;

            if (inside) {
                node = selection.anchorNode.nodeType === 1 ? selection.anchorNode : selection.anchorNode.parentElement;
            }

            setPressed('bold', inside && document.queryCommandState('bold'));
            setPressed('italic', inside && document.queryCommandState('italic'));
            setPressed('h2', block && block.tagName === 'H2');
            setPressed('h3', block && block.tagName === 'H3');
            setPressed('ul', list && list.tagName === 'UL');
            setPressed('ol', list && list.tagName === 'OL');
            setPressed('link', inside && Boolean(node && node.closest('a')));
        }

        function setPressed(command, pressed) {
            var button = root.querySelector('[data-command="' + command + '"]');
            var value = pressed ? 'true' : 'false';

            if (button && button.getAttribute('aria-pressed') !== value) {
                button.setAttribute('aria-pressed', value);
            }
        }

        function currentBlock() {
            var selection = window.getSelection();

            if (!selection || !selection.anchorNode || !surface.contains(selection.anchorNode)) {
                return null;
            }

            var node = selection.anchorNode.nodeType === 1 ? selection.anchorNode : selection.anchorNode.parentElement;
            var block = node ? node.closest('h2, h3, li, p, div') : null;

            if (!block || block === surface || !surface.contains(block)) {
                return null;
            }

            return block;
        }

        function scrub() {
            surface.querySelectorAll('script, style, iframe, object, form').forEach(function (node) {
                node.remove();
            });
            surface.querySelectorAll('*').forEach(function (node) {
                Array.prototype.slice.call(node.attributes).forEach(function (attribute) {
                    if (node.tagName === 'A' && attribute.name === 'href') {
                        return;
                    }

                    node.removeAttribute(attribute.name);
                });
            });
            surface.querySelectorAll('a').forEach(function (link) {
                var href = safeUrl(link.getAttribute('href') || '');

                if (href === null) {
                    unwrap(link);
                    return;
                }

                link.setAttribute('href', href);
            });
        }
    }

    function markdownToHtml(value) {
        var text = String(value || '').replace(/\r\n/g, '\n').replace(/\r/g, '\n').trim();

        if (text === '') {
            return '<p><br></p>';
        }

        var html = '';
        var paragraph = [];
        var listType = null;
        var items = [];

        function flushParagraph() {
            if (paragraph.length) {
                html += '<p>' + paragraph.map(inline).join('<br>') + '</p>';
                paragraph = [];
            }
        }

        function flushList() {
            if (listType && items.length) {
                html += '<' + listType + '>' + items.map(function (item) {
                    return '<li>' + inline(item) + '</li>';
                }).join('') + '</' + listType + '>';
            }

            listType = null;
            items = [];
        }

        text.split('\n').forEach(function (line) {
            var heading = /^(#{2,3})\s+(.+)$/.exec(line);
            var bullet = /^[-*]\s+(.+)$/.exec(line);
            var numbered = /^\d+[.)]\s+(.+)$/.exec(line);

            if (line.trim() === '') {
                flushParagraph();
                flushList();
            } else if (heading) {
                flushParagraph();
                flushList();
                html += '<' + (heading[1].length === 2 ? 'h2' : 'h3') + '>' + inline(heading[2]) + '</' + (heading[1].length === 2 ? 'h2' : 'h3') + '>';
            } else if (bullet) {
                flushParagraph();

                if (listType !== 'ul') {
                    flushList();
                    listType = 'ul';
                }

                items.push(bullet[1]);
            } else if (numbered) {
                flushParagraph();

                if (listType !== 'ol') {
                    flushList();
                    listType = 'ol';
                }

                items.push(numbered[1]);
            } else {
                flushList();
                paragraph.push(line);
            }
        });

        flushParagraph();
        flushList();

        return html;
    }

    function inline(raw) {
        var html = escapeHtml(raw);
        html = html.replace(/\*\*(.+?)\*\*/g, function (_match, text) {
            return '<strong>' + text + '</strong>';
        });
        html = html.replace(/(?<![\w])_(.+?)_(?![\w])/g, function (_match, text) {
            return '<em>' + text + '</em>';
        });

        return html.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function (match, label, url) {
            var safe = safeUrl(decodeHtml(url));

            if (safe === null) {
                return match;
            }

            return '<a href="' + escapeAttr(safe) + '">' + label + '</a>';
        });
    }

    function serialize(surface) {
        var blocks = [];
        var inlineBuffer = [];

        function flushInline() {
            if (!inlineBuffer.length) {
                return;
            }

            var wrapper = document.createElement('div');
            inlineBuffer.forEach(function (node) {
                wrapper.appendChild(node.cloneNode(true));
            });
            var text = inlineText(wrapper).replace(/\u00a0/g, ' ').trim();

            if (text) {
                blocks.push(text);
            }

            inlineBuffer = [];
        }

        Array.prototype.forEach.call(surface.childNodes, function (node) {
            if (node.nodeType === Node.TEXT_NODE || (node.nodeType === Node.ELEMENT_NODE && !isBlock(node))) {
                if (node.nodeType === Node.TEXT_NODE && node.textContent.trim() === '' && !inlineBuffer.length) {
                    return;
                }

                inlineBuffer.push(node);
                return;
            }

            if (node.nodeType !== Node.ELEMENT_NODE) {
                return;
            }

            flushInline();
            node = unwrapBlock(node);

            if (node.tagName === 'UL' || node.tagName === 'OL') {
                var lines = [];
                Array.prototype.forEach.call(node.children, function (item, index) {
                    if (item.tagName !== 'LI') {
                        return;
                    }

                    var itemText = inlineText(item).trim();

                    if (itemText) {
                        lines.push(node.tagName === 'UL' ? '- ' + itemText : (index + 1) + '. ' + itemText);
                    }
                });

                if (lines.length) {
                    blocks.push(lines.join('\n'));
                }

                return;
            }

            var text = inlineText(node).trim();

            if (!text) {
                return;
            }

            if (node.tagName === 'H2') {
                blocks.push('## ' + text);
            } else if (node.tagName === 'H3') {
                blocks.push('### ' + text);
            } else {
                blocks.push(text);
            }
        });

        flushInline();

        return blocks.join('\n\n');
    }

    function unwrapBlock(node) {
        if (node.tagName !== 'DIV' && node.tagName !== 'P') {
            return node;
        }

        var children = [];
        Array.prototype.forEach.call(node.children, function (child) {
            if (child.tagName !== 'BR') {
                children.push(child);
            }
        });

        if (children.length === 1 && /^(?:UL|OL|H2|H3)$/.test(children[0].tagName)) {
            return children[0];
        }

        return node;
    }

    function isBlock(node) {
        return /^(?:DIV|P|H2|H3|UL|OL|BLOCKQUOTE)$/.test(node.tagName);
    }

    function inlineText(node) {
        var out = '';

        Array.prototype.forEach.call(node.childNodes, function (child) {
            if (child.nodeType === Node.TEXT_NODE) {
                out += child.textContent.replace(/\u00a0/g, ' ');
                return;
            }

            if (child.nodeType !== Node.ELEMENT_NODE) {
                return;
            }

            if (child.tagName === 'BR') {
                out += '\n';
            } else if (child.tagName === 'STRONG' || child.tagName === 'B') {
                var bold = inlineText(child);
                out += bold.trim() ? '**' + bold + '**' : bold;
            } else if (child.tagName === 'EM' || child.tagName === 'I') {
                var italic = inlineText(child);
                out += italic.trim() ? '_' + italic + '_' : italic;
            } else if (child.tagName === 'A') {
                var label = inlineText(child);
                var href = safeUrl(child.getAttribute('href') || '');
                out += href && label.trim() ? '[' + label + '](' + href + ')' : label;
            } else {
                out += inlineText(child);
            }
        });

        return out;
    }

    function safeUrl(url) {
        url = String(url || '').trim();

        if (url === '' || url.length > 255 || /[\u0000-\u0020\u007f<>"']/.test(url)) {
            return null;
        }

        if (url.charAt(0) === '/') {
            return url.indexOf('//') === 0 || url.indexOf('\\') !== -1 ? null : url;
        }

        if (/^https?:\/\//i.test(url)) {
            try {
                var parsed = new URL(url);
                return parsed.protocol === 'http:' || parsed.protocol === 'https:' ? url : null;
            } catch (error) {
                return null;
            }
        }

        var mailto = /^mailto:(.+)$/i.exec(url);

        if (mailto) {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mailto[1]) ? url : null;
        }

        if (/^tel:\+?[0-9()\-.]{3,30}$/i.test(url)) {
            return url;
        }

        return null;
    }

    function escapeHtml(value) {
        return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function escapeAttr(value) {
        return escapeHtml(value).replace(/"/g, '&quot;');
    }

    function decodeHtml(value) {
        var node = document.createElement('textarea');
        node.innerHTML = value;
        return node.value;
    }

    function unwrap(node) {
        var parent = node.parentNode;

        while (node.firstChild) {
            parent.insertBefore(node.firstChild, node);
        }

        parent.removeChild(node);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
}());
