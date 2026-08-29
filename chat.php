<?php
require_once __DIR__ . '/includes/functions.php';
$user = require_login();
$activeConversationId = isset($_GET['c']) ? (int) $_GET['c'] : 0;
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
<title><?= e(APP_NAME) ?> — Chat</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/styles/github-dark.min.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="app-body">

<div class="app-shell">

    <!-- Mobile top bar -->
    <div class="mobile-topbar d-lg-none">
        <button class="icon-btn" id="mobileSidebarToggle" aria-label="Open menu"><i class="fa-solid fa-bars"></i></button>
        <span class="mobile-title"><i class="fa-solid fa-brain"></i> <?= e(APP_NAME) ?></span>
        <button class="icon-btn" id="mobileNewChatBtn" aria-label="New chat"><i class="fa-solid fa-plus"></i></button>
    </div>

    <div class="sidebar-overlay d-lg-none" id="sidebarOverlay"></div>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <a href="index.php" class="sidebar-logo"><i class="fa-solid fa-brain"></i> <span><?= e(APP_NAME) ?></span></a>
            <button class="icon-btn d-lg-none" id="closeSidebarBtn" aria-label="Close menu"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <button class="new-chat-btn" id="newChatBtn"><i class="fa-solid fa-plus"></i> New Chat</button>

        <div class="sidebar-search">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" id="searchConversations" placeholder="Search chats...">
        </div>

        <div class="quick-actions">
            <button class="quick-action-btn" data-prompt-mode="math"><i class="fa-solid fa-square-root-variable"></i> Math</button>
            <button class="quick-action-btn" data-prompt-mode="code"><i class="fa-solid fa-code"></i> Code</button>
            <button class="quick-action-btn" id="imageGenBtn"><i class="fa-solid fa-image"></i> Image</button>
        </div>

        <nav class="conversation-list" id="conversationList" aria-label="Conversation history">
            <div class="text-center text-muted small py-4" id="conversationsLoading">Loading conversations...</div>
        </nav>

        <div class="sidebar-footer">
            <div class="user-menu" id="userMenuToggle">
                <img src="<?= $user['avatar'] ? e($user['avatar']) : 'assets/images/default-avatar.svg' ?>" class="user-avatar" alt="">
                <div class="user-info">
                    <div class="user-name"><?= e($user['name']) ?></div>
                    <div class="user-email"><?= e($user['email']) ?></div>
                </div>
                <i class="fa-solid fa-ellipsis-vertical"></i>
            </div>
            <div class="user-dropdown" id="userDropdown">
                <a href="settings.php"><i class="fa-solid fa-gear"></i> Settings</a>
                <?php if ((int) $user['is_admin'] === 1): ?>
                <a href="admin/index.php"><i class="fa-solid fa-shield-halved"></i> Admin Panel</a>
                <?php endif; ?>
                <button id="themeToggleBtn"><i class="fa-solid fa-circle-half-stroke"></i> Toggle theme</button>
                <a href="auth/logout.php" class="text-danger"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
            </div>
        </div>
    </aside>

    <!-- Main chat area -->
    <main class="chat-main">
        <div class="chat-header d-none d-lg-flex">
            <span id="currentConversationTitle">New conversation</span>
            <div class="chat-header-actions">
                <button class="icon-btn" id="renameBtn" title="Rename conversation"><i class="fa-solid fa-pen"></i></button>
                <button class="icon-btn" id="deleteConvBtn" title="Delete conversation"><i class="fa-solid fa-trash"></i></button>
            </div>
        </div>

        <div class="chat-messages" id="chatMessages">
            <div class="empty-state" id="emptyState">
                <i class="fa-solid fa-brain empty-icon"></i>
                <h2>How can I help you today?</h2>
                <div class="suggestion-grid">
                    <button class="suggestion-card" data-suggestion="Explain quantum computing in simple terms">
                        <i class="fa-solid fa-lightbulb"></i> Explain quantum computing simply
                    </button>
                    <button class="suggestion-card" data-suggestion="Solve: 2x^2 + 5x - 3 = 0, show all steps">
                        <i class="fa-solid fa-square-root-variable"></i> Solve a quadratic equation
                    </button>
                    <button class="suggestion-card" data-suggestion="Write a Python function to reverse a linked list">
                        <i class="fa-solid fa-code"></i> Write a Python function
                    </button>
                    <button class="suggestion-card" data-suggestion="Give me a 5-day study plan for learning JavaScript">
                        <i class="fa-solid fa-book"></i> Create a study plan
                    </button>
                </div>
            </div>
        </div>

        <div class="typing-indicator d-none" id="typingIndicator">
            <span class="typing-dots"><span></span><span></span><span></span></span> AI is thinking...
        </div>

        <div class="chat-input-area">
            <div id="attachmentPreview" class="attachment-preview d-none"></div>
            <div class="chat-input-wrapper">
                <button class="icon-btn" id="attachBtn" title="Attach file"><i class="fa-solid fa-paperclip"></i></button>
                <input type="file" id="fileInput" hidden accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.csv,.docx">
                <textarea id="chatInput" placeholder="Message AI Assistant..." rows="1"></textarea>
                <button class="icon-btn" id="imageModeBtn" title="Generate image"><i class="fa-solid fa-image"></i></button>
                <button class="send-btn" id="sendBtn" title="Send message"><i class="fa-solid fa-paper-plane"></i></button>
                <button class="stop-btn d-none" id="stopBtn" title="Stop generating"><i class="fa-solid fa-stop"></i></button>
            </div>
            <p class="input-hint">Enter to send • Shift+Enter for new line</p>
        </div>
    </main>
</div>

<!-- Rename modal -->
<div class="modal fade" id="renameModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Rename conversation</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="text" class="form-control" id="renameInput" maxlength="100">
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" id="confirmRenameBtn">Save</button>
            </div>
        </div>
    </div>
</div>

<!-- Image generation modal -->
<div class="modal fade" id="imageGenModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-image"></i> Generate an image</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label">Describe the image you want</label>
                <textarea class="form-control" id="imagePromptInput" rows="3" placeholder="A futuristic city at night, neon lights, cinematic..."></textarea>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" id="confirmImageGenBtn">
                    <span class="btn-text">Generate</span>
                    <span class="spinner-border spinner-border-sm d-none"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    window.APP_CONFIG = {
        appUrl: <?= json_encode(APP_URL) ?>,
        csrfToken: <?= json_encode(csrf_token()) ?>,
        activeConversationId: <?= json_encode($activeConversationId ?: null) ?>,
        userTheme: <?= json_encode($user['theme_preference'] ?? 'dark') ?>,
    };
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/marked/12.0.2/marked.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/highlight.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/dompurify/3.1.5/purify.min.js"></script>
<script>
    window.MathJax = {
        tex: { inlineMath: [['$', '$'], ['\\(', '\\)']], displayMath: [['$$', '$$'], ['\\[', '\\]']] },
        options: { skipHtmlTags: ['script', 'noscript', 'style', 'textarea', 'pre', 'code'] }
    };
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/mathjax/3.2.2/es5/tex-mml-chtml.min.js" id="MathJax-script" async></script>
<script src="assets/js/theme.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
