<?php
/**
 * Installation script for availability_schedules table
 * Run this once to create the table
 */

require_once __DIR__ . '/../../config/env_loader.php';

try {
    $pdo = getDBConnection();
    
    // Create availability_schedules table
    $sql = "
    CREATE TABLE IF NOT EXISTS availability_schedules (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        post_id INT UNSIGNED NOT NULL,
        rule_type ENUM('weekday', 'specific') NOT NULL,
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NOT NULL,
        weekdays JSON NULL COMMENT 'Array of weekday numbers (0=Sun, 6=Sat)',
        specific_date DATE NULL,
        created_at DATETIME NOT NULL,
        FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
        INDEX idx_post_id (post_id),
        INDEX idx_dates (start_date, end_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";
    
    $pdo->exec($sql);
    
    echo "✅ Table 'availability_schedules' created successfully!\n\n";
    echo "Table structure:\n";
    echo "- id: Auto-increment primary key\n";
    echo "- post_id: Foreign key to post table\n";
    echo "- rule_type: 'weekday' or 'specific'\n";
    echo "- start_date, end_date: Date range\n";
    echo "- start_time, end_time: Time range\n";
    echo "- weekdays: JSON array of weekday numbers (for weekday rules)\n";
    echo "- specific_date: Specific date (for specific rules)\n";
    echo "- created_at: Timestamp\n\n";
    echo "You can now use the availability scheduling system!\n";
    
} catch (PDOException $e) {
    echo "❌ Error creating table: " . $e->getMessage() . "\n";
    exit(1);
}

