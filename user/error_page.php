<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Page Not Found - Listleap</title>
    <link rel="stylesheet" href="../css/index.css">
    <link rel="stylesheet" href="css/view_lists.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
    <header class="topbar">
        <div class="container topbar__row">
            <a class="brand" href="../index.php">
                <img src="../logo/Transparent (1).png" alt="ListLeap" class="brand__logo" width="202" height="59"/>
            </a>
        </div>
    </header>

    <main class="view-lists-main">
        <div class="view-lists-container">
            <div class="error-section">
                <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="color: #dc2626; margin: 0 auto 24px;">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                </svg>
                <h2><?= isset($error_message) ? htmlspecialchars($error_message) : 'Page not found' ?></h2>
                <p>The property you're looking for doesn't exist or has been removed.</p>
                <a href="view_lists.php" class="btn-back">← Back to Properties</a>
            </div>
        </div>
    </main>

    <footer class="footer-light">
        <div class="container foot__bottom">
            <span>© 2025 ListLeap. All rights reserved.</span>
        </div>
    </footer>
</body>
</html>



