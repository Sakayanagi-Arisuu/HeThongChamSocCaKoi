<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\products\delete.php
require_once '../../../../includes/db.php';
session_start();
require_once '../../../../includes/security/csrf.php';

header('Content-Type: application/json; charset=utf-8');

function fail($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    fail('Phuong thuc khong hop le', 405);
}

kcs_csrf_verify_request('commerce');

if (!isset($_SESSION['username'])) {
    fail('Chua dang nhap', 401);
}

$payload = [];
$rawInput = file_get_contents('php://input');
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if ($rawInput !== '' && stripos($contentType, 'application/json') !== false) {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
}

$ProductID = (int)($payload['ProductID'] ?? $payload['id'] ?? $_POST['ProductID'] ?? $_POST['id'] ?? 0);
if ($ProductID <= 0) {
    fail('Thieu ma san pham');
}

$stmtUser = $conn->prepare("SELECT UserID, Role FROM Users WHERE Username = ?");
$stmtUser->bind_param("s", $_SESSION['username']);
$stmtUser->execute();
$userRow = $stmtUser->get_result()->fetch_assoc();

$role = $userRow['Role'] ?? 'Customer';
$userId = (int)($userRow['UserID'] ?? 0);

if (!in_array($role, ['Admin', 'Shop'], true)) {
    fail('Khong co quyen xoa san pham', 403);
}

$stmtCheck = $conn->prepare("SELECT ShopID FROM Product WHERE ProductID = ?");
$stmtCheck->bind_param("i", $ProductID);
$stmtCheck->execute();
$prodRow = $stmtCheck->get_result()->fetch_assoc();

if (!$prodRow) {
    fail('San pham khong ton tai', 404);
}

$ownerShopId = (int)($prodRow['ShopID'] ?? 0);
if ($role === 'Shop' && $ownerShopId !== $userId) {
    fail('Ban khong the xoa san pham cua shop khac', 403);
}

$stmtDelete = $conn->prepare("DELETE FROM Product WHERE ProductID = ?");
$stmtDelete->bind_param("i", $ProductID);

if (!$stmtDelete->execute()) {
    fail('Khong the xoa san pham luc nay. Vui long thu lai sau.', 500);
}

echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
exit;
