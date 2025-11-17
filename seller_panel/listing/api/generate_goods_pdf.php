<?php
/**
 * Generate PDF for Included/Excluded Goods
 * Generates a PDF file listing all items with their details
 */

session_start();
require_once __DIR__ . '/../../../config/env_loader.php';

header('Content-Type: application/json');

// Check authentication
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => '로그인이 필요합니다.']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// Check POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$pdo = getDBConnection();

// Get POST data
$post_id = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
$goods_type = $_POST['goods_type'] ?? 'included'; // 'included' or 'excluded'

if (!$post_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid post ID']);
    exit;
}

// Verify post ownership
$stmt = $pdo->prepare('SELECT user_id, listing_status FROM post WHERE post_id = ?');
$stmt->execute([$post_id]);
$post = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$post) {
    echo json_encode(['success' => false, 'message' => '게시물을 찾을 수 없습니다.']);
    exit;
}

if ((int)$post['user_id'] !== $user_id) {
    echo json_encode(['success' => false, 'message' => '권한이 없습니다.']);
    exit;
}

// Get goods data
$column_name = $goods_type === 'included' ? 'unattached_goods' : 'attached_goods_exceptions';
$stmt = $pdo->prepare("SELECT {$column_name} FROM post WHERE post_id = ?");
$stmt->execute([$post_id]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);

$goods_data = [];
if (!empty($result[$column_name])) {
    $decoded = json_decode($result[$column_name], true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $goods_data = $decoded;
    }
}

if (empty($goods_data)) {
    echo json_encode(['success' => false, 'message' => 'No items found']);
    exit;
}

// Use TCPDF if available, otherwise use simple HTML-based PDF generation
if (class_exists('TCPDF')) {
    require_once __DIR__ . '/generate_goods_pdf_tcpdf.php';
} else {
    // Fallback: Create HTML file that can be printed as PDF
    require_once __DIR__ . '/generate_goods_pdf_html.php';
}

