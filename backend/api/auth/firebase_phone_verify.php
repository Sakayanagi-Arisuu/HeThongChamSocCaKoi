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

function base64UrlDecode($value) {
    $remainder = strlen($value) % 4;
    if ($remainder) {
        $value .= str_repeat('=', 4 - $remainder);
    }

    return base64_decode(strtr($value, '-_', '+/'), true);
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

function fetchFirebaseCerts($verifySsl) {
    $url = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => $verifySsl,
        CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
    ]);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($error || $statusCode < 200 || $statusCode >= 300) {
        return null;
    }

    $certs = json_decode((string)$response, true);
    return is_array($certs) ? $certs : null;
}

function verifyFirebaseIdToken($idToken, $config) {
    $projectId = $config['project_id'] ?? '';
    if ($projectId === '') {
        return ['success' => false, 'error' => 'Chua cau hinh Firebase project.'];
    }

    $parts = explode('.', $idToken);
    if (count($parts) !== 3) {
        return ['success' => false, 'error' => 'Firebase token khong hop le.'];
    }

    $header = json_decode((string)base64UrlDecode($parts[0]), true);
    $payload = json_decode((string)base64UrlDecode($parts[1]), true);
    $signature = base64UrlDecode($parts[2]);

    if (!is_array($header) || !is_array($payload) || $signature === false) {
        return ['success' => false, 'error' => 'Khong doc duoc Firebase token.'];
    }

    if (($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
        return ['success' => false, 'error' => 'Firebase token sai dinh dang ky.'];
    }

    $now = time();
    $issuer = 'https://securetoken.google.com/' . $projectId;
    if (($payload['aud'] ?? '') !== $projectId || ($payload['iss'] ?? '') !== $issuer) {
        return ['success' => false, 'error' => 'Firebase token khong dung project.'];
    }

    if (empty($payload['sub']) || strlen((string)$payload['sub']) > 128) {
        return ['success' => false, 'error' => 'Firebase token thieu nguoi dung.'];
    }

    if ((int)($payload['exp'] ?? 0) <= $now || (int)($payload['iat'] ?? 0) > $now + 300) {
        return ['success' => false, 'error' => 'Firebase token da het han.'];
    }

    if (($payload['firebase']['sign_in_provider'] ?? '') !== 'phone') {
        return ['success' => false, 'error' => 'Token nay khong phai xac minh so dien thoai.'];
    }

    if (empty($payload['phone_number'])) {
        return ['success' => false, 'error' => 'Firebase token khong co so dien thoai.'];
    }

    $certs = fetchFirebaseCerts(!empty($config['verify_ssl']));
    if (!$certs) {
        return ['success' => false, 'error' => 'Khong lay duoc khoa xac minh Firebase.'];
    }
    if (empty($certs[$header['kid']])) {
        return ['success' => false, 'error' => 'Firebase token dung khoa khong hop le.'];
    }

    $signedData = $parts[0] . '.' . $parts[1];
    $verified = openssl_verify($signedData, $signature, $certs[$header['kid']], OPENSSL_ALGO_SHA256);
    if ($verified !== 1) {
        return ['success' => false, 'error' => 'Chu ky Firebase token khong hop le.'];
    }

    return ['success' => true, 'payload' => $payload];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Phuong thuc khong hop le.'], 405);
}

$userId = (int)($_SESSION['userid'] ?? 0);
if ($userId <= 0) {
    jsonResponse(['success' => false, 'error' => 'Vui long dang nhap lai.'], 401);
}

$idToken = trim((string)($_POST['id_token'] ?? ''));
$phoneInput = trim((string)($_POST['phone'] ?? ''));
$localPhone = normalizeLocalPhone($phoneInput);
$expectedPhone = phoneToE164($localPhone);

if ($idToken === '' || $expectedPhone === '' || !preg_match('/^0[0-9]{9}$/', $localPhone)) {
    jsonResponse(['success' => false, 'error' => 'So dien thoai hoac token khong hop le.'], 400);
}

$verifiedToken = verifyFirebaseIdToken($idToken, $firebaseConfig);
if (!$verifiedToken['success']) {
    jsonResponse(['success' => false, 'error' => $verifiedToken['error']], 400);
}

$firebasePhone = phoneToE164($verifiedToken['payload']['phone_number'] ?? '');
if ($firebasePhone !== $expectedPhone) {
    jsonResponse(['success' => false, 'error' => 'So dien thoai trong Firebase khong khop voi so dang nhap.'], 400);
}

$stmt = $conn->prepare("UPDATE Users SET Phone = ?, IsPhoneVerified = 1 WHERE UserID = ?");
$stmt->bind_param("si", $localPhone, $userId);
$stmt->execute();
$stmt->close();

$_SESSION['otp_verified'] = true;
$_SESSION['otp_phone'] = $localPhone;
$_SESSION['firebase_phone_verified'] = true;
$_SESSION['firebase_phone_uid'] = $verifiedToken['payload']['sub'];

jsonResponse([
    'success' => true,
    'message' => 'Xac thuc so dien thoai thanh cong.',
    'phone' => $localPhone,
]);
