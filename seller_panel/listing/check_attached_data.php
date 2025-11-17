<?php
/**
 * Check Attached Goods Data in Database
 */

session_start();
require_once __DIR__ . '/../../config/env_loader.php';

header('Content-Type: text/html; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    die('Please login first');
}

$draft_id = $_SESSION['draft_post_id'] ?? null;
if (!$draft_id) {
    die('No draft_id in session');
}

try {
    $pdo = getDBConnection();
    
    // Get post data
    $stmt = $pdo->prepare("SELECT post_id, attached_goods_exceptions, unattached_goods FROM post WHERE post_id = ? AND user_id = ?");
    $stmt->execute([$draft_id, $_SESSION['user_id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$row) {
        die('Post not found');
    }
    
    echo "<h2>Database Data Check</h2>";
    echo "<p><strong>Post ID:</strong> " . $row['post_id'] . "</p>";
    
    echo "<h3>Unattached Goods (Working):</h3>";
    echo "<pre>" . htmlspecialchars($row['unattached_goods'] ?? 'NULL') . "</pre>";
    
    echo "<h3>Attached Goods Exceptions (Not Working):</h3>";
    echo "<pre>" . htmlspecialchars($row['attached_goods_exceptions'] ?? 'NULL') . "</pre>";
    
    // Pretty print
    echo "<h3>Decoded Data:</h3>";
    
    if (!empty($row['unattached_goods'])) {
        $decoded = json_decode($row['unattached_goods'], true);
        echo "<p><strong>Unattached:</strong> " . count($decoded) . " items</p>";
        echo "<pre>" . print_r($decoded, true) . "</pre>";
    }
    
    if (!empty($row['attached_goods_exceptions'])) {
        $decoded = json_decode($row['attached_goods_exceptions'], true);
        echo "<p><strong>Attached:</strong> " . count($decoded) . " items</p>";
        echo "<pre>" . print_r($decoded, true) . "</pre>";
    } else {
        echo "<p style='color: red;'><strong>Attached Goods Exceptions is EMPTY in database!</strong></p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}
?>







