<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/env_loader.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$user_id = $_SESSION['user_id'];

// Get action from GET, POST, or JSON body
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$jsonData = null;

// If no action yet and it's a POST request, try to get from JSON body
if (empty($action) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawData = file_get_contents('php://input');
    $jsonData = json_decode($rawData, true);
    if ($jsonData && isset($jsonData['action'])) {
        $action = $jsonData['action'];
    }
}

// Log for debugging (remove in production)
error_log("Availability API - Action: " . $action);
error_log("Availability API - Method: " . $_SERVER['REQUEST_METHOD']);
error_log("Availability API - JSON Data: " . print_r($jsonData, true));

try {
    $pdo = getDBConnection();
    
    if ($action === 'save') {
        // Save availability rules for a post
        // Use already parsed JSON data if available
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        $data = $jsonData;
        
        $post_id = $data['post_id'] ?? 0;
        $rules = $data['rules'] ?? [];
        
        if (!$post_id || !is_array($rules)) {
            echo json_encode(['success' => false, 'error' => 'Invalid data']);
            exit;
        }
        
        // Verify user owns the post
        $stmt = $pdo->prepare("SELECT user_id FROM post WHERE post_id = ?");
        $stmt->execute([$post_id]);
        $post = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$post || $post['user_id'] != $user_id) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }
        
        // Delete existing rules for this post
        $stmt = $pdo->prepare("DELETE FROM availability_schedules WHERE post_id = ?");
        $stmt->execute([$post_id]);
        
        // Insert new rules
        $stmt = $pdo->prepare("
            INSERT INTO availability_schedules 
            (post_id, rule_type, start_date, end_date, start_time, end_time, weekdays, specific_date, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        foreach ($rules as $rule) {
            $weekdays = isset($rule['weekdays']) ? json_encode($rule['weekdays']) : null;
            $specific_date = $rule['specificDate'] ?? null;
            
            $stmt->execute([
                $post_id,
                $rule['type'],
                $rule['startDate'],
                $rule['endDate'],
                $rule['startTime'],
                $rule['endTime'],
                $weekdays,
                $specific_date
            ]);
        }
        
        echo json_encode(['success' => true, 'message' => 'Availability saved']);
        
    } elseif ($action === 'save_global') {
        // Save global availability rules for all user's active posts
        if (!$jsonData) {
            $rawData = file_get_contents('php://input');
            $jsonData = json_decode($rawData, true);
        }
        $data = $jsonData;
        
        $rules = $data['rules'] ?? [];
        
        if (!is_array($rules)) {
            echo json_encode(['success' => false, 'error' => 'Invalid data']);
            exit;
        }
        
        // Get all user's active posts
        $stmt = $pdo->prepare("
            SELECT post_id 
            FROM post 
            WHERE user_id = ? AND status IN ('active', 'pending', 'draft')
        ");
        $stmt->execute([$user_id]);
        $posts = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (empty($posts)) {
            echo json_encode(['success' => false, 'error' => 'No active posts found']);
            exit;
        }
        
        // Delete existing rules for all user's posts
        $placeholders = str_repeat('?,', count($posts) - 1) . '?';
        $stmt = $pdo->prepare("DELETE FROM availability_schedules WHERE post_id IN ($placeholders)");
        $stmt->execute($posts);
        
        // Insert new rules for each post
        $stmt = $pdo->prepare("
            INSERT INTO availability_schedules 
            (post_id, rule_type, start_date, end_date, start_time, end_time, weekdays, specific_date, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        foreach ($posts as $post_id) {
            foreach ($rules as $rule) {
                $weekdays = isset($rule['weekdays']) ? json_encode($rule['weekdays']) : null;
                $specific_date = $rule['specificDate'] ?? null;
                
                $stmt->execute([
                    $post_id,
                    $rule['type'],
                    $rule['startDate'],
                    $rule['endDate'],
                    $rule['startTime'],
                    $rule['endTime'],
                    $weekdays,
                    $specific_date
                ]);
            }
        }
        
        echo json_encode([
            'success' => true, 
            'message' => 'Global availability saved for ' . count($posts) . ' post(s)',
            'posts_updated' => count($posts)
        ]);
        
    } elseif ($action === 'load_global') {
        // Load global availability rules from user's first active post
        $stmt = $pdo->prepare("
            SELECT post_id 
            FROM post 
            WHERE user_id = ? AND status IN ('active', 'pending', 'draft')
            ORDER BY created_at ASC
            LIMIT 1
        ");
        $stmt->execute([$user_id]);
        $first_post_id = $stmt->fetchColumn();
        
        if (!$first_post_id) {
            echo json_encode(['success' => true, 'rules' => []]);
            exit;
        }
        
        $stmt = $pdo->prepare("
            SELECT id, rule_type, start_date, end_date, start_time, end_time, weekdays, specific_date 
            FROM availability_schedules 
            WHERE post_id = ? 
            ORDER BY created_at ASC
        ");
        $stmt->execute([$first_post_id]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $rules = [];
        foreach ($rows as $row) {
            $rule = [
                'id' => (int)$row['id'],
                'type' => $row['rule_type'],
                'startDate' => $row['start_date'],
                'endDate' => $row['end_date'],
                'startTime' => $row['start_time'],
                'endTime' => $row['end_time']
            ];
            
            if ($row['weekdays']) {
                $rule['weekdays'] = json_decode($row['weekdays'], true);
            }
            
            if ($row['specific_date']) {
                $rule['specificDate'] = $row['specific_date'];
            }
            
            $rules[] = $rule;
        }
        
        echo json_encode(['success' => true, 'rules' => $rules]);
        
    } elseif ($action === 'load') {
        // Load availability rules for a post
        $post_id = $_GET['post_id'] ?? 0;
        
        if (!$post_id) {
            echo json_encode(['success' => false, 'error' => 'Invalid post_id']);
            exit;
        }
        
        $stmt = $pdo->prepare("
            SELECT id, rule_type, start_date, end_date, start_time, end_time, weekdays, specific_date 
            FROM availability_schedules 
            WHERE post_id = ? 
            ORDER BY created_at ASC
        ");
        $stmt->execute([$post_id]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $rules = [];
        foreach ($rows as $row) {
            $rule = [
                'id' => (int)$row['id'],
                'type' => $row['rule_type'],
                'startDate' => $row['start_date'],
                'endDate' => $row['end_date'],
                'startTime' => $row['start_time'],
                'endTime' => $row['end_time']
            ];
            
            if ($row['weekdays']) {
                $rule['weekdays'] = json_decode($row['weekdays'], true);
            }
            
            if ($row['specific_date']) {
                $rule['specificDate'] = $row['specific_date'];
            }
            
            $rules[] = $rule;
        }
        
        echo json_encode(['success' => true, 'rules' => $rules]);
        
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
    
} catch (Exception $e) {
    error_log('Availability API Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Server error']);
}

