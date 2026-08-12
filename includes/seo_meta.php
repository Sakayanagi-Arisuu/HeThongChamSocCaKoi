<?php
declare(strict_types=1);

require_once __DIR__ . '/site_config.php';

if (!function_exists('kcs_seo_escape')) {
    function kcs_seo_escape($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('kcs_seo_excerpt')) {
    function kcs_seo_excerpt($value, int $limit = 165): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$value)));
        if ($text === '') {
            return 'KoiCareS giúp người nuôi cá Koi mua sắm, theo dõi hồ cá, quản lý đơn hàng và nhận tư vấn chăm sóc chuyên nghiệp.';
        }
        if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $limit) {
            return rtrim(mb_substr($text, 0, $limit - 1, 'UTF-8')) . '…';
        }
        if (!function_exists('mb_strlen') && strlen($text) > $limit) {
            return rtrim(substr($text, 0, $limit - 1)) . '...';
        }
        return $text;
    }
}

if (!function_exists('kcs_seo_image_url')) {
    function kcs_seo_image_url($image): string
    {
        $image = trim((string)$image);
        if ($image === '') {
            return kcs_site_config()['default_image'];
        }
        if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://')) {
            return $image;
        }
        return kcs_public_url($image);
    }
}

if (!function_exists('kcs_current_public_url')) {
    function kcs_current_public_url(): string
    {
        $uri = strtok($_SERVER['REQUEST_URI'] ?? '/HeThongChamSocCaKoi/', '?') ?: '/HeThongChamSocCaKoi/';
        $appPath = kcs_site_config()['app_path'];
        if (str_starts_with($uri, $appPath)) {
            $uri = substr($uri, strlen($appPath));
        }
        return kcs_public_url($uri);
    }
}

if (!function_exists('kcs_render_seo_meta')) {
    function kcs_render_seo_meta(array $meta = []): void
    {
        $site = kcs_site_config();
        $title = trim((string)($meta['title'] ?? $site['site_name']));
        $description = kcs_seo_excerpt($meta['description'] ?? '');
        $canonical = trim((string)($meta['canonical'] ?? kcs_current_public_url()));
        $image = kcs_seo_image_url($meta['image'] ?? '');
        $type = trim((string)($meta['type'] ?? 'website'));
        $siteName = $site['site_name'];

        echo "\n";
        echo '<meta name="description" content="' . kcs_seo_escape($description) . '">' . "\n";
        echo '<link rel="canonical" href="' . kcs_seo_escape($canonical) . '">' . "\n";
        echo '<meta property="og:site_name" content="' . kcs_seo_escape($siteName) . '">' . "\n";
        echo '<meta property="og:type" content="' . kcs_seo_escape($type) . '">' . "\n";
        echo '<meta property="og:title" content="' . kcs_seo_escape($title) . '">' . "\n";
        echo '<meta property="og:description" content="' . kcs_seo_escape($description) . '">' . "\n";
        echo '<meta property="og:url" content="' . kcs_seo_escape($canonical) . '">' . "\n";
        echo '<meta property="og:image" content="' . kcs_seo_escape($image) . '">' . "\n";
        echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
        echo '<meta name="twitter:title" content="' . kcs_seo_escape($title) . '">' . "\n";
        echo '<meta name="twitter:description" content="' . kcs_seo_escape($description) . '">' . "\n";
        echo '<meta name="twitter:image" content="' . kcs_seo_escape($image) . '">' . "\n";

        if (!empty($meta['json_ld']) && is_array($meta['json_ld'])) {
            echo '<script type="application/ld+json">' . json_encode($meta['json_ld'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
        }

        $GLOBALS['kcs_header_rendered_seo'] = true;
    }
}
