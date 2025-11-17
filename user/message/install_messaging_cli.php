<?php
/**
 * Messaging System CLI Installer
 * Run from command line: php user/install_messaging_cli.php
 */

require_once __DIR__ . '/../../config/env_loader.php';

echo "\n";
echo "========================================\n";
echo "  📬 Messaging System Installer\n";
echo "========================================\n\n";

try {
    echo "🔌 Connecting to database...\n";
    $pdo = getDBConnection();
    echo "✓ Database connection successful!\n\n";
    
    $messages = [];
    
    // Check and add parking column
    echo "📋 Checking 'parking' column...\n";
    try {
        $check = $pdo->query("SHOW COLUMNS FROM `post` LIKE 'parking'");
        if ($check->rowCount() == 0) {
            $pdo->exec("ALTER TABLE `post` ADD COLUMN `parking` INT UNSIGNED DEFAULT 0 AFTER `area`");
            echo "✓ Added 'parking' column to post table\n";
        } else {
            echo "✓ Column 'parking' already exists\n";
        }
    } catch (PDOException $e) {
        echo "⚠ Warning: " . $e->getMessage() . "\n";
    }
    
    // Create conversations table
    echo "\n📋 Creating 'conversations' table...\n";
    try {
        $sql = "CREATE TABLE IF NOT EXISTS conversations (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        $pdo->exec($sql);
        echo "✓ Table 'conversations' created successfully\n";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'already exists') !== false) {
            echo "✓ Table 'conversations' already exists\n";
        } else {
            throw $e;
        }
    }
    
    // Create messages table
    echo "\n📋 Creating 'messages' table...\n";
    try {
        $sql = "CREATE TABLE IF NOT EXISTS messages (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        $pdo->exec($sql);
        echo "✓ Table 'messages' created successfully\n";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'already exists') !== false) {
            echo "✓ Table 'messages' already exists\n";
        } else {
            throw $e;
        }
    }
    
    // Verify tables were created
    echo "\n🔍 Verifying installation...\n";
    $stmt = $pdo->query("SHOW TABLES LIKE 'conversations'");
    if ($stmt->rowCount() > 0) {
        echo "✓ Table 'conversations' verified\n";
    }
    
    $stmt = $pdo->query("SHOW TABLES LIKE 'messages'");
    if ($stmt->rowCount() > 0) {
        echo "✓ Table 'messages' verified\n";
    }
    
    echo "\n========================================\n";
    echo "  🎉 Installation Complete!\n";
    echo "========================================\n\n";
    echo "✨ The messaging system is now ready!\n\n";
    echo "Next steps:\n";
    echo "  1. Go to any property listing\n";
    echo "  2. Click 'Send Message' button\n";
    echo "  3. Start chatting with sellers!\n\n";
    
} catch (Exception $e) {
    echo "\n❌ Installation Failed!\n\n";
    echo "Error: " . $e->getMessage() . "\n\n";
    echo "Troubleshooting:\n";
    echo "  • Make sure MySQL is running\n";
    echo "  • Check database connection in .env file\n";
    echo "  • Verify 'listleap' database exists\n\n";
    exit(1);
}

exit(0);
?>

