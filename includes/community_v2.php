<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('kcs_community_json')) {
    function kcs_community_json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}

if (!function_exists('kcs_community_bind_params')) {
    function kcs_community_bind_params(mysqli_stmt $stmt, string $types, array $params): void
    {
        if ($types === '' || empty($params)) {
            return;
        }

        $refs = [];
        foreach ($params as $key => $value) {
            $refs[$key] = $value;
        }
        $stmt->bind_param($types, ...$refs);
    }
}

if (!function_exists('kcs_community_request_data')) {
    function kcs_community_request_data(): array
    {
        $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            $data = json_decode((string)$raw, true);
            return is_array($data) ? $data : [];
        }
        return $_POST;
    }
}

if (!function_exists('kcs_community_current_user')) {
    function kcs_community_current_user(mysqli $conn, bool $required = true): ?array
    {
        $userId = 0;
        if (!empty($_SESSION['userid'])) {
            $userId = (int)$_SESSION['userid'];
        } elseif (!empty($_SESSION['user_id'])) {
            $userId = (int)$_SESSION['user_id'];
        }

        if ($userId > 0) {
            $stmt = $conn->prepare("
                SELECT UserID, Username, FullName, AvatarURL, CoverURL, Role, Bio, Title
                FROM Users
                WHERE UserID = ? AND IsDeleted = 0
                LIMIT 1
            ");
            $stmt->bind_param('i', $userId);
        } elseif (!empty($_SESSION['username'])) {
            $username = (string)$_SESSION['username'];
            $stmt = $conn->prepare("
                SELECT UserID, Username, FullName, AvatarURL, CoverURL, Role, Bio, Title
                FROM Users
                WHERE Username = ? AND IsDeleted = 0
                LIMIT 1
            ");
            $stmt->bind_param('s', $username);
        } else {
            if ($required) {
                kcs_community_json(['success' => false, 'error' => 'Vui lòng đăng nhập để dùng cộng đồng.'], 401);
            }
            return null;
        }

        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            if ($required) {
                kcs_community_json(['success' => false, 'error' => 'Không tìm thấy tài khoản.'], 401);
            }
            return null;
        }

        $_SESSION['userid'] = (int)$user['UserID'];
        $_SESSION['user_id'] = (int)$user['UserID'];
        $_SESSION['username'] = (string)$user['Username'];
        $_SESSION['role'] = (string)$user['Role'];
        $_SESSION['fullname'] = (string)($user['FullName'] ?: $user['Username']);

        $user['UserID'] = (int)$user['UserID'];
        $user['AvatarURL'] = kcs_community_asset_url($user['AvatarURL'] ?? '');
        $user['CoverURL'] = kcs_community_asset_url($user['CoverURL'] ?? '');
        return $user;
    }
}

if (!function_exists('kcs_community_asset_url')) {
    function kcs_community_asset_url(?string $path): string
    {
        $path = trim((string)$path);
        if ($path === '' || strtolower($path) === 'null') {
            return '';
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        if (str_starts_with($path, '/HeThongChamSocCaKoi/')) {
            return $path;
        }
        if (str_starts_with($path, '/uploads/')) {
            return '/HeThongChamSocCaKoi' . $path;
        }
        if (str_starts_with($path, 'uploads/')) {
            return '/HeThongChamSocCaKoi/' . $path;
        }
        if (!str_contains($path, '/')) {
            return '/HeThongChamSocCaKoi/uploads/avatars/' . $path;
        }
        return '/' . ltrim($path, '/');
    }
}

if (!function_exists('kcs_community_initials')) {
    function kcs_community_initials(array $user): string
    {
        $name = trim((string)($user['FullName'] ?? $user['Username'] ?? 'K'));
        if ($name === '') {
            return 'K';
        }
        if (function_exists('mb_substr')) {
            return mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8');
        }
        return strtoupper(substr($name, 0, 1));
    }
}

if (!function_exists('kcs_community_allowed_post_types')) {
    function kcs_community_allowed_post_types(string $role): array
    {
        $types = ['discussion', 'question'];
        if (in_array($role, ['Shop', 'Admin'], true)) {
            $types[] = 'shop_update';
        }
        if ($role === 'Admin') {
            $types[] = 'announcement';
        }
        return $types;
    }
}

if (!function_exists('kcs_community_is_banned')) {
    function kcs_community_is_banned(mysqli $conn, int $userId, array $banTypes): ?array
    {
        if ($userId <= 0 || empty($banTypes)) {
            return null;
        }

        $placeholders = implode(',', array_fill(0, count($banTypes), '?'));
        $types = 'i' . str_repeat('s', count($banTypes));
        $params = array_merge([$userId], $banTypes);

        $stmt = $conn->prepare("
            SELECT BanID, Reason, BanType, ExpiresAt, IsTemporary
            FROM UserBan
            WHERE UserID = ?
              AND IsActive = 1
              AND Scope IN ('community', 'all')
              AND BanType IN ($placeholders)
              AND (IsTemporary = 0 OR ExpiresAt IS NULL OR ExpiresAt > NOW())
            ORDER BY BannedAt DESC
            LIMIT 1
        ");
        kcs_community_bind_params($stmt, $types, $params);
        $stmt->execute();
        $ban = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $ban ?: null;
    }
}

if (!function_exists('kcs_community_notify')) {
    function kcs_community_notify(mysqli $conn, int $userId, ?int $actorId, string $type, ?int $postId = null, ?int $commentId = null, ?string $message = null): void
    {
        if ($userId <= 0 || ($actorId !== null && $userId === $actorId)) {
            return;
        }

        $stmt = $conn->prepare("
            INSERT INTO CommunityNotification (UserID, ActorID, Type, PostID, CommentID, Message, IsRead, CreatedAt)
            VALUES (?, ?, ?, ?, ?, ?, 0, NOW())
        ");
        if (!$stmt) {
            return;
        }

        $stmt->bind_param('iisiis', $userId, $actorId, $type, $postId, $commentId, $message);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('kcs_community_upload_post_media')) {
    function kcs_community_upload_post_media(mysqli $conn, int $postId, array $files): int
    {
        if (!empty($files['name']) && !is_array($files['name'])) {
            $files = [
                'name' => [$files['name']],
                'type' => [$files['type'] ?? ''],
                'tmp_name' => [$files['tmp_name'] ?? ''],
                'error' => [$files['error'] ?? UPLOAD_ERR_NO_FILE],
                'size' => [$files['size'] ?? 0],
            ];
        }

        if (empty($files['name']) || !is_array($files['name'])) {
            return 0;
        }

        $uploadDir = dirname(__DIR__) . '/uploads/community/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $allowedImages = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        $allowedVideos = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov'];
        $count = 0;
        $maxFiles = min(6, count($files['name']));

        for ($i = 0; $i < $maxFiles; $i++) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }

            $tmp = (string)$files['tmp_name'][$i];
            $size = (int)$files['size'][$i];
            $mime = is_file($tmp) ? (mime_content_type($tmp) ?: '') : '';
            $mediaType = null;
            $ext = null;

            if (isset($allowedImages[$mime])) {
                if ($size > 15 * 1024 * 1024) {
                    continue;
                }
                $mediaType = 'image';
                $ext = $allowedImages[$mime];
            } elseif (isset($allowedVideos[$mime])) {
                if ($size > 150 * 1024 * 1024) {
                    continue;
                }
                $mediaType = 'video';
                $ext = $allowedVideos[$mime];
            } else {
                continue;
            }

            $name = 'community_' . $postId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $absolute = $uploadDir . $name;
            if (!move_uploaded_file($tmp, $absolute)) {
                continue;
            }

            $webPath = '/HeThongChamSocCaKoi/uploads/community/' . $name;
            $stmt = $conn->prepare("
                INSERT INTO CommunityPostMedia (PostID, MediaType, FilePath, SortOrder)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->bind_param('issi', $postId, $mediaType, $webPath, $count);
            $stmt->execute();
            $stmt->close();
            $count++;
        }

        return $count;
    }
}
