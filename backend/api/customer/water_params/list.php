<?php
// FILE: backend/api/customer/water_params/list.php
// VERSION: V2.0 - VIRTUAL MERGE STRATEGY (Giải quyết dữ liệu thưa)
// AUTHOR: KoiCare System Dev Team

error_reporting(E_ALL);
ini_set('display_errors', '0');
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($m, $c = 400) {
    http_response_code($c);
    echo json_encode(['error' => $m], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (!isset($_SESSION['username'])) fail('Chưa đăng nhập', 401);

    $u = $_SESSION['username'];
    $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
    $st->bind_param("s", $u);
    $st->execute();
    $user = $st->get_result()->fetch_assoc();
    if (!$user) fail('Không tìm thấy tài khoản', 404);
    $uid = (int)$user['UserID'];

    // Lọc theo hồ cụ thể nếu có
    $pondFilter = isset($_GET['pond_id']) ? (int)$_GET['pond_id'] : 0;
    
    $sql = "SELECT WP.*, P.PondName
            FROM WaterParameter WP
            JOIN Pond P ON WP.PondID = P.PondID
            WHERE P.UserID = ?";
    
    $params = [$uid];
    $types = "i";

    if ($pondFilter > 0) {
        $sql .= " AND WP.PondID = ?";
        $params[] = $pondFilter;
        $types .= "i";
    }

    // Lấy 50 bản ghi gần nhất để phân tích
    $sql .= " ORDER BY WP.RecordedAt DESC, WP.ParameterID DESC LIMIT 50";

    $st = $conn->prepare($sql);
    $st->bind_param($types, ...$params);
    $st->execute();
    $rs = $st->get_result();
    
    $rawHistory = [];
    while ($r = $rs->fetch_assoc()) {
        $rawHistory[] = $r;
    }

    // --- LOGIC HỢP NHẤT ẢO (VIRTUAL MERGE) ---
    // Mục tiêu: Tạo ra một bản ghi "Latest Context" chứa thông tin mới nhất của từng chỉ số
    // trong vòng 48h qua.
    
    $mergedContext = []; // Key là PondID
    
    // Danh sách các trường thông số cần hợp nhất
    $paramFields = [
        'pH', 'Temperature', 'Ammonia', 'Nitrite', 'Nitrate', 
        'Phosphate', 'Hardness', 'Salt', 'Oxygen', 'CO2', 'CH', 'GH'
    ];

    // Duyệt ngược từ mới nhất -> cũ nhất
    foreach ($rawHistory as $row) {
        $pid = $row['PondID'];
        
        if (!isset($mergedContext[$pid])) {
            // Khởi tạo context cho hồ này bằng bản ghi mới nhất (làm khung xương)
            $mergedContext[$pid] = $row;
            $mergedContext[$pid]['_is_merged'] = true; // Đánh dấu là bản ghi ảo
            $mergedContext[$pid]['_sources'] = []; // Để debug xem giá trị lấy từ đâu
        }
        
        // Tính tuổi của bản ghi này (so với hiện tại)
        $recTime = strtotime($row['RecordedAt']);
        $now = time();
        $hoursDiff = ($now - $recTime) / 3600;

        // Chỉ lấy dữ liệu "tươi" trong vòng 48h (TTL)
        if ($hoursDiff <= 48) {
            foreach ($paramFields as $field) {
                // Nếu trong context hiện tại giá trị đang NULL hoặc rỗng
                // VÀ bản ghi lịch sử này có giá trị
                if (
                    (is_null($mergedContext[$pid][$field]) || $mergedContext[$pid][$field] === '') && 
                    (!is_null($row[$field]) && $row[$field] !== '')
                ) {
                    // -> LẤY TRÁM VÀO
                    $mergedContext[$pid][$field] = $row[$field];
                    // (Optional) Ghi chú nguồn gốc dữ liệu nếu muốn hiển thị UI chi tiết
                    $mergedContext[$pid]['_sources'][$field] = $row['RecordedAt'];
                }
            }
        }
    }

    // --- CHUẨN BỊ KẾT QUẢ TRẢ VỀ ---
    
    // Nếu Client yêu cầu 1 hồ cụ thể -> Trả về object Context + History
    if ($pondFilter > 0) {
        $finalContext = isset($mergedContext[$pondFilter]) ? $mergedContext[$pondFilter] : null;
        echo json_encode([
            'success' => true,
            'latest_merged' => $finalContext, // Bản ghi "hợp nhất" dùng để hiển thị Card chính
            'history' => $rawHistory          // Lịch sử thô dùng để hiển thị danh sách bên dưới
        ], JSON_UNESCAPED_UNICODE);
    } 
    // Nếu Client lấy danh sách tất cả -> Trả về danh sách các Context đã hợp nhất
    else {
        echo json_encode(array_values($mergedContext), JSON_UNESCAPED_UNICODE);
    }

} catch (Throwable $e) {
    fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
?>