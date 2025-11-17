<?php
/**
 * Debug script to check availability schedules in database
 * Access this file directly to see what's stored
 */

require_once __DIR__ . '/../../config/env_loader.php';

try {
    $pdo = getDBConnection();
    
    // Get post_id from URL parameter
    $post_id = $_GET['post_id'] ?? null;
    
    echo "<h1>🔍 Availability Schedules Debug</h1>";
    echo "<style>
        body { font-family: Arial, sans-serif; padding: 20px; background: #f5f5f5; }
        table { width: 100%; border-collapse: collapse; background: white; margin: 20px 0; }
        th, td { padding: 12px; border: 1px solid #ddd; text-align: left; }
        th { background: #1B4EFF; color: white; }
        tr:nth-child(even) { background: #f9f9f9; }
        .info { background: #e3f2fd; padding: 15px; border-radius: 8px; margin: 15px 0; }
        .success { color: #00C58E; font-weight: bold; }
        .error { color: #EF4444; font-weight: bold; }
        .warning { color: #FFA500; font-weight: bold; }
    </style>";
    
    if ($post_id) {
        // Show schedules for specific post
        echo "<div class='info'>";
        echo "<strong>Viewing schedules for Post ID: {$post_id}</strong><br>";
        echo "<a href='?'>← View all posts</a>";
        echo "</div>";
        
        $stmt = $pdo->prepare("
            SELECT a.*, p.title, p.address 
            FROM availability_schedules a
            JOIN post p ON a.post_id = p.post_id
            WHERE a.post_id = ?
            ORDER BY a.start_date, a.start_time
        ");
        $stmt->execute([$post_id]);
        $schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($schedules)) {
            echo "<p class='error'>❌ No schedules found for this post.</p>";
            echo "<p>Seller needs to set availability schedules first.</p>";
        } else {
            echo "<p class='success'>✅ Found " . count($schedules) . " schedule(s)</p>";
            
            // Show post info
            $post_info = $schedules[0];
            echo "<h3>Property: {$post_info['title']}</h3>";
            echo "<p>{$post_info['address']}</p>";
            
            echo "<table>";
            echo "<tr>
                <th>ID</th>
                <th>Type</th>
                <th>Date Range</th>
                <th>Time Range</th>
                <th>Weekdays/Date</th>
                <th>Created</th>
            </tr>";
            
            foreach ($schedules as $schedule) {
                $weekdaysOrDate = '';
                if ($schedule['rule_type'] === 'weekday' && $schedule['weekdays']) {
                    $weekdays = json_decode($schedule['weekdays'], true);
                    $weekdayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                    $weekdaysOrDate = implode(', ', array_map(fn($d) => $weekdayNames[$d], $weekdays));
                } elseif ($schedule['rule_type'] === 'specific') {
                    $weekdaysOrDate = $schedule['specific_date'];
                }
                
                echo "<tr>";
                echo "<td>{$schedule['id']}</td>";
                echo "<td><strong>{$schedule['rule_type']}</strong></td>";
                echo "<td>{$schedule['start_date']} ~ {$schedule['end_date']}</td>";
                echo "<td>{$schedule['start_time']} - {$schedule['end_time']}</td>";
                echo "<td>{$weekdaysOrDate}</td>";
                echo "<td>{$schedule['created_at']}</td>";
                echo "</tr>";
            }
            echo "</table>";
        }
        
    } else {
        // Show all posts with schedules
        echo "<div class='info'>";
        echo "<strong>All Posts with Availability Schedules</strong>";
        echo "</div>";
        
        $stmt = $pdo->query("
            SELECT 
                p.post_id,
                p.title,
                p.address,
                COUNT(a.id) as schedule_count,
                MAX(a.created_at) as last_updated
            FROM post p
            LEFT JOIN availability_schedules a ON p.post_id = a.post_id
            GROUP BY p.post_id
            ORDER BY schedule_count DESC, p.post_id DESC
        ");
        $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo "<table>";
        echo "<tr>
            <th>Post ID</th>
            <th>Title</th>
            <th>Address</th>
            <th>Schedules</th>
            <th>Last Updated</th>
            <th>Actions</th>
        </tr>";
        
        foreach ($posts as $post) {
            $statusClass = $post['schedule_count'] > 0 ? 'success' : 'error';
            $statusIcon = $post['schedule_count'] > 0 ? '✅' : '❌';
            
            echo "<tr>";
            echo "<td>{$post['post_id']}</td>";
            echo "<td>{$post['title']}</td>";
            echo "<td>{$post['address']}</td>";
            echo "<td class='{$statusClass}'>{$statusIcon} {$post['schedule_count']}</td>";
            echo "<td>" . ($post['last_updated'] ?? '-') . "</td>";
            echo "<td><a href='?post_id={$post['post_id']}'>View Details</a></td>";
            echo "</tr>";
        }
        echo "</table>";
        
        // Summary
        $total_posts = count($posts);
        $posts_with_schedules = count(array_filter($posts, fn($p) => $p['schedule_count'] > 0));
        $posts_without_schedules = $total_posts - $posts_with_schedules;
        
        echo "<div class='info'>";
        echo "<h3>📊 Summary</h3>";
        echo "<p><strong>Total Posts:</strong> {$total_posts}</p>";
        echo "<p class='success'><strong>Posts with Schedules:</strong> {$posts_with_schedules}</p>";
        echo "<p class='error'><strong>Posts without Schedules:</strong> {$posts_without_schedules}</p>";
        echo "</div>";
    }
    
    echo "<div class='info'>";
    echo "<h3>💡 How to Use</h3>";
    echo "<p>1. Go to a message room as a <strong>seller</strong></p>";
    echo "<p>2. Click the <strong>Schedule</strong> button</p>";
    echo "<p>3. Add availability rules and click <strong>'Save and Apply'</strong></p>";
    echo "<p>4. Return to this page and check if the schedules appear</p>";
    echo "<p>5. Then test as a <strong>buyer</strong> to see if dates are visible</p>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<p class='error'>❌ Database Error: " . $e->getMessage() . "</p>";
}

