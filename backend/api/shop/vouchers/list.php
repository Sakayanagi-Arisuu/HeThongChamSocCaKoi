<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\vouchers\list.php
header('Content-Type: application/json; charset=utf-8');
session_start();

require_once '../../../../includes/db.php';

function json_response($arr, $code = 200) {
    http_response_code($code);
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = $_SESSION['userid'] ?? $_SESSION['user_id'] ?? null;
$role   = $_SESSION['role']   ?? $_SESSION['Role']      ?? 'Customer';

if (!$userId || !in_array($role, ['Admin', 'Shop'], true)) {
    json_response(['success' => false, 'error' => 'Bạn không có quyền truy cập.'], 403);
}

$page    = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = isset($_GET['per_page']) ? max(1, min(50, (int)$_GET['per_page'])) : 10;

$status = $_GET['status'] ?? '';
$scope  = $_GET['scope']  ?? 'all';   // all | system | shop
$scope  = $scope === '' ? 'all' : $scope;

$search = trim($_GET['search'] ?? '');

// sort param: ví dụ "CreatedAt|DESC"
$sortParam = isset($_GET['sort']) ? trim($_GET['sort']) : 'CreatedAt|DESC';

// Mapping sort an toàn
$sortMap = [
    'CreatedAt|DESC' => 'v.CreatedAt DESC',
    'StartDate|ASC'  => 'v.StartDate ASC',
    'EndDate|ASC'    => 'v.EndDate ASC',
    'Code|ASC'       => 'v.Code ASC',
    'Usage|DESC'     => 'v.UsedCount DESC'
];

$orderBySql = $sortMap['CreatedAt|DESC'];
if ($sortParam !== '' && isset($sortMap[$sortParam])) {
    $orderBySql = $sortMap[$sortParam];
}

$offset = ($page - 1) * $perPage;

// --- Build WHERE ---
$where  = [];
$params = [];
$types  = '';

$uid = (int)$userId;

if ($role === 'Shop') {
    // Shop có thể xem:
    // - Tất cả: mã hệ thống + mã của chính shop
    // - Mã hệ thống: Scope = 'system'
    // - Mã shop: Scope = 'shop' AND ShopID = current user
    if ($scope === 'system') {
        $where[] = "v.Scope = 'system'";
    } elseif ($scope === 'shop') {
        $where[]  = "v.Scope = 'shop' AND v.ShopID = ?";
        $params[] = $uid;
        $types   .= 'i';
    } else { // all
        $where[]  = "(v.Scope = 'system' OR (v.Scope = 'shop' AND v.ShopID = ?))";
        $params[] = $uid;
        $types   .= 'i';
    }
} else {
    // Admin
    if ($scope === 'system') {
        $where[] = "v.Scope = 'system'";
    } elseif ($scope === 'shop') {
        // Sau này có thể bổ sung filter theo ShopID cụ thể
        $where[] = "v.Scope = 'shop'";
    }
}

if ($status !== '') {
    $where[]   = "v.Status = ?";
    $params[]  = $status;
    $types    .= 's';
}

if ($search !== '') {
    // Tìm theo mã và ghi chú
    $where[]   = "(v.Code LIKE CONCAT('%',?,'%') OR v.Note LIKE CONCAT('%',?,'%'))";
    $params[]  = $search;
    $params[]  = $search;
    $types    .= 'ss';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// --- Count total (theo bộ lọc hiện tại) ---
$sqlCount = "SELECT COUNT(*) AS cnt FROM Voucher v $whereSql";
$stmt = $conn->prepare($sqlCount);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res   = $stmt->get_result()->fetch_assoc();
$total = (int)($res['cnt'] ?? 0);
$stmt->close();

// --- Query items ---
$sql = "SELECT 
            v.*,
            u.FullName AS CreatedByName,
            s.FullName AS ShopName
        FROM Voucher v
        LEFT JOIN Users u ON v.CreatedByUserID = u.UserID
        LEFT JOIN Users s ON v.ShopID        = s.UserID
        $whereSql
        ORDER BY $orderBySql
        LIMIT ? OFFSET ?";

$types2   = $types . 'ii';
$params2  = $params;
$params2[] = $perPage;
$params2[] = $offset;

$stmt = $conn->prepare($sql);
if ($types2 !== '') {
    $stmt->bind_param($types2, ...$params2);
}
$stmt->execute();
$rs = $stmt->get_result();

$items = [];
while ($row = $rs->fetch_assoc()) {
    // Quyền thao tác do backend quyết định
    $canEdit = false;

    if ($role === 'Admin') {
        // Admin sửa được tất cả
        $canEdit = true;
    } elseif ($role === 'Shop') {
        // Shop chỉ được sửa mã Scope=shop của chính shop mình
        if ($row['Scope'] === 'shop' && (int)$row['ShopID'] === $uid) {
            $canEdit = true;
        }
    }

    // Gửi flag CanEdit sang frontend
    $row['CanEdit'] = $canEdit ? 1 : 0;

    $items[] = $row;
}
$stmt->close();


// --- Thống kê riêng cho SHOP: chỉ tính mã của shop đó ---
$shopTotal  = null;
$shopActive = null;

if ($role === 'Shop') {
    $sqlShop = "
        SELECT
            SUM(CASE WHEN Scope = 'shop' AND ShopID = ? THEN 1 ELSE 0 END) AS total,
            SUM(CASE WHEN Scope = 'shop' AND ShopID = ? AND Status = 'active' THEN 1 ELSE 0 END) AS active
        FROM Voucher
    ";
    $stmtShop = $conn->prepare($sqlShop);
    $stmtShop->bind_param('ii', $uid, $uid);
    $stmtShop->execute();
    $rowShop = $stmtShop->get_result()->fetch_assoc();
    $stmtShop->close();

    $shopTotal  = (int)($rowShop['total']  ?? 0);
    $shopActive = (int)($rowShop['active'] ?? 0);
}

json_response([
    'success'      => true,
    'items'        => $items,
    'page'         => $page,
    'per_page'     => $perPage,
    'total'        => $total,        // tổng theo bộ lọc hiện tại
    'sort'         => $sortParam,
    'shop_total'   => $shopTotal,    // chỉ khác null nếu role = Shop
    'shop_active'  => $shopActive
]);
