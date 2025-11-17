<?php
/**
 * ListLeap - Property Listing Step 3
 * Pricing & AI Valuation
 */

session_start();
require_once __DIR__ . '/../../config/env_loader.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: /user/login.php?redirect=' . urlencode('/seller_panel/listing/step3.php'));
    exit;
}

// Check if draft exists
// Check URL parameter first, then session
$draft_id = isset($_GET['draft_id']) ? (int)$_GET['draft_id'] : ($_SESSION['draft_post_id'] ?? null);

// If draft_id from URL, update session
if (isset($_GET['draft_id']) && $_GET['draft_id']) {
    $_SESSION['draft_post_id'] = (int)$_GET['draft_id'];
    $draft_id = (int)$_GET['draft_id'];
}

if (!$draft_id) {
    header('Location: /seller_panel/listing/step1.php');
    exit;
}

try {
    $pdo = getDBConnection();
    
    // Get draft data
    $stmt = $pdo->prepare("SELECT * FROM post WHERE post_id = ? AND user_id = ?");
    $stmt->execute([$draft_id, $_SESSION['user_id']]);
    $draft = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$draft) {
        header('Location: /seller_panel/listing/step1.php');
        exit;
    }
    
} catch (Exception $e) {
    error_log("Step3 error: " . $e->getMessage());
    header('Location: /user/error_page.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Step 3: Pricing - ListLeap</title>
    <link rel="stylesheet" href="css/steps.css">
    <link rel="stylesheet" href="css/step3.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="container">
        <!-- Header -->
        <header class="header">
            <div class="logo">
                <a href="/index.php">
                    <img src="/logo/Transparent (1).png" alt="SimpleClose" width="202" height="59">
                </a>
            </div>
            <div class="header-actions">
                <button class="questions-btn">Have questions?</button>
                <button class="save-exit-btn" id="saveExitBtn">Save & Exit</button>
            </div>
        </header>

        <!-- Progress Bar -->
        <div class="progress-bar">
            <div class="progress-fill" style="width: 60%;"></div>
        </div>

        <!-- Main Content -->
        <main class="main-content">
            <div class="content-wrapper">
                <!-- Step Info -->
                <div class="step-info">
                    <p class="step-label">Step 3</p>
                    <h1 class="step-title">Set your price</h1>
                    <p class="step-description">
                        Enter your desired selling price for the property.
                    </p>
                </div>

                <!-- Pricing Form -->
                <form id="step3Form" class="step-form">
                    <!-- Expected Price -->
                    <div class="form-section">
                        <label class="form-label">Desired Selling Price (CA$)</label>
                        <div class="price-input-wrapper">
                            <span class="currency-symbol">$</span>
                            <input 
                                type="number" 
                                name="price" 
                                id="priceInput"
                                class="price-input"
                                placeholder="0"
                                min="10000"
                                step="1"
                                value="<?= htmlspecialchars($draft['price'] ?? '') ?>"
                                required
                            >
                        </div>
                        <p class="form-help">Minimum price: CA$10,000</p>
                    </div>

                    <!-- Property Expenses (Optional) -->
                    <div class="form-section">
                        <label class="form-label">Property Expenses (Optional)</label>
                        <p class="form-help" style="margin-bottom: 20px;">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="12" y1="16" x2="12" y2="12"></line>
                                <line x1="12" y1="8" x2="12.01" y2="8"></line>
                            </svg>
                            Provide monthly expenses for buyer reference. This information helps buyers understand ongoing costs.
                        </p>

                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label">Property Taxes (Monthly)</label>
                                <div class="price-input-wrapper">
                                    <span class="currency-symbol">$</span>
                                    <input 
                                        type="number" 
                                        name="monthly_taxes" 
                                        class="form-input"
                                        placeholder="0"
                                        min="0"
                                        step="0.01"
                                        value="<?= htmlspecialchars($draft['monthly_taxes'] ?? '') ?>"
                                    >
                                </div>
                            </div>
                            <?php if (($draft['property_type'] ?? '') === 'condo'): ?>
                            <div class="form-group" id="hoa-fees-group">
                                <label class="form-label">HOA/Condo Fees (Monthly)</label>
                                <div class="price-input-wrapper">
                                    <span class="currency-symbol">$</span>
                                    <input 
                                        type="number" 
                                        name="monthly_hoa" 
                                        class="form-input"
                                        placeholder="0"
                                        min="0"
                                        step="0.01"
                                        value="<?= htmlspecialchars($draft['monthly_hoa'] ?? '') ?>"
                                    >
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label">Utilities (Monthly)</label>
                                <div class="price-input-wrapper">
                                    <span class="currency-symbol">$</span>
                                    <input 
                                        type="number" 
                                        name="monthly_utilities" 
                                        class="form-input"
                                        placeholder="0"
                                        min="0"
                                        step="0.01"
                                        value="<?= htmlspecialchars($draft['monthly_utilities'] ?? '') ?>"
                                    >
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Insurance (Monthly)</label>
                                <div class="price-input-wrapper">
                                    <span class="currency-symbol">$</span>
                                    <input 
                                        type="number" 
                                        name="monthly_insurance" 
                                        class="form-input"
                                        placeholder="0"
                                        min="0"
                                        step="0.01"
                                        value="<?= htmlspecialchars($draft['monthly_insurance'] ?? '') ?>"
                                    >
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Hidden field -->
                    <input type="hidden" name="post_id" value="<?= $draft_id ?>">
                </form>
            </div>
        </main>

        <!-- Footer Navigation -->
        <footer class="footer-nav">
            <button type="button" class="btn-secondary" onclick="window.location.href='/seller_panel/listing/step2.php'">
                Back
            </button>
            <button type="submit" form="step3Form" class="btn-primary" id="nextBtn">
                Next
            </button>
        </footer>
    </div>

    <script src="js/step3.js"></script>
</body>
</html>



