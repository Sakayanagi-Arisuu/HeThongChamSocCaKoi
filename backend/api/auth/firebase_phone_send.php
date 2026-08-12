<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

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
    if (stripos($message, 'CAPTCHA_CHECK_FAILED') !== false) {
        return 'reCAPTCHA chưa xác thực được. Vui lòng tải lại trang và gửi lại OTP.';
    }
    if (stripos($message, 'INVALID_PHONE_NUMBER') !== false) {
        return 'Số điện thoại không hợp lệ. Hãy nhập dạng 0xxxxxxxxx.';
    }
    if (stripos($message, 'TOO_MANY_ATTEMPTS') !== false || stripos($message, 'TOO_MANY_REQUESTS') !== false) {
        return 'Firebase đang tạm chặn vì gửi OTP quá nhiều lần. Vui lòng chờ ít nhất 15 phút rồi thử lại.';
    }
    if (stripos($message, 'QUOTA_EXCEEDED') !== false) {
        return 'Firebase đã hết hạn mức SMS hoặc đang chặn chống lạm dụng. Vui lòng kiểm tra quota/billing hoặc dùng số test Firebase khi demo.';
    }
    if (stripos($message, 'OPERATION_NOT_ALLOWED') !== false) {
        return 'Firebase Phone provider chưa được bật hoặc chưa cho phép gửi SMS tới Việt Nam (+84).';
    }
    if (stripos($message, 'BILLING_NOT_ENABLED') !== false) {
        return 'Firebase yêu cầu bật Billing/Blaze để gửi SMS OTP thật.';
    }
    return 'Không gửi được OTP qua Firebase. Vui lòng thử lại.';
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

if (empty($_SESSION['userid'])) {
    jsonResponse(['success' => false, 'error' => 'Vui lòng đăng nhập lại.'], 401);
}

$apiKey = $firebaseConfig['web']['apiKey'] ?? '';
if ($apiKey === '') {
    jsonResponse(['success' => false, 'error' => 'Chưa cấu hình Firebase API key.'], 500);
}

$phoneInput = $_POST['phone'] ?? '';
$localPhone = normalizeLocalPhone($phoneInput);
$firebasePhone = phoneToE164($localPhone);
$recaptchaToken = trim((string)($_POST['recaptcha_token'] ?? ''));

if ($firebasePhone === '' || !preg_match('/^0[0-9]{9}$/', $localPhone)) {
    jsonResponse(['success' => false, 'error' => 'Số điện thoại không hợp lệ.'], 400);
}

if ($recaptchaToken === '') {
    jsonResponse(['success' => false, 'error' => 'Thiếu reCAPTCHA token. Vui lòng tải lại trang và thử lại.'], 400);
}

$now = time();
$resendAfter = (int)($_SESSION['firebase_otp_resend_after'] ?? 0);
$sessionPhone = $_SESSION['firebase_phone_pending_phone'] ?? '';
if ($sessionPhone === $localPhone && $resendAfter > $now) {
    jsonResponse([
        'success' => false,
        'error' => 'Vui lòng chờ trước khi gửi lại OTP.',
        'retry_after' => $resendAfter - $now,
    ], 429);
}

$result = firebaseRestPost('accounts:sendVerificationCode', [
    'phoneNumber' => $firebasePhone,
    'recaptchaToken' => $recaptchaToken,
], $apiKey, !empty($firebaseConfig['verify_ssl']));

if (!$result['success']) {
    jsonResponse([
        'success' => false,
        'error' => firebaseErrorMessage($result['message'] ?? ''),
        'firebase_error' => $result['message'] ?? '',
    ], 400);
}

$sessionInfo = $result['data']['sessionInfo'] ?? '';
if ($sessionInfo === '') {
    jsonResponse(['success' => false, 'error' => 'Firebase không trả session xác thực OTP.'], 502);
}

$_SESSION['firebase_phone_session_info'] = $sessionInfo;
$_SESSION['firebase_phone_pending_phone'] = $localPhone;
$_SESSION['firebase_phone_expires_at'] = $now + 300;
$_SESSION['firebase_otp_resend_after'] = $now + 60;
$_SESSION['otp_verified'] = false;
$_SESSION['otp_phone'] = $localPhone;

jsonResponse([
    'success' => true,
    'message' => 'Mã OTP đã được gửi qua SMS. Vui lòng kiểm tra điện thoại.',
    'expires_in' => 300,
    'resend_after' => 60,
]);
