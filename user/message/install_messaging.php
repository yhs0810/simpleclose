<?php
/**
 * Messaging System Installer
 * Run this file ONCE to create messaging tables
 * Access: http://localhost/project/user/install_messaging.php
 */

require_once '../../config/env_loader.php';

// Prevent running this file multiple times accidentally
$confirm = isset($_GET['confirm']) && $_GET['confirm'] === 'yes';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Install Messaging System - ListLeap</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .container {
            background: white;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            max-width: 600px;
            width: 100%;
            padding: 40px;
        }
        
        .header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .header h1 {
            color: #333;
            font-size: 28px;
            margin-bottom: 10px;
        }
        
        .header p {
            color: #666;
            font-size: 14px;
        }
        
        .status {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .status.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .status.warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .status.info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 30px;
            background: #667eea;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            text-align: center;
            border: none;
            cursor: pointer;
            font-size: 16px;
            transition: all 0.3s;
            width: 100%;
        }
        
        .btn:hover {
            background: #5568d3;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .btn-secondary {
            background: #6c757d;
            margin-top: 10px;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
        }
        
        .sql-preview {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin: 20px 0;
            font-family: 'Courier New', monospace;
            font-size: 12px;
            max-height: 300px;
            overflow-y: auto;
            color: #333;
        }
        
        .step {
            margin: 20px 0;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #667eea;
        }
        
        .step h3 {
            color: #333;
            margin-bottom: 10px;
            font-size: 18px;
        }
        
        .step p {
            color: #666;
            line-height: 1.6;
        }
        
        ul {
            margin: 15px 0;
            padding-left: 20px;
        }
        
        li {
            margin: 5px 0;
            color: #666;
        }
        
        code {
            background: #f8f9fa;
            padding: 2px 6px;
            border-radius: 4px;
            font-family: 'Courier New', monospace;
            color: #e83e8c;
        }
        
        .loader {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📬 Messaging System Installer</h1>
            <p>Create database tables for the messaging feature</p>
        </div>
        
        <?php
        if (!$confirm) {
            // Show installation prompt
            ?>
            <div class="status info">
                <strong>⚠️ Before you start:</strong>
                <ul style="margin-top: 10px;">
                    <li>This will create 2 new tables: <code>conversations</code> and <code>messages</code></li>
                    <li>It will also add a <code>parking</code> column to the <code>post</code> table if it doesn't exist</li>
                    <li>This is safe to run multiple times (it won't duplicate tables)</li>
                    <li>Your existing data will NOT be affected</li>
                </ul>
            </div>
            
            <div class="step">
                <h3>What will be created:</h3>
                <p><strong>1. conversations</strong> - Stores conversation threads between buyers and sellers</p>
                <p><strong>2. messages</strong> - Stores individual messages in conversations</p>
                <p><strong>3. parking column</strong> - Adds parking spaces count to property listings</p>
            </div>
            
            <a href="?confirm=yes" class="btn">✓ Install Messaging Tables</a>
            <a href="../index.php" class="btn btn-secondary">← Cancel</a>
            
        <?php
        } else {
            // Run installation
            try {
                $pdo = getDBConnection();
                $success = true;
                $messages = [];
                
                // SQL statements
                $sql_statements = [
                    'parking' => "ALTER TABLE `post` ADD COLUMN IF NOT EXISTS `parking` INT UNSIGNED DEFAULT 0 AFTER `area`",
                    'conversations' => "CREATE TABLE IF NOT EXISTS conversations (
                        conversation_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        post_id INT UNSIGNED NOT NULL,
                        buyer_id INT UNSIGNED NOT NULL,
                        seller_id INT UNSIGNED NOT NULL,
                        last_message_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
                        FOREIGN KEY (buyer_id) REFERENCES user(user_id) ON DELETE CASCADE,
                        FOREIGN KEY (seller_id) REFERENCES user(user_id) ON DELETE CASCADE,
                        UNIQUE KEY unique_conversation (post_id, buyer_id, seller_id),
                        INDEX idx_buyer_id (buyer_id),
                        INDEX idx_seller_id (seller_id),
                        INDEX idx_post_id (post_id),
                        INDEX idx_last_message (last_message_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                    'messages' => "CREATE TABLE IF NOT EXISTS messages (
                        message_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        conversation_id INT UNSIGNED NOT NULL,
                        sender_id INT UNSIGNED NOT NULL,
                        message_text TEXT NOT NULL,
                        is_read TINYINT(1) DEFAULT 0,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        FOREIGN KEY (conversation_id) REFERENCES conversations(conversation_id) ON DELETE CASCADE,
                        FOREIGN KEY (sender_id) REFERENCES user(user_id) ON DELETE CASCADE,
                        INDEX idx_conversation_id (conversation_id),
                        INDEX idx_sender_id (sender_id),
                        INDEX idx_created_at (created_at),
                        INDEX idx_is_read (is_read)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                ];
                
                // Execute each statement
                foreach ($sql_statements as $name => $sql) {
                    try {
                        // For ALTER TABLE, we need to check if column exists first
                        if ($name === 'parking') {
                            // Check if parking column exists
                            $check = $pdo->query("SHOW COLUMNS FROM `post` LIKE 'parking'");
                            if ($check->rowCount() == 0) {
                                $pdo->exec("ALTER TABLE `post` ADD COLUMN `parking` INT UNSIGNED DEFAULT 0 AFTER `area`");
                                $messages[] = "✓ Added 'parking' column to post table";
                            } else {
                                $messages[] = "✓ Column 'parking' already exists";
                            }
                        } else {
                            $pdo->exec($sql);
                            $messages[] = "✓ Table '$name' created successfully";
                        }
                    } catch (PDOException $e) {
                        if (strpos($e->getMessage(), 'already exists') !== false) {
                            $messages[] = "✓ Table '$name' already exists";
                        } else {
                            throw $e;
                        }
                    }
                }
                
                echo '<div class="status success">';
                echo '<strong>🎉 Installation Complete!</strong><br><br>';
                foreach ($messages as $msg) {
                    echo $msg . '<br>';
                }
                echo '</div>';
                
                echo '<div class="step">';
                echo '<h3>✅ What\'s Next?</h3>';
                echo '<p>The messaging system is now ready to use!</p>';
                echo '<ul>';
                echo '<li>Go to any property listing</li>';
                echo '<li>Click "Send Message" button</li>';
                echo '<li>Start chatting with sellers!</li>';
                echo '</ul>';
                echo '</div>';
                
                echo '<a href="view_lists.php" class="btn">🏠 Browse Properties</a>';
                echo '<a href="post.php?post_id=1" class="btn btn-secondary">📨 Test Messaging</a>';
                
            } catch (Exception $e) {
                echo '<div class="status error">';
                echo '<strong>❌ Installation Failed</strong><br><br>';
                echo 'Error: ' . htmlspecialchars($e->getMessage());
                echo '</div>';
                
                echo '<div class="step">';
                echo '<h3>💡 Troubleshooting:</h3>';
                echo '<ul>';
                echo '<li>Make sure MySQL is running (XAMPP Control Panel)</li>';
                echo '<li>Check database connection settings in <code>.env</code> file</li>';
                echo '<li>Verify that the <code>listleap</code> database exists</li>';
                echo '<li>Make sure you have permission to create tables</li>';
                echo '</ul>';
                echo '</div>';
                
                echo '<a href="?confirm=yes" class="btn btn-secondary">🔄 Try Again</a>';
            }
        }
        ?>
    </div>
</body>
</html>

