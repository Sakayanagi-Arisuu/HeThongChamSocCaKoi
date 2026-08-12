<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../../../../includes/db.php';
require_once '../../../../includes/security/csrf.php';

header('Content-Type: application/json; charset=utf-8');
kcs_csrf_verify_request('commerce');

function saved_voucher_response(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int)($_SESSION['userid'] ?? 0);
if ($userId <= 0) {
    saved_voucher_response(['success' => false, 'error' => 'Vui lòng đăng nhập để lưu voucher.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    saved_voucher_response(['success' => false, 'error' => 'Phương thức không hợp lệ.'], 405);
}

$data = json_decode((string)file_get_contents('php://input'), true);
$voucherId = (int)($data['voucher_id'] ?? $data['VoucherID'] ?? 0);
$action = strtolower(trim((string)($data['action'] ?? 'save')));

if ($voucherId <= 0 || !in_array($action, ['save', 'remove'], true)) {
    saved_voucher_response(['success' => false, 'error' => 'Thông tin voucher không hợp lệ.']);
}

$voucherStmt = $conn->prepare("
    SELECT VoucherID
    FROM Voucher
    WHERE VoucherID = ? AND Status = 'active' AND StartDate <= NOW() AND EndDate >= NOW()
    LIMIT 1
");
$voucherStmt->bind_param('i', $voucherId);
$voucherStmt->execute();
$exists = $voucherStmt->get_result()->fetch_assoc();
$voucherStmt->close();

if (!$exists) {
    saved_voucher_response(['success' => false, 'error' => 'Voucher không còn khả dụng.'], 404);
}

if ($action === 'remove') {
    $stmt = $conn->prepare('DELETE FROM SavedVoucher WHERE UserID = ? AND VoucherID = ?');
    $stmt->bind_param('ii', $userId, $voucherId);
    $stmt->execute();
    $stmt->close();
    saved_voucher_response(['success' => true, 'saved' => false, 'message' => 'Đã bỏ voucher khỏi ví.']);
}

$stmt = $conn->prepare("
    INSERT INTO SavedVoucher (UserID, VoucherID)
    VALUES (?, ?)
    ON DUPLICATE KEY UPDATE SavedAt = SavedAt
");
$stmt->bind_param('ii', $userId, $voucherId);
$stmt->execute();
$stmt->close();

saved_voucher_response(['success' => true, 'saved' => true, 'message' => 'Đã lưu voucher vào ví.']);
