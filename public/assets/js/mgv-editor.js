/**
 * Visual formatting for blog posts and course descriptions.
 *
 * The editing surface is what the content will look like. Saving still stores
 * the same small set of formatting the public site already renders.
 */
(function () {
    var LIMIT = 20000;
    var IMAGE_PREFIX = '/media/content/';
    var IMAGE_NAME = '[a-f0-9]{32}\\.(?:jpg|png|webp)';
    var IMAGE_LINE = new RegExp('^!\\[([^\\]\\r\\n]{0,200})\\]\\(\\/media\\/content\\/(' + IMAGE_NAME + ')\\)$', 'u');
    var IMAGE_INLINE = new RegExp('!\\[[^\\]\\r\\n]{0,200}\\]\\(\\/media\\/content\\/' + IMAGE_NAME + '\\)', 'gu');
    var IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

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

        var linkBar = root.querySelector('[data-link-bar]');
        var linkInput = root.querySelector('[data-link-url]');
        var linkError = root.querySelector('[data-link-error]');
        var counter = root.querySelector('[data-editor-count]');
        var imageBar = root.querySelector('[data-image-bar]');
        var imageAlt = root.querySelector('[data-image-alt]');
        var imageFile = root.querySelector('[data-image-file]');
        var imageStatus = root.querySelector('[data-image-status]');
        var imageButton = root.querySelector('[data-command="image"]');
        var mediaUrl = root.getAttribute('data-media-url') || '';
        var csrfName = root.getAttribute('data-csrf-name') || '';
        var savedRange = null;
        var lastRange = null;
        var activeImage = null;
        var uploading = false;

        surface.innerHTML = markdownToHtml(source.value, mediaUrl);
        ensureTrailingParagraph();
        root.classList.add('is-ready');
        var label = document.querySelector('label[for="' + source.id + '"]');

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

        imageFile.addEventListener('change', function () {
            var file = imageFile.files && imageFile.files[0];
            imageFile.value = '';

            if (file) {
                uploadImage(file);
            }
        });
        surface.addEventListener('click', function (event) {
            if (event.target.tagName === 'IMG') {
                openImage(event.target);
            } else {
                closeImage();
            }
        });
        imageAlt.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                applyImage();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                closeImage();
                surface.focus();
            }
        });
        root.querySelector('[data-image-apply]').addEventListener('click', applyImage);
        root.querySelector('[data-image-remove]').addEventListener('click', removeImage);
        root.querySelector('[data-image-cancel]').addEventListener('click', function () {
            closeImage();
            surface.focus();
        });

        form.addEventListener('submit', function (event) {
            if (uploading) {
                event.preventDefault();
                showImageStatus('Wait for the image to finish uploading, then save.', false);
                return;
            }

            source.value = serialize(surface);
        });

        function run(command) {
            closeImage();

            if (command === 'link') {
                openLink();
                return;
            }

            if (command === 'image') {
                linkBar.classList.remove('is-open');
                showLinkError('');
                rememberRange();
                imageFile.click();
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

        function rememberRange() {
            var selection = window.getSelection();

            if (selection && selection.rangeCount && surface.contains(selection.anchorNode)) {
                lastRange = selection.getRangeAt(0).cloneRange();
            }
        }

        function imageFrom(transfer) {
            var files = transfer && transfer.files ? Array.prototype.slice.call(transfer.files) : [];

            return files.filter(function (file) {
                return file.type.indexOf('image/') === 0;
            })[0] || null;
        }

        function showImageStatus(message, isError) {
            imageStatus.hidden = message === '';
            imageStatus.textContent = message;
            imageStatus.classList.toggle('is-error', Boolean(isError));
        }

        function uploadImage(file) {
            if (uploading) {
                showImageStatus('Wait for the current image to finish uploading.', false);
                return;
            }

            if (IMAGE_TYPES.indexOf(file.type) === -1) {
                showImageStatus('The image must be a JPG, PNG, or WebP image.', true);
                return;
            }

            var maxKb = Number(root.getAttribute('data-max-kb'));

            if (maxKb && file.size > maxKb * 1024) {
                showImageStatus('The image must be ' + root.getAttribute('data-max-label') + ' or smaller.', true);
                return;
            }

            var token = form.querySelector('input[name="' + csrfName + '"]');
            var body = new FormData();
            body.append('image', file);

            if (token) {
                body.append(csrfName, token.value);
            }

            var range = lastRange ? lastRange.cloneRange() : null;
            uploading = true;
            imageButton.disabled = true;
            showImageStatus('Uploading image…', false);

            fetch(root.getAttribute('data-upload-url'), {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
            }).then(function (response) {
                return response.json();
            }).then(function (data) {
                if (data.csrf) {
                    document.querySelectorAll('input[name="' + csrfName + '"]').forEach(function (input) {
                        input.value = data.csrf;
                    });
                }

                var name = data.path && data.path.indexOf(IMAGE_PREFIX) === 0 ? data.path.slice(IMAGE_PREFIX.length) : '';

                if (!isImageName(name)) {
                    showImageStatus(data.error || 'The image could not be uploaded. Please try again.', true);
                    return;
                }

                showImageStatus('', false);
                insertImage(name, range);
                sync();
            }).catch(function () {
                showImageStatus('The image could not be uploaded. Copy any unsaved changes and reload the page if this keeps happening.', true);
            }).then(function () {
                uploading = false;
                imageButton.disabled = false;
            });
        }

        function emptyParagraph() {
            var paragraph = document.createElement('p');
            paragraph.appendChild(document.createElement('br'));
            return paragraph;
        }

        function hasContent(node) {
            return node.textContent.trim() !== '' || (node.querySelector && node.querySelector('img') !== null);
        }

        function ensureTrailingParagraph() {
            var last = surface.lastElementChild;

            if (last && (last.tagName === 'IMG' || last.querySelector('img'))) {
                surface.appendChild(emptyParagraph());
            }
        }

        function insertImage(name, range) {
            var holder = document.createElement('p');
            var image = document.createElement('img');
            image.setAttribute('src', mediaUrl + imageSegment(name));
            image.setAttribute('alt', '');
            holder.appendChild(image);

            var block = range && surface.contains(range.startContainer) ? range.startContainer : null;

            while (block && block.parentNode !== surface) {
                block = block.parentNode;
            }

            if (!block) {
                var tail = surface.lastElementChild;

                if (tail && tail === surface.lastChild && !hasContent(tail)) {
                    surface.replaceChild(holder, tail);
                } else {
                    surface.appendChild(holder);
                }
            } else if (block.nodeType === 1 && /^(?:P|DIV|H2|H3)$/.test(block.tagName)) {
                var rest = document.createRange();
                rest.setStart(range.endContainer, range.endOffset);
                rest.setEnd(block, block.childNodes.length);
                var after = document.createElement(block.tagName.toLowerCase());
                after.appendChild(rest.extractContents());

                surface.insertBefore(holder, block.nextSibling);

                if (hasContent(after)) {
                    surface.insertBefore(after, holder.nextSibling);
                }

                if (!hasContent(block)) {
                    block.remove();
                }
            } else {
                surface.insertBefore(holder, block.nextSibling);
            }

            var next = holder.nextElementSibling;

            if (!next || next.tagName === 'IMG' || next.querySelector('img')) {
                next = emptyParagraph();
                surface.insertBefore(next, holder.nextSibling);
            }

            placeCaret(next);
        }

        function placeCaret(node) {
            surface.focus();
            var range = document.createRange();
            range.setStart(node, 0);
            range.collapse(true);
            var selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
            lastRange = range.cloneRange();
        }

        function openImage(image) {
            linkBar.classList.remove('is-open');
            showLinkError('');
            activeImage = image;
            imageAlt.value = image.getAttribute('alt') || '';
            imageBar.classList.add('is-open');
            imageAlt.focus();
        }

        function closeImage() {
            activeImage = null;
            imageBar.classList.remove('is-open');
        }

        function applyImage() {
            if (activeImage && surface.contains(activeImage)) {
                activeImage.setAttribute('alt', cleanAlt(imageAlt.value));
                sync();
            }

            closeImage();
            surface.focus();
        }

        function removeImage() {
            var image = activeImage;
            closeImage();

            if (!image || !surface.contains(image)) {
                return;
            }

            var parent = image.parentNode;
            image.remove();

            if (parent !== surface && !hasContent(parent)) {
                parent.remove();
            }

            if (!surface.firstChild) {
                surface.appendChild(emptyParagraph());
            }

            lastRange = null;
            sync();
            surface.focus();
        }

        function onPaste(event) {
            event.preventDefault();
            var clipboard = event.clipboardData || window.clipboardData;
            var text = clipboard.getData('text/plain');
            var file = imageFrom(clipboard);

            if (file && !text) {
                rememberRange();
                uploadImage(file);
                return;
            }

            insertText(text);
            scrub();
            sync();
        }

        function onDrop(event) {
            event.preventDefault();
            var file = imageFrom(event.dataTransfer);

            if (file) {
                if (document.caretRangeFromPoint) {
                    var dropRange = document.caretRangeFromPoint(event.clientX, event.clientY);

                    if (dropRange && surface.contains(dropRange.startContainer)) {
                        lastRange = dropRange;
                    }
                }

                uploadImage(file);
                return;
            }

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
                rememberRange();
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

                    if (node.tagName === 'IMG' && (attribute.name === 'src' || attribute.name === 'alt')) {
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
            surface.querySelectorAll('img').forEach(function (image) {
                if (!imageName(image)) {
                    image.remove();
                }
            });
        }
    }

    function isImageName(name) {
        return new RegExp('^' + IMAGE_NAME + '$').test(name);
    }

    function imageName(image) {
        var src = image.getAttribute('src') || '';
        var name = src.slice(src.lastIndexOf('/') + 1).replace('-', '.');

        return isImageName(name) ? name : null;
    }

    function imageSegment(name) {
        return name.replace('.', '-');
    }

    function cleanAlt(value) {
        return Array.from(String(value || '').replace(/[\[\]\r\n]+/g, ' ').replace(/\s+/g, ' ').trim()).slice(0, 200).join('');
    }

    function imageMarkdown(image) {
        var name = imageName(image);

        return name ? '\n![' + cleanAlt(image.getAttribute('alt')) + '](' + IMAGE_PREFIX + name + ')\n' : '';
    }

    function markdownToHtml(value, mediaUrl) {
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
            var image = IMAGE_LINE.exec(line.replace(/\s+$/, ''));
            var heading = /^(#{2,3})\s+(.+)$/.exec(line);
            var bullet = /^[-*]\s+(.+)$/.exec(line);
            var numbered = /^\d+[.)]\s+(.+)$/.exec(line);

            if (line.trim() === '') {
                flushParagraph();
                flushList();
            } else if (image) {
                flushParagraph();
                flushList();
                html += '<p><img src="' + escapeAttr(mediaUrl + imageSegment(image[2])) + '" alt="' + escapeAttr(image[1].trim()) + '"></p>';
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

        return blocks.map(isolateImages).filter(Boolean).join('\n\n');
    }

    /**
     * Images only render on a line of their own, so text that ended up beside
     * one is moved to separate lines.
     */
    function isolateImages(block) {
        if (block.indexOf('](' + IMAGE_PREFIX) === -1) {
            return block;
        }

        return block.split('\n').map(function (line) {
            if (line.indexOf('](' + IMAGE_PREFIX) === -1) {
                return line;
            }

            var prefix = (/^(?:#{2,3}|-|\d+\.)\s+/.exec(line) || [''])[0];
            var parts = [];
            var cursor = 0;

            function pushText(text) {
                text = text.trim();

                if (text) {
                    parts.push(prefix + text);
                }
            }

            var body = line.slice(prefix.length);
            body.replace(IMAGE_INLINE, function (match, offset) {
                pushText(body.slice(cursor, offset));
                parts.push(match);
                cursor = offset + match.length;
                return match;
            });
            pushText(body.slice(cursor));

            return parts.join('\n');
        }).filter(Boolean).join('\n');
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
            } else if (child.tagName === 'IMG') {
                out += imageMarkdown(child);
            } else if (child.querySelector('img')) {
                out += inlineText(child);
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
