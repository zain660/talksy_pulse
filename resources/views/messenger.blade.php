<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Talksy Pulse</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.4/dist/tailwind.min.css" rel="stylesheet">
    <link href="{{ asset('vendor/messenger/css/messenger.css') }}" rel="stylesheet">
    <script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/laravel-echo@1.16.1/dist/echo.iife.js"></script>
</head>
<body>
    <div class="messenger-app" id="messengerApp">
        <!-- === SIDEBAR === -->
        <aside class="sidebar" id="sidebar">
            <!-- Sidebar Header -->
            <div class="sidebar-header">
                <img src="{{ $user->avatar_url ?? 'https://ui-avatars.com/api/?name='.urlencode($user->name).'&background=0D9488&color=fff' }}" alt="Avatar" class="user-avatar" id="btnProfile" title="Profile">
                <div class="sidebar-actions">
                    <button id="btnNewChat" title="New chat">💬</button>
                    <button id="btnContacts" title="Contacts">👥</button>
                    <button id="btnNewGroup" title="New group">➕</button>
                    <button id="btnThemeToggle" title="Toggle theme">🌙</button>
                    <button id="btnSettings" title="Settings">⚙️</button>
                </div>
            </div>

            <!-- Search -->
            <div class="search-box">
                <span class="search-icon">🔍</span>
                <input type="text" id="searchConversations" placeholder="Search or start new chat" autocomplete="off">
            </div>

            <!-- Filter Tabs -->
            <div class="filter-tabs">
                <button class="filter-tab active" data-filter="all">All</button>
                <button class="filter-tab" data-filter="unread">Unread</button>
                <button class="filter-tab" data-filter="groups">Groups</button>
                <button class="filter-tab" data-filter="pinned">Pinned</button>
            </div>

            <!-- Chat List -->
            <div class="chat-list" id="chatList">
                <!-- Skeleton loading -->
                <div class="chat-item" id="chatListSkeleton">
                    <div class="skeleton skeleton-avatar"></div>
                    <div class="chat-info" style="flex:1">
                        <div class="skeleton skeleton-text" style="width:70%"></div>
                        <div class="skeleton skeleton-text short"></div>
                    </div>
                </div>
            </div>

            <!-- New Chat Panel (slides in) -->
            <div class="new-chat-panel" id="newChatPanel">
                <div class="panel-header">
                    <button class="panel-back" id="closeNewChat">←</button>
                    <h3>New Chat</h3>
                </div>
                <div class="search-box">
                    <span class="search-icon">🔍</span>
                    <input type="text" id="searchUsers" placeholder="Search users..." autocomplete="off">
                </div>
                <div class="chat-list" id="userSearchResults"></div>
            </div>

            <!-- Contacts Panel -->
            <div class="contacts-panel" id="contactsPanel">
                <div class="panel-header">
                    <button class="panel-back" id="closeContacts">←</button>
                    <h3>Contacts</h3>
                </div>
                <div class="search-box">
                    <span class="search-icon">🔍</span>
                    <input type="text" id="searchContactsList" placeholder="Search contacts..." autocomplete="off">
                </div>
                <div class="chat-list" id="contactsList"></div>
            </div>

            <!-- Settings Panel -->
            <div class="settings-panel" id="settingsPanel">
                <div class="panel-header">
                    <button class="panel-back" id="closeSettings">←</button>
                    <h3>Settings</h3>
                </div>
                <div style="padding:20px; overflow-y:auto; flex:1;">
                    <div class="detail-profile">
                        <img src="{{ $user->avatar_url ?? 'https://ui-avatars.com/api/?name='.urlencode($user->name).'&background=0D9488&color=fff' }}" class="detail-avatar" id="settingsAvatar">
                        <div class="detail-name">{{ $user->name }}</div>
                        <div class="detail-status">{{ $user->about ?? 'Hey there! I am using Messenger' }}</div>
                    </div>
                    <div class="theme-toggle" id="themeToggleRow">
                        <span style="font-size:14px;color:var(--text-primary)">🌙 Dark Mode</span>
                        <div class="toggle-switch active" id="themeSwitch"></div>
                    </div>
                    <div style="padding:14px 20px;">
                        <label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:6px">Notification Sound</label>
                        <div class="theme-toggle" id="soundToggleRow" style="padding:0">
                            <span style="font-size:14px;color:var(--text-primary)">🔔 Enable sounds</span>
                            <div class="toggle-switch active" id="soundSwitch"></div>
                        </div>
                    </div>
                </div>
            </div>
        </aside>

        <!-- === CHAT PANEL === -->
        <main class="chat-panel" id="chatPanel">
            <!-- Empty State -->
            <div class="empty-state" id="emptyState">
                <div class="empty-icon">💬</div>
                <h2>Talksy Pulse</h2>
                <p>Send and receive messages in real-time. Select a conversation or start a new one to begin chatting.</p>
            </div>

            <!-- Chat Header -->
            <div class="chat-header hidden" id="chatHeader">
                <button class="icon-btn back-btn" id="btnBackToList">←</button>
                <img src="" alt="Avatar" class="avatar" id="chatAvatar">
                <div class="header-info" id="headerInfo">
                    <div class="header-name" id="chatName">Chat Name</div>
                    <div class="header-status" id="chatStatus">tap for info</div>
                </div>
                <div class="header-actions">
                    <button class="icon-btn" id="btnSearchMessages" title="Search">🔍</button>
                    <button class="icon-btn" id="btnChatInfo" title="Info">ℹ️</button>
                    <button class="icon-btn" id="btnChatMenu" title="Menu">⋮</button>
                </div>
            </div>

            <!-- Messages Scroll Area -->
            <div class="messages-area hidden" id="messagesArea">
                <div id="messagesContainer"></div>
                <div class="typing-indicator hidden" id="typingIndicator">
                    <div class="typing-dots"><span></span><span></span><span></span></div>
                    <span id="typingText">Someone is typing...</span>
                </div>
            </div>

            <!-- Input Area -->
            <div class="input-area hidden" id="inputArea">
                <!-- Reply Bar -->
                <div class="reply-bar hidden" id="replyBar">
                    <div class="reply-bar-content">
                        <div class="reply-bar-name" id="replyBarName"></div>
                        <div class="reply-bar-text" id="replyBarText"></div>
                    </div>
                    <button class="close-reply" id="closeReply">✕</button>
                </div>
                <!-- Attachment Preview -->
                <div class="attachment-preview-bar hidden" id="attachmentPreviewBar"></div>
                <!-- Emoji Picker -->
                <div class="emoji-picker-panel" id="emojiPicker">
                    <div class="emoji-categories" id="emojiCategories"></div>
                    <div class="emoji-search">
                        <input type="text" id="emojiSearch" placeholder="Search emoji..." autocomplete="off">
                    </div>
                    <div class="emoji-grid" id="emojiGrid"></div>
                </div>
                <div class="input-wrapper">
                    <button id="btnEmoji" title="Emoji">😊</button>
                    <button id="btnAttachment" title="Attach file">📎</button>
                    <textarea id="messageInput" placeholder="Type a message" rows="1"></textarea>
                </div>
                <button class="send-btn" id="btnSend" title="Send message">➤</button>
                <input type="file" id="fileInput" multiple hidden accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.zip,.rar">
            </div>
        </main>

        <!-- === DETAIL PANEL === -->
        <aside class="detail-panel" id="detailPanel">
            <div class="detail-header">
                <button class="icon-btn" id="closeDetail">✕</button>
                <h3 id="detailTitle">Contact Info</h3>
            </div>
            <div class="detail-content" id="detailContent"></div>
        </aside>
    </div>

    <!-- Modals Container -->
    <div id="modalsContainer"></div>
    <!-- Toast Container -->
    <div class="toast-container" id="toastContainer"></div>
    <!-- Lightbox -->
    <div class="lightbox hidden" id="lightbox">
        <img src="" id="lightboxImg">
        <button class="close-lightbox" id="closeLightbox">✕</button>
    </div>

    <script>
        window.MessengerConfig = {
            userId: {{ $user->id }},
            userName: @json($user->name),
            userAvatar: @json($user->avatar_url ?? 'https://ui-avatars.com/api/?name='.urlencode($user->name).'&background=0D9488&color=fff'),
            apiBase: '/api/{{ config("messenger.route_prefix", "messenger") }}',
            csrfToken: '{{ csrf_token() }}',
            activeConversationId: {{ isset($conversation) ? $conversation : 'null' }},
        };
    </script>
    <script src="{{ asset('vendor/messenger/js/messenger.js') }}"></script>
</body>
</html>
