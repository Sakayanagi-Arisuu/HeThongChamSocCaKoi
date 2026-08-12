<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once '../../../includes/db.php';
$firebaseConfig = require '../../../includes/firebase_config.php';

function jsonResponse($payload, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function normalizeLocalPhone($phone) {
    $phone = preg_replace('/[^\d+]/', '', trim((string)$phone));
    if ($phone === '') {
        return '';
    }
    if (strpos($phone, '+84') === 0) {
        return '0' . substr($phone, 3);
    }
    if (strpos($phone, '84') === 0 && strlen($phone) >= 11) {
        return '0' . substr($phone, 2);
    }
    return $phone;
}

function phoneToE164($phone) {
    $local = normalizeLocalPhone($phone);
    if (preg_match('/^0[0-9]{9}$/', $local)) {
        return '+84' . substr($local, 1);
    }
    if (preg_match('/^\+[1-9][0-9]{7,14}$/', trim((string)$phone))) {
        return trim((string)$phone);
    }
    return '';
}

function firebaseErrorMessage($message) {
    $message = (string)$message;
    if (stripos($message, 'INVALID_CODE') !== false || stripos($message, 'INVALID_VERIFICATION_CODE') !== false) {
        return 'Mã OTP không đúng. Vui lòng kiểm tra SMS và nhập lại.';
    }
    if (stripos($message, 'SESSION_EXPIRED') !== false || stripos($message, 'EXPIRED') !== false) {
        return 'Mã OTP đã hết hạn. Vui lòng gửi lại mã mới.';
    }
    if (stripos($message, 'MISSING_SESSION_INFO') !== false || stripos($message, 'INVALID_SESSION_INFO') !== false) {
        return 'Phiên OTP không hợp lệ. Vui lòng gửi lại mã.';
    }
    return 'Không xác thực được OTP Firebase. Vui lòng thử lại.';
}

function firebaseRestPost($path, $payload, $apiKey, $verifySsl = true) {
    $url = 'https://identitytoolkit.googleapis.com/v1/' . $path . '?key=' . rawurlencode($apiKey);
    $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_SSL_VERIFYPEER => $verifySsl,
        CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
    ]);
    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlError) {
        return ['success' => false, 'status' => 0, 'message' => $curlError];
    }

    $data = json_decode((string)$response, true);
    if ($statusCode < 200 || $statusCode >= 300) {
        $message = $data['error']['message'] ?? ('HTTP ' . $statusCode);
        return ['success' => false, 'status' => $statusCode, 'message' => $message, 'raw' => $data];
    }

    return ['success' => true, 'status' => $statusCode, 'data' => is_array($data) ? $data : []];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Phương thức không hợp lệ.'], 405);
}

$userId = (int)($_SESSION['userid'] ?? 0);
if ($userId <= 0) {
    jsonResponse(['success' => false, 'error' => 'Vui lòng đăng nhập lại.'], 401);
}

$apiKey = $firebaseConfig['web']['apiKey'] ?? '';
if ($apiKey === '') {
    jsonResponse(['success' => false, 'error' => 'Chưa cấu hình Firebase API key.'], 500);
}

$phoneInput = $_POST['phone'] ?? '';
$localPhone = normalizeLocalPhone($phoneInput);
$expectedPhone = phoneToE164($localPhone);
$otp = trim((string)($_POST['otp'] ?? ''));
$sessionInfo = (string)($_SESSION['firebase_phone_session_info'] ?? '');
$pendingPhone = normalizeLocalPhone($_SESSION['firebase_phone_pending_phone'] ?? '');
$expiresAt = (int)($_SESSION['firebase_phone_expires_at'] ?? 0);

if ($expectedPhone === '' || !preg_match('/^0[0-9]{9}$/', $localPhone)) {
    jsonResponse(['success' => false, 'error' => 'Số điện thoại không hợp lệ.'], 400);
}

if (!preg_match('/^[0-9]{6}$/', $otp)) {
    jsonResponse(['success' => false, 'error' => 'OTP phải gồm 6 chữ số.'], 400);
}

if ($sessionInfo === '' || $pendingPhone !== $localPhone) {
    jsonResponse(['success' => false, 'error' => 'Phiên OTP không khớp. Vui lòng gửi lại mã.'], 400);
}

if ($expiresAt < time()) {
    jsonResponse(['success' => false, 'error' => 'Mã OTP đã hết hạn. Vui lòng gửi lại mã mới.'], 400);
}

$result = firebaseRestPost('accounts:signInWithPhoneNumber', [
    'sessionInfo' => $sessionInfo,
    'code' => $otp,
], $apiKey, !empty($firebaseConfig['verify_ssl']));

if (!$result['success']) {
    jsonResponse([
        'success' => false,
        'error' => firebaseErrorMessage($result['message'] ?? ''),
        'firebase_error' => $result['message'] ?? '',
    ], 400);
}

$firebasePhone = phoneToE164($result['data']['phoneNumber'] ?? '');
if ($firebasePhone !== $expectedPhone) {
    jsonResponse(['success' => false, 'error' => 'Số điện thoại Firebase không khớp với số đang nhập.'], 400);
}

$stmt = $conn->prepare("UPDATE Users SET Phone = ?, IsPhoneVerified = 1 WHERE UserID = ?");
$stmt->bind_param("si", $localPhone, $userId);
$stmt->execute();
$stmt->close();

$_SESSION['otp_verified'] = true;
$_SESSION['otp_phone'] = $localPhone;
$_SESSION['firebase_phone_verified'] = true;
$_SESSION['firebase_phone_uid'] = $result['data']['localId'] ?? '';

unset(
    $_SESSION['firebase_phone_session_info'],
    $_SESSION['firebase_phone_pending_phone'],
    $_SESSION['firebase_phone_expires_at'],
    $_SESSION['firebase_otp_resend_after']
);

jsonResponse([
    'success' => true,
    'message' => 'Xác thực số điện thoại thành công.',
    'phone' => $localPhone,
]);
