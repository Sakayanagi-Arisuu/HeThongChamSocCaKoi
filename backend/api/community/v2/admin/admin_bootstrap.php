<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

function kcs_community_require_admin(mysqli $conn): array
{
    $user = kcs_community_current_user($conn, true);
    if (($user['Role'] ?? '') !== 'Admin') {
        kcs_community_json(['success' => false, 'error' => 'Chỉ admin mới được dùng moderation center.'], 403);
    }
    return $user;
}

function kcs_community_excerpt(?string $value, int $max = 220): string
{
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }
    if (function_exists('mb_strlen') && mb_strlen($value, 'UTF-8') > $max) {
        return mb_substr($value, 0, $max, 'UTF-8') . '...';
    }
    if (!function_exists('mb_strlen') && strlen($value) > $max) {
        return substr($value, 0, $max) . '...';
    }
    return $value;
}
