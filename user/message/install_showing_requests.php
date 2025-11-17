<?php
/**
 * Installation script for showing_requests table
 * Run this once to create the table
 */

require_once __DIR__ . '/../../config/env_loader.php';

try {
    $pdo = getDBConnection();
    
    // Create showing_requests table
    $sql = "
    CREATE TABLE IF NOT EXISTS showing_requests (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        post_id INT UNSIGNED NOT NULL,
        conversation_id INT UNSIGNED NOT NULL,
        buyer_id INT UNSIGNED NOT NULL,
        buyer_name VARCHAR(255) NOT NULL,
        seller_id INT UNSIGNED NOT NULL,
        seller_name VARCHAR(255) NOT NULL,
        slot_date DATE NOT NULL,
        slot_time VARCHAR(50) NOT NULL,
        slot_full_text VARCHAR(500) NOT NULL,
        message TEXT NULL,
        status ENUM('pending', 'accepted', 'declined', 'cancelled') DEFAULT 'pending',
        notification_seen BOOLEAN DEFAULT FALSE,
        reschedule_requested BOOLEAN DEFAULT FALSE,
        cancellation_requested BOOLEAN DEFAULT FALSE,
        seller_reschedule_proposed BOOLEAN DEFAULT FALSE,
        cancelled_by ENUM('buyer', 'seller') NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
        FOREIGN KEY (buyer_id) REFERENCES user(user_id) ON DELETE CASCADE,
        FOREIGN KEY (seller_id) REFERENCES user(user_id) ON DELETE CASCADE,
        INDEX idx_conversation (conversation_id),
        INDEX idx_buyer (buyer_id),
        INDEX idx_seller (seller_id),
        INDEX idx_status (status),
        INDEX idx_slot_date (slot_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";
    
    $pdo->exec($sql);
    
    echo "✅ Table 'showing_requests' created successfully!\n\n";
    echo "Table structure:\n";
    echo "- id: Auto-increment primary key\n";
    echo "- post_id: Foreign key to post table\n";
    echo "- conversation_id: Link to conversation\n";
    echo "- buyer_id, seller_id: User IDs\n";
    echo "- slot_date, slot_time, slot_full_text: Showing time info\n";
    echo "- message: Optional message from buyer\n";
    echo "- status: pending/accepted/declined/cancelled\n";
    echo "- notification_seen: Has user seen the update\n";
    echo "- reschedule/cancellation flags: Request modifications\n";
    echo "- created_at, updated_at: Timestamps\n\n";
    echo "You can now use the showing request system!\n";
    
} catch (PDOException $e) {
    echo "❌ Error creating table: " . $e->getMessage() . "\n";
    exit(1);
}

