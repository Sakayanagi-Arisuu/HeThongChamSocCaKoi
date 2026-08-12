<?php
/**
 * Shared payment configuration.
 *
 * Secrets must come from environment/.env and should never be committed.
 */

date_default_timezone_set('Asia/Ho_Chi_Minh');

require_once dirname(__DIR__, 3) . '/includes/site_config.php';

$publicBaseUrl = rtrim(kcs_config_env('KCS_PUBLIC_BASE_URL', 'https://koicares.xyz/HeThongChamSocCaKoi'), '/');

$vnp_Url = kcs_config_env('VNPAY_URL', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html');
$vnp_Returnurl = kcs_config_env('VNPAY_RETURN_URL', $publicBaseUrl . '/backend/api/payment/vnpay_return.php');
$vnp_TmnCode = kcs_config_env('VNPAY_TMN_CODE', '');
$vnp_HashSecret = kcs_config_env('VNPAY_HASH_SECRET', '');
$vnp_Configured = $vnp_Url !== '' && $vnp_Returnurl !== '' && $vnp_TmnCode !== '' && $vnp_HashSecret !== '';

$payos_client_id = kcs_config_env('PAYOS_CLIENT_ID', '');
$payos_api_key = kcs_config_env('PAYOS_API_KEY', '');
$payos_checksum_key = kcs_config_env('PAYOS_CHECKSUM_KEY', '');
$payos_webhook_url = kcs_config_env('PAYOS_WEBHOOK_URL', $publicBaseUrl . '/backend/api/payment/payos_webhook.php');
$payos_return_url = kcs_config_env('PAYOS_RETURN_URL', $publicBaseUrl . '/frontend/thanks.php');
$payos_cancel_url = kcs_config_env('PAYOS_CANCEL_URL', $publicBaseUrl . '/frontend/cancel.php');
$payos_Configured = $payos_client_id !== '' && $payos_api_key !== '' && $payos_checksum_key !== '';

$config = [
    'vnpay' => [
        'url' => $vnp_Url,
        'returnurl' => $vnp_Returnurl,
        'tmncode' => $vnp_TmnCode,
        'hashsecret' => $vnp_HashSecret,
        'configured' => $vnp_Configured,
    ],
    'payos' => [
        'client_id' => $payos_client_id,
        'api_key' => $payos_api_key,
        'checksum_key' => $payos_checksum_key,
        'webhook_url' => $payos_webhook_url,
        'return_url' => $payos_return_url,
        'cancel_url' => $payos_cancel_url,
        'configured' => $payos_Configured,
    ],
];
