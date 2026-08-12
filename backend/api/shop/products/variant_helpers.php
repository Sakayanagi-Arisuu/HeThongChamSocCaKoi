<?php

function koi_parse_product_variants(string $rawJson, float $basePrice, int $baseStock, ?string $baseImage, int $productId): array
{
    $decoded = json_decode($rawJson, true);
    $items = is_array($decoded) ? $decoded : [];
    $variants = [];

    foreach ($items as $idx => $item) {
        if (!is_array($item)) {
            continue;
        }

        $name = trim((string)($item['VariantName'] ?? ''));
        $sku = trim((string)($item['SKU'] ?? ''));
        $attrText = trim((string)($item['AttributesText'] ?? ''));
        $price = (float)($item['Price'] ?? 0);
        $stock = max(0, (int)($item['Stock'] ?? 0));

        if ($name === '' && $sku === '' && $price <= 0 && $stock <= 0 && $attrText === '') {
            continue;
        }

        if ($name === '') {
            $name = 'Phan loai ' . ($idx + 1);
        }
        if ($sku === '') {
            $sku = 'P' . $productId . '-V' . ($idx + 1);
        }
        if ($price <= 0) {
            $price = $basePrice;
        }

        $attrs = $attrText !== ''
            ? json_encode(['note' => $attrText], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;

        $variants[] = [
            'VariantID' => max(0, (int)($item['VariantID'] ?? 0)),
            'SKU' => $sku,
            'VariantName' => $name,
            'AttributesJson' => $attrs,
            'Price' => $price,
            'Stock' => $stock,
            'ImageURL' => $baseImage,
            'IsDefault' => !empty($item['IsDefault']) ? 1 : 0,
        ];
    }

    if (empty($variants)) {
        $variants[] = [
            'VariantID' => 0,
            'SKU' => 'P' . $productId . '-DEFAULT',
            'VariantName' => 'Mac dinh',
            'AttributesJson' => null,
            'Price' => $basePrice,
            'Stock' => $baseStock,
            'ImageURL' => $baseImage,
            'IsDefault' => 1,
        ];
    }

    if (!array_filter($variants, fn($variant) => (int)$variant['IsDefault'] === 1)) {
        $variants[0]['IsDefault'] = 1;
    }

    $defaultSeen = false;
    foreach ($variants as &$variant) {
        if ((int)$variant['IsDefault'] === 1) {
            if ($defaultSeen) {
                $variant['IsDefault'] = 0;
            }
            $defaultSeen = true;
        }
    }
    unset($variant);

    return $variants;
}

function koi_save_product_variants(mysqli $conn, int $productId, array $variants): void
{
    $keptIds = [];

    $update = $conn->prepare("
        UPDATE ProductVariant
        SET SKU = ?, VariantName = ?, AttributesJson = ?, Price = ?, Stock = ?, ImageURL = ?, IsDefault = ?, Status = 'active', UpdatedAt = NOW()
        WHERE VariantID = ? AND ProductID = ?
    ");

    $insert = $conn->prepare("
        INSERT INTO ProductVariant (ProductID, SKU, VariantName, AttributesJson, Price, Stock, ImageURL, IsDefault, Status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')
    ");

    foreach ($variants as $variant) {
        $variantId = (int)$variant['VariantID'];
        $sku = $variant['SKU'];
        $name = $variant['VariantName'];
        $attrs = $variant['AttributesJson'];
        $price = (float)$variant['Price'];
        $stock = (int)$variant['Stock'];
        $image = $variant['ImageURL'];
        $isDefault = (int)$variant['IsDefault'];

        if ($variantId > 0) {
            $update->bind_param("sssdisiii", $sku, $name, $attrs, $price, $stock, $image, $isDefault, $variantId, $productId);
            $update->execute();
            if ($update->affected_rows >= 0) {
                $keptIds[] = $variantId;
            }
            continue;
        }

        $insert->bind_param("isssdisi", $productId, $sku, $name, $attrs, $price, $stock, $image, $isDefault);
        $insert->execute();
        $keptIds[] = (int)$insert->insert_id;
    }

    $update->close();
    $insert->close();

    if (!empty($keptIds)) {
        $idList = implode(',', array_map('intval', $keptIds));
        $conn->query("
            UPDATE ProductVariant
            SET Status = 'inactive', IsDefault = 0, UpdatedAt = NOW()
            WHERE ProductID = {$productId}
              AND VariantID NOT IN ({$idList})
        ");
    }

    $summary = $conn->prepare("
        SELECT
            SUM(Stock) AS TotalStock,
            COALESCE(
                MAX(CASE WHEN IsDefault = 1 THEN Price END),
                MIN(Price)
            ) AS DisplayPrice
        FROM ProductVariant
        WHERE ProductID = ? AND Status = 'active'
    ");
    $summary->bind_param("i", $productId);
    $summary->execute();
    $row = $summary->get_result()->fetch_assoc();
    $summary->close();

    if ($row) {
        $totalStock = max(0, (int)($row['TotalStock'] ?? 0));
        $displayPrice = (float)($row['DisplayPrice'] ?? 0);
        $productUpdate = $conn->prepare("UPDATE Product SET Price = ?, Stock = ? WHERE ProductID = ?");
        $productUpdate->bind_param("dii", $displayPrice, $totalStock, $productId);
        $productUpdate->execute();
        $productUpdate->close();
    }
}
