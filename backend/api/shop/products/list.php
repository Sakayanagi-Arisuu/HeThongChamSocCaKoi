<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\products\list.php
require_once '../../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

// Lấy user & role (để check quyền xem sản phẩm nếu là Shop)
$userId = null;
$role   = 'Customer';

if (!empty($_SESSION['username'])) {
    $stmtUser = $conn->prepare("SELECT UserID, Role FROM Users WHERE Username = ?");
    $stmtUser->bind_param("s", $_SESSION['username']);
    $stmtUser->execute();
    $u = $stmtUser->get_result()->fetch_assoc();
    if ($u) {
        $userId = (int)$u['UserID'];
        $role   = $u['Role'] ?? 'Customer';
    }
}

// 1. Nhận các tham số từ Frontend
$page      = max(1, (int)($_GET['page'] ?? 1));
$per_page  = min(50, max(5, (int)($_GET['per_page'] ?? 12)));
$q         = trim($_GET['q'] ?? '');
$category  = trim($_GET['category'] ?? '');
$requested_order_by = $_GET['order_by'] ?? 'recommend';
$order_by  = in_array($requested_order_by, ['recommend','ProductID','Price','Name','Stock','RatingAverage','SoldCount'], true)
    ? $requested_order_by
    : 'recommend';
$order_dir = (strtoupper($_GET['order_dir'] ?? 'DESC') === 'ASC') ? 'ASC' : 'DESC';

$min_price = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? (float)$_GET['min_price'] : null;
$max_price = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float)$_GET['max_price'] : null;
$in_stock  = trim($_GET['in_stock'] ?? '');
$scope     = trim((string)($_GET['scope'] ?? ''));
$isPublicCatalog = in_array($scope, ['public', 'marketplace'], true);

// [FIX] Nhận tham số địa chỉ shop
$shop_address = trim($_GET['shop_address'] ?? '');

// 2. Xây dựng câu truy vấn động
$where  = "WHERE 1=1";
$params = [];
$types  = "";

// Nếu là tài khoản Shop -> chỉ xem được sản phẩm của chính mình
if ($role === 'Shop' && $userId && !$isPublicCatalog) {
    $where   .= " AND P.ShopID = ?";
    $params[] = $userId;
    $types   .= "i";
}

// Lọc theo từ khóa (Tên hoặc Mô tả)
if ($q !== '') {
    $where   .= " AND (P.Name LIKE CONCAT('%', ?, '%') OR P.Description LIKE CONCAT('%', ?, '%'))";
    $params[] = $q;
    $params[] = $q;
    $types   .= "ss";
}

// Lọc theo danh mục
if ($category !== '') {
    $where   .= " AND P.CategoryID = ?";
    $params[] = (int)$category;
    $types   .= "i";
}

// Lọc theo khoảng giá
if ($min_price !== null && $min_price >= 0) {
    $where   .= " AND P.Price >= ?";
    $params[] = $min_price;
    $types   .= "d";
}
if ($max_price !== null && $max_price > 0) {
    $where   .= " AND P.Price <= ?";
    $params[] = $max_price;
    $types   .= "d";
}

// Lọc theo tồn kho
if ($in_stock === '1') {
    $where .= " AND P.Stock > 0";
}

// [FIX] Lọc theo địa chỉ Shop (QUAN TRỌNG)
// Sử dụng bảng Users (U) đã được JOIN ở dưới để lọc theo cột Address
if ($shop_address !== '') {
    $where   .= " AND U.Address LIKE CONCAT('%', ?, '%')";
    $params[] = $shop_address;
    $types   .= "s";
}

$canPersonalize = ($role === 'Customer' && $userId && $order_by === 'recommend');
if ($order_by === 'recommend' && !$canPersonalize) {
    $order_by = 'ProductID';
}

// 3. Đếm tổng số bản ghi (Để phân trang)
// Cần JOIN Users ngay tại đây để đếm đúng nếu có lọc theo Address
$count_sql = "SELECT COUNT(*) AS cnt 
              FROM Product P 
              LEFT JOIN Users U ON P.ShopID = U.UserID 
              $where";

$st = $conn->prepare($count_sql);
if ($types) {
    $st->bind_param($types, ...$params);
}
$st->execute();
$total = (int)$st->get_result()->fetch_assoc()['cnt'];

// Tính offset phân trang
$offset = ($page - 1) * $per_page;

// 4. Lấy dữ liệu chi tiết
// Chuẩn bị phần SELECT dấu tim (Yêu thích)
$wishlistSelect = $userId
    ? "CASE WHEN W.ProductID IS NULL THEN 0 ELSE 1 END AS IsFavorite,"
    : "0 AS IsFavorite,";

// Chuẩn bị JOIN wishlist nếu đã đăng nhập
$wishlistJoin = $userId
    ? "LEFT JOIN Wishlist W ON W.ProductID = P.ProductID AND W.UserID = " . (int)$userId
    : "";

$personalScoreSelect = "0 AS PersonalScore,";
$personalJoin = "";
$personalParams = [];
$personalTypes = "";
if ($role === 'Customer' && $userId) {
    $personalScoreSelect = "COALESCE(PREF.AffinityScore, 0) AS PersonalScore,";
    $personalJoin = "
        LEFT JOIN (
            SELECT WP.CategoryID, COUNT(*) AS AffinityScore
            FROM Wishlist WJ
            JOIN Product WP ON WP.ProductID = WJ.ProductID
            WHERE WJ.UserID = ?
            GROUP BY WP.CategoryID
        ) PREF ON PREF.CategoryID = P.CategoryID
    ";
    $personalParams[] = $userId;
    $personalTypes .= "i";
}

$orderColumnMap = [
    'ProductID' => 'P.ProductID',
    'Price' => 'P.Price',
    'Name' => 'P.Name',
    'Stock' => 'P.Stock',
    'RatingAverage' => 'COALESCE(REVIEWS.RatingAverage, 0)',
    'SoldCount' => 'COALESCE(SALES.SoldCount, 0)',
];
$orderSql = $canPersonalize
    ? "COALESCE(PREF.AffinityScore, 0) DESC, CASE WHEN W.ProductID IS NULL THEN 0 ELSE 1 END ASC, COALESCE(REVIEWS.RatingAverage, 0) DESC, COALESCE(SALES.SoldCount, 0) DESC, P.ProductID DESC"
    : ($orderColumnMap[$order_by] ?? 'P.ProductID') . " $order_dir";

$sql = "
    SELECT 
        $wishlistSelect
        $personalScoreSelect
        (SELECT COUNT(*) FROM Wishlist W2 WHERE W2.ProductID = P.ProductID) AS FavoriteCount,
        P.*, 
        COALESCE(SALES.SoldCount, 0) AS ActualSoldCount,
        COALESCE(REVIEWS.RatingAverage, 0) AS RatingAverage,
        COALESCE(REVIEWS.RatingCount, 0) AS RatingCount,
        C.CategoryName, 
        U.FullName AS ShopName,
        U.Address AS ShopAddress
    FROM Product P
    LEFT JOIN (
        SELECT od.ProductID, SUM(od.Quantity) AS SoldCount
        FROM OrderDetail od
        JOIN Orders o ON o.OrderID = od.OrderID
        WHERE o.Status IN ('Delivered', 'Completed')
        GROUP BY od.ProductID
    ) SALES ON SALES.ProductID = P.ProductID
    LEFT JOIN (
        SELECT pr.ProductID, COUNT(*) AS RatingCount, AVG(pr.Rating) AS RatingAverage
        FROM ProductReview pr
        JOIN Orders ro ON ro.OrderID = pr.OrderID
        JOIN OrderDetail rod ON rod.OrderID = ro.OrderID AND rod.ProductID = pr.ProductID
        WHERE pr.Status = 'approved'
          AND pr.IsVerifiedPurchase = 1
          AND ro.Status IN ('Delivered', 'Completed')
        GROUP BY pr.ProductID
    ) REVIEWS ON REVIEWS.ProductID = P.ProductID
    LEFT JOIN Category C ON P.CategoryID = C.CategoryID
    LEFT JOIN Users U ON P.ShopID = U.UserID
    $personalJoin
    $wishlistJoin
    $where
    ORDER BY $orderSql
    LIMIT ? OFFSET ?
";

$st = $conn->prepare($sql);
$types2 = $personalTypes . $types . 'ii';
$params2 = [...$personalParams, ...$params, $per_page, $offset];
$st->bind_param($types2, ...$params2);
$st->execute();
$res = $st->get_result();

$data = [];
$hasWishlistSignal = false;
while ($row = $res->fetch_assoc()) {
    if (!empty($row['ImageURL'])) {
        $row['ImageURL'] = '/' . ltrim($row['ImageURL'], '/');
    }
    $row['IsFavorite']    = (int)($row['IsFavorite'] ?? 0);
    $row['FavoriteCount'] = (int)($row['FavoriteCount'] ?? 0);
    $row['PersonalScore'] = (int)($row['PersonalScore'] ?? 0);
    if ($row['PersonalScore'] > 0) {
        $hasWishlistSignal = true;
        $row['RecommendationReason'] = 'Theo sản phẩm bạn đã yêu thích';
    } elseif ($canPersonalize) {
        $row['RecommendationReason'] = 'Phổ biến trên KoiCareS';
    } else {
        $row['RecommendationReason'] = '';
    }
    $data[] = $row;
}

echo json_encode([
    'page'     => $page,
    'per_page' => $per_page,
    'total'    => $total,
    'items'    => $data,
    'personalization' => [
        'active' => $canPersonalize,
        'has_wishlist_signal' => $hasWishlistSignal,
    ],
], JSON_UNESCAPED_UNICODE);
