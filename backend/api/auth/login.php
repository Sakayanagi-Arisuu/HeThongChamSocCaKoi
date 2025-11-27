<?php
require_once "../../../includes/db.php";
session_start();

$loginPage = "/HeThongChamSocCaKoi/frontend/auth/login_normal.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST['username'] ?? '');
    $inputPassword = $_POST['password'] ?? '';

    if ($username === "" || $inputPassword === "") {
        header("Location: {$loginPage}?error=empty");
        exit;
    }

    $stmt = $conn->prepare("SELECT * FROM Users WHERE Username = ? LIMIT 1");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        if (password_verify($inputPassword, $user['PasswordHash'])) {
            $_SESSION['userid'] = $user['UserID'];
            $_SESSION['username'] = $user['Username'];
            $_SESSION['role'] = $user['Role'] ?? 'Customer';

            // Kiểm tra file dashboard
            $dashboardPath = "/HeThongChamSocCaKoi/frontend/dashboards/dashboard.php";
            if (file_exists($_SERVER['DOCUMENT_ROOT'] . $dashboardPath)) {
                header("Location: $dashboardPath");
            } else {
                echo "<h3>Đăng nhập thành công!</h3><p>File dashboard chưa tồn tại.</p>";
            }
            exit;
        }
    }

    header("Location: {$loginPage}?error=invalid");
    exit;
}

header("Location: {$loginPage}");
exit;
