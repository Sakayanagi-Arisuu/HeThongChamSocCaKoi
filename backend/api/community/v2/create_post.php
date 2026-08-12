<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

kcs_community_require_post();
kcs_community_verify_csrf();

$user = kcs_community_current_user($conn, true);
$userId = (int)$user['UserID'];

$ban = kcs_community_is_banned($conn, $userId, ['post_only', 'full_ban']);
if ($ban) {
    kcs_community_json(['success' => false, 'error' => 'Tài khoản đang bị hạn chế đăng bài trong cộng đồng.'], 403);
}

$title = kcs_community_trim($_POST['title'] ?? '', 180);
$content = kcs_community_trim($_POST['content'] ?? '', 5000);
$privacy = (string)($_POST['privacy'] ?? 'public');
$postType = (string)($_POST['post_type'] ?? 'discussion');
$linkUrl = trim((string)($_POST['link_url'] ?? ''));

if (!in_array($privacy, ['public', 'followers', 'private'], true)) {
    $privacy = 'public';
}

$allowedTypes = kcs_community_allowed_post_types((string)$user['Role']);
if (!in_array($postType, $allowedTypes, true)) {
    $postType = 'discussion';
}

if ($linkUrl !== '' && !filter_var($linkUrl, FILTER_VALIDATE_URL)) {
    kcs_community_json(['success' => false, 'error' => 'Đường dẫn đính kèm chưa hợp lệ.'], 422);
}

$hasUpload = !empty($_FILES['media']['name']);
if ($title === '' && $content === '' && $linkUrl === '' && !$hasUpload) {
    kcs_community_json(['success' => false, 'error' => 'Bạn cần nhập nội dung, tiêu đề, link hoặc ảnh/video.'], 422);
}

if ($content === '') {
    $content = $title !== '' ? $title : 'Đã chia sẻ một cập nhật mới.';
}

$stmt = $conn->prepare("
    INSERT INTO CommunityPost (UserID, Title, Content, Privacy, PostType, LinkURL, Status, CreatedAt)
    VALUES (?, ?, ?, ?, ?, ?, 'active', NOW())
");
$stmt->bind_param('isssss', $userId, $title, $content, $privacy, $postType, $linkUrl);
$stmt->execute();
$postId = (int)$stmt->insert_id;
$stmt->close();

$uploaded = 0;
if ($postId > 0 && !empty($_FILES['media'])) {
    $uploaded = kcs_community_upload_post_media($conn, $postId, $_FILES['media']);
}

kcs_community_json([
    'success' => true,
    'message' => 'Đã đăng bài.',
    'post_id' => $postId,
    'media_count' => $uploaded,
]);
