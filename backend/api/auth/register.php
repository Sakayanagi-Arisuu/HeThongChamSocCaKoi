<?php
require_once "../../../includes/db.php";
header('Content-Type: application/json');

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST['username'] ?? '');
    $rawPassword = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $fullName = trim($_POST['full_name'] ?? '');
    $contactInfo = trim($_POST['contact_info'] ?? '');

    // ✅ Kiểm tra thông tin đầu vào
    if ($username === "" || $rawPassword === "" || $confirmPassword === "" || $fullName === "" || $contactInfo === "") {
        echo json_encode(['success' => false, 'message' => 'Vui lòng nhập đầy đủ thông tin.']);
        exit;
    }

    // ✅ Kiểm tra xác nhận mật khẩu
    if ($rawPassword !== $confirmPassword) {
        echo json_encode(['success' => false, 'message' => 'Mật khẩu xác nhận không khớp.']);
        exit;
    }

    $hashedPassword = password_hash($rawPassword, PASSWORD_DEFAULT);

    // ✅ Kiểm tra username hoặc contact_info đã tồn tại chưa
    $checkStmt = $conn->prepare("
        SELECT UserID FROM Users 
        WHERE Username = ? OR Email = ? OR Phone = ?
    ");
    $checkStmt->bind_param("sss", $username, $contactInfo, $contactInfo);
    $checkStmt->execute();
    $checkStmt->store_result();

    if ($checkStmt->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Tên đăng nhập hoặc thông tin liên hệ đã tồn tại.']);
    } else {
        $role = 'Customer';
        $authProvider = 'local';
        $avatarURL = '/uploads/avatars/default.png'; // ảnh mặc định

        // ✅ Thêm người dùng mới
        $stmt = $conn->prepare("
            INSERT INTO Users (FullName, Email, PasswordHash, Username, Phone, Address, Role, AuthProvider, AvatarURL)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        // Dùng contact_info cho cả Email & Phone, để Address trống
        $emptyAddress = '';
        $stmt->bind_param(
            "sssssssss",
            $fullName,
            $contactInfo,
            $hashedPassword,
            $username,
            $contactInfo,
            $emptyAddress,
            $role,
            $authProvider,
            $avatarURL
        );

        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Đăng ký thành công!']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Lỗi khi đăng ký: ' . $stmt->error]);
        }

        $stmt->close();
    }

    $checkStmt->close();
    exit;
}

echo json_encode(['success' => false, 'message' => 'Yêu cầu không hợp lệ!']);
exit;
?>
