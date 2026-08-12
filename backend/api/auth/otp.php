<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\auth\otp.php
session_start();
header('Content-Type: application/json; charset=utf-8');

$config = require_once '../../../includes/sms_config.php';

function jsonResponse($payload, $statusCode = 200) {
    http_response_code($statusCode);
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        $json = '{"success":false,"error":"Không thể mã hóa phản hồi OTP."}';
    }
    echo $json;
    exit;
}

function logOtpProviderError($message) {
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    @file_put_contents(__DIR__ . '/otp_error.log', $line, FILE_APPEND);
}

function normalizePhone($phone) {
    return preg_replace('/\s+/', '', trim((string)$phone));
}

function sendEsmsOTP($phone, $content, $config) {
    $esms = $config['esms'] ?? [];
    $apiKey = trim($esms['api_key'] ?? '');
    $secretKey = trim($esms['secret_key'] ?? '');
    $brandname = trim($esms['brandname'] ?? '');
    $endpoint = trim($esms['endpoint'] ?? '');
    $smsType = (int)($esms['sms_type'] ?? 2);
    $isUnicode = (int)($esms['is_unicode'] ?? 0);
    $sandbox = (int)($esms['sandbox'] ?? 0);
    $verifySsl = (bool)($esms['verify_ssl'] ?? true);

    if ($apiKey === '' || $secretKey === '' || $brandname === '' || $endpoint === '') {
        return ['status' => 'error', 'message' => 'Chưa cấu hình đầy đủ SMS provider.'];
    }

    $params = [
        'ApiKey' => $apiKey,
        'SecretKey' => $secretKey,
        'Phone' => $phone,
        'Content' => $content,
        'SmsType' => $smsType,
        'Brandname' => $brandname,
        'IsUnicode' => $isUnicode,
        'Sandbox' => $sandbox,
        'RequestId' => 'otp_' . time() . '_' . random_int(1000, 9999)
    ];

    $ch = curl_init($endpoint . '?' . http_build_query($params));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => $verifySsl,
        CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($curlError) {
        logOtpProviderError('cURL error: ' . $curlError);
        return ['status' => 'error', 'message' => 'Không kết nối được SMS provider: ' . $curlError];
    }

    $result = json_decode($response, true);
    if (!is_array($result)) {
        logOtpProviderError('Invalid provider JSON: ' . substr((string)$response, 0, 500));
        return ['status' => 'error', 'message' => 'SMS provider trả phản hồi không hợp lệ.'];
    }

    $code = $result['CodeResponse'] ?? $result['CodeResult'] ?? 'N/A';
    if ((string)$code === '100') {
        return ['status' => 'success'];
    }

    $message = $result['ErrorMessage'] ?? 'Không gửi được OTP.';
    logOtpProviderError('Provider response error (' . $code . '): ' . $message);
    if (stripos($message, 'template') !== false) {
        return [
            'status' => 'error',
            'message' => 'Nội dung OTP chưa khớp template Brandname đã duyệt trên eSMS. Vui lòng cập nhật ESMS_OTP_TEMPLATE trong cấu hình.'
        ];
    }
    return ['status' => 'error', 'message' => "SMS provider trả lỗi ($code): $message"];
}

$action = $_POST['action'] ?? '';
$phone = normalizePhone($_POST['phone'] ?? '');
$otp = trim((string)($_POST['otp'] ?? ''));

if (!preg_match('/^0[0-9]{9}$/', $phone)) {
    jsonResponse(['success' => false, 'error' => 'SĐT không hợp lệ.'], 400);
}

$ttl = (int)($config['otp_ttl_seconds'] ?? 300);
$cooldown = (int)($config['resend_cooldown_seconds'] ?? 60);
$maxAttempts = (int)($config['max_verify_attempts'] ?? 5);
$now = time();

if ($action === 'send') {
    $resendAfter = (int)($_SESSION['otp_resend_after'] ?? 0);
    $sessionPhone = $_SESSION['otp_phone'] ?? '';

    if ($sessionPhone === $phone && $resendAfter > $now) {
        jsonResponse([
            'success' => false,
            'error' => 'Vui lòng chờ trước khi gửi lại OTP.',
            'retry_after' => $resendAfter - $now
        ], 429);
    }

    $genOtp = (string)random_int(100000, 999999);
    $ttlMin = max(1, (int)floor($ttl / 60));
    $template = $config['esms']['otp_template'] ?? 'Ma xac thuc cua ban la {OTP}.';
    $content = str_replace(['{OTP}', '{TTL_MIN}'], [$genOtp, $ttlMin], $template);

    $result = ['status' => 'error', 'message' => 'Provider chưa được hỗ trợ.'];
    if (($config['provider'] ?? '') === 'esms') {
        $result = sendEsmsOTP($phone, $content, $config);
    }

    $usingFallback = false;
    if ($result['status'] !== 'success') {
        if (!empty($config['demo_fallback'])) {
            $usingFallback = true;
            error_log("OTP demo fallback for {$phone}: {$genOtp}");
        } else {
            jsonResponse([
                'success' => false,
                'error' => $result['message'] ?? 'Không gửi được OTP.',
                'error_code' => 'SMS_PROVIDER_ERROR'
            ]);
        }
    }

    $_SESSION['otp_code_hash'] = password_hash($genOtp, PASSWORD_DEFAULT);
    $_SESSION['otp_phone'] = $phone;
    $_SESSION['otp_verified'] = false;
    $_SESSION['otp_expires_at'] = $now + $ttl;
    $_SESSION['otp_resend_after'] = $now + $cooldown;
    $_SESSION['otp_attempt_count'] = 0;

    $payload = [
        'success' => true,
        'message' => $usingFallback
            ? 'Đã tạo OTP ở chế độ demo fallback. Vui lòng kiểm tra log máy chủ.'
            : 'Đã gửi mã xác thực. Vui lòng kiểm tra tin nhắn.',
        'expires_in' => $ttl,
        'resend_after' => $cooldown
    ];

    if ($usingFallback && !empty($config['debug_return_code'])) {
        $payload['debug_otp'] = $genOtp;
    }

    jsonResponse($payload);
}

if ($action === 'verify') {
    if (
        empty($_SESSION['otp_code_hash']) ||
        empty($_SESSION['otp_phone']) ||
        $phone !== $_SESSION['otp_phone']
    ) {
        jsonResponse(['success' => false, 'error' => 'Thông tin không khớp hoặc chưa gửi mã.'], 400);
    }

    if ((int)($_SESSION['otp_expires_at'] ?? 0) < $now) {
        jsonResponse(['success' => false, 'error' => 'Mã OTP đã hết hạn. Vui lòng gửi lại mã mới.'], 400);
    }

    $attemptCount = (int)($_SESSION['otp_attempt_count'] ?? 0);
    if ($attemptCount >= $maxAttempts) {
        jsonResponse(['success' => false, 'error' => 'Bạn đã nhập sai quá nhiều lần. Vui lòng gửi lại OTP.'], 429);
    }

    if (!preg_match('/^[0-9]{6}$/', $otp)) {
        jsonResponse(['success' => false, 'error' => 'OTP phải gồm 6 chữ số.'], 400);
    }

    if (!password_verify($otp, $_SESSION['otp_code_hash'])) {
        $_SESSION['otp_attempt_count'] = $attemptCount + 1;
        jsonResponse(['success' => false, 'error' => 'Mã OTP không đúng.'], 400);
    }

    $_SESSION['otp_verified'] = true;
    unset($_SESSION['otp_code_hash'], $_SESSION['otp_attempt_count']);

    if (isset($_SESSION['userid'])) {
        require_once '../../../includes/db.php';
        $uid = (int)$_SESSION['userid'];
        $stmt = $conn->prepare("UPDATE Users SET Phone = ?, IsPhoneVerified = 1 WHERE UserID = ?");
        $stmt->bind_param("si", $phone, $uid);
        $stmt->execute();
        $stmt->close();
    }

    jsonResponse(['success' => true, 'message' => 'Xác thực thành công!']);
}

jsonResponse(['success' => false, 'error' => 'Hành động OTP không hợp lệ.'], 400);
?>
