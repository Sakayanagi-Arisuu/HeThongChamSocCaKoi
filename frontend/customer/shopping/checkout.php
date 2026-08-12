<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\customer\shopping\checkout.php

require_once '../../../includes/check_login.php';
require_once '../../../includes/db.php';
require_once '../../../includes/security/csrf.php';
require_once '../../../backend/api/payment/config.php';
$firebaseClientConfig = require '../../../includes/firebase_config.php';

$userID = (int)($_SESSION['userid'] ?? 0);
$role = $_SESSION['role'] ?? 'Customer';

// Lấy orderID từ query (?order=...)
$orderID = isset($_GET['order']) ? (int)$_GET['order'] : 0;
if ($orderID <= 0) {
    die("Mã đơn hàng không hợp lệ.");
}

$errors = [];
if (!empty($_SESSION['checkout_payment_error'])) {
    $errors[] = (string)$_SESSION['checkout_payment_error'];
    unset($_SESSION['checkout_payment_error']);
}

// ===========================
// 0. LẤY THÔNG TIN USER & CHECK TRẠNG THÁI VERIFY
// ===========================
// Cần lấy IsPhoneVerified để quyết định logic OTP
$stmtUserBasic = $conn->prepare("SELECT Phone, IsPhoneVerified, Address, FullName FROM Users WHERE UserID = ? LIMIT 1");
$stmtUserBasic->bind_param("i", $userID);
$stmtUserBasic->execute();
$currentUserData = $stmtUserBasic->get_result()->fetch_assoc();
$stmtUserBasic->close();

$isUserVerified = isset($currentUserData['IsPhoneVerified']) && (int)$currentUserData['IsPhoneVerified'] === 1;
$userStoredPhone = $currentUserData['Phone'] ?? '';

// ===========================
// XỬ LÝ SUBMIT FORM (POST)
// ===========================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!kcs_csrf_is_valid($_POST['_csrf'] ?? '', 'commerce')) {
        $errors[] = "Phien thanh toan da het han hoac khong hop le. Vui long tai lai trang va thu lai.";
    }

    $receiverName      = trim($_POST['receiver_name'] ?? '');
    $receiverPhone     = trim($_POST['receiver_phone'] ?? '');
    
    // --- LOGIC GHÉP ĐỊA CHỈ TỪ 4 TRƯỜNG ---
    $addrStreet = trim($_POST['addr_street'] ?? '');
    $addrWard   = trim($_POST['addr_ward'] ?? '');
    $addrDist   = trim($_POST['addr_dist'] ?? '');
    $addrProv   = trim($_POST['addr_prov'] ?? '');
    
    // Nếu user chọn từ dropdown thì ghép lại, nếu không thì dùng input cũ (fallback)
    if ($addrStreet && $addrWard && $addrDist && $addrProv) {
        $receiverAddress = "$addrStreet, $addrWard, $addrDist, $addrProv";
    } else {
        $receiverAddress = trim($_POST['receiver_address'] ?? '');
    }
    // ---------------------------------------------

    $paymentMethod   = strtolower($_POST['payment_method'] ?? 'vietqr');
    $appliedVoucher  = strtoupper(trim($_POST['voucher_code'] ?? ''));

    // --- [UPDATED] KIỂM TRA OTP ---
    // Logic: Nếu User chưa Verify trong DB HOẶC SĐT nhập khác SĐT trong DB
    // Thì bắt buộc phải check Session OTP
    $needOtpCheck = true;

    if ($isUserVerified && $receiverPhone === $userStoredPhone) {
        $needOtpCheck = false; // Bỏ qua OTP vì đã xác thực và đúng số
    }

    if ($needOtpCheck) {
        // Kiểm tra session OTP đã verify chưa và có đúng số điện thoại đang nhập không
        if (!isset($_SESSION['otp_verified']) || !$_SESSION['otp_verified'] || ($_SESSION['otp_phone'] ?? '') !== $receiverPhone) {
            $errors[] = "SĐT này chưa được xác thực. Vui lòng gửi và nhập mã OTP.";
        }
    }
    // -------------------------

    if ($receiverName === '')     $errors[] = "Vui lòng nhập họ tên người nhận.";
    if ($receiverPhone === '')    $errors[] = "Vui lòng nhập số điện thoại.";
    if ($receiverAddress === '') $errors[] = "Vui lòng nhập đầy đủ địa chỉ nhận hàng.";

    // Thêm koipay vào danh sách payment method hợp lệ
    if (!in_array($paymentMethod, ['vietqr', 'vnpay', 'koipay'], true)) {
        $paymentMethod = 'vietqr';
    }
    if ($paymentMethod === 'vietqr' && empty($config['payos']['configured'])) {
        $errors[] = "Cổng VietQR đang tạm ngưng vì thiếu cấu hình thanh toán. Vui lòng chọn KoiPay hoặc thử lại sau.";
    }
    if ($paymentMethod === 'vnpay' && empty($config['vnpay']['configured'])) {
        $errors[] = "Cổng VNPay đang tạm ngưng vì thiếu cấu hình thanh toán. Vui lòng chọn KoiPay hoặc thử lại sau.";
    }

    if (!$errors) {
        // Kiểm tra quyền & trạng thái đơn
        $stmt = $conn->prepare("
            SELECT UserID, PaymentStatus
            FROM Orders
            WHERE OrderID = ?
            LIMIT 1
        ");
        $stmt->bind_param("i", $orderID);
        $stmt->execute();
        $orderCheck = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$orderCheck) {
            $errors[] = "Đơn hàng không tồn tại.";
        } elseif ((int)$orderCheck['UserID'] !== $userID && $role !== 'Admin') {
            $errors[] = "Bạn không có quyền xử lý đơn hàng này.";
        } elseif (strtoupper((string)$orderCheck['PaymentStatus']) === 'PAID') {
            $errors[] = "Đơn hàng này đã được thanh toán.";
        } else {
            // Cập nhật thông tin nhận hàng + phương thức lên bảng Orders
            $status          = 'Pending';
            $paymentStatus = 'PENDING';

            $stmtUp = $conn->prepare("
                UPDATE Orders
                SET ReceiverName      = ?,
                    ReceiverPhone     = ?,
                    ReceiverAddress = ?,
                    PaymentMethod     = ?,
                    Status            = ?,
                    PaymentStatus     = ?
                WHERE OrderID = ? AND UserID = ?
            ");
            $stmtUp->bind_param(
                "ssssssii",
                $receiverName,
                $receiverPhone,
                $receiverAddress,
                $paymentMethod,
                $status,
                $paymentStatus,
                $orderID,
                $userID
            );
            $stmtUp->execute();
            $stmtUp->close();

            // Cập nhật Phone & Address cho hồ sơ user để lần sau auto fill
            // [UPDATED] Nếu verify qua OTP session thì cập nhật luôn IsPhoneVerified = 1
            $updateVerified = "";
            if (isset($_SESSION['otp_verified']) && $_SESSION['otp_verified'] && ($_SESSION['otp_phone'] ?? '') === $receiverPhone) {
                $updateVerified = ", IsPhoneVerified = 1";
            }

            $sqlUserUpdate = "UPDATE Users SET Phone = ?, Address = ? $updateVerified WHERE UserID = ?";
            $stmtUser = $conn->prepare($sqlUserUpdate);
            $stmtUser->bind_param("ssi", $receiverPhone, $receiverAddress, $userID);
            $stmtUser->execute();
            $stmtUser->close();

            // ==============================
            // ÁP MÃ GIẢM GIÁ KHI NHẤN THANH TOÁN
            // ==============================
            if ($appliedVoucher !== '') {
                require_once '../../../backend/api/shop/vouchers/_calculate_discount.php';

                // Lấy SubTotal gốc của đơn (nếu chưa có thì dùng TotalAmount hiện tại)
                $stmtAmt = $conn->prepare("
                    SELECT COALESCE(SubTotal, TotalAmount) AS SubTotal
                    FROM Orders
                    WHERE OrderID = ?
                    LIMIT 1
                ");
                $stmtAmt->bind_param("i", $orderID);
                $stmtAmt->execute();
                $rowAmt = $stmtAmt->get_result()->fetch_assoc();
                $stmtAmt->close();

                $subtotal = isset($rowAmt['SubTotal']) ? (float)$rowAmt['SubTotal'] : 0.0;
                if ($subtotal <= 0) {
                    $errors[] = "Không xác định được giá trị đơn hàng để áp dụng mã giảm giá.";
                } else {
                    // Tính lại voucher ở server để đảm bảo an toàn
                    $calc = calculateVoucher($conn, $appliedVoucher, $subtotal, $orderID, $userID);

                    if (!$calc['success']) {
                        $errors[] = $calc['error'] ?? 'Mã giảm giá không còn hợp lệ, vui lòng kiểm tra lại.';
                    } else {
                        $discount = (float)$calc['discount_amount'];
                        $final    = (float)$calc['final_total'];
                        $vID      = (int)$calc['voucher']['id'];
                        $vCode    = $calc['voucher']['code'];

                        // Xoá mọi voucher cũ của đơn (nếu có)
                        $del = $conn->prepare("DELETE FROM OrderVoucher WHERE OrderID = ?");
                        $del->bind_param("i", $orderID);
                        $del->execute();
                        $del->close();

                        // Lưu bản ghi OrderVoucher mới
                        $ins = $conn->prepare("
                            INSERT INTO OrderVoucher (OrderID, VoucherID, CodeSnapshot, DiscountAmount)
                            VALUES (?, ?, ?, ?)
                        ");
                        $ins->bind_param("iisd", $orderID, $vID, $vCode, $discount);
                        $ins->execute();
                        $ins->close();

                        // Cập nhật đơn hàng: SubTotal cố định, TotalAmount = số tiền phải trả, + snapshot mã
                        $upVoucher = $conn->prepare("
                            UPDATE Orders
                            SET SubTotal          = COALESCE(SubTotal, ?),
                                VoucherDiscount   = ?,
                                VoucherCodeSnapshot = ?,
                                TotalAmount       = ?
                            WHERE OrderID = ?
                        ");
                        $upVoucher->bind_param("ddsdi", $subtotal, $discount, $vCode, $final, $orderID);
                        $upVoucher->execute();
                        $upVoucher->close();
                    }
                }
            } else {
                // Nếu user KHÔNG chọn mã => xoá voucher cũ (nếu từng áp)
                $del = $conn->prepare("DELETE FROM OrderVoucher WHERE OrderID = ?");
                $del->bind_param("i", $orderID);
                $del->execute();
                $del->close();

                // Reset thông tin voucher về mặc định (TotalAmount = SubTotal nếu có)
                $stmtAmt = $conn->prepare("
                    SELECT COALESCE(SubTotal, TotalAmount) AS SubTotal
                    FROM Orders
                    WHERE OrderID = ?
                    LIMIT 1
                ");
                $stmtAmt->bind_param("i", $orderID);
                $stmtAmt->execute();
                $rowAmt = $stmtAmt->get_result()->fetch_assoc();
                $stmtAmt->close();

                if ($rowAmt) {
                    $subtotal = (float)$rowAmt['SubTotal'];
                    $reset = $conn->prepare("
                        UPDATE Orders
                        SET VoucherDiscount = 0,
                            VoucherCodeSnapshot = NULL,
                            TotalAmount = ?
                        WHERE OrderID = ?
                    ");
                    $reset->bind_param("di", $subtotal, $orderID);
                    $reset->execute();
                    $reset->close();
                }
            }

            // ==============================
            // SAU KHI XỬ LÝ XONG, ĐI THEO TỪNG PAYMENT METHOD
            // ==============================
            if (!$errors) {

                // ===== THANH TOÁN BẰNG VÍ KOIPAY =====
                if ($paymentMethod === 'koipay') {
                    // Lấy lại số tiền phải trả sau khi áp voucher
                    $stmtTotal = $conn->prepare("
                        SELECT TotalAmount, Status
                        FROM Orders 
                        WHERE OrderID = ? 
                        LIMIT 1
                    ");
                    $stmtTotal->bind_param("i", $orderID);
                    $stmtTotal->execute();
                    $rowTotal = $stmtTotal->get_result()->fetch_assoc();
                    $stmtTotal->close();

                    $amountToPay = isset($rowTotal['TotalAmount']) ? (float)$rowTotal['TotalAmount'] : 0;
                    $orderOldStatus = (string)($rowTotal['Status'] ?? 'Pending');

                    if ($amountToPay < 0) {
                        $errors[] = "Số tiền thanh toán không hợp lệ.";
                    } else {
                        // Lấy số dư ví hiện tại của user
                        $stmtBal = $conn->prepare("SELECT AccountBalance FROM Users WHERE UserID = ? LIMIT 1");
                        $stmtBal->bind_param("i", $userID);
                        $stmtBal->execute();
                        $rowBal = $stmtBal->get_result()->fetch_assoc();
                        $stmtBal->close();

                        $currentBalance = isset($rowBal['AccountBalance']) ? (float)$rowBal['AccountBalance'] : 0;

                        if ($currentBalance < $amountToPay) {
                            $errors[] = "Số dư ví KoiPay không đủ để thanh toán đơn này. Vui lòng nạp thêm hoặc chọn phương thức khác.";
                        } else {
                            // Tiến hành trừ ví + tạo transaction + cập nhật trạng thái đơn
                            $conn->begin_transaction();
                            try {
                                $stmtOrderLock = $conn->prepare("
                                    SELECT TotalAmount, Status, PaymentStatus
                                    FROM Orders
                                    WHERE OrderID = ? AND UserID = ?
                                    LIMIT 1
                                    FOR UPDATE
                                ");
                                $stmtOrderLock->bind_param("ii", $orderID, $userID);
                                $stmtOrderLock->execute();
                                $lockedOrder = $stmtOrderLock->get_result()->fetch_assoc();
                                $stmtOrderLock->close();

                                if (!$lockedOrder) {
                                    throw new RuntimeException("Đơn hàng không tồn tại hoặc không thuộc tài khoản của bạn.");
                                }
                                if (strtoupper((string)($lockedOrder['PaymentStatus'] ?? 'PENDING')) === 'PAID') {
                                    throw new RuntimeException("Đơn hàng này đã được thanh toán.");
                                }

                                $amountToPay = (float)($lockedOrder['TotalAmount'] ?? $amountToPay);
                                $orderOldStatus = (string)($lockedOrder['Status'] ?? $orderOldStatus);

                                $stmtBalLock = $conn->prepare("SELECT AccountBalance FROM Users WHERE UserID = ? LIMIT 1 FOR UPDATE");
                                $stmtBalLock->bind_param("i", $userID);
                                $stmtBalLock->execute();
                                $lockedBalanceRow = $stmtBalLock->get_result()->fetch_assoc();
                                $stmtBalLock->close();

                                $lockedBalance = isset($lockedBalanceRow['AccountBalance']) ? (float)$lockedBalanceRow['AccountBalance'] : 0;
                                if ($lockedBalance < $amountToPay) {
                                    throw new RuntimeException("Số dư ví KoiPay không đủ để thanh toán đơn này.");
                                }
                                // 1. Trừ tiền ví
                                $stmtUpdBal = $conn->prepare("
                                    UPDATE Users 
                                    SET AccountBalance = AccountBalance - ? 
                                    WHERE UserID = ? AND AccountBalance >= ?
                                ");
                                $stmtUpdBal->bind_param("did", $amountToPay, $userID, $amountToPay);
                                $stmtUpdBal->execute();
                                if ($stmtUpdBal->affected_rows !== 1) {
                                    throw new RuntimeException("Số dư ví KoiPay không đủ để thanh toán đơn này.");
                                }
                                $stmtUpdBal->close();

                                // 2. Ghi lịch sử giao dịch ví (CustomerTransactions)
                                $type = 'payment';
                                $desc = "Thanh toán đơn hàng #{$orderID} bằng ví KoiPay";
                                $stmtTrans = $conn->prepare("
                                    INSERT INTO CustomerTransactions (UserID, OrderID, Type, Amount, Description)
                                    VALUES (?, ?, ?, ?, ?)
                                ");
                                $stmtTrans->bind_param("iisds", $userID, $orderID, $type, $amountToPay, $desc);
                                $stmtTrans->execute();
                                $stmtTrans->close();

                                $paymentMethodName = 'KoiPay';
                                $paymentProvider = 'koipay';
                                $paymentReference = 'KOIPAY-' . $orderID . '-' . time();
                                $stmtPayment = $conn->prepare("
                                    INSERT INTO Payment
                                        (UserID, OrderID, Amount, PaymentDate, PaidAt, PaymentStatus, PaymentMethod, Provider, Reference, GatewayTxnId, SignatureVerified)
                                    VALUES
                                        (?, ?, ?, NOW(), NOW(), 'PAID', ?, ?, ?, ?, 1)
                                ");
                                $stmtPayment->bind_param("iidssss", $userID, $orderID, $amountToPay, $paymentMethodName, $paymentProvider, $paymentReference, $paymentReference);
                                $stmtPayment->execute();
                                $stmtPayment->close();

                                // 3. Cập nhật đơn: đã thanh toán bằng ví
                                $paidStatus     = 'Processing';
                                $paymentStatus2 = 'PAID';
                                $paymentMethodK = 'koipay';

                                $stmtUpdOrder = $conn->prepare("
                                    UPDATE Orders
                                    SET Status = ?, 
                                        PaymentStatus = ?, 
                                        PaymentMethod = ?
                                    WHERE OrderID = ? AND UserID = ? AND PaymentStatus <> 'PAID'
                                ");
                                $stmtUpdOrder->bind_param("sssii", $paidStatus, $paymentStatus2, $paymentMethodK, $orderID, $userID);
                                $stmtUpdOrder->execute();
                                if ($stmtUpdOrder->affected_rows !== 1) {
                                    throw new RuntimeException("Đơn hàng đã được xử lý bởi một phiên khác. Vui lòng tải lại trang.");
                                }
                                $stmtUpdOrder->close();
                                
                                // 4. [MỚI] Trừ tồn kho (Stock)
                                $conn->query("
                                    UPDATE ProductVariant pv
                                    JOIN OrderDetail od ON pv.VariantID = od.VariantID
                                    SET pv.Stock = GREATEST(pv.Stock - od.Quantity, 0)
                                    WHERE od.OrderID = {$orderID}
                                      AND od.VariantID IS NOT NULL
                                ");

                                $conn->query("
                                    UPDATE Product p 
                                    JOIN OrderDetail od ON p.ProductID = od.ProductID
                                    SET p.Stock = GREATEST(p.Stock - od.Quantity, 0)
                                    WHERE od.OrderID = {$orderID}
                                ");

                                // 5. Xóa đúng các dòng giỏ thuộc đơn vừa thanh toán, không xóa toàn bộ giỏ
                                $conn->query("
                                    DELETE c
                                    FROM Cart c
                                    INNER JOIN OrderDetail od
                                        ON od.ProductID = c.ProductID
                                       AND od.VariantID <=> c.VariantID
                                    WHERE c.UserID = {$userID} AND od.OrderID = {$orderID}
                                ");

                                if ($orderOldStatus !== 'Processing') {
                                    $note = 'Thanh toán KoiPay thành công';
                                    $stmtHist = $conn->prepare("
                                        INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
                                        VALUES (?, ?, 'Processing', ?, ?)
                                    ");
                                    $stmtHist->bind_param("issi", $orderID, $orderOldStatus, $note, $userID);
                                    $stmtHist->execute();
                                    $stmtHist->close();
                                }

                                $conn->commit();

                                // Chuyển tới trang thanks sau khi thành công
                                header("Location: /HeThongChamSocCaKoi/frontend/thanks.php?orderCode={$orderID}&status=PAID&code=00");
                                exit;

                            } catch (Throwable $e) {
                                $conn->rollback();
                                $errors[] = "Không thể thanh toán bằng ví KoiPay. Vui lòng thử lại sau.";
                            }
                        }
                    }

                    // Nếu có lỗi trong nhánh koipay thì KHÔNG redirect, để rơi xuống cuối render lại form
                } else {
                    // ===== CÁC CỔNG KHÁC (VietQR, VNPay) =====
                    // Lấy lại số tiền phải trả sau khi áp voucher (để truyền lên cổng thanh toán)
                    $stmtTotal = $conn->prepare("
                        SELECT TotalAmount 
                        FROM Orders 
                        WHERE OrderID = ? 
                        LIMIT 1
                    ");
                    $stmtTotal->bind_param("i", $orderID);
                    $stmtTotal->execute();
                    $rowTotal = $stmtTotal->get_result()->fetch_assoc();
                    $stmtTotal->close();

                    $amountToPay = isset($rowTotal['TotalAmount']) ? (float)$rowTotal['TotalAmount'] : 0;
                    
                    $pm = urlencode($paymentMethod);
                    $_SESSION['checkout_payment_intent'][$orderID] = time();
                    header("Location: /HeThongChamSocCaKoi/backend/api/payment/create_payment.php?orderId={$orderID}&amount={$amountToPay}&payment_method={$pm}");
                    exit;
                }
            }
        }
    }
}

// ===========================
// LẤY THÔNG TIN ĐƠN + USER
// (Phần này giữ nguyên)
// ===========================
$stmtOrder = $conn->prepare("
    SELECT 
        o.OrderID, 
        o.UserID, 
        o.TotalAmount, 
        o.SubTotal,
        o.Status, 
        o.PaymentStatus,
        o.ReceiverName, 
        o.ReceiverPhone, 
        o.ReceiverAddress, 
        o.OrderDate,
        o.PaymentMethod,
        o.VoucherDiscount,
        o.VoucherCodeSnapshot,
        u.FullName, 
        u.Phone, 
        u.Address,
        u.AccountBalance,
        u.IsPhoneVerified -- [UPDATED] lấy thêm cột này
    FROM Orders o
    JOIN Users u ON u.UserID = o.UserID
    WHERE o.OrderID = ?
");
$stmtOrder->bind_param("i", $orderID);
$stmtOrder->execute();
$order = $stmtOrder->get_result()->fetch_assoc();
$stmtOrder->close();

if (!$order) {
    die("Không tìm thấy đơn hàng.");
}

if ((int)$order['UserID'] !== $userID && $role !== 'Admin') {
    die("Bạn không có quyền xem đơn hàng này.");
}

// Số dư ví hiện tại của user (để hiển thị)
$walletBalance = isset($order['AccountBalance']) ? (float)$order['AccountBalance'] : 0.0;

// ===========================
// [UPDATED] LOGIC AUTO FILL
// ===========================
// 1. Tìm thông tin từ đơn hàng thành công gần nhất của User này
$stmtLastOrder = $conn->prepare("
    SELECT ReceiverName, ReceiverPhone, ReceiverAddress 
    FROM Orders 
    WHERE UserID = ? 
        AND OrderID != ? 
        AND ReceiverAddress IS NOT NULL 
        AND ReceiverAddress != ''
    ORDER BY OrderID DESC 
    LIMIT 1
");
$stmtLastOrder->bind_param("ii", $userID, $orderID);
$stmtLastOrder->execute();
$lastOrder = $stmtLastOrder->get_result()->fetch_assoc();
$stmtLastOrder->close();

// 2. Logic ưu tiên: 
// - Nếu đơn hiện tại đã điền (do lưu dở) -> dùng nó.
// - Nếu không, dùng đơn hàng cũ gần nhất.
// - Nếu không, dùng thông tin profile.

$prefillName = $order['ReceiverName'];
if (!$prefillName && $lastOrder) $prefillName = $lastOrder['ReceiverName'];
if (!$prefillName) $prefillName = $order['FullName'];

$prefillPhone = $order['ReceiverPhone'];
if (!$prefillPhone && $lastOrder) $prefillPhone = $lastOrder['ReceiverPhone'];
if (!$prefillPhone) $prefillPhone = $order['Phone'];

$prefillAddress = $order['ReceiverAddress'];
if (!$prefillAddress && $lastOrder) $prefillAddress = $lastOrder['ReceiverAddress'];
if (!$prefillAddress) $prefillAddress = $order['Address'];

// Check trạng thái Verify cho frontend
$dbIsVerified = isset($order['IsPhoneVerified']) && (int)$order['IsPhoneVerified'] === 1;
// Nếu số điện thoại hiển thị KHỚP với số trong DB và user đã verify => Cho phép
$isPhoneTrusted = ($dbIsVerified && $prefillPhone === $order['Phone']);

// ===========================
// LẤY DANH SÁCH SẢN PHẨM CỦA ĐƠN
// ===========================
$stmtItems = $conn->prepare("
    SELECT 
        od.ProductID, od.Quantity, od.UnitPrice,
        od.VariantNameSnapshot, od.SkuSnapshot,
        p.Name, COALESCE(pv.ImageURL, p.ImageURL) AS ImageURL
    FROM OrderDetail od
    JOIN Product p ON p.ProductID = od.ProductID
    LEFT JOIN ProductVariant pv ON pv.VariantID = od.VariantID
    WHERE od.OrderID = ?
");
$stmtItems->bind_param("i", $orderID);
$stmtItems->execute();
$resItems = $stmtItems->get_result();
$orderItems = [];
while ($row = $resItems->fetch_assoc()) {
    $orderItems[] = $row;
}
$stmtItems->close();

// Số tiền hiển thị: tạm tính & tổng thanh toán
$subTotalDisplay = isset($order['SubTotal']) && $order['SubTotal'] > 0
    ? (float)$order['SubTotal']
    : (float)$order['TotalAmount'];

$displayTotal = (float)$order['TotalAmount'];

$currentMethod = $order['PaymentMethod'] ?: 'vietqr';
$payosAvailable = !empty($config['payos']['configured']);
$vnpayAvailable = !empty($config['vnpay']['configured']);
if (($currentMethod === 'vietqr' && !$payosAvailable) || ($currentMethod === 'vnpay' && !$vnpayAvailable)) {
    $currentMethod = 'koipay';
}

$page_title = "Xác nhận thanh toán - Đơn #" . $orderID;

include '../../../includes/header.php';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/customer/shopping.css">
<!-- [MỚI] Axios để gọi API hành chính -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/axios/0.21.1/axios.min.js"></script>
<script src="https://www.gstatic.com/firebasejs/10.12.5/firebase-app-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/10.12.5/firebase-auth-compat.js"></script>
<script>
window.KoiCareFirebaseConfig = <?= json_encode($firebaseClientConfig['web'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
</script>

<style>
    .checkout-page {
        background: #f6f8fb;
        min-height: calc(100vh - 70px);
        padding: 20px 0 40px;
    }
    .checkout-inner {
        max-width: 1100px;
        margin: 0 auto;
        padding: 0 16px;
        font-family: Outfit, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    }
    .checkout-header-title {
        margin: 0 0 6px;
        font-size: 22px;
        font-weight: 700;
        color: #0f172a;
    }
    .checkout-subtitle {
        margin: 0 0 18px;
        font-size: 13px;
        color: #6b7280;
    }
    .checkout-layout {
        display: grid;
        grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr);
        gap: 18px;
    }
    .checkout-card {
        background: #ffffff;
        border-radius: 16px;
        padding: 16px 18px;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.12);
        border: 1px solid rgba(148, 163, 184, 0.3);
    }
    .checkout-card h2 {
        margin: 0 0 10px;
        font-size: 16px;
        font-weight: 600;
        color: #0f172a;
    }
    .checkout-card small {
        font-size: 12px;
        color: #6b7280;
    }

    .checkout-form-group {
        margin-top: 10px;
    }
    .checkout-form-group label {
        display: block;
        font-size: 13px;
        font-weight: 600;
        color: #0f172a;
        margin-bottom: 4px;
    }
    .checkout-form-group input,
    .checkout-form-group textarea,
    .checkout-form-group select {
        width: 100%;
        border-radius: 10px;
        border: 1px solid #cbd5e1;
        padding: 8px 10px;
        font-size: 14px;
        box-sizing: border-box;
        outline: none;
    }
    .checkout-form-group textarea {
        min-height: 70px;
        resize: vertical;
    }
    .checkout-form-group input:focus,
    .checkout-form-group textarea:focus,
    .checkout-form-group select:focus {
        border-color: #0ea5e9;
        box-shadow: 0 0 0 1px rgba(14,165,233,0.35);
    }

    .payment-methods {
        margin-top: 6px;
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    .payment-method-option {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        padding: 8px 10px;
        border-radius: 12px;
        border: 1px solid #e5e7eb;
        cursor: pointer;
    }
    .payment-method-option input {
        margin-top: 3px;
    }
    .payment-method-option strong {
        font-size: 14px;
        color: #0f172a;
    }
    .payment-method-option span {
        display: block;
        font-size: 12px;
        color: #6b7280;
    }
    .payment-method-option:hover {
        border-color: #0ea5e9;
        background: #f0f9ff;
    }
    .payment-method-option.is-disabled {
        cursor: not-allowed;
        background: #f8fafc;
        color: #94a3b8;
    }
    .payment-method-option.is-disabled strong,
    .payment-method-option.is-disabled span {
        color: #94a3b8;
    }
    .payment-method-tag {
        display: inline-flex;
        margin-left: 6px;
        padding: 2px 7px;
        border-radius: 999px;
        background: #fff7ed;
        color: #c2410c;
        font-size: 11px;
        font-weight: 800;
        vertical-align: middle;
    }
    .checkout-trust-links {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
        margin-top: 12px;
    }
    .checkout-trust-links a {
        min-height: 44px;
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 9px 10px;
        border: 1px solid #dbe7ec;
        border-radius: 12px;
        background: #fbfdfd;
        color: #334155;
        font-size: 12px;
        font-weight: 800;
        line-height: 1.35;
        text-decoration: none;
    }
    .checkout-trust-links a:hover {
        border-color: #7dd3fc;
        background: #f0f9ff;
    }

    .order-items {
        margin-top: 8px;
        border-top: 1px dashed #e5e7eb;
        padding-top: 8px;
    }
    .order-item-row {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        gap: 10px;
        align-items: center;
        padding: 6px 0;
    }
    .order-item-thumb img {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        object-fit: cover;
        border: 1px solid #e5e7eb;
    }
    .order-item-info {
        font-size: 13px;
    }
    .order-item-name {
        font-weight: 600;
        color: #0f172a;
    }
    .order-item-meta {
        font-size: 12px;
        color: #6b7280;
    }
    .order-item-total {
        font-size: 13px;
        font-weight: 600;
        color: #b91c1c;
        text-align: right;
    }

    .summary-box-rows {
        margin-top: 8px;
        font-size: 13px;
    }
    .summary-row {
        display: flex;
        justify-content: space-between;
        padding: 3px 0;
        color: #4b5563;
    }
    .summary-row.total {
        margin-top: 4px;
        padding-top: 6px;
        border-top: 1px dashed #e5e7eb;
        font-weight: 700;
        color: #b91c1c;
    }

    .btn-primary-full {
        width: 100%;
        border-radius: 999px;
        border: none;
        padding: 9px 14px;
        margin-top: 10px;
        background: linear-gradient(135deg, #0ea5e9, #0369a1);
        color: #fff;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        box-shadow: 0 12px 30px rgba(14,165,233,0.55);
    }
    .btn-primary-full:hover {
        transform: translateY(-1px);
        box-shadow: 0 16px 40px rgba(14,165,233,0.7);
    }
    /* [MỚI] Style cho nút disabled */
    .btn-primary-full:disabled {
        opacity: 0.6;
        cursor: not-allowed;
        box-shadow: none;
        background: #cbd5e1;
        color: #64748b;
    }

    .btn-outline-link {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        margin-top: 8px;
        width: 100%;
        border-radius: 999px;
        padding: 8px 14px;
        border: 1px solid #cbd5e1;
        background: #fff;
        font-size: 13px;
        font-weight: 500;
        color: #0f172a;
        text-decoration: none;
    }
    .btn-outline-link:hover {
        background: #f9fafb;
    }

    .alert-error {
        margin-bottom: 12px;
        border-radius: 12px;
        padding: 8px 10px;
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #b91c1c;
        font-size: 13px;
    }
    .alert-error ul {
        margin: 0;
        padding-left: 18px;
    }

    .checkout-status {
        font-size: 12px;
        color: #6b7280;
        margin-top: 3px;
    }

    /* ==== VOUCHER UI ==== */
    .voucher-box {
        margin-top: 10px;
        padding: 10px 10px 8px;
        border-radius: 12px;
        background: #f9fafb;
        border: 1px dashed #cbd5e1;
    }
    .voucher-box-label {
        font-size: 12px;
        font-weight: 600;
        color: #0f172a;
        margin-bottom: 4px;
    }
    .voucher-row {
        display: flex;
        gap: 8px;
        align-items: center;
    }
    .voucher-row input[type="text"] {
        flex: 1;
        border-radius: 999px;
        border: 1px solid #cbd5e1;
        padding: 7px 10px;
        font-size: 13px;
        outline: none;
    }
    .voucher-row input[type="text"]:focus {
        border-color: #0ea5e9;
        box-shadow: 0 0 0 1px rgba(14,165,233,0.25);
    }
    .voucher-row button {
        border-radius: 999px;
        border: none;
        padding: 7px 12px;
        font-size: 13px;
        font-weight: 600;
        background: #0ea5e9;
        color: #fff;
        cursor: pointer;
        white-space: nowrap;
    }
    .voucher-row button:disabled {
        opacity: 0.6;
        cursor: default;
    }
    .voucher-message {
        margin-top: 4px;
        font-size: 11px;
        color: #6b7280;
    }
    .voucher-message.success {
        color: #15803d;
    }
    .voucher-message.error {
        color: #b91c1c;
    }
    .voucher-saved-picker {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        border: 1px solid #b8d9dc;
        border-radius: 12px;
        padding: 10px 12px;
        background: #effafa;
        color: #075f68;
        font-weight: 700;
        cursor: pointer;
    }
    .voucher-saved-picker small {
        display: block;
        margin-top: 2px;
        color: #648184;
        font-weight: 500;
    }
    .voucher-manual-label {
        display: block;
        margin: 9px 0 5px;
        color: #64748b;
        font-size: 11px;
    }
    .voucher-picker-box {
        width: min(100%, 680px);
        max-height: min(82vh, 720px);
        overflow: hidden;
        text-align: left;
    }
    .voucher-picker-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 14px;
    }
    .voucher-picker-head h3 { margin: 0; color: #0f172a; }
    .voucher-picker-head p { margin: 4px 0 0; color: #64748b; font-size: 12px; }
    .voucher-picker-close {
        width: 34px;
        height: 34px;
        border: 0;
        border-radius: 50%;
        background: #f1f5f9;
        color: #475569;
        cursor: pointer;
    }
    .voucher-picker-list {
        max-height: 56vh;
        display: grid;
        gap: 10px;
        overflow-y: auto;
    }
    .voucher-picker-item {
        display: grid;
        grid-template-columns: 88px minmax(0, 1fr) auto;
        align-items: center;
        gap: 12px;
        padding: 10px;
        border: 1px solid #dbe5ea;
        border-radius: 14px;
        background: #fff;
    }
    .voucher-picker-value {
        align-self: stretch;
        display: grid;
        place-items: center;
        border-radius: 10px;
        background: #087f8c;
        color: #fff;
        font-weight: 900;
        text-align: center;
    }
    .voucher-picker-item.shop .voucher-picker-value { background: #e94b20; }
    .voucher-picker-info strong { display: block; color: #102a43; }
    .voucher-picker-info span { display: block; margin-top: 3px; color: #64748b; font-size: 11px; }
    .voucher-picker-use {
        border: 1px solid #087f8c;
        border-radius: 9px;
        padding: 8px 11px;
        background: #087f8c;
        color: #fff;
        font-weight: 800;
        cursor: pointer;
    }
    .voucher-picker-use:disabled { border-color: #cbd5e1; background: #e2e8f0; color: #64748b; }
    .voucher-picker-empty { padding: 32px; text-align: center; color: #64748b; }
    @media (max-width: 560px) {
        .voucher-picker-item { grid-template-columns: 72px minmax(0, 1fr); }
        .voucher-picker-use { grid-column: 1 / -1; width: 100%; }
    }

    /* Modal OTP */
    .modal-overlay {
        display: none;
        position: fixed;
        inset: 0;
        padding: 20px;
        background: rgba(15, 23, 42, 0.62);
        backdrop-filter: blur(4px);
        align-items: center;
        justify-content: center;
        z-index: 9999;
    }
    .modal-box {
        background: #fff;
        padding: 28px;
        border-radius: 18px;
        text-align: center;
        width: min(100%, 420px);
        box-shadow: 0 24px 70px rgba(15, 23, 42, 0.24);
    }
    .otp-input {
        font-size: 25px;
        text-align: center;
        letter-spacing: 9px;
        width: min(100%, 250px);
        margin: 20px auto 14px;
        display: block;
        padding: 12px;
        border: 2px solid #0ea5e9;
        border-radius: 10px;
        outline: none;
    }
    .otp-input:focus {
        box-shadow: 0 0 0 4px rgba(14, 165, 233, 0.14);
    }
    .otp-modal-actions {
        display: flex;
        gap: 10px;
        justify-content: center;
        margin-top: 18px;
    }
    .otp-modal-btn {
        min-width: 112px;
        border: 0;
        padding: 11px 18px;
        border-radius: 10px;
        cursor: pointer;
        font-weight: 700;
        transition: opacity .2s ease, transform .2s ease;
    }
    .otp-modal-btn:disabled {
        cursor: wait;
        opacity: .7;
    }
    .otp-modal-btn.primary {
        color: #fff;
        background: #0284c7;
    }
    .otp-modal-btn.secondary {
        color: #475569;
        background: #f1f5f9;
    }
    .otp-resend-row {
        min-height: 24px;
        color: #64748b;
        font-size: 13px;
    }
    .otp-resend-btn {
        border: 0;
        padding: 4px 6px;
        color: #0369a1;
        background: transparent;
        cursor: pointer;
        font-weight: 700;
    }
    .otp-resend-btn:disabled {
        color: #94a3b8;
        cursor: default;
    }
    .otp-verifying-status {
        display: none;
        align-items: center;
        justify-content: center;
        gap: 8px;
        margin-top: 12px;
        color: #0369a1;
        font-size: 13px;
        font-weight: 600;
    }
    .otp-verifying-status.active {
        display: flex;
    }
    .otp-spinner {
        width: 16px;
        height: 16px;
        border: 2px solid #bae6fd;
        border-top-color: #0284c7;
        border-radius: 50%;
        animation: otp-spin .75s linear infinite;
    }
    @keyframes otp-spin {
        to { transform: rotate(360deg); }
    }

    @media (max-width: 900px) {
        .checkout-layout {
            grid-template-columns: minmax(0, 1fr);
        }
        .checkout-trust-links {
            grid-template-columns: 1fr;
        }
    }
</style>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-commerce.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-commerce.css') ?>">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-flow.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-flow.css') ?>">

<nav class="flow-quick-nav" aria-label="Điều hướng thanh toán">
    <a class="flow-home-link" href="/HeThongChamSocCaKoi/frontend/customer/shopping/cart.php"><i class="fas fa-arrow-left"></i> Quay lại giỏ hàng</a>
    <div class="flow-nav-group">
        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php"><i class="fas fa-store"></i> Cửa hàng</a>
        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/orders.php"><i class="fas fa-box"></i> Đơn mua</a>
    </div>
</nav>

<div class="checkout-page">
    <div class="checkout-inner">
        <nav class="checkout-progress-nav" aria-label="Tiến trình thanh toán">
            <span class="done"><i class="fas fa-cart-shopping"></i><b>Giỏ hàng</b></span>
            <span class="done"><i class="fas fa-user"></i><b>Thông tin</b></span>
            <span class="active"><i class="fas fa-credit-card"></i><b>Thanh toán</b></span>
            <span><i class="fas fa-circle-check"></i><b>Hoàn tất</b></span>
        </nav>
        <h1 class="checkout-header-title">Thanh toán đơn hàng #<?= htmlspecialchars($orderID) ?></h1>
        <p class="checkout-subtitle">
            Vui lòng kiểm tra thông tin nhận hàng, mã giảm giá và phương thức thanh toán trước khi tiếp tục.
        </p>

        <?php if ($errors): ?>
            <div class="alert-error">
                <strong><i class="fas fa-circle-exclamation"></i> Có lỗi xảy ra:</strong>
                <ul>
                    <?php foreach ($errors as $e): ?>
                        <li><?= htmlspecialchars($e) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" id="checkout-form">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars(kcs_csrf_token('commerce'), ENT_QUOTES, 'UTF-8') ?>">
            <div class="checkout-layout">
                <!-- Cột trái: thông tin nhận hàng + phương thức -->
                <div>
                    <div class="checkout-card">
                        <h2>Thông tin nhận hàng</h2>
                        <small>Hệ thống sử dụng thông tin này để giao hàng / liên hệ khi cần.</small>

                        <div class="checkout-form-group">
                            <label for="receiver_name">Họ và tên</label>
                            <input type="text" id="receiver_name" name="receiver_name"
                                    value="<?= htmlspecialchars($prefillName) ?>" required>
                        </div>

                        <!-- [MỚI] SĐT với OTP - Check trạng thái verify -->
                        <div class="checkout-form-group">
                            <label>Số điện thoại (Xác thực)</label>
                            <div style="display: flex; gap: 10px;">
                                <input type="text" id="phone_input" name="receiver_phone" 
                                        value="<?= htmlspecialchars($prefillPhone) ?>" 
                                        required placeholder="Nhập SĐT..." style="flex:1;"
                                        oninput="checkPhoneMatch(this.value)">
                                
                                <button type="button" onclick="sendOtp()" id="btn-otp"
                                    style="<?= $isPhoneTrusted ? 'display:none;' : 'display:inline-flex;' ?> align-items:center; justify-content:center; background:#fbbf24; color:#000; border:none; padding:0 15px; border-radius:10px; cursor:pointer; font-weight:600;">
                                    Gửi OTP
                                </button>
                            </div>
                            
                            <!-- Lưu sđt gốc đã verify để JS so sánh -->
                            <input type="hidden" id="trusted_phone" value="<?= $isPhoneTrusted ? htmlspecialchars($prefillPhone) : '' ?>">
                            <div id="firebase-recaptcha-container"></div>
                            
                            <small id="otp-hint" style="color:#64748b; margin-top:4px; display:block;">
                                <?php if($isPhoneTrusted): ?>
                                    * Số điện thoại đã được xác thực từ hồ sơ.
                                <?php else: ?>
                                    * Bạn cần xác thực SĐT để đặt hàng.
                                <?php endif; ?>
                            </small>
                        </div>

                        <!-- [MỚI] Địa chỉ với 3 cấp (Tỉnh/Thành) -->
                        <div class="checkout-form-group">
                            <label>Địa chỉ nhận hàng</label>
                            
                            <!-- Input ẩn chứa địa chỉ đầy đủ (Fallback cho PHP) -->
                            <input type="text" name="receiver_address" id="full_address_input" 
                                    value="<?= htmlspecialchars($prefillAddress) ?>" 
                                    placeholder="Nhập địa chỉ đầy đủ nếu không chọn bên dưới..."
                                    style="margin-bottom: 10px; background: #f8fafc; font-style: italic;">

                            <div style="color:#64748b; font-size:12px; margin-bottom:5px;">Hoặc chọn chi tiết:</div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px;">
                                <select id="province" onchange="loadDist(this)">
                                    <option value="">-- Tỉnh/Thành phố --</option>
                                </select>
                                <select id="district" onchange="loadWard(this)">
                                    <option value="">-- Quận/Huyện --</option>
                                </select>
                            </div>
                            <select id="ward" onchange="setAddressNames()" style="margin-bottom:10px;">
                                <option value="">-- Phường/Xã --</option>
                            </select>
                            
                            <input type="text" name="addr_street" placeholder="Số nhà, tên đường...">

                            <!-- Hidden inputs để lưu tên địa chỉ gửi về PHP -->
                            <input type="hidden" name="addr_prov" id="h_prov">
                            <input type="hidden" name="addr_dist" id="h_dist">
                            <input type="hidden" name="addr_ward" id="h_ward">
                        </div>
                    </div>

                    <div class="checkout-card" style="margin-top: 14px;">
                        <h2>Phương thức thanh toán</h2>
                        <small>Hiện tại hệ thống hỗ trợ thanh toán online qua VietQR, VNPay và Ví KoiPay.</small>

                        <div class="payment-methods">
                            <label class="payment-method-option <?= $payosAvailable ? '' : 'is-disabled' ?>">
                                <input type="radio" name="payment_method" value="vietqr"
                                        <?= $currentMethod === 'vietqr' ? 'checked' : '' ?>
                                        <?= $payosAvailable ? '' : 'disabled' ?>>
                                <div>
                                    <strong><i class="fas fa-qrcode"></i> VietQR qua PayOS</strong>
                                    <?php if ($payosAvailable): ?>
                                        <span>Quét mã QR bằng app ngân hàng, tiền chuyển thẳng vào tài khoản hệ thống KoiCare.</span>
                                    <?php else: ?>
                                        <span><b class="payment-method-tag">Tạm ngưng</b> Thiếu cấu hình PayOS, vui lòng chọn KoiPay hoặc thử lại sau.</span>
                                    <?php endif; ?>
                                </div>
                            </label>

                            <label class="payment-method-option <?= $vnpayAvailable ? '' : 'is-disabled' ?>">
                                <input type="radio" name="payment_method" value="vnpay"
                                        <?= $currentMethod === 'vnpay' ? 'checked' : '' ?>
                                        <?= $vnpayAvailable ? '' : 'disabled' ?>>
                                <div>
                                    <strong>VNPay</strong>
                                    <?php if ($vnpayAvailable): ?>
                                        <span>Thanh toán qua cổng VNPay theo cấu hình hiện tại của hệ thống.</span>
                                    <?php else: ?>
                                        <span><b class="payment-method-tag">Tạm ngưng</b> Thiếu TMN code hoặc hash secret trong môi trường.</span>
                                    <?php endif; ?>
                                </div>
                            </label>

                            <label class="payment-method-option">
                                <input type="radio" name="payment_method" value="koipay"
                                        <?= $currentMethod === 'koipay' ? 'checked' : '' ?>>
                                <div>
                                    <strong>Ví KoiPay</strong>
                                    <span>Số dư hiện tại: <b><?= number_format($walletBalance, 0, ',', '.') ?> đ</b>. Thanh toán trực tiếp từ ví của bạn.</span>
                                </div>
                            </label>

                            <label class="payment-method-option is-disabled">
                                <input type="radio" name="payment_method" value="cod" disabled>
                                <div>
                                    <strong><i class="fas fa-hand-holding-dollar"></i> Thanh toán khi nhận hàng</strong>
                                    <span><b class="payment-method-tag">Đang thiết kế</b> Cần shop xác nhận phí vận chuyển trước khi mở phương thức này.</span>
                                </div>
                            </label>
                        </div>

                        <nav class="checkout-trust-links" aria-label="Chính sách thanh toán và vận chuyển">
                            <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#buyer-protection"><i class="fas fa-shield-alt"></i> Bảo vệ người mua</a>
                            <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#shipping"><i class="fas fa-truck-fast"></i> Vận chuyển & tracking</a>
                            <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#returns"><i class="fas fa-scale-balanced"></i> Đổi trả / hoàn tiền</a>
                        </nav>

                        <div class="checkout-status">
                            Trạng thái đơn hiện tại:
                            <strong><?= htmlspecialchars($order['Status']) ?></strong>,
                            thanh toán:
                            <strong><?= htmlspecialchars($order['PaymentStatus']) ?></strong>
                        </div>
                    </div>
                </div>

                <!-- Cột phải: tóm tắt đơn hàng + mã giảm giá -->
                <aside>
                    <div class="checkout-card">
                        <h2>Tóm tắt đơn hàng</h2>
                        <div class="order-meta" style="font-size:12px;color:#6b7280;margin-bottom:4px;">
                            Đặt lúc: <?= htmlspecialchars(date('d/m/Y H:i', strtotime($order['OrderDate']))) ?>
                        </div>

                        <div class="order-items">
                            <?php foreach ($orderItems as $item):
                                $itemTotal = $item['Quantity'] * $item['UnitPrice'];
                                $img = $item['ImageURL']
                                    ? (str_starts_with($item['ImageURL'], '/') ? $item['ImageURL'] : '/' . ltrim($item['ImageURL'], '/'))
                                    : '/HeThongChamSocCaKoi/assets/images/default_product.png';
                            ?>
                                <div class="order-item-row">
                                    <div class="order-item-thumb">
                                        <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($item['Name']) ?>" loading="lazy" decoding="async">
                                    </div>
                                    <div class="order-item-info">
                                        <div class="order-item-name"><?= htmlspecialchars($item['Name']) ?></div>
                                        <?php if (!empty($item['VariantNameSnapshot'])): ?>
                                            <div class="order-item-meta">
                                                Phân loại: <?= htmlspecialchars($item['VariantNameSnapshot']) ?>
                                                <?php if (!empty($item['SkuSnapshot'])): ?>
                                                    · SKU: <?= htmlspecialchars($item['SkuSnapshot']) ?>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="order-item-meta">
                                            SL: <?= (int)$item['Quantity'] ?> × <?= number_format($item['UnitPrice'], 0, ',', '.') ?> đ
                                        </div>
                                    </div>
                                    <div class="order-item-total">
                                        <?= number_format($itemTotal, 0, ',', '.') ?> đ
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Ô nhập mã giảm giá -->
                        <div class="voucher-box">
                            <div class="voucher-box-label">KoiCareS Voucher</div>
                            <button type="button" id="open-voucher-picker" class="voucher-saved-picker">
                                <span>
                                    Chọn voucher đã lưu
                                    <small>Hệ thống chỉ hiện mã phù hợp với đơn này</small>
                                </span>
                                <i class="fas fa-chevron-right"></i>
                            </button>
                            <span class="voucher-manual-label">Hoặc nhập mã trực tiếp</span>
                            <div class="voucher-row">
                                <input type="text" id="voucher_code_input" placeholder="Nhập mã voucher">
                                <button type="button" id="apply-voucher-btn">Áp dụng</button>
                            </div>
                            <div id="voucher-message" class="voucher-message">
                                Mỗi đơn hàng chỉ áp dụng 1 mã giảm giá hợp lệ.
                            </div>
                        </div>

                        <!-- Tóm tắt tiền -->
                        <div class="summary-box-rows" id="summary-box">
                            <div class="summary-row">
                                <span>Tạm tính</span>
                                <span id="summary-subtotal-amount"><?= number_format($subTotalDisplay, 0, ',', '.') ?> đ</span>
                            </div>

                            <div class="summary-row" id="summary-discount-row" style="<?= $order['VoucherDiscount'] > 0 ? '' : 'display:none;' ?>">
                                <span>Giảm giá</span>
                                <span id="summary-discount-amount">
                                    <?= $order['VoucherDiscount'] > 0 ? '-' . number_format($order['VoucherDiscount'], 0, ',', '.') . ' đ' : '-0 đ' ?>
                                </span>
                            </div>

                            <div class="summary-row">
                                <span>Phí vận chuyển</span>
                                <span>Shop xác nhận sau</span>
                            </div>

                            <div class="summary-row total">
                                <span>TỔNG THANH TOÁN</span>
                                <span id="summary-total-amount"><?= number_format($displayTotal, 0, ',', '.') ?> đ</span>
                            </div>
                        </div>

                        <!-- Hidden: lưu mã voucher đã áp dụng -->
                        <input type="hidden" name="voucher_code" id="voucher_code_hidden"
                                value="<?= htmlspecialchars($order['VoucherCodeSnapshot'] ?? '') ?>">

                        <button type="submit" id="btn-submit" class="btn-primary-full" 
                            <?= $isPhoneTrusted ? '' : 'disabled' ?> 
                            title="<?= $isPhoneTrusted ? '' : 'Vui lòng xác thực SĐT trước' ?>">
                            <?= $isPhoneTrusted ? 'Thanh toán ngay' : 'Vui lòng xác thực SĐT' ?>
                        </button>

                        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/cart.php" class="btn-outline-link">
                            Quay lại giỏ hàng
                        </a>
                        <!-- Thêm input ẩn để truyền số tiền phải trả lên cổng thanh toán -->
                        <input type="hidden" name="amount_to_pay" id="amount_to_pay" value="<?= $displayTotal ?>">
                    </div>
                </aside>
            </div>
        </form>
    </div>
</div>

<div id="voucherPickerModal" class="modal-overlay">
    <div class="modal-box voucher-picker-box">
        <div class="voucher-picker-head">
            <div>
                <h3>Chọn KoiCareS Voucher</h3>
                <p>Voucher đã lưu và phù hợp với shop, giá trị đơn hàng sẽ được ưu tiên.</p>
            </div>
            <button type="button" id="close-voucher-picker" class="voucher-picker-close" aria-label="Đóng">×</button>
        </div>
        <div id="voucher-picker-list" class="voucher-picker-list">
            <div class="voucher-picker-empty">Đang tải voucher đã lưu...</div>
        </div>
        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/promotions.php"
           style="display:block;margin-top:12px;text-align:center;color:#087f8c;font-size:12px;font-weight:700;">
            Xem thêm voucher trong kho ưu đãi
        </a>
    </div>
</div>

<!-- Modal Nhập OTP -->
<div id="otpModal" class="modal-overlay">
    <div class="modal-box">
        <h3 style="font-size:18px; font-weight:700; color:#0f172a; margin-bottom:10px;">Xác thực OTP</h3>
        <p style="font-size:13px; color:#64748b; margin-bottom:12px;">Mã xác thực 6 số đã được gửi tới SĐT <b id="otp-phone-display"></b></p>
        <p id="otp-modal-error" style="color:red; font-size:12px; margin-bottom:10px; display:none;">
            <!-- Vị trí hiển thị lỗi OTP -->
        </p>
        
        <input type="text" id="otp_code" class="otp-input" placeholder="••••••" maxlength="6" inputmode="numeric" autocomplete="one-time-code">

        <div class="otp-resend-row">
            Chưa nhận được mã?
            <button type="button" id="otp-resend-btn" class="otp-resend-btn" onclick="resendOtpFromModal()">Gửi lại mã</button>
        </div>

        <div id="otp-verifying-status" class="otp-verifying-status" role="status" aria-live="polite">
            <span class="otp-spinner" aria-hidden="true"></span>
            Đang kiểm tra mã và xác thực số điện thoại...
        </div>
        
        <div class="otp-modal-actions">
            <button type="button" id="verify-otp-btn" class="otp-modal-btn primary" onclick="verifyOtp()">Xác nhận</button>
            <button type="button" id="cancel-otp-btn" class="otp-modal-btn secondary" onclick="closeOtpModal()">Hủy bỏ</button>
        </div>
    </div>
</div>

<script>
// --- 1. JS LOGIC API ĐỊA CHỈ (Hành chính VN) ---
const host = "https://provinces.open-api.vn/api/";
axios.get(host + "?depth=1").then(r => {
    let html = '<option value="">-- Chọn Tỉnh/Thành --</option>';
    r.data.forEach(e => html += `<option value="${e.code}">${e.name}</option>`);
    document.getElementById('province').innerHTML = html;
});

function loadDist(el) {
    document.getElementById('h_prov').value = el.options[el.selectedIndex].text;
    if(!el.value) return;
    axios.get(host + "p/" + el.value + "?depth=2").then(r => {
        let html = '<option value="">-- Chọn Quận/Huyện --</option>';
        r.data.districts.forEach(e => html += `<option value="${e.code}">${e.name}</option>`);
        document.getElementById('district').innerHTML = html;
        document.getElementById('ward').innerHTML = '<option value="">-- Chọn Phường/Xã --</option>';
    });
}

function loadWard(el) {
    document.getElementById('h_dist').value = el.options[el.selectedIndex].text;
    if(!el.value) return;
    axios.get(host + "d/" + el.value + "?depth=2").then(r => {
        let html = '<option value="">-- Chọn Phường/Xã --</option>';
        r.data.wards.forEach(e => html += `<option value="${e.code}">${e.name}</option>`);
        document.getElementById('ward').innerHTML = html;
    });
}

function setAddressNames() {
    const el = document.getElementById('ward');
    document.getElementById('h_ward').value = el.options[el.selectedIndex].text;
}

// --- 2. JS LOGIC OTP & PHONE CHECK (ĐÃ LOẠI BỎ ALERT) ---

// Hàm hiển thị lỗi OTP ở phần thông tin nhận hàng
function setPhoneError(message) {
    const hint = document.getElementById('otp-hint');
    hint.innerHTML = `<span style="color:red; font-weight:600;">* ${message}</span>`;
}

// Hàm kiểm tra xem SĐT nhập vào có khớp với SĐT đã trust không
function checkPhoneMatch(val) {
    const trusted = document.getElementById('trusted_phone').value;
    const btnOtp = document.getElementById('btn-otp');
    const btnSub = document.getElementById('btn-submit');
    const hint = document.getElementById('otp-hint');

    // Nếu không có trusted phone (user chưa verify bao giờ) -> luôn bắt gửi OTP
    if (!trusted) {
        hint.innerText = "* Bạn cần xác thực SĐT để đặt hàng.";
        return;
    }

    if (val === trusted) {
        // Số đã xác thực không cần hiển thị nút gửi OTP.
        btnOtp.style.display = "none";
        
        btnSub.disabled = false;
        btnSub.innerHTML = "Thanh toán ngay";
        btnSub.title = "";
        
        hint.innerText = "* Số điện thoại đã được xác thực từ hồ sơ.";
    } else {
        // Đổi số khác -> Bắt gửi lại OTP
        btnOtp.style.display = "inline-flex";
        btnOtp.innerText = "Gửi OTP";
        btnOtp.disabled = false;
        btnOtp.style.background = "#fbbf24"; 
        btnOtp.style.color = "#000";
        btnOtp.setAttribute("onclick", "sendOtp()");

        btnSub.disabled = true;
        btnSub.innerHTML = "Vui lòng xác thực SĐT";
        btnSub.title = "Số điện thoại thay đổi cần xác thực lại";

        hint.innerText = "* Số điện thoại thay đổi cần xác thực lại.";
    }
}

async function parseOtpResponse(response) {
    const raw = await response.text();
    try {
        return JSON.parse(raw);
    } catch (err) {
        return {
            success: false,
            error: response.ok
                ? 'Máy chủ trả phản hồi OTP không hợp lệ.'
                : `Máy chủ OTP đang lỗi (${response.status}). Vui lòng thử lại.`
        };
    }
}

// ====== JS APPLY VOUCHER (GIỮ NGUYÊN) ======
// OTP checkout uses Firebase Phone Authentication.
let firebasePhoneAuth = null;
let firebasePhoneRecaptcha = null;
let firebasePhoneRecaptchaWidgetId = null;
let firebasePhoneSessionReady = false;

try {
    if (window.firebase && window.KoiCareFirebaseConfig) {
        if (!firebase.apps.length) {
            firebase.initializeApp(window.KoiCareFirebaseConfig);
        }
        firebasePhoneAuth = firebase.auth();
        firebasePhoneAuth.languageCode = 'vi';
    }
} catch (error) {
    console.error('Firebase init error:', error);
}

function setPhoneSuccess(message) {
    const hint = document.getElementById('otp-hint');
    hint.innerHTML = `<span style="color:#15803d; font-weight:600;">* ${message}</span>`;
}

function normalizeLocalPhone(phone) {
    const cleaned = String(phone || '').trim().replace(/[^\d+]/g, '');
    if (cleaned.startsWith('+84')) {
        return '0' + cleaned.slice(3);
    }
    if (cleaned.startsWith('84') && cleaned.length >= 11) {
        return '0' + cleaned.slice(2);
    }
    return cleaned;
}

function toFirebasePhone(phone) {
    const local = normalizeLocalPhone(phone);
    if (/^0[0-9]{9}$/.test(local)) {
        return '+84' + local.slice(1);
    }
    if (/^\+[1-9][0-9]{7,14}$/.test(String(phone || '').trim())) {
        return String(phone || '').trim();
    }
    return '';
}

function isFirebaseAllowedOrigin() {
    return window.location.protocol === 'https:'
        || window.location.hostname === 'localhost'
        || window.location.hostname === '127.0.0.1';
}

function resetOtpSendButtons() {
    const btn = document.getElementById('btn-otp');
    const resendBtn = document.getElementById('otp-resend-btn');
    if (btn) {
        btn.innerText = 'Gửi OTP';
        btn.disabled = false;
    }
    if (resendBtn) {
        resendBtn.innerText = 'Gửi lại mã';
        resendBtn.disabled = false;
    }
}

function firebasePhoneErrorMessage(error) {
    const code = error && error.code ? error.code : '';
    const message = error && error.message ? error.message : '';
    if (!firebasePhoneAuth) return 'Chưa khởi tạo được Firebase OTP. Vui lòng tải lại trang và thử lại.';
    if (code === 'auth/invalid-phone-number') return 'Số điện thoại không hợp lệ. Hãy nhập dạng 0xxxxxxxxx.';
    if (code === 'auth/network-request-failed') return 'Không kết nối được Firebase OTP. Vui lòng kiểm tra mạng, tắt tiện ích chặn quảng cáo/VPN nếu có rồi thử lại.';
    if (code === 'auth/too-many-requests') return 'Firebase đang tạm chặn số điện thoại hoặc địa chỉ mạng này vì gửi OTP quá nhiều lần. Vui lòng chờ ít nhất 15 phút rồi thử lại.';
    if (code === 'auth/billing-not-enabled') return 'Firebase yêu cầu bật gói Blaze/Billing để gửi SMS OTP thật. Với bản demo, nên dùng số điện thoại test đã khai báo trong Firebase Console.';
    if (code === 'auth/quota-exceeded') return 'Firebase đã hết hạn mức SMS hoặc đang chặn chống lạm dụng. Hãy kiểm tra Billing, hạn mức SMS và dùng số test Firebase khi demo.';
    if (code === 'auth/captcha-check-failed') return 'reCAPTCHA chưa xác thực được. Hãy tải lại trang và thử lại sau ít phút.';
    if (code === 'auth/operation-not-allowed') return 'Firebase chưa cho phép gửi SMS tới Việt Nam. Hãy kiểm tra Authentication > Settings > SMS region policy và cho phép Vietnam (+84).';
    if (code === 'auth/unauthorized-domain') return 'Domain hiện tại chưa được Firebase cho phép. Hãy thêm domain trong Authentication > Settings > Authorized domains.';
    if (code === 'auth/code-expired') return 'Mã OTP đã hết hạn. Vui lòng gửi lại mã mới.';
    if (code === 'auth/invalid-verification-code') return 'Mã OTP không đúng. Vui lòng kiểm tra SMS và nhập lại.';
    if (code === 'auth/internal-error' || message.includes('error-code:-39') || message.includes('503')) {
        return 'Firebase đang chặn yêu cầu SMS do ngưỡng chống lạm dụng/quota của số điện thoại hoặc địa chỉ mạng này (mã -39). Không bấm gửi liên tục; hãy chờ ít nhất 15 phút hoặc dùng số test Firebase cho buổi demo.';
    }
    return message ? message : 'Không gửi hoặc xác thực được OTP Firebase.';
}

function serverOtpErrorMessage(error) {
    if (error && error.message) {
        return error.message;
    }
    return 'Không xử lý được OTP Firebase. Vui lòng thử lại.';
}

const FIREBASE_OTP_COOLDOWN_KEY = 'koicares_firebase_otp_cooldown_until';
let firebaseOtpCooldownTimer = null;

function getFirebaseOtpCooldownRemaining() {
    const cooldownUntil = Number(localStorage.getItem(FIREBASE_OTP_COOLDOWN_KEY) || 0);
    return Math.max(0, Math.ceil((cooldownUntil - Date.now()) / 1000));
}

function firebaseOtpErrorCooldown(error) {
    const code = error && error.code ? error.code : '';
    const message = error && error.message ? error.message : '';

    if (
        code === 'auth/network-request-failed'
        || code === 'auth/captcha-check-failed'
        || code === 'auth/unauthorized-domain'
        || code === 'auth/operation-not-allowed'
    ) {
        return 10;
    }

    if (
        code === 'auth/too-many-requests'
        || code === 'auth/quota-exceeded'
        || code === 'auth/internal-error'
        || message.includes('error-code:-39')
        || message.includes('503')
    ) {
        return 15 * 60;
    }

    return 60;
}

function startFirebaseOtpCooldown(seconds) {
    const btn = document.getElementById('btn-otp');
    const resendBtn = document.getElementById('otp-resend-btn');
    const trustedPhone = document.getElementById('trusted_phone');
    const currentPhone = normalizeLocalPhone(document.getElementById('phone_input')?.value || '');
    const verifiedPhone = normalizeLocalPhone(trustedPhone?.value || '');
    if ((!btn && !resendBtn) || (verifiedPhone && currentPhone === verifiedPhone)) {
        return;
    }

    const currentUntil = Number(localStorage.getItem(FIREBASE_OTP_COOLDOWN_KEY) || 0);
    const requestedUntil = Date.now() + (seconds * 1000);
    if (requestedUntil > currentUntil) {
        localStorage.setItem(FIREBASE_OTP_COOLDOWN_KEY, String(requestedUntil));
    }

    if (firebaseOtpCooldownTimer) {
        clearInterval(firebaseOtpCooldownTimer);
    }

    const updateButton = () => {
        const remaining = getFirebaseOtpCooldownRemaining();
        if (remaining <= 0) {
            clearInterval(firebaseOtpCooldownTimer);
            firebaseOtpCooldownTimer = null;
            localStorage.removeItem(FIREBASE_OTP_COOLDOWN_KEY);
            if (btn) {
                btn.innerText = 'Gửi OTP';
                btn.disabled = false;
            }
            if (resendBtn) {
                resendBtn.innerText = 'Gửi lại mã';
                resendBtn.disabled = false;
            }
            return;
        }

        if (btn) {
            btn.innerText = `Gửi lại (${remaining}s)`;
            btn.disabled = true;
        }
        if (resendBtn) {
            resendBtn.innerText = `Gửi lại sau ${remaining}s`;
            resendBtn.disabled = true;
        }
    };

    updateButton();
    firebaseOtpCooldownTimer = setInterval(updateButton, 1000);
}

async function getFirebasePhoneRecaptcha() {
    if (!firebasePhoneAuth) {
        throw new Error('Firebase chua duoc khoi tao.');
    }
    if (!firebasePhoneRecaptcha) {
        firebasePhoneRecaptcha = new firebase.auth.RecaptchaVerifier('firebase-recaptcha-container', {
            size: 'invisible'
        });
        firebasePhoneRecaptchaWidgetId = await firebasePhoneRecaptcha.render();
    }
    return firebasePhoneRecaptcha;
}

function resetFirebasePhoneRecaptcha() {
    if (window.grecaptcha && firebasePhoneRecaptchaWidgetId !== null) {
        window.grecaptcha.reset(firebasePhoneRecaptchaWidgetId);
    }
}

function markFirebasePhoneVerified(localPhone) {
    const btnOtp = document.getElementById('btn-otp');
    const subBtn = document.getElementById('btn-submit');
    const trustedInput = document.getElementById('trusted_phone');

    trustedInput.value = localPhone;
    btnOtp.style.display = "none";
    btnOtp.disabled = true;
    localStorage.removeItem(FIREBASE_OTP_COOLDOWN_KEY);
    if (firebaseOtpCooldownTimer) {
        clearInterval(firebaseOtpCooldownTimer);
        firebaseOtpCooldownTimer = null;
    }

    subBtn.disabled = false;
    subBtn.innerHTML = "Thanh toán ngay";
    subBtn.title = "";

    setPhoneSuccess('Xác thực số điện thoại thành công. Shipper có thể liên hệ số này.');
}

function openOtpModal(localPhone) {
    const modal = document.getElementById('otpModal');
    const mainButton = document.getElementById('btn-otp');
    document.getElementById('otp-phone-display').innerText = localPhone;
    document.getElementById('otp-modal-error').style.display = 'none';
    document.getElementById('otp_code').value = '';
    modal.style.display = 'flex';
    mainButton.style.display = 'none';
    document.getElementById('otp_code').focus();
}

function closeOtpModal() {
    const modal = document.getElementById('otpModal');
    const mainButton = document.getElementById('btn-otp');
    const phone = normalizeLocalPhone(document.getElementById('phone_input').value);
    const trusted = normalizeLocalPhone(document.getElementById('trusted_phone').value);

    modal.style.display = 'none';
    setOtpVerifying(false);

    if (!trusted || phone !== trusted) {
        mainButton.style.display = 'inline-flex';
        const remaining = getFirebaseOtpCooldownRemaining();
        if (remaining > 0) {
            startFirebaseOtpCooldown(remaining);
        } else {
            mainButton.innerText = firebasePhoneSessionReady ? 'Gửi lại OTP' : 'Gửi OTP';
            mainButton.disabled = false;
        }
    }
}

function setOtpVerifying(isLoading) {
    const verifyButton = document.getElementById('verify-otp-btn');
    const cancelButton = document.getElementById('cancel-otp-btn');
    const resendButton = document.getElementById('otp-resend-btn');
    const input = document.getElementById('otp_code');
    const status = document.getElementById('otp-verifying-status');

    verifyButton.disabled = isLoading;
    cancelButton.disabled = isLoading;
    resendButton.disabled = isLoading || getFirebaseOtpCooldownRemaining() > 0;
    input.disabled = isLoading;
    verifyButton.innerText = isLoading ? 'Đang xác thực...' : 'Xác nhận';
    status.classList.toggle('active', isLoading);
}

async function sendOtp(options = {}) {
    const phoneInput = document.getElementById('phone_input');
    const btn = document.getElementById('btn-otp');
    const resendBtn = document.getElementById('otp-resend-btn');
    const localPhone = normalizeLocalPhone(phoneInput.value);
    const firebasePhone = toFirebasePhone(localPhone);
    const cooldownRemaining = getFirebaseOtpCooldownRemaining();

    if (cooldownRemaining > 0) {
        setPhoneError(`Vui lòng chờ ${cooldownRemaining} giây trước khi gửi lại OTP.`);
        startFirebaseOtpCooldown(cooldownRemaining);
        return;
    }

    setPhoneError('Đang gửi SMS OTP...');
    btn.innerText = "Đang gửi...";
    btn.disabled = true;
    if (resendBtn) {
        resendBtn.innerText = 'Đang gửi...';
        resendBtn.disabled = true;
    }

    if (!firebasePhone) {
        setPhoneError('Vui lòng nhập số điện thoại Việt Nam hợp lệ, ví dụ 0792299564.');
        resetOtpSendButtons();
        return;
    }

    if (!isFirebaseAllowedOrigin()) {
        setPhoneError('Firebase OTP cần HTTPS trên domain thật. Vui lòng mở trang bằng https://koicares.xyz rồi gửi lại mã.');
        resetOtpSendButtons();
        return;
    }

    phoneInput.value = localPhone;

    try {
        if (!firebasePhoneAuth) {
            throw new Error('Firebase chưa được khởi tạo.');
        }
        const verifier = await getFirebasePhoneRecaptcha();
        const recaptchaToken = await verifier.verify();
        const fd = new FormData();
        fd.append('phone', localPhone);
        fd.append('recaptcha_token', recaptchaToken);

        const response = await fetch('/HeThongChamSocCaKoi/backend/api/auth/firebase_phone_send.php', {
            method: 'POST',
            body: fd
        });
        const res = await parseOtpResponse(response);
        if (!response.ok || !res.success) {
            const err = new Error(res.error || 'Không gửi được OTP Firebase.');
            err.retryAfter = res.retry_after || 0;
            throw err;
        }

        firebasePhoneSessionReady = true;
        openOtpModal(localPhone);
        setPhoneSuccess(res.message || 'Mã OTP đã được gửi qua SMS. Vui lòng kiểm tra điện thoại.');
        startFirebaseOtpCooldown(Number(res.resend_after || 60));
    } catch (error) {
        console.error('Firebase OTP error:', error);
        resetFirebasePhoneRecaptcha();
        setPhoneError(error.code ? firebasePhoneErrorMessage(error) : serverOtpErrorMessage(error));
        startFirebaseOtpCooldown(Number(error.retryAfter || firebaseOtpErrorCooldown(error)));
    }
}

async function resendOtpFromModal() {
    await sendOtp({ fromModal: true });
}

if (getFirebaseOtpCooldownRemaining() > 0) {
    startFirebaseOtpCooldown(getFirebaseOtpCooldownRemaining());
}

async function verifyOtp() {
    const otp = document.getElementById('otp_code').value;
    const phoneInput = document.getElementById('phone_input');
    const localPhone = normalizeLocalPhone(phoneInput.value);
    const errorEl = document.getElementById('otp-modal-error');

    errorEl.style.display = 'none';

    if (!firebasePhoneSessionReady) {
        errorEl.textContent = 'Vui lòng bấm gửi OTP trước.';
        errorEl.style.display = 'block';
        return;
    }

    if (!/^[0-9]{6}$/.test(otp)) {
        errorEl.textContent = 'OTP phải gồm 6 chữ số.';
        errorEl.style.display = 'block';
        return;
    }

    setOtpVerifying(true);

    try {
        const fd = new FormData();
        fd.append('phone', localPhone);
        fd.append('otp', otp);

        const response = await fetch('/HeThongChamSocCaKoi/backend/api/auth/firebase_phone_code_verify.php', {
            method: 'POST',
            body: fd
        });
        const res = await parseOtpResponse(response);

        if (res.success) {
            markFirebasePhoneVerified(res.phone || localPhone);
            document.getElementById('otpModal').style.display = 'none';
            firebasePhoneSessionReady = false;
        } else {
            errorEl.textContent = res.error || 'Máy chủ chưa xác nhận được mã OTP.';
            errorEl.style.display = 'block';
        }
    } catch (error) {
        console.error('Firebase verify error:', error);
        errorEl.textContent = firebasePhoneErrorMessage(error);
        errorEl.style.display = 'block';
        document.getElementById('otp_code').value = '';
    } finally {
        setOtpVerifying(false);
    }
}

const ORDER_ID = <?= (int)$orderID ?>;
let originalTotal = <?= (float)$subTotalDisplay ?>;
let currentTotal  = <?= (float)$displayTotal ?>;
let currentDiscount = <?= (float)$order['VoucherDiscount'] ?>;

function formatCurrency(n) {
    return Number(n || 0).toLocaleString('vi-VN');
}

document.addEventListener('DOMContentLoaded', () => {
    const voucherInput        = document.getElementById('voucher_code_input');
    const applyBtn            = document.getElementById('apply-voucher-btn');
    const messageEl           = document.getElementById('voucher-message');
    const discountRow         = document.getElementById('summary-discount-row');
    const discountAmountEl    = document.getElementById('summary-discount-amount');
    const subtotalAmountEl    = document.getElementById('summary-subtotal-amount');
    const totalAmountEl       = document.getElementById('summary-total-amount');
    const hiddenVoucherInput  = document.getElementById('voucher_code_hidden');
    const amountToPayInput    = document.getElementById('amount_to_pay'); // [MỚI]

    // Nếu reload lại trang & đã có snapshot mã, set vào input
    if (hiddenVoucherInput.value) {
        voucherInput.value = hiddenVoucherInput.value;
    }

    if (!applyBtn) return;

    const voucherPickerModal = document.getElementById('voucherPickerModal');
    const voucherPickerList = document.getElementById('voucher-picker-list');
    const openVoucherPicker = document.getElementById('open-voucher-picker');
    const closeVoucherPicker = document.getElementById('close-voucher-picker');

    const voucherEscape = value => String(value || '').replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[char]);

    const voucherLabel = voucher => voucher.DiscountType === 'percent'
        ? `-${Number(voucher.DiscountValue || 0).toLocaleString('vi-VN')}%`
        : `-${Number(voucher.DiscountValue || 0).toLocaleString('vi-VN')}đ`;

    async function showSavedVoucherPicker() {
        voucherPickerModal.style.display = 'flex';
        voucherPickerList.innerHTML = '<div class="voucher-picker-empty">Đang tải voucher đã lưu...</div>';
        try {
            const response = await fetch(`/HeThongChamSocCaKoi/backend/api/shop/vouchers/customer_list.php?order_id=${ORDER_ID}&saved_only=1`);
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.error || 'Không tải được voucher');
            const items = data.items || [];
            if (!items.length) {
                voucherPickerList.innerHTML = '<div class="voucher-picker-empty">Bạn chưa lưu voucher phù hợp với đơn này.</div>';
                return;
            }
            voucherPickerList.innerHTML = items.map(voucher => `
                <div class="voucher-picker-item ${voucher.Scope === 'shop' ? 'shop' : 'system'}">
                    <div class="voucher-picker-value">${voucherLabel(voucher)}</div>
                    <div class="voucher-picker-info">
                        <strong>${voucherEscape(voucher.Code)} · ${voucherEscape(voucher.Scope === 'shop' ? (voucher.ShopName || 'Voucher shop') : 'Voucher toàn sàn')}</strong>
                        <span>${voucherEscape(voucher.Eligible ? (voucher.Note || 'Có thể áp dụng cho đơn này') : voucher.IneligibleReason)}</span>
                    </div>
                    <button type="button" class="voucher-picker-use"
                        data-voucher-code="${voucherEscape(voucher.Code)}"
                        ${voucher.Eligible ? '' : 'disabled'}>
                        ${voucher.Eligible ? 'Dùng mã' : 'Chưa đủ điều kiện'}
                    </button>
                </div>
            `).join('');
            voucherPickerList.querySelectorAll('[data-voucher-code]').forEach(button => {
                button.addEventListener('click', () => {
                    voucherInput.value = button.dataset.voucherCode;
                    voucherPickerModal.style.display = 'none';
                    applyBtn.click();
                });
            });
        } catch (error) {
            voucherPickerList.innerHTML = `<div class="voucher-picker-empty">${voucherEscape(error.message || 'Không tải được voucher')}</div>`;
        }
    }

    if (openVoucherPicker) openVoucherPicker.addEventListener('click', showSavedVoucherPicker);
    if (closeVoucherPicker) closeVoucherPicker.addEventListener('click', () => {
        voucherPickerModal.style.display = 'none';
    });
    if (voucherPickerModal) voucherPickerModal.addEventListener('click', event => {
        if (event.target === voucherPickerModal) voucherPickerModal.style.display = 'none';
    });

    applyBtn.addEventListener('click', async () => {
        const code = voucherInput.value.trim().toUpperCase();

        if (!code) {
            messageEl.textContent = 'Vui lòng nhập mã giảm giá trước khi áp dụng.';
            messageEl.className   = 'voucher-message error';
            hiddenVoucherInput.value = '';
            return;
        }

        applyBtn.disabled = true;
        applyBtn.textContent = 'Đang áp dụng...';
        messageEl.textContent = '';
        messageEl.className   = 'voucher-message';

        try {
            const res = await fetch('/HeThongChamSocCaKoi/backend/api/shop/vouchers/apply.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    code: code,
                    order_id: ORDER_ID,
                    amount: originalTotal // backend hiện tại bỏ qua, chỉ dùng subtotal từ DB
                })
            });

            const data = await res.json();

            if (!data.success) {
                messageEl.textContent = data.error || 'Mã giảm giá không hợp lệ hoặc đã hết lượt sử dụng.';
                messageEl.className   = 'voucher-message error';

                hiddenVoucherInput.value = '';
                discountRow.style.display = 'none';
                discountAmountEl.textContent = '-0 đ';
                currentDiscount = 0;
                currentTotal = originalTotal;
                totalAmountEl.textContent = formatCurrency(currentTotal) + ' đ';
                amountToPayInput.value = currentTotal; // [MỚI] Cập nhật số tiền ẩn

                applyBtn.disabled = false;
                applyBtn.textContent = 'Áp dụng';
                return;
            }

            // Thành công
            currentDiscount = Number(data.discount_amount || 0);
            currentTotal    = Number(data.final_total || (originalTotal - currentDiscount));
            if (isNaN(currentDiscount)) currentDiscount = 0;
            if (isNaN(currentTotal))    currentTotal    = originalTotal - currentDiscount;

            hiddenVoucherInput.value = (data.voucher && data.voucher.code) ? data.voucher.code : code;

            messageEl.textContent = data.message || `Áp dụng mã ${hiddenVoucherInput.value} thành công.`;
            messageEl.className   = 'voucher-message success';

            discountRow.style.display = 'flex';
            discountAmountEl.textContent = '-' + formatCurrency(currentDiscount) + ' đ';
            subtotalAmountEl.textContent = formatCurrency(originalTotal) + ' đ';
            totalAmountEl.textContent    = formatCurrency(currentTotal) + ' đ';
            amountToPayInput.value = currentTotal; // [MỚI] Cập nhật số tiền ẩn

        } catch (err) {
            console.error(err);
            messageEl.textContent = 'Lỗi kết nối máy chủ khi áp dụng mã giảm giá.';
            messageEl.className   = 'voucher-message error';
            hiddenVoucherInput.value = '';
        } finally {
            applyBtn.disabled = false;
            applyBtn.textContent = 'Áp dụng';
        }
    });
});
</script>

<?php include '../../../includes/footer.php'; ?>
