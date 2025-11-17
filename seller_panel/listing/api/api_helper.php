<?php
/**
 * ListLeap - API Helper Functions
 * Common utilities for all API endpoints
 */

/**
 * Initialize API response with proper headers and error handling
 */
function initializeAPI() {
    // Increase PHP limits for file uploads
    @ini_set('upload_max_filesize', '50M');
    @ini_set('post_max_size', '50M');
    @ini_set('max_execution_time', '300');
    @ini_set('max_input_time', '300');
    @ini_set('memory_limit', '256M');
    
    // Start output buffering to catch any errors BEFORE setting error handler
    ob_start();
    
    // Convert errors to exceptions with user-friendly messages
    set_error_handler(function($errno, $errstr, $errfile, $errline) {
        // Check for file upload limit exceeded error
        if (strpos($errstr, 'Maximum number of allowable file uploads') !== false) {
            $maxFileUploads = ini_get('max_file_uploads');
            $friendlyMessage = 'Too many files selected. Maximum ' . $maxFileUploads . ' files can be uploaded at once. Please upload files in smaller batches.';
            
            // Clear any output and send JSON error
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/json');
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => $friendlyMessage
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // For other errors, log them but don't throw if they're warnings/notices
        if ($errno === E_WARNING || $errno === E_NOTICE || $errno === E_DEPRECATED) {
            error_log("PHP Warning/Notice [$errno]: $errstr in $errfile on line $errline");
            return false; // Let PHP handle it normally
        }
        
        // For other errors, convert to exception
        throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
    });
    
    // Start session with error handling
    try {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    } catch (Exception $e) {
        ob_end_clean();
        header('Content-Type: application/json');
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Session initialization failed'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // Set JSON header
    header('Content-Type: application/json');
    header('Cache-Control: no-cache, must-revalidate');
}

/**
 * Send JSON error response and exit
 */
function sendError($message, $httpCode = 400, $extraData = []) {
    // Clear any buffered output
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    http_response_code($httpCode);
    header('Content-Type: application/json');
    
    $response = array_merge([
        'success' => false,
        'message' => $message
    ], $extraData);
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send JSON success response and exit
 */
function sendSuccess($message, $data = []) {
    // Clear any buffered output
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    header('Content-Type: application/json');
    http_response_code(200);
    
    $response = array_merge([
        'success' => true,
        'message' => $message
    ], $data);
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Check if user is authenticated
 */
function requireAuth() {
    if (!isset($_SESSION['user_id'])) {
        sendError('Authentication required', 401);
    }
    return $_SESSION['user_id'];
}

/**
 * Validate POST request
 */
function requirePost() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Invalid request method', 405);
    }
}

/**
 * Sanitize and validate numeric input
 */
function sanitizeNumeric($value, $allowNull = true, $min = null, $max = null) {
    if (empty($value) || $value === '') {
        return $allowNull ? null : 0;
    }
    
    $num = is_float($value) || strpos($value, '.') !== false 
        ? floatval($value) 
        : intval($value);
    
    if ($min !== null && $num < $min) {
        return $min;
    }
    if ($max !== null && $num > $max) {
        return $max;
    }
    
    return $num;
}

/**
 * Sanitize string input
 */
function sanitizeString($value, $maxLength = null) {
    $str = trim($value ?? '');
    
    if ($maxLength !== null && mb_strlen($str) > $maxLength) {
        $str = mb_substr($str, 0, $maxLength);
    }
    
    return $str;
}

/**
 * Verify post ownership
 */
function verifyPostOwnership($pdo, $postId, $userId) {
    $stmt = $pdo->prepare("SELECT user_id FROM post WHERE post_id = ?");
    $stmt->execute([$postId]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post) {
        sendError('Post not found', 404);
    }
    
    if ($post['user_id'] != $userId) {
        sendError('Access denied', 403);
    }
    
    return true;
}

/**
 * Validate required fields
 */
function validateRequired($data, $requiredFields) {
    $missing = [];
    
    foreach ($requiredFields as $field => $label) {
        if (empty($data[$field])) {
            $missing[] = $label;
        }
    }
    
    if (!empty($missing)) {
        sendError('Required fields missing: ' . implode(', ', $missing), 400);
    }
}

/**
 * Handle file upload with validation
 */
function handleImageUpload($file, $uploadDir, $maxSize = 10485760) {
    // Validate upload error
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    
    // Validate file size
    if ($file['size'] > $maxSize) {
        return null;
    }
    
    // Validate file extension
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    
    if (!in_array($extension, $allowedExtensions)) {
        return null;
    }
    
    // Check if filename contains 'icon' (prevent icon files from being uploaded)
    $originalFilename = strtolower($file['name']);
    if (strpos($originalFilename, 'icon') !== false) {
        return null; // Reject icon files
    }
    
    // Validate that it's actually an image using getimagesize()
    // This is more reliable and widely supported than finfo
    $imageInfo = @getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        return null; // Not a valid image
    }
    
    // Check MIME type from getimagesize
    $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!in_array($imageInfo['mime'], $allowedMimeTypes)) {
        return null;
    }
    
    // Create directory if needed
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    // Generate unique filename
    $uniqueName = uniqid() . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
    $uploadPath = $uploadDir . $uniqueName;
    
    // Move file
    if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
        return $uniqueName;
    }
    
    return null;
}

/**
 * Log error with context
 */
function logError($message, $context = []) {
    $logMessage = $message;
    if (!empty($context)) {
        $logMessage .= ' | Context: ' . json_encode($context);
    }
    error_log($logMessage);
}


