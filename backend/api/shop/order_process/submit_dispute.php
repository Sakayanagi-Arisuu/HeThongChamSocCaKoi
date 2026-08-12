<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\order_process\submit_dispute.php

require_once '../../../../includes/db.php';
session_start();
require_once '../../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
kcs_csrf_verify_request('commerce');

$disputeResponded = false;

function dispute_log_error(string $message): void
{
    $dir = __DIR__ . '/../../../logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    @file_put_contents(
        $dir . '/dispute_upload.log',
        '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL,
        FILE_APPEND
    );
}

register_shutdown_function(function () use (&$disputeResponded) {
    $error = error_get_last();
    if (!$error || !in_array((int)$error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }

    dispute_log_error($error['message'] . ' in ' . $error['file'] . ':' . $error['line']);
    if (!$disputeResponded && !headers_sent()) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Máy chủ gặp lỗi khi lưu bằng chứng. Vui lòng thử lại hoặc báo shop/admin kiểm tra log dispute_upload.log.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
});

function dispute_response(array $payload, int $status = 200): void
{
    global $disputeResponded;
    $disputeResponded = true;
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function dispute_upload_error_message(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'File vượt quá giới hạn dung lượng của máy chủ.';
        case UPLOAD_ERR_PARTIAL:
            return 'File tải lên chưa hoàn tất, vui lòng chọn lại.';
        case UPLOAD_ERR_NO_FILE:
            return 'Chưa chọn file bằng chứng.';
        default:
            return 'Không thể tải file lên.';
    }
}

function dispute_cleanup_files(array $items): void
{
    foreach ($items as $item) {
        $url = $item['url'] ?? '';
        if ($url === '') continue;

        $prefix = '/HeThongChamSocCaKoi/';
        if (strncmp($url, $prefix, strlen($prefix)) === 0) {
            $relative = substr($url, strlen($prefix));
            $path = realpath(__DIR__ . '/../../../../' . $relative);
            $uploadRoot = realpath(__DIR__ . '/../../../../assets/uploads/disputes');
            if ($path && $uploadRoot && strncmp($path, $uploadRoot, strlen($uploadRoot)) === 0 && is_file($path)) {
                @unlink($path);
            }
        }
    }
}

function dispute_text_length(string $text): int
{
    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    dispute_response(['success' => false, 'error' => 'Phương thức không hợp lệ.'], 405);
}

$userId = (int)($_SESSION['userid'] ?? 0);
$orderId = (int)($_POST['order_id'] ?? 0);
$reason = trim((string)($_POST['reason'] ?? ''));

if ($userId <= 0) {
    dispute_response(['success' => false, 'error' => 'Chưa đăng nhập.'], 401);
}

if ($orderId <= 0) {
    dispute_response(['success' => false, 'error' => 'Thiếu mã đơn hàng.'], 400);
}

if (dispute_text_length($reason) < 10) {
    dispute_response(['success' => false, 'error' => 'Vui lòng mô tả khiếu nại rõ hơn, tối thiểu 10 ký tự.'], 400);
}

if (dispute_text_length($reason) > 1200) {
    dispute_response(['success' => false, 'error' => 'Lý do khiếu nại quá dài, vui lòng rút gọn dưới 1200 ký tự.'], 400);
}

$orderStmt = $conn->prepare("
    SELECT OrderID, UserID, Status
    FROM Orders
    WHERE OrderID = ? AND UserID = ?
    LIMIT 1
");
$orderStmt->bind_param("ii", $orderId, $userId);
$orderStmt->execute();
$order = $orderStmt->get_result()->fetch_assoc();
$orderStmt->close();

if (!$order) {
    dispute_response(['success' => false, 'error' => 'Không tìm thấy đơn hàng hoặc bạn không có quyền khiếu nại đơn này.'], 404);
}

if ($order['Status'] !== 'Delivered') {
    dispute_response(['success' => false, 'error' => 'Chỉ có thể gửi khiếu nại khi đơn đã giao tới nơi và đang chờ bạn xác nhận.'], 409);
}

$files = $_FILES['evidence'] ?? null;
if (!$files || empty($files['name'])) {
    dispute_response(['success' => false, 'error' => 'Vui lòng chọn ít nhất 1 ảnh hoặc video bằng chứng.'], 400);
}

if (!is_array($files['name'])) {
    $files = [
        'name' => [$files['name']],
        'type' => [$files['type']],
        'tmp_name' => [$files['tmp_name']],
        'error' => [$files['error']],
        'size' => [$files['size']],
    ];
}

$fileCount = 0;
foreach ($files['name'] as $name) {
    if (trim((string)$name) !== '') $fileCount++;
}
if ($fileCount < 1) {
    dispute_response(['success' => false, 'error' => 'Vui lòng chọn ít nhất 1 ảnh hoặc video bằng chứng.'], 400);
}
if ($fileCount > 6) {
    dispute_response(['success' => false, 'error' => 'Mỗi khiếu nại chỉ hỗ trợ tối đa 6 file bằng chứng.'], 400);
}

$uploadDir = realpath(__DIR__ . '/../../../../assets/uploads');
if (!$uploadDir) {
    @mkdir(__DIR__ . '/../../../../assets/uploads', 0777, true);
    $uploadDir = realpath(__DIR__ . '/../../../../assets/uploads');
}
$disputeDir = __DIR__ . '/../../../../assets/uploads/disputes';
if (!is_dir($disputeDir)) {
    @mkdir($disputeDir, 0777, true);
}

$allowed = [
    'jpg' => ['type' => 'image', 'max' => 15 * 1024 * 1024],
    'jpeg' => ['type' => 'image', 'max' => 15 * 1024 * 1024],
    'png' => ['type' => 'image', 'max' => 15 * 1024 * 1024],
    'gif' => ['type' => 'image', 'max' => 15 * 1024 * 1024],
    'webp' => ['type' => 'image', 'max' => 15 * 1024 * 1024],
    'mp4' => ['type' => 'video', 'max' => 150 * 1024 * 1024],
    'webm' => ['type' => 'video', 'max' => 150 * 1024 * 1024],
    'mov' => ['type' => 'video', 'max' => 150 * 1024 * 1024],
    'm4v' => ['type' => 'video', 'max' => 150 * 1024 * 1024],
    'avi' => ['type' => 'video', 'max' => 150 * 1024 * 1024],
];

$uploadedFiles = [];
$errors = [];

for ($i = 0; $i < count($files['name']); $i++) {
    $originalName = trim((string)$files['name'][$i]);
    if ($originalName === '') continue;

    $errorCode = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode !== UPLOAD_ERR_OK) {
        $errors[] = $originalName . ': ' . dispute_upload_error_message($errorCode);
        continue;
    }

    $size = (int)($files['size'][$i] ?? 0);
    $tmpName = (string)($files['tmp_name'][$i] ?? '');
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if (!isset($allowed[$ext])) {
        $errors[] = $originalName . ': định dạng không được hỗ trợ.';
        continue;
    }

    if ($size <= 0) {
        $errors[] = $originalName . ': file rỗng hoặc không đọc được.';
        continue;
    }

    if ($size > $allowed[$ext]['max']) {
        $limitMb = (int)round($allowed[$ext]['max'] / 1024 / 1024);
        $errors[] = $originalName . ": vượt quá {$limitMb}MB.";
        continue;
    }

    $mime = (string)($files['type'][$i] ?? '');

    $safeName = preg_replace('/[^a-zA-Z0-9._-]+/', '_', pathinfo($originalName, PATHINFO_FILENAME));
    $safeName = trim((string)$safeName, '._-');
    if ($safeName === '') $safeName = 'evidence';
    $fileName = 'dispute_' . $orderId . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '_' . $safeName . '.' . $ext;
    $targetPath = $disputeDir . DIRECTORY_SEPARATOR . $fileName;

    if (!move_uploaded_file($tmpName, $targetPath)) {
        $errors[] = $originalName . ': không thể lưu file.';
        continue;
    }

    $uploadedFiles[] = [
        'url' => '/HeThongChamSocCaKoi/assets/uploads/disputes/' . $fileName,
        'name' => $originalName,
        'type' => $allowed[$ext]['type'],
        'mime' => $mime,
        'size' => $size,
    ];
}

if (!empty($errors)) {
    dispute_cleanup_files($uploadedFiles);
    dispute_response(['success' => false, 'error' => implode(' ', $errors)], 400);
}

if (empty($uploadedFiles)) {
    dispute_response(['success' => false, 'error' => 'Bắt buộc phải có ít nhất 1 ảnh hoặc video bằng chứng hợp lệ.'], 400);
}

$evidenceJson = json_encode($uploadedFiles, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("
        UPDATE Orders
        SET Status = 'Dispute',
            DisputeReason = ?,
            DisputeEvidence = ?
        WHERE OrderID = ?
          AND UserID = ?
          AND Status = 'Delivered'
    ");
    $stmt->bind_param("ssii", $reason, $evidenceJson, $orderId, $userId);
    $stmt->execute();
    if ($stmt->affected_rows === 0) {
        throw new Exception('Trạng thái đơn đã thay đổi, vui lòng tải lại trang trước khi gửi khiếu nại.');
    }
    $stmt->close();

    $note = 'Khách hàng khiếu nại: ' . $reason;
    $hist = $conn->prepare("
        INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
        VALUES (?, 'Delivered', 'Dispute', ?, ?)
    ");
    $hist->bind_param("isi", $orderId, $note, $userId);
    $hist->execute();
    $hist->close();

    $shopStmt = $conn->prepare("
        SELECT p.ShopID, GROUP_CONCAT(CONCAT(p.Name, ' x', od.Quantity) SEPARATOR ', ') AS ProductSummary
        FROM OrderDetail od
        JOIN Product p ON p.ProductID = od.ProductID
        WHERE od.OrderID = ?
        GROUP BY p.ShopID
        LIMIT 1
    ");
    $shopStmt->bind_param("i", $orderId);
    $shopStmt->execute();
    $shopInfo = $shopStmt->get_result()->fetch_assoc();
    $shopStmt->close();

    if ($shopInfo && !empty($shopInfo['ShopID'])) {
        $notiStmt = $conn->prepare("
            INSERT INTO SystemNotifications (UserID, Type, Title, Message, Link, IsRead, CreatedAt)
            VALUES (?, 'danger', ?, ?, ?, 0, NOW())
        ");
        if ($notiStmt) {
            $shopId = (int)$shopInfo['ShopID'];
            $notiTitle = 'Đơn #' . $orderId . ' có khiếu nại mới';
            $summary = trim((string)($shopInfo['ProductSummary'] ?? ''));
            $notiMessage = $summary !== ''
                ? 'Khách đã gửi khiếu nại cho đơn #' . $orderId . ' gồm: ' . $summary . '. Vui lòng kiểm tra bằng chứng và phản hồi.'
                : 'Khách đã gửi khiếu nại cho đơn #' . $orderId . '. Vui lòng kiểm tra bằng chứng và phản hồi.';
            $notiLink = '/HeThongChamSocCaKoi/frontend/shop/order_detail.php?id=' . $orderId;
            $notiStmt->bind_param("isss", $shopId, $notiTitle, $notiMessage, $notiLink);
            $notiStmt->execute();
            $notiStmt->close();
        }
    }

    $conn->commit();

    dispute_response([
        'success' => true,
        'message' => 'Đã gửi yêu cầu khiếu nại thành công. Shop sẽ nhận thông báo để xử lý.',
        'files' => count($uploadedFiles),
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    dispute_cleanup_files($uploadedFiles);
    dispute_response(['success' => false, 'error' => $e->getMessage()], 400);
}
