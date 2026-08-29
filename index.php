<?php
require_once __DIR__ . '/includes/functions.php';
$user = current_user();
$googleConfigured = GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e(APP_NAME) ?> — Your AI Assistant for Work, Study & Creativity</title>
<meta name="description" content="Chat, solve math, write and debug code, generate images, and analyze files with your own AI assistant.">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="landing-body">

<nav class="navbar navbar-expand-lg landing-navbar sticky-top">
    <div class="container">
        <a class="navbar-brand" href="index.php"><i class="fa-solid fa-brain"></i> <?= e(APP_NAME) ?></a>
        <div class="d-flex gap-2">
            <?php if ($user): ?>
                <a href="chat.php" class="btn btn-primary btn-sm">Open Chat</a>
            <?php else: ?>
                <a href="auth/login.php" class="btn btn-outline-light btn-sm">Login</a>
                <a href="auth/register.php" class="btn btn-primary btn-sm">Get Started</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<header class="hero">
    <div class="container text-center">
        <span class="hero-badge"><i class="fa-solid fa-sparkles"></i> Powered by AI</span>
        <h1 class="hero-title">Your AI Assistant for<br>Work, Study &amp; Creativity</h1>
        <p class="hero-subtitle">Chat naturally, solve complex math step-by-step, write and debug code,
            generate images, and analyze your documents — all in one clean, fast workspace.</p>
        <div class="hero-actions">
            <?php if ($user): ?>
                <a href="chat.php" class="btn btn-primary btn-lg"><i class="fa-solid fa-comment-dots"></i> Start Chatting</a>
            <?php else: ?>
                <a href="auth/register.php" class="btn btn-primary btn-lg"><i class="fa-solid fa-comment-dots"></i> Start Chatting</a>
                <?php if ($googleConfigured): ?>
                <a href="auth/google-login.php" class="btn btn-google btn-lg"><i class="fa-brands fa-google"></i> Continue with Google</a>
                <?php endif; ?>
                <a href="auth/login.php" class="btn btn-outline-light btn-lg">Login</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<section class="features container">
    <div class="row g-4">
        <div class="col-md-4">
            <div class="feature-card">
                <i class="fa-solid fa-comments feature-icon"></i>
                <h3>AI Chat</h3>
                <p>Natural conversations for questions, brainstorming, writing, translation and study help.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="feature-card">
                <i class="fa-solid fa-square-root-variable feature-icon"></i>
                <h3>Mathematics</h3>
                <p>Algebra, calculus, statistics and geometry with clear step-by-step solutions.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="feature-card">
                <i class="fa-solid fa-code feature-icon"></i>
                <h3>Coding</h3>
                <p>Generate, explain, debug and refactor code across a dozen languages.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="feature-card">
                <i class="fa-solid fa-image feature-icon"></i>
                <h3>Image Generation</h3>
                <p>Describe an image in plain words and watch it come to life in seconds.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="feature-card">
                <i class="fa-solid fa-file-lines feature-icon"></i>
                <h3>File Analysis</h3>
                <p>Upload documents, screenshots or photos and ask questions about them.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="feature-card">
                <i class="fa-solid fa-clock-rotate-left feature-icon"></i>
                <h3>Conversation Memory</h3>
                <p>Every chat is saved and searchable so you can pick up right where you left off.</p>
            </div>
        </div>
    </div>
</section>

<footer class="landing-footer">
    <div class="container text-center">
        <p class="mb-0">&copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. Built with PHP, MySQL &amp; Bootstrap.</p>
    </div>
</footer>

</body>
</html>
