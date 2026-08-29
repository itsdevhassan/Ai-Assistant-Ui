(function () {
    'use strict';

    const CFG = window.APP_CONFIG;
    const API = `${CFG.appUrl}/api`;

    const state = {
        conversationId: CFG.activeConversationId || null,
        conversations: [],
        pendingAttachment: null, // { url, is_image, original_name }
        streaming: false,
        abortController: null,
    };

    // ---------------------------------------------------------------
    // DOM refs
    // ---------------------------------------------------------------
    const el = {
        sidebar: document.getElementById('sidebar'),
        sidebarOverlay: document.getElementById('sidebarOverlay'),
        mobileToggle: document.getElementById('mobileSidebarToggle'),
        closeSidebarBtn: document.getElementById('closeSidebarBtn'),
        mobileNewChatBtn: document.getElementById('mobileNewChatBtn'),
        newChatBtn: document.getElementById('newChatBtn'),
        conversationList: document.getElementById('conversationList'),
        searchInput: document.getElementById('searchConversations'),
        chatMessages: document.getElementById('chatMessages'),
        emptyState: document.getElementById('emptyState'),
        typingIndicator: document.getElementById('typingIndicator'),
        chatInput: document.getElementById('chatInput'),
        sendBtn: document.getElementById('sendBtn'),
        stopBtn: document.getElementById('stopBtn'),
        attachBtn: document.getElementById('attachBtn'),
        fileInput: document.getElementById('fileInput'),
        attachmentPreview: document.getElementById('attachmentPreview'),
        imageModeBtn: document.getElementById('imageModeBtn'),
        imageGenBtn: document.getElementById('imageGenBtn'),
        imageGenModal: document.getElementById('imageGenModal'),
        imagePromptInput: document.getElementById('imagePromptInput'),
        confirmImageGenBtn: document.getElementById('confirmImageGenBtn'),
        currentTitle: document.getElementById('currentConversationTitle'),
        renameBtn: document.getElementById('renameBtn'),
        deleteConvBtn: document.getElementById('deleteConvBtn'),
        renameModal: document.getElementById('renameModal'),
        renameInput: document.getElementById('renameInput'),
        confirmRenameBtn: document.getElementById('confirmRenameBtn'),
        userMenuToggle: document.getElementById('userMenuToggle'),
        userDropdown: document.getElementById('userDropdown'),
        themeToggleBtn: document.getElementById('themeToggleBtn'),
    };

    marked.setOptions({
        breaks: true,
        highlight: null, // we highlight manually after render (marked v12 removed built-in)
    });

    // ---------------------------------------------------------------
    // Sidebar / mobile nav
    // ---------------------------------------------------------------
    function openSidebar() { el.sidebar.classList.add('show'); el.sidebarOverlay.classList.add('show'); }
    function closeSidebar() { el.sidebar.classList.remove('show'); el.sidebarOverlay.classList.remove('show'); }

    el.mobileToggle?.addEventListener('click', openSidebar);
    el.closeSidebarBtn?.addEventListener('click', closeSidebar);
    el.sidebarOverlay?.addEventListener('click', closeSidebar);
    el.mobileNewChatBtn?.addEventListener('click', () => { startNewChat(); closeSidebar(); });

    el.userMenuToggle?.addEventListener('click', (e) => {
        e.stopPropagation();
        el.userDropdown.classList.toggle('show');
    });
    document.addEventListener('click', () => el.userDropdown?.classList.remove('show'));
    el.themeToggleBtn?.addEventListener('click', (e) => { e.stopPropagation(); window.ThemeManager.toggle(); });

    // ---------------------------------------------------------------
    // Conversations
    // ---------------------------------------------------------------
    async function loadConversations(query = '') {
        const url = query
            ? `${API}/conversations.php?action=search&q=${encodeURIComponent(query)}`
            : `${API}/conversations.php?action=list`;
        try {
            const res = await fetch(url);
            const data = await res.json();
            if (data.success) {
                state.conversations = data.conversations;
                renderConversationList();
            }
        } catch (err) {
            el.conversationList.innerHTML = '<div class="text-center text-muted small py-4">Could not load conversations.</div>';
        }
    }

    function groupByDate(conversations) {
        const groups = { Today: [], Yesterday: [], 'Previous 7 Days': [], Older: [] };
        const now = new Date();
        const todayStr = now.toDateString();
        const yesterday = new Date(now); yesterday.setDate(now.getDate() - 1);
        const weekAgo = new Date(now); weekAgo.setDate(now.getDate() - 7);

        conversations.forEach((c) => {
            const d = new Date(c.updated_at.replace(' ', 'T'));
            if (d.toDateString() === todayStr) groups.Today.push(c);
            else if (d.toDateString() === yesterday.toDateString()) groups.Yesterday.push(c);
            else if (d >= weekAgo) groups['Previous 7 Days'].push(c);
            else groups.Older.push(c);
        });
        return groups;
    }

    function renderConversationList() {
        if (!state.conversations.length) {
            el.conversationList.innerHTML = '<div class="text-center text-muted small py-4">No conversations yet.</div>';
            return;
        }
        const groups = groupByDate(state.conversations);
        let html = '';
        for (const [label, items] of Object.entries(groups)) {
            if (!items.length) continue;
            html += `<div class="conversation-group-label">${escapeHtml(label)}</div>`;
            items.forEach((c) => {
                const active = String(c.id) === String(state.conversationId) ? 'active' : '';
                html += `
                    <div class="conversation-item ${active}" data-id="${c.id}">
                        <i class="fa-regular fa-message"></i>
                        <span class="conv-title">${escapeHtml(c.title)}</span>
                        <div class="conv-actions">
                            <button data-action="rename" title="Rename"><i class="fa-solid fa-pen"></i></button>
                            <button data-action="delete" title="Delete"><i class="fa-solid fa-trash"></i></button>
                        </div>
                    </div>`;
            });
        }
        el.conversationList.innerHTML = html;
    }

    el.conversationList.addEventListener('click', (e) => {
        const actionBtn = e.target.closest('button[data-action]');
        const item = e.target.closest('.conversation-item');
        if (!item) return;
        const id = item.dataset.id;

        if (actionBtn) {
            e.stopPropagation();
            if (actionBtn.dataset.action === 'rename') openRenameModal(id, item.querySelector('.conv-title').textContent);
            if (actionBtn.dataset.action === 'delete') deleteConversation(id);
            return;
        }
        openConversation(id);
        closeSidebar();
    });

    el.searchInput.addEventListener('input', debounce((e) => loadConversations(e.target.value.trim()), 300));

    function debounce(fn, ms) {
        let t;
        return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
    }

    async function openConversation(id) {
        state.conversationId = id;
        history.replaceState(null, '', `chat.php?c=${id}`);
        highlightActiveConversation();

        el.chatMessages.innerHTML = '<div class="text-center text-muted small py-5">Loading...</div>';
        try {
            const res = await fetch(`${API}/messages.php?action=list&conversation_id=${id}`);
            const data = await res.json();
            if (data.success) {
                renderAllMessages(data.messages);
                const conv = state.conversations.find((c) => String(c.id) === String(id));
                el.currentTitle.textContent = conv ? conv.title : 'Conversation';
            }
        } catch (err) {
            el.chatMessages.innerHTML = '<div class="text-center text-danger small py-5">Could not load this conversation.</div>';
        }
    }

    function highlightActiveConversation() {
        document.querySelectorAll('.conversation-item').forEach((item) => {
            item.classList.toggle('active', item.dataset.id === String(state.conversationId));
        });
    }

    function startNewChat() {
        state.conversationId = null;
        history.replaceState(null, '', 'chat.php');
        el.currentTitle.textContent = 'New conversation';
        el.chatMessages.innerHTML = '';
        el.chatMessages.appendChild(buildEmptyState());
        highlightActiveConversation();
    }
    el.newChatBtn.addEventListener('click', startNewChat);

    function buildEmptyState() {
        const div = document.createElement('div');
        div.innerHTML = el.emptyState.outerHTML;
        return div.firstElementChild;
    }

    function openRenameModal(id, currentTitle) {
        el.renameInput.value = currentTitle;
        el.renameModal.dataset.convId = id;
        new bootstrap.Modal(el.renameModal).show();
    }
    el.confirmRenameBtn.addEventListener('click', async () => {
        const id = el.renameModal.dataset.convId;
        const title = el.renameInput.value.trim();
        if (!title) return;
        await postJson(`${API}/conversations.php?action=rename`, { id, title });
        bootstrap.Modal.getInstance(el.renameModal).hide();
        loadConversations();
        if (String(id) === String(state.conversationId)) el.currentTitle.textContent = title;
    });

    async function deleteConversation(id) {
        if (!confirm('Delete this conversation? This cannot be undone.')) return;
        await postJson(`${API}/conversations.php?action=delete`, { id });
        if (String(id) === String(state.conversationId)) startNewChat();
        loadConversations();
    }

    el.renameBtn?.addEventListener('click', () => {
        if (!state.conversationId) return;
        openRenameModal(state.conversationId, el.currentTitle.textContent);
    });
    el.deleteConvBtn?.addEventListener('click', () => {
        if (!state.conversationId) return;
        deleteConversation(state.conversationId);
    });

    // ---------------------------------------------------------------
    // Message rendering
    // ---------------------------------------------------------------
    function escapeHtml(str) {
        const d = document.createElement('div');
        d.textContent = str ?? '';
        return d.innerHTML;
    }

    function renderMarkdown(content) {
        const rawHtml = marked.parse(content || '');
        const clean = DOMPurify.sanitize(rawHtml, { ADD_ATTR: ['target'] });
        return clean;
    }

    function highlightAndAddCopyButtons(container) {
        container.querySelectorAll('pre code').forEach((block) => {
            hljs.highlightElement(block);
            const pre = block.parentElement;
            if (pre.querySelector('.copy-code-btn')) return;
            pre.classList.add('code-block-wrapper');
            const btn = document.createElement('button');
            btn.className = 'copy-code-btn';
            btn.innerHTML = '<i class="fa-regular fa-copy"></i> Copy';
            btn.addEventListener('click', () => {
                navigator.clipboard.writeText(block.textContent);
                btn.innerHTML = '<i class="fa-solid fa-check"></i> Copied';
                setTimeout(() => { btn.innerHTML = '<i class="fa-regular fa-copy"></i> Copy'; }, 1500);
            });
            pre.appendChild(btn);
        });
    }

    function typesetMath(container) {
        if (window.MathJax && window.MathJax.typesetPromise) {
            window.MathJax.typesetPromise([container]).catch(() => {});
        }
    }

    function formatTime(dateStr) {
        try {
            const d = new Date((dateStr || '').replace(' ', 'T'));
            return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        } catch (e) { return ''; }
    }

    function buildMessageRow(msg) {
        const row = document.createElement('div');
        row.className = `message-row ${msg.role}`;
        row.dataset.id = msg.id || '';

        const avatar = document.createElement('div');
        avatar.className = 'message-avatar';
        avatar.innerHTML = msg.role === 'user' ? '<i class="fa-solid fa-user"></i>' : '<i class="fa-solid fa-brain"></i>';

        const body = document.createElement('div');
        body.className = 'message-body';

        const bubble = document.createElement('div');
        bubble.className = 'message-bubble';

        if (msg.message_type === 'image_result' && msg.image_url) {
            bubble.innerHTML = `<p>${escapeHtml(msg.content)}</p><img class="chat-image" src="${escapeHtml(msg.image_url)}" alt="Generated image">`;
        } else {
            bubble.innerHTML = renderMarkdown(msg.content);
            if (msg.image_url) {
                bubble.innerHTML += `<img class="chat-image" src="${escapeHtml(msg.image_url)}" alt="Attached image">`;
            }
        }

        body.appendChild(bubble);

        const meta = document.createElement('div');
        meta.className = 'message-meta';
        meta.innerHTML = `<span>${formatTime(msg.created_at)}</span>`;

        const actions = document.createElement('div');
        actions.className = 'message-actions';

        const copyBtn = actionButton('fa-regular fa-copy', 'Copy');
        copyBtn.addEventListener('click', () => {
            navigator.clipboard.writeText(msg.content);
            copyBtn.innerHTML = '<i class="fa-solid fa-check"></i>';
            setTimeout(() => { copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i>'; }, 1200);
        });
        actions.appendChild(copyBtn);

        if (msg.role === 'assistant' && msg.message_type !== 'image_result') {
            const regenBtn = actionButton('fa-solid fa-rotate-right', 'Regenerate');
            regenBtn.addEventListener('click', () => regenerate());
            actions.appendChild(regenBtn);

            const likeBtn = actionButton('fa-regular fa-thumbs-up', 'Like');
            const dislikeBtn = actionButton('fa-regular fa-thumbs-down', 'Dislike');
            if (msg.feedback === 'like') likeBtn.classList.add('active-like');
            if (msg.feedback === 'dislike') dislikeBtn.classList.add('active-dislike');
            likeBtn.addEventListener('click', () => setFeedback(msg.id, 'like', likeBtn, dislikeBtn));
            dislikeBtn.addEventListener('click', () => setFeedback(msg.id, 'dislike', dislikeBtn, likeBtn));
            actions.appendChild(likeBtn);
            actions.appendChild(dislikeBtn);
        }

        meta.appendChild(actions);
        body.appendChild(meta);

        row.appendChild(avatar);
        row.appendChild(body);
        return row;
    }

    function actionButton(iconClass, title) {
        const b = document.createElement('button');
        b.title = title;
        b.innerHTML = `<i class="${iconClass}"></i>`;
        return b;
    }

    async function setFeedback(messageId, feedback, activeBtn, otherBtn) {
        const isActive = activeBtn.classList.contains('active-like') || activeBtn.classList.contains('active-dislike');
        const newFeedback = isActive ? 'none' : feedback;
        activeBtn.classList.toggle(feedback === 'like' ? 'active-like' : 'active-dislike', !isActive);
        otherBtn.classList.remove('active-like', 'active-dislike');
        await postJson(`${API}/messages.php?action=feedback`, { message_id: messageId, feedback: newFeedback });
    }

    function renderAllMessages(messages) {
        el.chatMessages.innerHTML = '';
        if (!messages.length) {
            el.chatMessages.appendChild(buildEmptyState());
            return;
        }
        messages.forEach((m) => {
            const row = buildMessageRow(m);
            el.chatMessages.appendChild(row);
            highlightAndAddCopyButtons(row);
        });
        typesetMath(el.chatMessages);
        scrollToBottom();
    }

    function scrollToBottom() {
        el.chatMessages.scrollTop = el.chatMessages.scrollHeight;
    }

    function clearEmptyState() {
        const empty = document.getElementById('emptyState');
        if (empty) empty.remove();
    }

    // ---------------------------------------------------------------
    // Sending messages (streaming)
    // ---------------------------------------------------------------
    el.chatInput.addEventListener('input', () => {
        el.chatInput.style.height = 'auto';
        el.chatInput.style.height = Math.min(el.chatInput.scrollHeight, 200) + 'px';
    });

    el.chatInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });
    el.sendBtn.addEventListener('click', sendMessage);
    el.stopBtn.addEventListener('click', () => {
        if (state.abortController) state.abortController.abort();
    });

    document.querySelectorAll('.suggestion-card').forEach((card) => {
        card.addEventListener('click', () => {
            el.chatInput.value = card.dataset.suggestion;
            sendMessage();
        });
    });

    document.querySelectorAll('.quick-action-btn[data-prompt-mode]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const mode = btn.dataset.promptMode;
            const templates = {
                math: 'Solve this step by step: ',
                code: 'Write code to: ',
            };
            el.chatInput.value = templates[mode] || '';
            el.chatInput.focus();
        });
    });

    async function sendMessage() {
        const content = el.chatInput.value.trim();
        if (!content && !state.pendingAttachment) return;
        if (state.streaming) return;

        clearEmptyState();

        // Render user message immediately (optimistic)
        const userMsg = {
            role: 'user',
            content,
            created_at: new Date().toISOString(),
            image_url: state.pendingAttachment?.is_image ? state.pendingAttachment.url : null,
        };
        const userRow = buildMessageRow(userMsg);
        el.chatMessages.appendChild(userRow);
        scrollToBottom();

        const attachment = state.pendingAttachment;
        el.chatInput.value = '';
        el.chatInput.style.height = 'auto';
        clearAttachment();

        el.typingIndicator.classList.remove('d-none');
        setStreamingUi(true);

        const assistantRow = buildMessageRow({ role: 'assistant', content: '', created_at: new Date().toISOString() });
        const bubble = assistantRow.querySelector('.message-bubble');
        el.chatMessages.appendChild(assistantRow);
        scrollToBottom();

        let accumulated = '';
        state.abortController = new AbortController();

        try {
            const res = await fetch(`${API}/chat.php?action=send`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CFG.csrfToken },
                body: JSON.stringify({
                    conversation_id: state.conversationId,
                    content,
                    image_url: attachment?.is_image ? attachment.url : null,
                    file_name: attachment && !attachment.is_image ? attachment.original_name : null,
                }),
                signal: state.abortController.signal,
            });

            await consumeStream(res, (event) => {
                if (event.conversation_id && !state.conversationId) {
                    state.conversationId = event.conversation_id;
                    history.replaceState(null, '', `chat.php?c=${event.conversation_id}`);
                }
                if (event.delta) {
                    el.typingIndicator.classList.add('d-none');
                    accumulated += event.delta;
                    bubble.innerHTML = renderMarkdown(accumulated);
                    highlightAndAddCopyButtons(bubble);
                    scrollToBottom();
                }
                if (event.error) {
                    accumulated = event.error;
                    bubble.innerHTML = `<span class="text-danger">${escapeHtml(event.error)}</span>`;
                }
                if (event.done) {
                    typesetMath(bubble);
                    loadConversations();
                }
            });
        } catch (err) {
            if (err.name === 'AbortError') {
                bubble.innerHTML = renderMarkdown(accumulated + '\n\n*(stopped)*');
            } else {
                bubble.innerHTML = '<span class="text-danger">Something went wrong. Please try again.</span>';
            }
        } finally {
            el.typingIndicator.classList.add('d-none');
            setStreamingUi(false);
            state.abortController = null;
        }
    }

    async function regenerate() {
        if (!state.conversationId || state.streaming) return;

        // Remove the last assistant message row from the DOM
        const rows = el.chatMessages.querySelectorAll('.message-row.assistant');
        const lastRow = rows[rows.length - 1];
        if (lastRow) lastRow.remove();

        el.typingIndicator.classList.remove('d-none');
        setStreamingUi(true);

        const assistantRow = buildMessageRow({ role: 'assistant', content: '', created_at: new Date().toISOString() });
        const bubble = assistantRow.querySelector('.message-bubble');
        el.chatMessages.appendChild(assistantRow);
        scrollToBottom();

        let accumulated = '';
        state.abortController = new AbortController();

        try {
            const res = await fetch(`${API}/chat.php?action=regenerate`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CFG.csrfToken },
                body: JSON.stringify({ conversation_id: state.conversationId }),
                signal: state.abortController.signal,
            });

            await consumeStream(res, (event) => {
                if (event.delta) {
                    el.typingIndicator.classList.add('d-none');
                    accumulated += event.delta;
                    bubble.innerHTML = renderMarkdown(accumulated);
                    highlightAndAddCopyButtons(bubble);
                    scrollToBottom();
                }
                if (event.error) {
                    bubble.innerHTML = `<span class="text-danger">${escapeHtml(event.error)}</span>`;
                }
                if (event.done) typesetMath(bubble);
            });
        } catch (err) {
            bubble.innerHTML = '<span class="text-danger">Could not regenerate the response.</span>';
        } finally {
            el.typingIndicator.classList.add('d-none');
            setStreamingUi(false);
            state.abortController = null;
        }
    }

    /**
     * Reads a fetch Response's body as SSE-style "data: {...}\n\n" chunks
     * and invokes onEvent(parsedJson) for each one.
     */
    async function consumeStream(response, onEvent) {
        if (!response.body) {
            const data = await response.json().catch(() => ({}));
            onEvent(data);
            return;
        }
        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';

        while (true) {
            const { done, value } = await reader.read();
            if (done) break;
            buffer += decoder.decode(value, { stream: true });

            const parts = buffer.split('\n\n');
            buffer = parts.pop();
            for (const part of parts) {
                const line = part.trim();
                if (!line.startsWith('data:')) continue;
                const payload = line.slice(5).trim();
                if (payload === '[DONE]') continue;
                try {
                    onEvent(JSON.parse(payload));
                } catch (e) { /* ignore malformed chunk */ }
            }
        }
    }

    function setStreamingUi(streaming) {
        state.streaming = streaming;
        el.sendBtn.classList.toggle('d-none', streaming);
        el.stopBtn.classList.toggle('d-none', !streaming);
        el.chatInput.disabled = streaming;
    }

    // ---------------------------------------------------------------
    // File attachments
    // ---------------------------------------------------------------
    el.attachBtn.addEventListener('click', () => el.fileInput.click());
    el.fileInput.addEventListener('change', async () => {
        const file = el.fileInput.files[0];
        if (!file) return;
        await uploadFile(file);
        el.fileInput.value = '';
    });

    async function uploadFile(file) {
        const formData = new FormData();
        formData.append('file', file);
        formData.append('csrf_token', CFG.csrfToken);

        el.attachmentPreview.classList.remove('d-none');
        el.attachmentPreview.innerHTML = '<div class="attachment-chip"><i class="fa-solid fa-spinner fa-spin"></i> Uploading...</div>';

        try {
            const res = await fetch(`${API}/upload.php`, { method: 'POST', body: formData });
            const data = await res.json();
            if (!data.success) {
                el.attachmentPreview.innerHTML = `<div class="attachment-chip text-danger">${escapeHtml(data.error)}</div>`;
                return;
            }
            state.pendingAttachment = data;
            renderAttachmentPreview();
        } catch (err) {
            el.attachmentPreview.innerHTML = '<div class="attachment-chip text-danger">Upload failed.</div>';
        }
    }

    function renderAttachmentPreview() {
        if (!state.pendingAttachment) {
            el.attachmentPreview.classList.add('d-none');
            el.attachmentPreview.innerHTML = '';
            return;
        }
        const a = state.pendingAttachment;
        el.attachmentPreview.classList.remove('d-none');
        el.attachmentPreview.innerHTML = `
            <div class="attachment-chip">
                ${a.is_image ? `<img src="${escapeHtml(a.url)}" alt="">` : '<i class="fa-regular fa-file-lines"></i>'}
                <span>${escapeHtml(a.original_name)}</span>
                <button id="removeAttachmentBtn"><i class="fa-solid fa-xmark"></i></button>
            </div>`;
        document.getElementById('removeAttachmentBtn').addEventListener('click', clearAttachment);
    }

    function clearAttachment() {
        state.pendingAttachment = null;
        el.attachmentPreview.classList.add('d-none');
        el.attachmentPreview.innerHTML = '';
    }

    // ---------------------------------------------------------------
    // Image generation
    // ---------------------------------------------------------------
    function openImageGenModal() { new bootstrap.Modal(el.imageGenModal).show(); }
    el.imageModeBtn.addEventListener('click', openImageGenModal);
    el.imageGenBtn.addEventListener('click', openImageGenModal);

    el.confirmImageGenBtn.addEventListener('click', async () => {
        const prompt = el.imagePromptInput.value.trim();
        if (!prompt) return;

        const btn = el.confirmImageGenBtn;
        btn.disabled = true;
        btn.querySelector('.spinner-border').classList.remove('d-none');

        try {
            const res = await fetch(`${API}/image.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CFG.csrfToken },
                body: JSON.stringify({ conversation_id: state.conversationId, prompt }),
            });
            const data = await res.json();

            if (data.success) {
                clearEmptyState();
                if (!state.conversationId) {
                    state.conversationId = data.conversation_id;
                    history.replaceState(null, '', `chat.php?c=${data.conversation_id}`);
                }
                const userRow = buildMessageRow({ role: 'user', content: prompt, created_at: new Date().toISOString() });
                el.chatMessages.appendChild(userRow);
                const resultRow = buildMessageRow({
                    role: 'assistant', content: 'Generated image for: ' + prompt,
                    message_type: 'image_result', image_url: data.image_url, created_at: new Date().toISOString(),
                });
                el.chatMessages.appendChild(resultRow);
                scrollToBottom();
                loadConversations();
                bootstrap.Modal.getInstance(el.imageGenModal).hide();
                el.imagePromptInput.value = '';
            } else {
                alert(data.error || 'Image generation failed.');
            }
        } catch (err) {
            alert('Image generation failed. Please try again.');
        } finally {
            btn.disabled = false;
            btn.querySelector('.spinner-border').classList.add('d-none');
        }
    });

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------
    async function postJson(url, body) {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CFG.csrfToken },
            body: JSON.stringify(body),
        });
        return res.json();
    }

    // ---------------------------------------------------------------
    // Init
    // ---------------------------------------------------------------
    (async function init() {
        await loadConversations();
        if (state.conversationId) {
            await openConversation(state.conversationId);
        }
    })();
})();
