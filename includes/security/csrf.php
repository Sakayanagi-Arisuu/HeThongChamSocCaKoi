<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('kcs_csrf_token')) {
    function kcs_csrf_token(string $scope = 'default'): string
    {
        if (!isset($_SESSION['_kcs_csrf']) || !is_array($_SESSION['_kcs_csrf'])) {
            $_SESSION['_kcs_csrf'] = [];
        }
        if (empty($_SESSION['_kcs_csrf'][$scope])) {
            $_SESSION['_kcs_csrf'][$scope] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['_kcs_csrf'][$scope];
    }
}

if (!function_exists('kcs_csrf_is_valid')) {
    function kcs_csrf_is_valid(?string $token, string $scope = 'default'): bool
    {
        $expected = $_SESSION['_kcs_csrf'][$scope] ?? '';
        return is_string($token) && $token !== '' && is_string($expected) && hash_equals($expected, $token);
    }
}

if (!function_exists('kcs_csrf_request_token')) {
    function kcs_csrf_request_token(): string
    {
        return (string)(
            $_POST['_csrf'] ??
            $_SERVER['HTTP_X_CSRF_TOKEN'] ??
            $_SERVER['HTTP_X_KCS_CSRF_TOKEN'] ??
            ''
        );
    }
}

if (!function_exists('kcs_csrf_verify_request')) {
    function kcs_csrf_verify_request(string $scope = 'default'): void
    {
        if (!kcs_csrf_is_valid(kcs_csrf_request_token(), $scope)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'CSRF token không hợp lệ. Vui lòng tải lại trang.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}
