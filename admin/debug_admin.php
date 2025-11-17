<?php
/**
 * Debug script for admin panel user loading issues
 */

require_once '../session/session_helper.php';
require_once '../config/env_loader.php';

// Get user info from session with validation
$user_info;
$username = $user_info['username'] ?? '';
$user_type = $user_info['user_type'] ?? '';
$user_id = $user_info['user_id'] ?? null;

echo "<h1>Debug Admin Panel - User Loading Issues</h1>";

// Check if user is admin
if ($user_type !== 'admin') {
    die("Access denied. User type: " . htmlspecialchars($user_type));
}

try {
    $pdo = getDBConnection();
    
    echo "<h2>Database Connection: ✅ Success</h2>";
    
    // Check if user table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'user'");
    $userTableExists = $stmt->rowCount() > 0;
    echo "<p>User table exists: " . ($userTableExists ? "✅ Yes" : "❌ No") . "</p>";
    
    // Check user count
    if ($userTableExists) {
        $stmt = $pdo->query("SELECT COUNT(*) as user_count FROM user");
        $count = $stmt->fetch();
        echo "<p>Total users in database: <strong>" . $count['user_count'] . "</strong></p>";
        
        // Show all users
        $stmt = $pdo->query("SELECT user_id, user_name, created_at FROM user ORDER BY created_at DESC");
        $allUsers = $stmt->fetchAll();
        
        echo "<h3>All Users:</h3>";
        if (empty($allUsers)) {
            echo "<p>❌ No users found in database!</p>";
        } else {
            echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>";
            echo "<tr><th>User ID</th><th>Username</th><th>Created At</th><th>Posts Count</th></tr>";
            
            foreach ($allUsers as $user) {
                // Get post count for this user
                $stmt = $pdo->prepare("SELECT COUNT(*) as post_count FROM post WHERE user_id = :user_id");
                $stmt->execute([':user_id' => $user['user_id']]);
                $postCount = $stmt->fetch();
                
                echo "<tr>";
                echo "<td>" . $user['user_id'] . "</td>";
                echo "<td>" . htmlspecialchars($user['user_name']) . "</td>";
                echo "<td>" . $user['created_at'] . "</td>";
                echo "<td>" . $postCount['post_count'] . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        }
    }
    
    // Check blocked_users table
    $stmt = $pdo->query("SHOW TABLES LIKE 'blocked_users'");
    $blockedTableExists = $stmt->rowCount() > 0;
    echo "<p>Blocked users table exists: " . ($blockedTableExists ? "✅ Yes" : "❌ No") . "</p>";
    
    if ($blockedTableExists) {
        $stmt = $pdo->query("SELECT COUNT(*) as blocked_count FROM blocked_users");
        $blockedCount = $stmt->fetch();
        echo "<p>Blocked users count: <strong>" . $blockedCount['blocked_count'] . "</strong></p>";
        
        if ($blockedCount['blocked_count'] > 0) {
            $stmt = $pdo->query("SELECT * FROM blocked_users");
            $blockedUsers = $stmt->fetchAll();
            echo "<h3>Blocked Users:</h3>";
            echo "<pre>" . print_r($blockedUsers, true) . "</pre>";
        }
    }
    
    // Test the exact query from admin panel
    echo "<h3>Testing Admin Panel User Query:</h3>";
    try {
        $stmt = $pdo->prepare("
            SELECT u.*, 
                   COUNT(p.post_id) as post_count,
                   COALESCE(b.blocked_at, '') as blocked_status
            FROM user u 
            LEFT JOIN post p ON u.user_id = p.user_id
            LEFT JOIN blocked_users b ON u.user_id = b.user_id
            GROUP BY u.user_id
            ORDER BY u.created_at DESC
        ");
        $stmt->execute();
        $testUsers = $stmt->fetchAll();
        
        echo "<p>Query executed successfully ✅</p>";
        echo "<p>Result count: " . count($testUsers) . "</p>";
        
        if (empty($testUsers)) {
            echo "<p style='color: red;'>❌ Query returned no results!</p>";
            
            // Try simplified query
            echo "<h4>Trying simplified query:</h4>";
            $stmt = $pdo->query("SELECT * FROM user ORDER BY created_at DESC");
            $simpleUsers = $stmt->fetchAll();
            echo "<p>Simple query result count: " . count($simpleUsers) . "</p>";
        } else {
            echo "<h4>Query Results:</h4>";
            echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>";
            echo "<tr><th>User ID</th><th>Username</th><th>Post Count</th><th>Blocked Status</th><th>Created At</th></tr>";
            
            foreach ($testUsers as $user) {
                echo "<tr>";
                echo "<td>" . $user['user_id'] . "</td>";
                echo "<td>" . htmlspecialchars($user['user_name']) . "</td>";
                echo "<td>" . $user['post_count'] . "</td>";
                echo "<td>" . ($user['blocked_status'] ? 'Blocked: ' . $user['blocked_status'] : 'Active') . "</td>";
                echo "<td>" . $user['created_at'] . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        }
        
    } catch (Exception $e) {
        echo "<p style='color: red;'>❌ Query failed: " . htmlspecialchars($e->getMessage()) . "</p>";
        
        // Try step by step
        echo "<h4>Trying step by step:</h4>";
        
        // Step 1: Just users
        try {
            $stmt = $pdo->query("SELECT * FROM user");
            $users = $stmt->fetchAll();
            echo "<p>Step 1 - Users: " . count($users) . " found ✅</p>";
        } catch (Exception $e) {
            echo "<p style='color: red;'>Step 1 failed: " . htmlspecialchars($e->getMessage()) . "</p>";
        }
        
        // Step 2: Users with post count
        try {
            $stmt = $pdo->query("SELECT u.*, COUNT(p.post_id) as post_count FROM user u LEFT JOIN post p ON u.user_id = p.user_id GROUP BY u.user_id");
            $usersWithPosts = $stmt->fetchAll();
            echo "<p>Step 2 - Users with posts: " . count($usersWithPosts) . " found ✅</p>";
        } catch (Exception $e) {
            echo "<p style='color: red;'>Step 2 failed: " . htmlspecialchars($e->getMessage()) . "</p>";
        }
    }
    
    // Check current admin session
    echo "<h3>Current Admin Session:</h3>";
    echo "<p>User ID: " . ($user_id ?? 'null') . "</p>";
    echo "<p>Username: " . htmlspecialchars($username) . "</p>";
    echo "<p>User Type: " . htmlspecialchars($user_type) . "</p>";
    echo "<p>Session Data: " . print_r($_SESSION ?? [], true) . "</p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Database error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<hr>";
echo "<p><a href='admin_panel.php'>← Back to Admin Panel</a></p>";
echo "<p><a href='login.php'>← Back to Login</a></p>";
?>
