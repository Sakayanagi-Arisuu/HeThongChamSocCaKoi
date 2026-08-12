<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/site_config.php';

header('Content-Type: application/xml; charset=UTF-8');

$urls = [
    ['loc' => kcs_public_url('/'), 'priority' => '1.0', 'changefreq' => 'daily'],
    ['loc' => kcs_public_url('/frontend/customer/shopping/products.php'), 'priority' => '0.9', 'changefreq' => 'daily'],
    ['loc' => kcs_public_url('/frontend/customer/shopping/promotions.php'), 'priority' => '0.7', 'changefreq' => 'daily'],
    ['loc' => kcs_public_url('/frontend/customer/shopping/policies.php'), 'priority' => '0.6', 'changefreq' => 'monthly'],
    ['loc' => kcs_public_url('/frontend/about.php'), 'priority' => '0.5', 'changefreq' => 'monthly'],
    ['loc' => kcs_public_url('/frontend/privacy.html'), 'priority' => '0.3', 'changefreq' => 'yearly'],
    ['loc' => kcs_public_url('/frontend/terms.html'), 'priority' => '0.3', 'changefreq' => 'yearly'],
];

if (isset($conn)) {
    $productSql = "
        SELECT ProductID
        FROM Product
        ORDER BY ProductID DESC
        LIMIT 1000
    ";
    if ($result = $conn->query($productSql)) {
        while ($row = $result->fetch_assoc()) {
            $urls[] = [
                'loc' => kcs_public_url('/frontend/customer/shopping/product_detail.php?id=' . (int)$row['ProductID']),
                'priority' => '0.8',
                'changefreq' => 'weekly',
            ];
        }
        $result->free();
    }

    $shopSql = "
        SELECT UserID, CreatedAt
        FROM Users
        WHERE Role = 'Shop' AND IsDeleted = 0
        ORDER BY UserID DESC
        LIMIT 500
    ";
    if ($result = $conn->query($shopSql)) {
        while ($row = $result->fetch_assoc()) {
            $lastmod = $row['CreatedAt'] ?? null;
            $urls[] = [
                'loc' => kcs_public_url('/frontend/customer/shopping/shop.php?shop_id=' . (int)$row['UserID']),
                'priority' => '0.7',
                'changefreq' => 'weekly',
                'lastmod' => $lastmod ? date('Y-m-d', strtotime($lastmod)) : null,
            ];
        }
        $result->free();
    }
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $url) {
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($url['loc'], ENT_XML1, 'UTF-8') . "</loc>\n";
    if (!empty($url['lastmod'])) {
        echo '    <lastmod>' . htmlspecialchars((string)$url['lastmod'], ENT_XML1, 'UTF-8') . "</lastmod>\n";
    }
    echo '    <changefreq>' . htmlspecialchars((string)$url['changefreq'], ENT_XML1, 'UTF-8') . "</changefreq>\n";
    echo '    <priority>' . htmlspecialchars((string)$url['priority'], ENT_XML1, 'UTF-8') . "</priority>\n";
    echo "  </url>\n";
}
echo '</urlset>';
