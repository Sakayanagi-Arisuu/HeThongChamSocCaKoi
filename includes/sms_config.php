<?php
if (!function_exists('smsEnvBool')) {
    function smsEnvBool($name, $default = false) {
        $value = getenv($name);
        if ($value === false || $value === '') {
            return $default;
        }

        return in_array(strtolower((string)$value), ['1', 'true', 'yes', 'on'], true);
    }
}

return [
    // Provider đang hỗ trợ trong code hiện tại: esms.
    'provider' => 'esms',

    // Chỉ bật true trong trường hợp diễn tập nội bộ khi nhà cung cấp SMS lỗi.
    // Khi false, hệ thống bắt buộc gửi SMS thật thành công mới cho nhập OTP.
    'demo_fallback' => smsEnvBool('SMS_DEMO_FALLBACK', false),
    'debug_return_code' => smsEnvBool('SMS_DEBUG_RETURN_CODE', false),

    'otp_ttl_seconds' => (int)(getenv('SMS_OTP_TTL_SECONDS') ?: 300),
    'resend_cooldown_seconds' => (int)(getenv('SMS_RESEND_COOLDOWN_SECONDS') ?: 60),
    'max_verify_attempts' => (int)(getenv('SMS_MAX_VERIFY_ATTEMPTS') ?: 5),

    'esms' => [
        'api_key' => getenv('ESMS_API_KEY') ?: '',
        'secret_key' => getenv('ESMS_SECRET_KEY') ?: '',
        'brandname' => getenv('ESMS_BRANDNAME') ?: 'Baotrixemay',
        'sms_type' => (int)(getenv('ESMS_SMS_TYPE') ?: 2),
        'is_unicode' => (int)(getenv('ESMS_IS_UNICODE') ?: 0),
        'sandbox' => (int)(getenv('ESMS_SANDBOX') ?: 0),
        'endpoint' => 'https://rest.esms.vn/MainService.svc/json/SendMultipleMessage_V4_get',
        'verify_ssl' => false,

        // Với SmsType=2 Brandname CSKH, eSMS bắt buộc nội dung phải khớp template đã được duyệt.
        // Hãy thay chuỗi này bằng đúng mẫu trong tài khoản eSMS, giữ placeholder {OTP} nếu mẫu có mã.
        'otp_template' => getenv('ESMS_OTP_TEMPLATE') ?: 'Ma xac thuc KoiCareS cua ban la {OTP}. Ma co hieu luc trong {TTL_MIN} phut.',
    ],
];
