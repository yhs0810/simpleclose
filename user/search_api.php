<?php
// /user/search_api.php
require_once '../config/env_loader.php';
header('Content-Type: application/json; charset=utf-8');

try {
  $pdo = getDBConnection();

  // 지도 뷰포트(경계)
  $north = isset($_GET['north']) ? (float)$_GET['north'] : null;
  $south = isset($_GET['south']) ? (float)$_GET['south'] : null;
  $east  = isset($_GET['east'])  ? (float)$_GET['east']  : null;
  $west  = isset($_GET['west'])  ? (float)$_GET['west']  : null;

  // 필터
  $beds  = $_GET['beds']  ?? '';
  $baths = $_GET['baths'] ?? '';
  $minp  = $_GET['min_price'] ?? '';
  $maxp  = $_GET['max_price'] ?? '';
  $ptype = $_GET['type'] ?? '';
  $q     = trim($_GET['q'] ?? '');

  $sql = "
    SELECT p.post_id, p.title, p.price, p.address,
           p.latitude, p.longitude, p.property_type, p.main_image, p.created_at
    FROM post p
    WHERE p.status = 'active'
  ";
  $params = [];

  // 뷰포트 필터가 들어왔을 때만 사용
  if ($north !== null && $south !== null && $east !== null && $west !== null) {
    $sql .= " AND p.latitude BETWEEN :south AND :north
              AND p.longitude BETWEEN :west AND :east";
    $params[':north'] = $north;
    $params[':south'] = $south;
    $params[':east']  = $east;
    $params[':west']  = $west;
  }

  if ($beds !== '')  { $sql .= " AND p.bedrooms  >= :beds";   $params[':beds']  = (int)$beds; }
  if ($baths !== '') { $sql .= " AND p.bathrooms >= :baths";  $params[':baths'] = (int)$baths; }
  if ($minp !== '')  { $sql .= " AND p.price >= :minp";       $params[':minp']  = (int)$minp; }
  if ($maxp !== '')  { $sql .= " AND p.price <= :maxp";       $params[':maxp']  = (int)$maxp; }
  if ($ptype !== '') { $sql .= " AND p.property_type = :pt";  $params[':pt']    = $ptype; }

  if ($q !== '') {
    $sql .= " AND (p.title LIKE :kw OR p.address LIKE :kw)";
    $params[':kw'] = "%{$q}%";
  }

  $sql .= " ORDER BY p.created_at DESC, p.post_id DESC LIMIT 500";

  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

  // main_image → 웹에서 접근 가능한 경로로 정규화 (기본이미지 사용 안 함)
  foreach ($rows as &$r) {
    $img = $r['main_image'];
    $r['image_url'] = '';
    if (!empty($img)) {
      if (strpos($img, 'http') === 0 || substr($img, 0, 1) === '/') {
        $r['image_url'] = $img;
      } else {
        // 프로젝트 구조에 맞춘 대표 업로드 경로
        $r['image_url'] = '/seller_panel/listing/file_upload/' . basename($img);
      }
    }
    unset($r['main_image']);
  }

  echo json_encode(['success' => true, 'items' => $rows], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
