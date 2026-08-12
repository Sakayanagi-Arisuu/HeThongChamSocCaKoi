-- Demo variants for the shopping module.
-- Safe to run more than once.

UPDATE ProductVariant
SET
  SKU = 'P37-25KG',
  VariantName = 'Túi 2.5kg',
  AttributesJson = JSON_OBJECT('note', 'Hạt nổi tăng màu'),
  Price = 89000,
  Stock = 40,
  IsDefault = 1,
  Status = 'active',
  UpdatedAt = NOW()
WHERE ProductID = 37 AND IsDefault = 1
LIMIT 1;

INSERT INTO ProductVariant (ProductID, SKU, VariantName, AttributesJson, Price, Stock, ImageURL, IsDefault, Status)
SELECT 37, 'P37-1KG', 'Túi 1kg', JSON_OBJECT('note', 'Dùng thử / hồ nhỏ'), 42000, 25, ImageURL, 0, 'active'
FROM Product
WHERE ProductID = 37
  AND NOT EXISTS (
    SELECT 1 FROM ProductVariant WHERE ProductID = 37 AND SKU = 'P37-1KG'
  );

UPDATE ProductVariant
SET VariantName = 'Túi 1kg',
    AttributesJson = JSON_OBJECT('note', 'Dùng thử / hồ nhỏ'),
    Price = 42000,
    Stock = 25,
    Status = 'active',
    UpdatedAt = NOW()
WHERE ProductID = 37 AND SKU = 'P37-1KG';

INSERT INTO ProductVariant (ProductID, SKU, VariantName, AttributesJson, Price, Stock, ImageURL, IsDefault, Status)
SELECT 37, 'P37-5KG', 'Túi 5kg', JSON_OBJECT('note', 'Tiết kiệm cho hồ lớn'), 165000, 30, ImageURL, 0, 'active'
FROM Product
WHERE ProductID = 37
  AND NOT EXISTS (
    SELECT 1 FROM ProductVariant WHERE ProductID = 37 AND SKU = 'P37-5KG'
  );

UPDATE ProductVariant
SET VariantName = 'Túi 5kg',
    AttributesJson = JSON_OBJECT('note', 'Tiết kiệm cho hồ lớn'),
    Price = 165000,
    Stock = 30,
    Status = 'active',
    UpdatedAt = NOW()
WHERE ProductID = 37 AND SKU = 'P37-5KG';

UPDATE ProductVariant
SET
  SKU = 'P39-RS602',
  VariantName = 'RS602',
  AttributesJson = JSON_OBJECT('note', 'Máy mini cho bể nhỏ'),
  Price = 59999,
  Stock = 35,
  IsDefault = 1,
  Status = 'active',
  UpdatedAt = NOW()
WHERE ProductID = 39 AND IsDefault = 1
LIMIT 1;

INSERT INTO ProductVariant (ProductID, SKU, VariantName, AttributesJson, Price, Stock, ImageURL, IsDefault, Status)
SELECT 39, 'P39-RS603', 'RS603', JSON_OBJECT('note', 'Lưu lượng trung bình'), 79000, 30, ImageURL, 0, 'active'
FROM Product
WHERE ProductID = 39
  AND NOT EXISTS (
    SELECT 1 FROM ProductVariant WHERE ProductID = 39 AND SKU = 'P39-RS603'
  );

UPDATE ProductVariant
SET VariantName = 'RS603',
    AttributesJson = JSON_OBJECT('note', 'Lưu lượng trung bình'),
    Price = 79000,
    Stock = 30,
    Status = 'active',
    UpdatedAt = NOW()
WHERE ProductID = 39 AND SKU = 'P39-RS603';

INSERT INTO ProductVariant (ProductID, SKU, VariantName, AttributesJson, Price, Stock, ImageURL, IsDefault, Status)
SELECT 39, 'P39-RS605', 'RS605', JSON_OBJECT('note', 'Công suất cao hơn'), 119000, 25, ImageURL, 0, 'active'
FROM Product
WHERE ProductID = 39
  AND NOT EXISTS (
    SELECT 1 FROM ProductVariant WHERE ProductID = 39 AND SKU = 'P39-RS605'
  );

UPDATE ProductVariant
SET VariantName = 'RS605',
    AttributesJson = JSON_OBJECT('note', 'Công suất cao hơn'),
    Price = 119000,
    Stock = 25,
    Status = 'active',
    UpdatedAt = NOW()
WHERE ProductID = 39 AND SKU = 'P39-RS605';

UPDATE Product p
JOIN (
  SELECT
    ProductID,
    SUM(Stock) AS TotalStock,
    COALESCE(MAX(CASE WHEN IsDefault = 1 THEN Price END), MIN(Price)) AS DisplayPrice
  FROM ProductVariant
  WHERE ProductID IN (37, 39) AND Status = 'active'
  GROUP BY ProductID
) v ON v.ProductID = p.ProductID
SET p.Stock = v.TotalStock,
    p.Price = v.DisplayPrice;
