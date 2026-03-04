/**
 * Laravel Messenger - Core JavaScript
 * WhatsApp-like real-time messaging
 */
(function () {
    'use strict';

    const CFG = window.MessengerConfig;
    const API = CFG.apiBase;
    const HEADERS = { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CFG.csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

    // State
    const state = {
        conversations: [],
        activeConvo: null,
        messages: [],
        hasMoreMessages: false,
        replyTo: null,
        pendingAttachments: [],
        typingTimers: {},
        filter: 'all',
        theme: localStorage.getItem('messenger-theme') || 'dark',
        soundEnabled: localStorage.getItem('messenger-sound') !== 'false',
        isMobile: window.innerWidth <= 768
    };

    // DOM References
    const $ = id => document.getElementById(id);
    const el = {
        app: $('messengerApp'),
        sidebar: $('sidebar'),
        chatList: $('chatList'),
        chatPanel: $('chatPanel'),
        emptyState: $('emptyState'),
        chatHeader: $('chatHeader'),
        messagesArea: $('messagesArea'),
        messagesContainer: $('messagesContainer'),
        inputArea: $('inputArea'),
        messageInput: $('messageInput'),
        chatAvatar: $('chatAvatar'),
        chatName: $('chatName'),
        chatStatus: $('chatStatus'),
        typingIndicator: $('typingIndicator'),
        typingText: $('typingText'),
        replyBar: $('replyBar'),
        replyBarName: $('replyBarName'),
        replyBarText: $('replyBarText'),
        emojiPicker: $('emojiPicker'),
        emojiGrid: $('emojiGrid'),
        emojiCategories: $('emojiCategories'),
        emojiSearch: $('emojiSearch'),
        detailPanel: $('detailPanel'),
        detailContent: $('detailContent'),
        detailTitle: $('detailTitle'),
        searchConversations: $('searchConversations'),
        searchUsers: $('searchUsers'),
        userSearchResults: $('userSearchResults'),
        newChatPanel: $('newChatPanel'),
        contactsPanel: $('contactsPanel'),
        contactsList: $('contactsList'),
        settingsPanel: $('settingsPanel'),
        fileInput: $('fileInput'),
        attachmentPreviewBar: $('attachmentPreviewBar'),
        lightbox: $('lightbox'),
        lightboxImg: $('lightboxImg'),
        toastContainer: $('toastContainer'),
        modalsContainer: $('modalsContainer'),
        chatListSkeleton: $('chatListSkeleton'),
    };

    // ========== API Helper ==========
    async function api(path, opts = {}) {
        const res = await fetch(API + path, { headers: HEADERS, ...opts });
        if (!res.ok) throw new Error(res.statusText);
        return res.json();
    }

    // ========== Toast ==========
    function toast(msg, type = 'info') {
        const t = document.createElement('div');
        t.className = 'toast';
        t.innerHTML = `<span>${type === 'error' ? '❌' : '✅'}</span><span>${msg}</span>`;
        el.toastContainer.appendChild(t);
        setTimeout(() => t.remove(), 3500);
    }

    // ========== Theme ==========
    function applyTheme() {
        document.documentElement.setAttribute('data-theme', state.theme);
        const sw = $('themeSwitch');
        if (sw) sw.classList.toggle('active', state.theme === 'dark');
    }

    function toggleTheme() {
        state.theme = state.theme === 'dark' ? 'light' : 'dark';
        localStorage.setItem('messenger-theme', state.theme);
        applyTheme();
    }

    // ========== Conversations ==========
    async function loadConversations(search = '') {
        try {
            const data = await api('/conversations' + (search ? '?search=' + encodeURIComponent(search) : ''));
            state.conversations = data.conversations;
            renderConversations();
        } catch (e) { console.error(e); }
    }

    function renderConversations() {
        if (el.chatListSkeleton) el.chatListSkeleton.remove();
        const filtered = state.conversations.filter(c => {
            if (state.filter === 'unread') return c.unread_count > 0;
            if (state.filter === 'groups') return c.type === 'group';
            if (state.filter === 'pinned') return c.is_pinned;
            return true;
        });

        el.chatList.innerHTML = filtered.length === 0
            ? '<div style="text-align:center;padding:40px;color:var(--text-muted);font-size:13px">No conversations found</div>'
            : filtered.map(c => chatItemHTML(c)).join('');

        el.chatList.querySelectorAll('.chat-item').forEach(item => {
            item.addEventListener('click', () => openConversation(parseInt(item.dataset.id)));
            item.addEventListener('contextmenu', e => showChatContextMenu(e, parseInt(item.dataset.id)));
        });
    }

    function chatItemHTML(c) {
        const active = state.activeConvo && state.activeConvo.id === c.id ? 'active' : '';
        const time = c.last_message ? formatTime(c.last_message.created_at) : '';
        let preview = '';
        if (c.last_message) {
            const prefix = c.type === 'group' && c.last_message.sender_id !== CFG.userId
                ? `<span style="color:var(--primary-light)">${c.last_message.sender_name}:</span> ` : '';
            const icon = c.last_message.has_attachment ? '📎 ' : '';
            const body = c.last_message.body || (c.last_message.has_attachment ? 'Media' : '');
            preview = `${prefix}${icon}${escapeHTML(body)}`;
        }
        return `<div class="chat-item ${active}" data-id="${c.id}">
        <div class="avatar-wrapper">
            <img src="${c.avatar || generateAvatar(c.title)}" class="avatar" alt="">
            ${c.is_online ? '<div class="online-dot"></div>' : ''}
        </div>
        <div class="chat-info">
            <div class="chat-top">
                <span class="chat-name">${escapeHTML(c.title)}</span>
                <span class="chat-time">${time}</span>
            </div>
            <div class="chat-preview">
                ${c.last_message && c.last_message.sender_id === CFG.userId ? statusIcon(c.last_message) : ''}
                <span>${preview || 'Start a conversation'}</span>
                ${c.unread_count > 0 ? `<span class="unread-badge">${c.unread_count}</span>` : ''}
                ${c.is_pinned ? '<span class="pin-icon">📌</span>' : ''}
            </div>
        </div>
    </div>`;
    }

    function statusIcon(msg) {
        // For the last message preview in sidebar
        return '<span class="msg-status delivered" style="font-size:12px">✓✓</span>';
    }

    // ========== Open Conversation ==========
    async function openConversation(id) {
        try {
            const data = await api('/conversations/' + id);
            state.activeConvo = data.conversation;
            state.messages = [];
            state.replyTo = null;

            // Update UI
            el.emptyState.classList.add('hidden');
            el.chatHeader.classList.remove('hidden');
            el.messagesArea.classList.remove('hidden');
            el.inputArea.classList.remove('hidden');
            el.replyBar.classList.add('hidden');

            el.chatAvatar.src = state.activeConvo.avatar || generateAvatar(state.activeConvo.title);
            el.chatName.textContent = state.activeConvo.title;

            if (state.activeConvo.is_online) {
                el.chatStatus.textContent = 'online';
                el.chatStatus.className = 'header-status online';
            } else if (state.activeConvo.last_seen) {
                el.chatStatus.textContent = 'last seen ' + formatLastSeen(state.activeConvo.last_seen);
                el.chatStatus.className = 'header-status';
            } else {
                el.chatStatus.textContent = state.activeConvo.type === 'group'
                    ? `${state.activeConvo.participants.length} members` : 'tap for info';
                el.chatStatus.className = 'header-status';
            }

            // Mobile: hide sidebar
            if (state.isMobile) el.sidebar.classList.add('hidden');

            // Highlight active chat
            el.chatList.querySelectorAll('.chat-item').forEach(item => {
                item.classList.toggle('active', parseInt(item.dataset.id) === id);
            });

            await loadMessages();
            markAsRead();
            subscribeToConversation(id);
            el.messageInput.focus();
        } catch (e) { console.error(e); toast('Failed to open conversation', 'error'); }
    }

    // ========== Messages ==========
    async function loadMessages(before = null) {
        try {
            const url = '/conversations/' + state.activeConvo.id + '/messages' + (before ? '?before=' + before : '');
            const data = await api(url);
            state.hasMoreMessages = data.has_more;

            if (before) {
                state.messages = [...data.messages.reverse(), ...state.messages];
            } else {
                state.messages = data.messages.reverse();
            }
            renderMessages(!before);
        } catch (e) { console.error(e); }
    }

    function renderMessages(scrollToBottom = true) {
        let html = '';
        let lastDate = '';
        let lastSender = null;

        state.messages.forEach((msg, i) => {
            const msgDate = new Date(msg.created_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
            if (msgDate !== lastDate) {
                html += `<div class="date-divider"><span>${msgDate}</span></div>`;
                lastDate = msgDate;
                lastSender = null;
            }

            if (msg.type === 'system') {
                html += `<div class="system-message"><span>${escapeHTML(msg.body)}</span></div>`;
                lastSender = null;
                return;
            }

            const isOwn = msg.is_own;
            const side = isOwn ? 'own' : 'other';
            const showName = !isOwn && state.activeConvo.type === 'group' && msg.sender_id !== lastSender;

            html += `<div class="message-group ${side}" data-msg-id="${msg.id}">`;
            html += `<div class="message-bubble" oncontextmenu="Messenger.showMsgMenu(event,${msg.id})">`;

            if (showName && msg.sender) {
                html += `<div class="sender-name">${escapeHTML(msg.sender.name)}</div>`;
            }

            if (msg.is_forwarded) {
                html += `<div class="forwarded-label">↗ Forwarded</div>`;
            }

            if (msg.reply_to) {
                html += `<div class="reply-preview" onclick="Messenger.scrollToMsg(${msg.reply_to.id})">
                <div class="reply-name">${escapeHTML(msg.reply_to.sender_name)}</div>
                <div class="reply-text">${escapeHTML(msg.reply_to.body || '')}</div>
            </div>`;
            }

            if (msg.is_deleted) {
                html += `<div class="msg-text" style="font-style:italic;color:var(--text-muted)">🚫 This message was deleted</div>`;
            } else {
                // Attachments
                if (msg.attachments && msg.attachments.length > 0) {
                    msg.attachments.forEach(att => {
                        if (att.is_image) {
                            html += `<div class="msg-attachment"><img src="${att.url}" alt="${escapeHTML(att.file_name)}" onclick="Messenger.openLightbox('${att.url}')" loading="lazy"></div>`;
                        } else if (att.is_video) {
                            html += `<div class="msg-attachment"><video src="${att.url}" controls style="max-width:100%;border-radius:8px"></video></div>`;
                        } else if (att.is_audio) {
                            html += `<div class="msg-attachment"><audio src="${att.url}" controls style="width:100%"></audio></div>`;
                        } else {
                            html += `<div class="msg-attachment file-attachment">
                            <div class="file-icon">📄</div>
                            <div class="file-info">
                                <div class="file-name">${escapeHTML(att.file_name)}</div>
                                <div class="file-size">${att.human_size}</div>
                            </div>
                        </div>`;
                        }
                    });
                }
                if (msg.body) {
                    html += `<div class="msg-text">${formatMessageText(msg.body)}</div>`;
                }
            }

            // Meta (time + status)
            html += `<div class="msg-meta">`;
            if (msg.is_edited) html += `<span style="font-size:11px;color:var(--text-muted)">edited</span>`;
            html += `<span class="msg-time">${msg.time}</span>`;
            if (isOwn && !msg.is_deleted) {
                const st = msg.status || 'sent';
                const icon = st === 'read' ? '✓✓' : st === 'delivered' ? '✓✓' : '✓';
                html += `<span class="msg-status ${st}">${icon}</span>`;
            }
            html += `</div>`;

            // Reactions
            if (msg.reactions && msg.reactions.length > 0) {
                html += `<div class="msg-reactions">`;
                msg.reactions.forEach(r => {
                    const own = r.has_reacted ? 'own-reaction' : '';
                    html += `<div class="reaction-chip ${own}" onclick="Messenger.react(${msg.id},'${r.emoji}')">
                    <span>${r.emoji}</span><span class="reaction-count">${r.count}</span>
                </div>`;
                });
                html += `</div>`;
            }

            html += `</div></div>`;
            lastSender = msg.sender_id;
        });

        el.messagesContainer.innerHTML = html;
        if (scrollToBottom) scrollBottom();
    }

    function scrollBottom() {
        setTimeout(() => { el.messagesArea.scrollTop = el.messagesArea.scrollHeight; }, 50);
    }

    // ========== Send Message ==========
    async function sendMessage() {
        const body = el.messageInput.value.trim();
        if (!body && state.pendingAttachments.length === 0) return;
        if (!state.activeConvo) return;

        const payload = { body, type: 'text' };
        if (state.pendingAttachments.length > 0) {
            payload.attachments = state.pendingAttachments.map(a => a.id);
            payload.type = state.pendingAttachments[0].is_image ? 'image' : 'file';
        }

        el.messageInput.value = '';
        autoResizeInput();
        state.pendingAttachments = [];
        el.attachmentPreviewBar.classList.add('hidden');
        el.attachmentPreviewBar.innerHTML = '';

        try {
            let data;
            if (state.replyTo) {
                data = await api('/messages/' + state.replyTo.id + '/reply', {
                    method: 'POST', body: JSON.stringify({ body, type: payload.type })
                });
                state.replyTo = null;
                el.replyBar.classList.add('hidden');
            } else {
                data = await api('/conversations/' + state.activeConvo.id + '/messages', {
                    method: 'POST', body: JSON.stringify(payload)
                });
            }
            state.messages.push(data.message);
            renderMessages();
            loadConversations(); // refresh sidebar
        } catch (e) { console.error(e); toast('Failed to send message', 'error'); }
    }

    // ========== Reply / Forward / Delete / React ==========
    function setReply(msgId) {
        const msg = state.messages.find(m => m.id === msgId);
        if (!msg) return;
        state.replyTo = msg;
        el.replyBarName.textContent = msg.sender ? msg.sender.name : 'Unknown';
        el.replyBarText.textContent = msg.body || 'Media';
        el.replyBar.classList.remove('hidden');
        el.messageInput.focus();
        closeContextMenu();
    }

    async function forwardMessage(msgId) {
        closeContextMenu();
        // Show forward modal
        const convos = state.conversations.filter(c => c.id !== state.activeConvo?.id);
        let html = `<div class="modal-overlay" id="forwardModal"><div class="modal">
        <div class="modal-header"><h3>Forward to</h3><button class="icon-btn" onclick="document.getElementById('forwardModal').remove()">✕</button></div>
        <div class="modal-body">`;
        convos.forEach(c => {
            html += `<div class="user-search-item" onclick="Messenger.doForward(${msgId},${c.id})">
            <img src="${c.avatar || generateAvatar(c.title)}">
            <div><div class="user-search-name">${escapeHTML(c.title)}</div></div>
        </div>`;
        });
        html += `</div></div></div>`;
        el.modalsContainer.innerHTML = html;
    }

    async function doForward(msgId, convoId) {
        try {
            await api('/messages/' + msgId + '/forward', {
                method: 'POST', body: JSON.stringify({ conversation_ids: [convoId] })
            });
            document.getElementById('forwardModal')?.remove();
            toast('Message forwarded');
        } catch (e) { toast('Failed to forward', 'error'); }
    }

    async function deleteMessage(msgId, forEveryone = false) {
        closeContextMenu();
        try {
            await api('/messages/' + msgId, {
                method: 'DELETE', body: JSON.stringify({ for_everyone: forEveryone })
            });
            if (forEveryone) {
                const msg = state.messages.find(m => m.id === msgId);
                if (msg) { msg.is_deleted = true; msg.body = null; }
            } else {
                state.messages = state.messages.filter(m => m.id !== msgId);
            }
            renderMessages(false);
            toast('Message deleted');
        } catch (e) { toast('Failed to delete', 'error'); }
    }

    async function react(msgId, emoji) {
        try {
            await api('/messages/' + msgId + '/react', {
                method: 'POST', body: JSON.stringify({ emoji })
            });
            // Optimistically update
            const msg = state.messages.find(m => m.id === msgId);
            if (msg) {
                const existing = msg.reactions?.find(r => r.emoji === emoji);
                if (existing && existing.has_reacted) {
                    existing.count--;
                    existing.has_reacted = false;
                    if (existing.count <= 0) msg.reactions = msg.reactions.filter(r => r.emoji !== emoji);
                } else if (existing) {
                    existing.count++;
                    existing.has_reacted = true;
                } else {
                    if (!msg.reactions) msg.reactions = [];
                    msg.reactions.push({ emoji, count: 1, has_reacted: true, users: [CFG.userId] });
                }
                renderMessages(false);
            }
        } catch (e) { console.error(e); }
    }

    // ========== Mark As Read ==========
    async function markAsRead() {
        if (!state.activeConvo) return;
        try { await api('/conversations/' + state.activeConvo.id + '/read', { method: 'POST' }); } catch (e) { }
    }

    // ========== Typing ==========
    let typingTimeout = null;
    function sendTyping(isTyping) {
        if (!state.activeConvo) return;
        fetch(API + '/typing', {
            method: 'POST', headers: HEADERS,
            body: JSON.stringify({ conversation_id: state.activeConvo.id, is_typing: isTyping })
        }).catch(() => { });
    }

    // ========== File Upload ==========
    async function uploadFile(file) {
        const fd = new FormData();
        fd.append('file', file);
        try {
            const res = await fetch(API + '/attachments/upload', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CFG.csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            });
            const data = await res.json();
            if (data.attachment) {
                state.pendingAttachments.push(data.attachment);
                renderAttachmentPreviews();
            }
        } catch (e) { toast('Upload failed', 'error'); }
    }

    function renderAttachmentPreviews() {
        if (state.pendingAttachments.length === 0) {
            el.attachmentPreviewBar.classList.add('hidden');
            return;
        }
        el.attachmentPreviewBar.classList.remove('hidden');
        el.attachmentPreviewBar.innerHTML = state.pendingAttachments.map((a, i) =>
            `<div class="attachment-preview-item">
            ${a.is_image ? `<img src="${a.url}">` : `<div style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;background:var(--bg-input);font-size:24px">📄</div>`}
            <button class="remove-attachment" onclick="Messenger.removeAttachment(${i})">✕</button>
        </div>`
        ).join('');
    }

    function removeAttachment(idx) {
        state.pendingAttachments.splice(idx, 1);
        renderAttachmentPreviews();
    }

    // ========== Context Menu ==========
    let activeContextMenu = null;
    function showMsgMenu(e, msgId) {
        e.preventDefault();
        closeContextMenu();
        const msg = state.messages.find(m => m.id === msgId);
        if (!msg || msg.is_deleted) return;

        const menu = document.createElement('div');
        menu.className = 'context-menu';
        menu.style.left = Math.min(e.clientX, window.innerWidth - 200) + 'px';
        menu.style.top = Math.min(e.clientY, window.innerHeight - 300) + 'px';

        let items = [
            { label: '↩ Reply', action: () => setReply(msgId) },
            { label: '↗ Forward', action: () => forwardMessage(msgId) },
            { label: '😀 React', action: () => showQuickReact(msgId) },
        ];

        if (msg.is_own) {
            items.push({ divider: true });
            items.push({ label: '🗑 Delete for me', action: () => deleteMessage(msgId, false) });
            items.push({ label: '🗑 Delete for everyone', action: () => deleteMessage(msgId, true), danger: true });
        } else {
            items.push({ divider: true });
            items.push({ label: '🗑 Delete for me', action: () => deleteMessage(msgId, false) });
        }

        items.forEach(item => {
            if (item.divider) {
                menu.innerHTML += '<div class="context-menu-divider"></div>';
            } else {
                const el = document.createElement('div');
                el.className = 'context-menu-item' + (item.danger ? ' danger' : '');
                el.textContent = item.label;
                el.addEventListener('click', item.action);
                menu.appendChild(el);
            }
        });

        document.body.appendChild(menu);
        activeContextMenu = menu;
    }

    function showChatContextMenu(e, convId) {
        e.preventDefault();
        closeContextMenu();
        const conv = state.conversations.find(c => c.id === convId);
        if (!conv) return;

        const menu = document.createElement('div');
        menu.className = 'context-menu';
        menu.style.left = Math.min(e.clientX, window.innerWidth - 200) + 'px';
        menu.style.top = Math.min(e.clientY, window.innerHeight - 250) + 'px';

        const items = [
            { label: conv.is_pinned ? '📌 Unpin' : '📌 Pin', action: () => togglePin(convId) },
            { label: conv.is_muted ? '🔔 Unmute' : '🔇 Mute', action: () => toggleMute(convId) },
            { divider: true },
            { label: '🗑 Delete chat', action: () => deleteChat(convId), danger: true },
        ];

        items.forEach(item => {
            if (item.divider) { menu.innerHTML += '<div class="context-menu-divider"></div>'; return; }
            const d = document.createElement('div');
            d.className = 'context-menu-item' + (item.danger ? ' danger' : '');
            d.textContent = item.label;
            d.addEventListener('click', () => { item.action(); closeContextMenu(); });
            menu.appendChild(d);
        });

        document.body.appendChild(menu);
        activeContextMenu = menu;
    }

    function closeContextMenu() {
        if (activeContextMenu) { activeContextMenu.remove(); activeContextMenu = null; }
    }

    function showQuickReact(msgId) {
        closeContextMenu();
        const emojis = ['👍', '❤️', '😂', '😮', '😢', '🙏'];
        const msgEl = document.querySelector(`[data-msg-id="${msgId}"]`);
        if (!msgEl) return;

        const bar = document.createElement('div');
        bar.className = 'quick-react';
        emojis.forEach(em => {
            const btn = document.createElement('button');
            btn.textContent = em;
            btn.onclick = () => { react(msgId, em); bar.remove(); };
            bar.appendChild(btn);
        });
        msgEl.querySelector('.message-bubble').appendChild(bar);
        setTimeout(() => bar.remove(), 5000);
    }

    // ========== Chat Actions ==========
    async function togglePin(convId) {
        try { await api('/conversations/' + convId + '/pin', { method: 'POST' }); loadConversations(); } catch (e) { }
    }

    async function toggleMute(convId) {
        try { await api('/conversations/' + convId + '/mute', { method: 'POST' }); loadConversations(); } catch (e) { }
    }

    async function deleteChat(convId) {
        if (!confirm('Delete this conversation?')) return;
        try {
            await api('/conversations/' + convId, { method: 'DELETE' });
            if (state.activeConvo && state.activeConvo.id === convId) {
                state.activeConvo = null;
                showEmptyState();
            }
            loadConversations();
        } catch (e) { toast('Failed to delete', 'error'); }
    }

    function showEmptyState() {
        el.emptyState.classList.remove('hidden');
        el.chatHeader.classList.add('hidden');
        el.messagesArea.classList.add('hidden');
        el.inputArea.classList.add('hidden');
    }

    // ========== New Chat / Search Users ==========
    async function searchUsers(query) {
        if (query.length < 2) { el.userSearchResults.innerHTML = ''; return; }
        try {
            const data = await api('/users/search?q=' + encodeURIComponent(query));
            el.userSearchResults.innerHTML = data.users.map(u =>
                `<div class="chat-item" onclick="Messenger.startChat(${u.id})">
                <div class="avatar-wrapper"><img src="${u.avatar || generateAvatar(u.name)}" class="avatar"></div>
                <div class="chat-info">
                    <div class="chat-name">${escapeHTML(u.name)}</div>
                    <div class="chat-preview">${escapeHTML(u.email)}</div>
                </div>
            </div>`
            ).join('') || '<div style="text-align:center;padding:20px;color:var(--text-muted)">No users found</div>';
        } catch (e) { }
    }

    async function startChat(userId) {
        try {
            const data = await api('/conversations', {
                method: 'POST', body: JSON.stringify({ user_id: userId })
            });
            el.newChatPanel.classList.remove('open');
            await loadConversations();
            openConversation(data.conversation.id);
        } catch (e) { toast('Failed to create chat', 'error'); }
    }

    // ========== Contacts ==========
    async function loadContacts() {
        try {
            const data = await api('/contacts');
            el.contactsList.innerHTML = data.contacts.map(c =>
                `<div class="chat-item" onclick="Messenger.startChat(${c.user_id})">
                <div class="avatar-wrapper">
                    <img src="${c.avatar || generateAvatar(c.name)}" class="avatar">
                    ${c.is_online ? '<div class="online-dot"></div>' : ''}
                </div>
                <div class="chat-info">
                    <div class="chat-name">${escapeHTML(c.name)}</div>
                    <div class="chat-preview">${c.is_online ? 'Online' : 'Offline'}</div>
                </div>
            </div>`
            ).join('') || '<div style="text-align:center;padding:20px;color:var(--text-muted)">No contacts yet</div>';
        } catch (e) { }
    }

    // ========== Group Chat ==========
    function showCreateGroupModal() {
        let html = `<div class="modal-overlay" id="groupModal"><div class="modal">
        <div class="modal-header"><h3>Create Group</h3><button class="icon-btn" onclick="document.getElementById('groupModal').remove()">✕</button></div>
        <div class="modal-body">
            <div class="form-group"><label>Group Name</label><input type="text" id="groupName" placeholder="Enter group name"></div>
            <div class="form-group"><label>Description</label><textarea id="groupDesc" rows="2" placeholder="Optional description"></textarea></div>
            <div class="form-group"><label>Add Members</label><input type="text" id="groupMemberSearch" placeholder="Search users..." oninput="Messenger.searchGroupMembers(this.value)"></div>
            <div id="groupSearchResults"></div>
            <div class="selected-members" id="selectedMembers"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-ghost" onclick="document.getElementById('groupModal').remove()">Cancel</button>
            <button class="btn btn-primary" onclick="Messenger.createGroup()">Create Group</button>
        </div>
    </div></div>`;
        el.modalsContainer.innerHTML = html;
        window._selectedGroupMembers = [];
    }

    async function searchGroupMembers(q) {
        if (q.length < 2) return;
        try {
            const data = await api('/users/search?q=' + encodeURIComponent(q));
            $('groupSearchResults').innerHTML = data.users
                .filter(u => !window._selectedGroupMembers.find(m => m.id === u.id))
                .map(u => `<div class="user-search-item" onclick="Messenger.addGroupMember(${u.id},'${escapeHTML(u.name)}')">
                <img src="${u.avatar || generateAvatar(u.name)}">
                <div><div class="user-search-name">${escapeHTML(u.name)}</div></div>
            </div>`).join('');
        } catch (e) { }
    }

    function addGroupMember(id, name) {
        if (window._selectedGroupMembers.find(m => m.id === id)) return;
        window._selectedGroupMembers.push({ id, name });
        renderSelectedMembers();
        $('groupSearchResults').innerHTML = '';
        $('groupMemberSearch').value = '';
    }

    function removeGroupMember(id) {
        window._selectedGroupMembers = window._selectedGroupMembers.filter(m => m.id !== id);
        renderSelectedMembers();
    }

    function renderSelectedMembers() {
        $('selectedMembers').innerHTML = window._selectedGroupMembers.map(m =>
            `<div class="selected-member-chip">${escapeHTML(m.name)}<button onclick="Messenger.removeGroupMember(${m.id})">✕</button></div>`
        ).join('');
    }

    async function createGroup() {
        const title = $('groupName')?.value?.trim();
        const desc = $('groupDesc')?.value?.trim();
        if (!title) { toast('Please enter a group name', 'error'); return; }
        if (window._selectedGroupMembers.length === 0) { toast('Please add at least one member', 'error'); return; }

        try {
            const data = await api('/groups', {
                method: 'POST',
                body: JSON.stringify({ title, description: desc, members: window._selectedGroupMembers.map(m => m.id) })
            });
            document.getElementById('groupModal')?.remove();
            await loadConversations();
            openConversation(data.conversation.id);
            toast('Group created!');
        } catch (e) { toast('Failed to create group', 'error'); }
    }

    // ========== Detail Panel ==========
    function showDetailPanel() {
        if (!state.activeConvo) return;
        const c = state.activeConvo;
        el.detailTitle.textContent = c.type === 'group' ? 'Group Info' : 'Contact Info';

        let html = `<div class="detail-profile">
        <img src="${c.avatar || generateAvatar(c.title)}" class="detail-avatar">
        <div class="detail-name">${escapeHTML(c.title)}</div>
        <div class="detail-status">${c.is_online ? '🟢 Online' : (c.last_seen ? 'Last seen ' + formatLastSeen(c.last_seen) : '')}</div>
    </div>`;

        if (c.description) {
            html += `<div class="detail-section"><h4>About</h4><p style="font-size:13px;color:var(--text-secondary)">${escapeHTML(c.description)}</p></div>`;
        }

        if (c.type === 'group' && c.participants) {
            html += `<div class="detail-section"><h4>Members (${c.participants.length})</h4>`;
            c.participants.forEach(p => {
                html += `<div class="member-item">
                <img src="${p.avatar || generateAvatar(p.name)}">
                <span class="member-name">${escapeHTML(p.name)}${p.id === CFG.userId ? ' (You)' : ''}</span>
                ${p.role !== 'member' ? `<span class="member-role">${p.role}</span>` : ''}
            </div>`;
            });
            html += `</div>`;
        }

        el.detailContent.innerHTML = html;
        el.detailPanel.classList.add('open');
    }

    // ========== Emoji Picker ==========
    const EMOJIS = {
        'Smileys': ['😀', '😃', '😄', '😁', '😆', '😅', '🤣', '😂', '🙂', '😊', '😇', '🥰', '😍', '🤩', '😘', '😗', '😚', '😙', '🥲', '😋', '😛', '😜', '🤪', '😝', '🤑', '🤗', '🤭', '🤫', '🤔', '🫡', '🤐', '🤨', '😐', '😑', '😶', '🫥', '😏', '😒', '🙄', '😬', '🤥', '😌', '😔', '😪', '🤤', '😴', '😷', '🤒', '🤕', '🤢', '🤮', '🥵', '🥶', '🥴', '😵', '🤯', '🤠', '🥳', '🥸', '😎', '🤓', '🧐', '😕', '🫤', '😟', '🙁', '😮', '😯', '😲', '😳', '🥺', '🥹', '😦', '😧', '😨', '😰', '😥', '😢', '😭', '😱', '😖', '😣', '😞', '😓', '😩', '😫', '🥱', '😤', '😡', '😠', '🤬', '😈', '👿', '💀', '☠️', '💩', '🤡', '👹', '👺', '👻', '👽', '👾', '🤖'],
        'Gestures': ['👋', '🤚', '🖐️', '✋', '🖖', '🫱', '🫲', '🫳', '🫴', '👌', '🤌', '🤏', '✌️', '🤞', '🫰', '🤟', '🤘', '🤙', '👈', '👉', '👆', '🖕', '👇', '☝️', '🫵', '👍', '👎', '✊', '👊', '🤛', '🤜', '👏', '🙌', '🫶', '👐', '🤲', '🤝', '🙏', '❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '🤍', '🤎', '💔', '❤️‍🔥', '💕', '💞', '💓', '💗', '💖', '💘', '💝'],
        'Animals': ['🐶', '🐱', '🐭', '🐹', '🐰', '🦊', '🐻', '🐼', '🐻‍❄️', '🐨', '🐯', '🦁', '🐮', '🐷', '🐸', '🐵', '🙈', '🙉', '🙊', '🐒', '🐔', '🐧', '🐦', '🐤', '🦆', '🦅', '🦉', '🦇', '🐺', '🐗', '🐴', '🦄', '🐝', '🪱', '🐛', '🦋', '🐌', '🐞', '🐜', '🪰', '🪲', '🪳', '🦟', '🦗', '🕷️', '🦂', '🐢', '🐍', '🦎', '🦖', '🦕', '🐙', '🦑', '🦐', '🦞', '🦀', '🐡', '🐠', '🐟', '🐬', '🐳', '🐋', '🦈', '🐊', '🐅', '🐆', '🦓', '🦍', '🦧'],
        'Food': ['🍎', '🍐', '🍊', '🍋', '🍌', '🍉', '🍇', '🍓', '🫐', '🍈', '🍒', '🍑', '🥭', '🍍', '🥥', '🥝', '🍅', '🍆', '🥑', '🥦', '🥬', '🥒', '🌶️', '🫑', '🌽', '🥕', '🫒', '🧄', '🧅', '🥔', '🍠', '🥐', '🥯', '🍞', '🥖', '🥨', '🧀', '🥚', '🍳', '🧈', '🥞', '🧇', '🥓', '🥩', '🍗', '🍖', '🌭', '🍔', '🍟', '🍕', '🫓', '🥪', '🥙', '🧆', '🌮', '🌯', '🫔', '🥗', '🥘', '🫕', '🍝', '🍜', '🍲', '🍛', '🍣', '🍱', '🥟', '🦪', '🍤', '🍙', '🍚', '🍘', '🍥', '🥠', '🥮', '🍢', '🍡', '🍧', '🍨', '🍦', '🥧', '🧁', '🍰', '🎂', '🍮', '🍭', '🍬', '🍫', '🍿', '🍩', '🍪'],
        'Objects': ['⌚', '📱', '📲', '💻', '⌨️', '🖥️', '🖨️', '🖱️', '🖲️', '🕹️', '🗜️', '💽', '💾', '💿', '📀', '📼', '📷', '📸', '📹', '🎥', '📽️', '🎞️', '📞', '☎️', '📟', '📠', '📺', '📻', '🎙️', '🎚️', '🎛️', '🧭', '⏱️', '⏲️', '⏰', '🕰️', '⌛', '⏳', '📡', '🔋', '🪫', '🔌', '💡', '🔦', '🕯️', '🪔', '🧯', '🛢️', '💸', '💵', '💴', '💶', '💷', '🪙', '💰', '💳', '💎', '⚖️', '🪜', '🧰', '🪛', '🔧', '🔨', '⚒️', '🛠️', '⛏️', '🪚', '🔩', '⚙️', '🪤', '🧱'],
    };

    function initEmojiPicker() {
        const cats = Object.keys(EMOJIS);
        const catIcons = ['😀', '👍', '🐶', '🍎', '⚙️'];
        el.emojiCategories.innerHTML = cats.map((c, i) =>
            `<button class="emoji-cat-btn ${i === 0 ? 'active' : ''}" data-cat="${c}">${catIcons[i] || '📦'}</button>`
        ).join('');
        renderEmojiCategory(cats[0]);

        el.emojiCategories.addEventListener('click', e => {
            const btn = e.target.closest('.emoji-cat-btn');
            if (!btn) return;
            el.emojiCategories.querySelectorAll('.emoji-cat-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            renderEmojiCategory(btn.dataset.cat);
        });

        el.emojiSearch.addEventListener('input', e => {
            const q = e.target.value.toLowerCase();
            if (!q) { renderEmojiCategory(cats[0]); return; }
            const all = Object.values(EMOJIS).flat();
            el.emojiGrid.innerHTML = all.slice(0, 64).map(em =>
                `<button class="emoji-item" onclick="Messenger.insertEmoji('${em}')">${em}</button>`
            ).join('');
        });
    }

    function renderEmojiCategory(cat) {
        const emojis = EMOJIS[cat] || [];
        el.emojiGrid.innerHTML = emojis.map(em =>
            `<button class="emoji-item" onclick="Messenger.insertEmoji('${em}')">${em}</button>`
        ).join('');
    }

    function insertEmoji(emoji) {
        el.messageInput.value += emoji;
        el.messageInput.focus();
    }

    // ========== WebSocket ==========
    function initWebSocket() {
        try {
            if (typeof window.Echo !== 'undefined') return; // Already initialized
            // Try to connect — will work if Reverb/Pusher is configured
            window.Echo = new Echo({
                broadcaster: 'pusher',
                key: window.PUSHER_APP_KEY || 'app-key',
                cluster: window.PUSHER_APP_CLUSTER || 'mt1',
                wsHost: window.location.hostname,
                wsPort: 8080,
                wssPort: 8080,
                forceTLS: false,
                disableStats: true,
                enabledTransports: ['ws', 'wss'],
            });
        } catch (e) {
            console.log('WebSocket not available, falling back to polling');
            setInterval(() => {
                loadConversations();
                if (state.activeConvo) loadMessages();
            }, 5000);
        }
    }

    function subscribeToConversation(convId) {
        if (!window.Echo) return;
        try {
            window.Echo.private('messenger.conversation.' + convId)
                .listen('.message.sent', e => {
                    if (state.activeConvo && state.activeConvo.id === convId) {
                        if (!state.messages.find(m => m.id === e.message.id)) {
                            state.messages.push(e.message);
                            renderMessages();
                            markAsRead();
                        }
                    }
                    loadConversations();
                    playNotificationSound();
                })
                .listen('.message.read', e => {
                    state.messages.forEach(m => { if (m.is_own) m.status = 'read'; });
                    renderMessages(false);
                })
                .listen('.user.typing', e => {
                    if (e.user_id === CFG.userId) return;
                    el.typingIndicator.classList.remove('hidden');
                    el.typingText.textContent = e.user_name + ' is typing...';
                    clearTimeout(state.typingTimers[e.user_id]);
                    state.typingTimers[e.user_id] = setTimeout(() => {
                        el.typingIndicator.classList.add('hidden');
                    }, 3000);
                })
                .listen('.message.deleted', e => {
                    if (e.for_everyone) {
                        const msg = state.messages.find(m => m.id === e.message_id);
                        if (msg) { msg.is_deleted = true; msg.body = null; renderMessages(false); }
                    }
                })
                .listen('.message.reaction', e => {
                    loadMessages(); // Simplified: just reload
                });
        } catch (e) { console.log('Channel subscription failed:', e); }
    }

    // ========== Notification Sound ==========
    function playNotificationSound() {
        if (!state.soundEnabled) return;
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.frequency.setValueAtTime(800, ctx.currentTime);
            osc.frequency.setValueAtTime(600, ctx.currentTime + 0.1);
            gain.gain.setValueAtTime(0.1, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.3);
            osc.start(ctx.currentTime);
            osc.stop(ctx.currentTime + 0.3);
        } catch (e) { }
    }

    // ========== Heartbeat ==========
    function startHeartbeat() {
        setInterval(() => {
            fetch(API + '/online', { method: 'POST', headers: HEADERS }).catch(() => { });
        }, 60000);
        fetch(API + '/online', { method: 'POST', headers: HEADERS }).catch(() => { });
    }

    // ========== Utilities ==========
    function escapeHTML(str) {
        if (!str) return '';
        return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function formatMessageText(text) {
        if (!text) return '';
        text = escapeHTML(text);
        // Bold
        text = text.replace(/\*(.+?)\*/g, '<strong>$1</strong>');
        // Italic
        text = text.replace(/_(.+?)_/g, '<em>$1</em>');
        // Strikethrough
        text = text.replace(/~(.+?)~/g, '<del>$1</del>');
        // Code
        text = text.replace(/`(.+?)`/g, '<code style="background:rgba(0,0,0,0.2);padding:2px 4px;border-radius:3px">$1</code>');
        // URLs
        text = text.replace(/(https?:\/\/[^\s]+)/g, '<a href="$1" target="_blank" style="color:var(--primary-light);text-decoration:underline">$1</a>');
        // Newlines
        text = text.replace(/\n/g, '<br>');
        return text;
    }

    function formatTime(isoStr) {
        const d = new Date(isoStr);
        const now = new Date();
        const diff = now - d;
        if (diff < 86400000 && d.getDate() === now.getDate()) {
            return d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
        }
        if (diff < 172800000) return 'Yesterday';
        if (diff < 604800000) return d.toLocaleDateString('en-US', { weekday: 'short' });
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    }

    function formatLastSeen(isoStr) {
        if (!isoStr) return '';
        const d = new Date(isoStr);
        const now = new Date();
        const diff = Math.floor((now - d) / 1000);
        if (diff < 60) return 'just now';
        if (diff < 3600) return Math.floor(diff / 60) + 'm ago';
        if (diff < 86400) return Math.floor(diff / 3600) + 'h ago';
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    }

    function generateAvatar(name) {
        return 'https://ui-avatars.com/api/?name=' + encodeURIComponent(name || '?') + '&background=0D9488&color=fff&size=128';
    }

    function autoResizeInput() {
        el.messageInput.style.height = 'auto';
        el.messageInput.style.height = Math.min(el.messageInput.scrollHeight, 120) + 'px';
    }

    function openLightbox(url) {
        el.lightboxImg.src = url;
        el.lightbox.classList.remove('hidden');
    }

    function scrollToMsg(msgId) {
        const msgEl = document.querySelector(`[data-msg-id="${msgId}"]`);
        if (msgEl) {
            msgEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            msgEl.style.background = 'var(--primary-glow)';
            setTimeout(() => { msgEl.style.background = ''; }, 2000);
        }
    }

    // ========== Event Listeners ==========
    function initEventListeners() {
        // Send
        $('btnSend').addEventListener('click', sendMessage);
        el.messageInput.addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
        });
        el.messageInput.addEventListener('input', () => {
            autoResizeInput();
            sendTyping(true);
            clearTimeout(typingTimeout);
            typingTimeout = setTimeout(() => sendTyping(false), 2000);
        });

        // Search conversations
        el.searchConversations.addEventListener('input', debounce(e => loadConversations(e.target.value), 300));

        // Filter tabs
        document.querySelectorAll('.filter-tab').forEach(tab => {
            tab.addEventListener('click', () => {
                document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
                tab.classList.add('active');
                state.filter = tab.dataset.filter;
                renderConversations();
            });
        });

        // New chat
        $('btnNewChat').addEventListener('click', () => el.newChatPanel.classList.add('open'));
        $('closeNewChat').addEventListener('click', () => el.newChatPanel.classList.remove('open'));
        el.searchUsers.addEventListener('input', debounce(e => searchUsers(e.target.value), 300));

        // Contacts
        $('btnContacts').addEventListener('click', () => { el.contactsPanel.classList.add('open'); loadContacts(); });
        $('closeContacts').addEventListener('click', () => el.contactsPanel.classList.remove('open'));

        // Settings
        $('btnSettings').addEventListener('click', () => el.settingsPanel.classList.add('open'));
        $('closeSettings').addEventListener('click', () => el.settingsPanel.classList.remove('open'));

        // New group
        $('btnNewGroup').addEventListener('click', showCreateGroupModal);

        // Theme toggle
        $('btnThemeToggle').addEventListener('click', toggleTheme);
        $('themeToggleRow')?.addEventListener('click', toggleTheme);

        // Sound toggle
        $('soundToggleRow')?.addEventListener('click', () => {
            state.soundEnabled = !state.soundEnabled;
            localStorage.setItem('messenger-sound', state.soundEnabled);
            $('soundSwitch')?.classList.toggle('active', state.soundEnabled);
        });

        // Emoji
        $('btnEmoji').addEventListener('click', () => el.emojiPicker.classList.toggle('show'));

        // Attachment
        $('btnAttachment').addEventListener('click', () => el.fileInput.click());
        el.fileInput.addEventListener('change', e => {
            Array.from(e.target.files).forEach(f => uploadFile(f));
            el.fileInput.value = '';
        });

        // Reply close
        $('closeReply').addEventListener('click', () => {
            state.replyTo = null;
            el.replyBar.classList.add('hidden');
        });

        // Detail panel
        $('btnChatInfo').addEventListener('click', showDetailPanel);
        $('headerInfo').addEventListener('click', showDetailPanel);
        $('closeDetail').addEventListener('click', () => el.detailPanel.classList.remove('open'));

        // Back button (mobile)
        $('btnBackToList').addEventListener('click', () => {
            el.sidebar.classList.remove('hidden');
            showEmptyState();
            state.activeConvo = null;
        });

        // Search messages
        $('btnSearchMessages').addEventListener('click', () => {
            const q = prompt('Search messages:');
            if (q) {
                const results = state.messages.filter(m => m.body && m.body.toLowerCase().includes(q.toLowerCase()));
                if (results.length > 0) scrollToMsg(results[0].id);
                else toast('No messages found');
            }
        });

        // Lightbox
        $('closeLightbox').addEventListener('click', () => el.lightbox.classList.add('hidden'));
        el.lightbox.addEventListener('click', e => { if (e.target === el.lightbox) el.lightbox.classList.add('hidden'); });

        // Close context menu on click outside
        document.addEventListener('click', closeContextMenu);

        // Close emoji picker on click outside
        document.addEventListener('click', e => {
            if (!el.emojiPicker.contains(e.target) && e.target.id !== 'btnEmoji') {
                el.emojiPicker.classList.remove('show');
            }
        });

        // Infinite scroll for messages
        el.messagesArea.addEventListener('scroll', () => {
            if (el.messagesArea.scrollTop < 50 && state.hasMoreMessages && state.messages.length > 0) {
                loadMessages(state.messages[0].id);
            }
        });

        // Responsive
        window.addEventListener('resize', () => {
            state.isMobile = window.innerWidth <= 768;
            if (!state.isMobile) el.sidebar.classList.remove('hidden');
        });

        // Drag and drop
        el.chatPanel.addEventListener('dragover', e => { e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; });
        el.chatPanel.addEventListener('drop', e => {
            e.preventDefault();
            if (!state.activeConvo) return;
            Array.from(e.dataTransfer.files).forEach(f => uploadFile(f));
        });
    }

    function debounce(fn, ms) {
        let timer;
        return function (...args) { clearTimeout(timer); timer = setTimeout(() => fn.apply(this, args), ms); };
    }

    // ========== Init ==========
    function init() {
        applyTheme();
        initEmojiPicker();
        initEventListeners();
        initWebSocket();
        startHeartbeat();
        loadConversations();

        if (CFG.activeConversationId) {
            setTimeout(() => openConversation(CFG.activeConversationId), 500);
        }
    }

    // Public API
    window.Messenger = {
        showMsgMenu: showMsgMenu,
        react: react,
        insertEmoji: insertEmoji,
        startChat: startChat,
        openLightbox: openLightbox,
        scrollToMsg: scrollToMsg,
        doForward: doForward,
        removeAttachment: removeAttachment,
        searchGroupMembers: searchGroupMembers,
        addGroupMember: addGroupMember,
        removeGroupMember: removeGroupMember,
        createGroup: createGroup,
    };

    document.addEventListener('DOMContentLoaded', init);
})();
