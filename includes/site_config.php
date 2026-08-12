<?php
declare(strict_types=1);

if (!function_exists('kcs_site_env_values')) {
    function kcs_site_env_values(): array
    {
        static $values = null;
        if (is_array($values)) {
            return $values;
        }

        $values = [];
        $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
        if (!is_readable($path)) {
            return $values;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines)) {
            return $values;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $pos));
            if ($key === '' || !preg_match('/^[A-Z0-9_]+$/i', $key)) {
                continue;
            }

            $value = trim(substr($line, $pos + 1));
            $first = $value[0] ?? '';
            $last = $value !== '' ? $value[strlen($value) - 1] : '';
            if (($first === '"' || $first === "'") && $last === $first) {
                $value = substr($value, 1, -1);
            }
            $values[$key] = $value;
        }

        return $values;
    }
}

if (!function_exists('kcs_config_env')) {
    function kcs_config_env(string $key, string $default = ''): string
    {
        $fileValues = kcs_site_env_values();
        $sources = [
            $fileValues[$key] ?? '',
            getenv($key) ?: '',
            $_SERVER[$key] ?? '',
            $_ENV[$key] ?? '',
        ];

        foreach ($sources as $value) {
            $value = trim((string)$value);
            if ($value !== '') {
                return $value;
            }
        }

        return $default;
    }
}

if (!function_exists('kcs_site_config')) {
    function kcs_site_config(): array
    {
        static $config = null;
        if (is_array($config)) {
            return $config;
        }

        $baseUrl = rtrim(kcs_config_env('KCS_PUBLIC_BASE_URL', 'https://koicares.xyz/HeThongChamSocCaKoi'), '/');
        $supportPhone = kcs_config_env('KCS_SUPPORT_PHONE', '0792.299.564');
        $supportEmail = kcs_config_env('KCS_SUPPORT_EMAIL', 'quynht9343@ut.edu.vn');

        $socials = [
            'facebook' => ['label' => 'Facebook', 'url' => kcs_config_env('KCS_FACEBOOK_URL'), 'icon' => 'fa-brands fa-facebook-f'],
            'zalo' => ['label' => 'Zalo', 'url' => kcs_config_env('KCS_ZALO_URL'), 'icon' => 'zalo'],
            'tiktok' => ['label' => 'TikTok', 'url' => kcs_config_env('KCS_TIKTOK_URL'), 'icon' => 'fa-brands fa-tiktok'],
            'youtube' => ['label' => 'YouTube', 'url' => kcs_config_env('KCS_YOUTUBE_URL'), 'icon' => 'fa-brands fa-youtube'],
            'instagram' => ['label' => 'Instagram', 'url' => kcs_config_env('KCS_INSTAGRAM_URL'), 'icon' => 'fa-brands fa-instagram'],
        ];

        $config = [
            'brand' => 'KoiCareS',
            'brand_full' => 'KoiCareS Professional System',
            'site_name' => 'KoiCareS Marketplace',
            'base_url' => $baseUrl,
            'app_path' => '/HeThongChamSocCaKoi',
            'support_phone' => $supportPhone,
            'support_phone_href' => 'tel:' . preg_replace('/[^\d+]/', '', $supportPhone),
            'support_email' => $supportEmail,
            'support_email_href' => 'mailto:' . $supportEmail,
            'address' => 'TP. Hồ Chí Minh, Việt Nam',
            'default_image' => $baseUrl . '/assets/images/koi_hero.jpg',
            'socials' => array_filter($socials, static fn(array $item): bool => trim((string)$item['url']) !== ''),
            'policies' => [
                'shipping' => '/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#shipping',
                'live_koi' => '/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#live-koi',
                'returns' => '/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#returns',
                'buyer_protection' => '/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#buyer-protection',
                'seller_responsibility' => '/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#seller-responsibility',
            ],
        ];

        return $config;
    }
}

if (!function_exists('kcs_public_url')) {
    function kcs_public_url(string $path = ''): string
    {
        $config = kcs_site_config();
        $path = trim($path);
        if ($path === '') {
            return $config['base_url'];
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $normalizedPath = '/' . ltrim($path, '/');
        $appPath = rtrim((string)($config['app_path'] ?? ''), '/');
        if ($appPath !== '' && ($normalizedPath === $appPath || str_starts_with($normalizedPath, $appPath . '/'))) {
            $normalizedPath = substr($normalizedPath, strlen($appPath));
            if ($normalizedPath === false || $normalizedPath === '') {
                $normalizedPath = '/';
            }
        }

        return $config['base_url'] . '/' . ltrim($normalizedPath, '/');
    }
}

if (!function_exists('kcs_app_url')) {
    function kcs_app_url(string $path = ''): string
    {
        $appPath = kcs_site_config()['app_path'];
        return $appPath . ($path !== '' ? '/' . ltrim($path, '/') : '');
    }
}
