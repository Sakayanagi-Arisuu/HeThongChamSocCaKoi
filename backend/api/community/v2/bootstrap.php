<?php
declare(strict_types=1);

$communityRoot = dirname(__DIR__, 4);

require_once $communityRoot . '/includes/db.php';
require_once $communityRoot . '/includes/community_v2.php';
require_once $communityRoot . '/includes/security/csrf.php';

if (isset($conn) && $conn instanceof mysqli) {
    $conn->set_charset('utf8mb4');
}

function kcs_community_require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        kcs_community_json(['success' => false, 'error' => 'Phương thức không hợp lệ.'], 405);
    }
}

function kcs_community_verify_csrf(): void
{
    kcs_csrf_verify_request('community');
}

function kcs_community_trim(?string $value, int $max = 5000): string
{
    $value = trim((string)$value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }
    return substr($value, 0, $max);
}
