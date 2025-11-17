<?php
/**
 * Lawyer Environment Loader
 * Use the main env_loader.php to avoid duplicate code
 */

// Load the main environment loader
require_once __DIR__ . '/../config/env_loader.php';

// Create PDO instance for backward compatibility
try {
    $pdo = getDBConnection();
} catch (Exception $e) {
    // Log error but don't display to user for security
    error_log("Lawyer DB Connection Error: " . $e->getMessage());
    // Re-throw for proper error handling
    throw $e;
}
?>

