<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

function app_base_url()
{
    return 'https://koicares.xyz/HeThongChamSocCaKoi';
}

function createMailer(): PHPMailer
{
    $mail = new PHPMailer(true);

    // ============= SMTP BREVO =============
    $mail->isSMTP();
    $mail->Host = 'smtp-relay.brevo.com';
    $mail->SMTPAuth = true;

    // Login SMTP Brevo (theo ảnh bạn gửi)
    $mail->Username = '9c2a8b001@smtp-brevo.com';  
    $mail->Password = 'xsmtpsib-bf272dfd562d7b95ba749f2909c6e736b5ad9f2f3b846d327dd997a6bac60891-8u4kGhhJqqa4HUbJ'; // <== thay bằng SMTP key full

    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = 587;

    // Email gửi đi
    $mail->setFrom('no-reply@koicares.xyz', 'KoiCareS');

    $mail->isHTML(true);
    $mail->CharSet = 'UTF-8';

    return $mail;
}

function sendVerificationEmail(string $toEmail, string $toName, string $token): bool
{
    $verifyUrl = app_base_url() . '/backend/api/auth/verify_email.php?token=' . urlencode($token);

    $subject = '[KoiCareS] Xác minh email của bạn';
    $body = "
        <p>Chào {$toName},</p>
        <p>Cảm ơn bạn đã đăng ký tài khoản KoiCareS.</p>
        <p>Bấm vào liên kết sau để xác minh email:</p>
        <p><a href='{$verifyUrl}' target='_blank'>Xác minh tài khoản</a></p>
        <p>Nếu bạn không thực hiện đăng ký, hãy bỏ qua email này.</p>
        <p>— KoiCareS Team —</p>
    ";

    try {
        $mail = createMailer();
        $mail->addAddress($toEmail, $toName);
        $mail->Subject = $subject;
        $mail->Body = $body;

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('sendVerificationEmail error: ' . $e->getMessage());
        return false;
    }
}

function sendPasswordResetEmail(string $toEmail, string $toName, string $token): bool
{
    $resetUrl = app_base_url() . '/frontend/auth/reset_password.php?token=' . urlencode($token);

    $subject = '[KoiCareS] Đặt lại mật khẩu';
    $body = "
        <p>Chào {$toName},</p>
        <p>Chúng tôi nhận được yêu cầu đặt lại mật khẩu:</p>
        <p><a href='{$resetUrl}' target='_blank'>Đặt lại mật khẩu</a></p>
        <p>Liên kết này có hiệu lực trong 1 giờ.</p>
        <p>— KoiCareS Team —</p>
    ";

    try {
        $mail = createMailer();
        $mail->addAddress($toEmail, $toName);
        $mail->Subject = $subject;
        $mail->Body = $body;

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('sendPasswordResetEmail error: ' . $e->getMessage());
        return false;
    }
}
