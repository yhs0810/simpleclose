<?php
/**
 * ListLeap - Property Listing Step 5
 * Choose Selling Plan (3 Card Design)
 */

session_start();
require_once __DIR__ . '/../../config/env_loader.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: /user/login.php?redirect=' . urlencode('/seller_panel/listing/step5.php'));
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
    
    // Get plans - Order: Pay on Completion, Upfront, Flexi-Pay
    $stmt = $pdo->query("SELECT * FROM plans WHERE is_active = 1 ORDER BY FIELD(plan_type, 'completion', 'upfront', 'flexi')");
    $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Set default plan to 'upfront' if none selected
    if (empty($draft['plan_type'])) {
        $draft['plan_type'] = 'upfront';
    }
    
    // Check if addons tables exist
    $addons = [];
    $selected_addons = [];
    
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'listing_addons'");
        $addonsTableExists = $stmt->rowCount() > 0;
        
        // Debug: Log table existence
        error_log("Step5: listing_addons table exists: " . ($addonsTableExists ? 'YES' : 'NO'));
        
        if ($addonsTableExists) {
            // Get addons
            $stmt = $pdo->query("SELECT * FROM listing_addons WHERE is_active = 1 ORDER BY price DESC");
            $addons = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Debug: Log addons count
            error_log("Step5: Found " . count($addons) . " addons");
            
            // Get selected addons for this post
            $stmt = $pdo->prepare("SELECT addon_code, quantity FROM post_addons WHERE post_id = ?");
            $stmt->execute([$draft_id]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $selected_addons[$row['addon_code']] = $row['quantity'];
            }
        }
    } catch (Exception $e) {
        // Addons tables don't exist yet - continue without addons
        error_log("Step5: Addons error: " . $e->getMessage());
    }
    
} catch (Exception $e) {
    error_log("Step5 error: " . $e->getMessage());
    header('Location: /user/error_page.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Step 5: Choose Plan - ListLeap</title>
    <link rel="stylesheet" href="css/steps.css?v=<?= time() ?>">
    <link rel="stylesheet" href="css/step4.css?v=<?= time() ?>">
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
            <div class="progress-fill" style="width: 83%;"></div>
        </div>

        <!-- Main Content -->
        <main class="main-content">
            <div class="content-wrapper">
                <!-- Step Info -->
                <div class="step-info">
                    <p class="step-label">Step 5</p>
                    <h1 class="step-title">Simple, transparent pricing</h1>
                    <p class="step-description">No hidden fees, no surprises</p>
                </div>

                <!-- Plans Grid (3 Cards) -->
                <form id="step5Form" class="step-form">
                    <div class="plans-grid-three">
                        <?php foreach ($plans as $index => $plan): 
                            $features = json_decode($plan['features'] ?? '[]', true);
                            $is_selected = $draft['plan_type'] === $plan['plan_type'];
                            $is_popular = $plan['plan_type'] === 'upfront';
                        ?>
                        <label class="plan-card-three <?= $is_selected ? 'selected' : '' ?> <?= $is_popular ? 'popular' : '' ?>" data-plan="<?= $plan['plan_type'] ?>">
                            <?php if ($is_popular): ?>
                                <div class="popular-badge">Smart Seller's Choice</div>
                            <?php endif; ?>
                            
                            <input 
                                type="radio" 
                                name="plan_type" 
                                value="<?= $plan['plan_type'] ?>" 
                                <?= $is_selected ? 'checked' : '' ?>
                                required
                            >
                            
                            <div class="card-content">
                                <h3 class="plan-name"><?= htmlspecialchars($plan['plan_name']) ?></h3>
                                
                                <?php if ($plan['plan_type'] !== 'upfront'): ?>
                                    <div class="plan-tagline">
                                        <?php if ($plan['plan_type'] === 'flexi'): ?>
                                            💬 "Great if you want flexibility — you only pay for what you use."
                                        <?php else: ?>
                                            💬 "Zero upfront cost. Start listing today — pay only when your home sells."
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="plan-tagline">
                                        💬 "Everything you'd normally pay a full-service agent $18,000+ for — included in one fixed price."
                                    </div>
                                <?php endif; ?>
                                
                                <div class="plan-pricing">
                                    <?php if ($plan['upfront_fee'] > 0): ?>
                                        <span class="price-main">C$<?= number_format($plan['upfront_fee'], 0) ?></span>
                                        <?php if ($plan['percentage_fee'] > 0): ?>
                                            <span class="price-sub">+ <?= $plan['percentage_fee'] ?>% at closing</span>
                                        <?php else: ?>
                                            <span class="price-sub">one-time</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="price-main"><?= $plan['percentage_fee'] ?>%</span>
                                        <span class="price-sub">at closing</span>
                                    <?php endif; ?>
                                </div>
                                
                                <p class="plan-description"><?= htmlspecialchars($plan['description']) ?></p>
                                
                                <div class="plan-features">
                                    <ul>
                                        <?php foreach ($features as $feature): ?>
                                            <li>✓ <?= htmlspecialchars($feature) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                                
                                <button type="button" class="plan-select-button">
                                    <?php if ($plan['plan_type'] === 'completion'): ?>
                                        <?= $is_selected ? 'Selected' : 'Start for Free' ?>
                                    <?php else: ?>
                                        <?= $is_selected ? 'Selected' : 'Get Started' ?>
                                    <?php endif; ?>
                                </button>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>

                    <!-- Add-ons Section -->
                    <div class="addons-section" id="addonsSection" style="display: none;">
                        <div class="addons-header">
                            <h2>Optional Add-ons</h2>
                            <p>Customize your plan with additional services</p>
                        </div>
                        
                        <?php if (empty($addons)): ?>
                            <!-- No addons available message -->
                            <div class="no-addons-message">
                                <div class="message-icon">ℹ️</div>
                                <h3>Add-ons Coming Soon</h3>
                                <p>Additional services will be available after setup. You can proceed with the base plan for now.</p>
                                <?php if (defined('WP_DEBUG') || isset($_GET['debug'])): ?>
                                    <p style="font-size: 12px; color: #999; margin-top: 20px;">
                                        Debug: Addons count = <?= count($addons) ?> | 
                                        Check error log for details
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <?php 
                            // Group addons by category
                            $categories = [
                                'showing' => ['title' => '🏠 Showing & Support Services', 'addons' => [], 'align' => 'left'],
                                'media' => ['title' => '📸 Media & Marketing Services', 'addons' => [], 'align' => 'center'],
                                'access' => ['title' => '🔑 Access & Utilities', 'addons' => [], 'align' => 'right']
                            ];
                            
                            foreach ($addons as $addon) {
                                $code = $addon['addon_code'];
                                if (in_array($code, ['showing_5bundle', 'full_assist_60d', 'negotiation_only'])) {
                                    $categories['showing']['addons'][] = $addon;
                                } elseif (in_array($code, ['professional_photo', 'virtual_tour_3d', 'drone_video', 'home_staging'])) {
                                    $categories['media']['addons'][] = $addon;
                                } else {
                                    $categories['access']['addons'][] = $addon;
                                }
                            }
                            
                            foreach ($categories as $key => $category):
                                if (empty($category['addons'])) continue;
                            ?>
                            <div class="addon-category addon-category-<?= $key ?>" data-align="<?= $category['align'] ?>">
                                <h3 class="category-title"><?= $category['title'] ?></h3>
                                <div class="addons-grid">
                                    <?php foreach ($category['addons'] as $addon): 
                                        $applicable_plans = json_decode($addon['applicable_plans'] ?? '[]', true);
                                        $is_addon_selected = isset($selected_addons[$addon['addon_code']]);
                                    ?>
                                    <div class="addon-card" data-addon="<?= $addon['addon_code'] ?>" data-plans='<?= htmlspecialchars(json_encode($applicable_plans)) ?>'>
                                        <div class="addon-checkbox">
                                            <input 
                                                type="checkbox" 
                                                name="addons[]" 
                                                value="<?= $addon['addon_code'] ?>" 
                                                id="addon_<?= $addon['addon_code'] ?>"
                                                <?= $is_addon_selected ? 'checked' : '' ?>
                                            >
                                            <label for="addon_<?= $addon['addon_code'] ?>"></label>
                                        </div>
                                        
                                        <div class="addon-info">
                                            <h4><?= htmlspecialchars($addon['addon_name']) ?></h4>
                                            <p><?= htmlspecialchars($addon['description']) ?></p>
                                        </div>
                                        
                                        <div class="addon-price">
                                            <span class="price">C$<?= number_format($addon['price'], 0) ?></span>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            
                            <div class="addons-total" id="addonsTotal">
                                <span>Total Add-ons:</span>
                                <span class="total-price" id="totalAddonsPrice">C$0</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Disclaimer -->
                    <div class="pricing-disclaimer">
                        <p>Prices before applicable taxes (GST/HST; QST in Québec). Deposits and sale proceeds are handled by your lawyer/notary or brokerage trust—ListLeap never holds client funds.</p>
                    </div>

                    <!-- Hidden fields -->
                    <input type="hidden" name="post_id" value="<?= $draft_id ?>">
                </form>
            </div>
        </main>

        <!-- Footer Navigation -->
        <footer class="footer-nav">
            <button type="button" class="btn-secondary" onclick="window.location.href='step4.php?draft_id=<?= $draft_id ?>'">
                Back
            </button>
            <div class="total-price-simple" id="totalPriceDisplay">
                <span class="total-label">Total:</span>
                <span class="total-amount" id="totalAmount">C$0</span>
            </div>
            <button type="submit" form="step5Form" class="btn-primary" id="nextBtn">
                Next
            </button>
        </footer>
    </div>

    <script src="js/step5.js?v=<?= time() ?>"></script>
</body>
</html>
