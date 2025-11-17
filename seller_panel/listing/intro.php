<?php
/**
 * ListLeap - Property Listing Onboarding (Airbnb Style)
 * Step 0: Introduction page
 */

session_start();
require_once __DIR__ . '/../../config/env_loader.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: /user/login.php?redirect=' . urlencode('/seller_panel/listing/intro.php'));
    exit;
}

// Check if user has verified phone (required for listing)
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT phone_verified FROM user WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user || !$user['phone_verified']) {
        header('Location: /user/verification/profile_verification.php?required=phone');
        exit;
    }
} catch (Exception $e) {
    error_log("Intro page error: " . $e->getMessage());
    header('Location: /user/error_page.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>List Your Property - ListLeap</title>
    <link rel="stylesheet" href="css/intro.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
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
            <button class="exit-btn" onclick="window.location.href='/seller_panel/my_lists.php'">
                Exit
            </button>
        </header>

        <!-- Main Content -->
        <main class="main-content">
            <!-- Left Side - Title -->
            <div class="left-section">
                <h1 class="main-title">
                    Listing your property<br>
                    on ListLeap is<br>
                    easy
                </h1>
            </div>

            <!-- Right Side - Steps -->
            <div class="right-section">
                <div class="step-card">
                    <div class="step-number">1</div>
                    <div class="step-content">
                        <h2 class="step-title">Enter property information</h2>
                        <p class="step-description">
                            Tell us the location, size, number of rooms, and other basic information.
                        </p>
                    </div>
                    <div class="step-icon">
                        <img src="/icon/bedroom.jpg" alt="Property" class="icon-img">
                    </div>
                </div>

                <div class="step-card">
                    <div class="step-number">2</div>
                    <div class="step-content">
                        <h2 class="step-title">Highlight attractive features</h2>
                        <p class="step-description">
                            Add 5 or more photos, title and description to make your property stand out.
                        </p>
                    </div>
                    <div class="step-icon">
                        <svg class="icon-svg" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M21 19V5c0-1.1-.9-2-2-2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2zM8.5 13.5l2.5 3.01L14.5 12l4.5 6H5l3.5-4.5z" fill="currentColor"/>
                        </svg>
                    </div>
                </div>

                <div class="step-card">
                    <div class="step-number">3</div>
                    <div class="step-content">
                        <h2 class="step-title">Choose Plan & Publish</h2>
                        <p class="step-description">
                            Set your expected price, choose one of the 3 selling plans, and publish your listing.
                        </p>
                    </div>
                    <div class="step-icon">
                        <svg class="icon-svg" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M9 11H7v2h2v-2zm4 0h-2v2h2v-2zm4 0h-2v2h2v-2zm2-7h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V9h14v11z" fill="currentColor"/>
                        </svg>
                    </div>
                </div>

                <!-- Get Started Button -->
                <button class="get-started-btn" onclick="startNewListing()">
                    Get Started
                </button>
            </div>
        </main>
    </div>

    <script src="js/intro.js"></script>
    <script>
        // Clear localStorage when starting a new listing
        function startNewListing() {
            try {
                // Get user_id from session (we'll need to pass it or get it from step1.php)
                // For now, clear all localStorage keys that start with step1_ for this user
                const keysToRemove = [];
                for (let i = 0; i < localStorage.length; i++) {
                    const key = localStorage.key(i);
                    if (key && (key.startsWith('step1_form_data_') || 
                                key.startsWith('step1_parking_data_') || 
                                key.startsWith('step1_manufactured_home_data_'))) {
                        keysToRemove.push(key);
                    }
                }
                keysToRemove.forEach(key => localStorage.removeItem(key));
                console.log('Cleared localStorage for new listing');
            } catch (e) {
                console.error('Error clearing localStorage:', e);
            }
            // Redirect to step1.php with new=1 parameter
            window.location.href = 'step1.php?new=1';
        }
    </script>
</body>
</html>



