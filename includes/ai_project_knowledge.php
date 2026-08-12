<?php
declare(strict_types=1);

function kcs_chatbot_limit_text(string $text, int $maxLength): string
{
    $text = trim(preg_replace('/[^\P{C}\r\n\t]+/u', '', $text) ?? '');
    if ($maxLength <= 0 || mb_strlen($text, 'UTF-8') <= $maxLength) {
        return $text;
    }

    return mb_substr($text, 0, $maxLength, 'UTF-8') . '...';
}

function kcs_chatbot_sanitize_history(mixed $history, int $maxMessages = 14, int $maxTextLength = 1600): array
{
    if (!is_array($history)) {
        return [];
    }

    $items = array_slice($history, -$maxMessages);
    $clean = [];

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }

        $role = $item['role'] ?? '';
        if (!in_array($role, ['user', 'model'], true)) {
            continue;
        }

        $text = '';
        if (isset($item['parts'][0]['text']) && is_string($item['parts'][0]['text'])) {
            $text = $item['parts'][0]['text'];
        }

        $text = kcs_chatbot_limit_text($text, $maxTextLength);
        if ($text === '') {
            continue;
        }

        $clean[] = [
            'role' => $role,
            'parts' => [['text' => $text]],
        ];
    }

    return $clean;
}

function kcs_chatbot_role_label(string $role): string
{
    return match ($role) {
        'Admin' => 'Admin',
        'Shop' => 'Shop/Seller',
        'Customer' => 'Khách hàng',
        default => 'Khách vãng lai',
    };
}

function kcs_chatbot_project_knowledge(): string
{
    return <<<'TXT'
KIẾN THỨC NỀN VỀ KOICARES

KoiCareS là hệ thống chăm sóc cá Koi kết hợp quản lý hồ cá, cá Koi, chỉ số nước, công cụ tính muối/thức ăn, AI kiểm tra sức khỏe, cộng đồng, ví KoiPay và marketplace mua sắm. Vai trò chính: Customer, Shop và Admin.

Quy tắc trả lời:
- Luôn trả lời tiếng Việt, rõ ràng, không bịa tính năng chưa có.
- Nếu câu hỏi liên quan trạng thái cá nhân như đơn hàng, ví, giỏ hàng, voucher đã lưu, hãy dựa vào ngữ cảnh đăng nhập/đơn được cung cấp. Nếu thiếu mã đơn hoặc chưa đăng nhập, hướng dẫn người dùng mở đúng trang hoặc cung cấp mã đơn.
- Với câu hỏi thao tác, ưu tiên trả lời thành các bước ngắn.
- Với lỗi thanh toán, tồn kho, trạng thái đơn, hoàn tiền, khiếu nại: nói đúng điều kiện nghiệp vụ, không hứa xử lý thủ công ngoài hệ thống.
- Khi câu hỏi nằm ngoài dự án hoặc cần chẩn đoán y tế thú y, nhắc người dùng tham khảo chuyên gia/bác sĩ thú y nếu cá có dấu hiệu nặng.

TỔNG QUAN MODULE

1. Tài khoản và phân quyền
- Khách vãng lai có thể xem một số trang công khai như trang chủ, cửa hàng, chi tiết sản phẩm, gian hàng.
- Customer quản lý hồ cá, cá Koi, mua hàng, giỏ hàng, đơn hàng, đánh giá, ví KoiPay, cộng đồng.
- Shop quản lý sản phẩm, phân loại sản phẩm, đơn hàng, giao vận, voucher, phản hồi review, ví shop, báo cáo.
- Admin quản lý người dùng, nạp/rút tiền, cấu hình hệ thống, tranh chấp, auto-cancel đơn quá hạn và báo cáo toàn hệ thống.
- Header chính có lối tắt: Tổng quan, Hồ cá, Cá Koi, Công cụ, Cửa hàng, Cộng đồng, thông báo, giỏ hàng, hồ sơ.

2. Hồ cá, cá Koi và công cụ chăm sóc
- Customer có các trang quản lý hồ, danh sách cá, lịch sử tăng trưởng, thông số nước, tính muối, tính lượng thức ăn.
- AI sức khỏe cá nằm ở trang kiểm tra sức khỏe, dùng ảnh để phát hiện bệnh và có phần tư vấn AI.
- Các lời khuyên sức khỏe nên mang tính hỗ trợ. Nếu cá có dấu hiệu nguy hiểm như lờ đờ nặng, xuất huyết, nổi đầu, thở gấp kéo dài, cần cách ly/kiểm tra nước và hỏi chuyên gia.

3. Cộng đồng và thông báo
- Cộng đồng có bài viết, bình luận, báo cáo, cảnh báo người dùng và điểm hoạt động.
- SystemNotifications là kênh thông báo chung: đơn hàng, giao vận, khiếu nại, phán quyết admin, thưởng Koi xu, auto-cancel.

TRỌNG TÂM: MODULE MUA SẮM

Trang khách hàng quan trọng:
- Cửa hàng/danh sách sản phẩm.
- Chi tiết sản phẩm.
- Gian hàng công khai của shop.
- Ưu đãi/voucher.
- Wishlist/yêu thích.
- Giỏ hàng.
- Checkout/thanh toán.
- Đơn mua.
- Chi tiết đơn hàng.
- Đánh giá sau mua.

Trang Shop/Admin quan trọng:
- Shop dashboard.
- Shop quản lý sản phẩm.
- Shop quản lý đơn.
- Shop chi tiết đơn.
- Shop voucher.
- Shop ví.
- Admin tranh chấp.
- Admin dashboard và báo cáo.

Sản phẩm, phân loại và tồn kho:
- Product là sản phẩm gốc; ProductVariant là phân loại/SKU.
- Shop thêm/sửa SKU, tên phân loại, mô tả thuộc tính, giá, tồn kho, ảnh và phân loại mặc định.
- Product detail cho khách chọn phân loại trước khi thêm giỏ.
- Giá và tồn kho khi mua ưu tiên theo phân loại nếu có VariantID.
- Giỏ hàng lưu ProductID + VariantID. Nếu cùng sản phẩm nhưng khác phân loại thì là các dòng khác nhau.
- OrderDetail lưu snapshot phân loại: VariantID, VariantNameSnapshot, VariantAttributesSnapshot, SkuSnapshot để đơn cũ không bị mất thông tin khi shop sửa sản phẩm.
- Tồn kho chỉ trừ sau khi thanh toán thành công, không trừ ngay khi tạo đơn.
- Sản phẩm demo đang có variant nổi bật: ProductID 37 và 39.

Tìm kiếm, gợi ý và wishlist:
- Danh sách sản phẩm hỗ trợ tìm theo tên/mô tả, danh mục, giá, tồn kho, địa chỉ shop, sắp xếp theo gợi ý, giá, tên, tồn kho, rating, đã bán.
- Gợi ý cá nhân hóa nhẹ dựa theo danh mục trong Wishlist; nếu không có tín hiệu thì fallback theo đánh giá, số bán, sản phẩm mới.
- Wishlist cho phép lưu/bỏ lưu sản phẩm và thêm vào giỏ.

Giỏ hàng:
- Giỏ hàng hỗ trợ checkbox từng dòng, chọn tất cả, xóa một dòng hoặc xóa nhiều dòng.
- Tổng tiền chỉ tính các dòng được chọn.
- Checkout từ giỏ chỉ gửi danh sách CartID đã chọn.
- Sau thanh toán, hệ thống chỉ xóa đúng dòng giỏ thuộc đơn vừa thanh toán, không xóa toàn bộ giỏ.
- Nếu số lượng vượt tồn kho hoặc phân loại không còn active, hệ thống từ chối cập nhật/thanh toán.

Checkout, OTP và thanh toán:
- Checkout cần tên người nhận, số điện thoại, địa chỉ và phương thức thanh toán.
- Phone OTP dùng Firebase Phone Authentication. Email OTP không thay thế phone OTP.
- Nếu số điện thoại đã được xác minh và trùng số trong hồ sơ thì không cần OTP lại. Nếu đổi số hoặc chưa xác minh thì phải gửi/nhập OTP.
- Không dùng lại mã cứng 123456. Nếu cần demo nhiều lần, cấu hình số test trong Firebase Console.
- Phương thức thanh toán: VietQR/PayOS, VNPay, ví KoiPay; đơn 0đ do voucher có nhánh free.
- Khi thanh toán thành công: PaymentStatus = PAID, Status = Processing, PaymentMethod lưu phương thức, tồn kho sản phẩm/variant bị trừ, dòng giỏ tương ứng bị xóa.
- KoiPay trừ AccountBalance của Customer ngay trong checkout. Nếu số dư không đủ, yêu cầu nạp thêm hoặc chọn phương thức khác.
- VietQR dùng PayOS, VNPay dùng cổng VNPay. Nếu người dùng hủy hoặc thanh toán thất bại, đơn có thể chuyển Cancelled/PaymentStatus FAILED hoặc CANCELLED tùy nhánh.

Voucher và ưu đãi:
- Voucher có Scope system hoặc shop. Voucher shop chỉ áp dụng cho đơn của shop đó; voucher system áp dụng toàn sàn.
- Khách có thể xem/lưu voucher vào ví tại trang Ưu đãi hoặc gian hàng công khai.
- Checkout hiển thị voucher đã lưu phù hợp với shop và giá trị đơn; ô nhập mã thủ công vẫn là dự phòng.
- Voucher kiểm tra thời gian hiệu lực, đơn tối thiểu, giới hạn tổng lượt, giới hạn mỗi user và chỉ tính lượt đã thanh toán PAID.
- Khi áp voucher, backend tự tính lại subtotal/discount/final total, không tin số tiền frontend gửi lên.
- Demo có KOICARE10 (toàn sàn, giảm 10%, đơn từ 100.000đ) và NHATSHOP15 (voucher riêng của shop demo, giảm 15%, đơn từ 150.000đ), nếu migration demo đã được chạy.

Trạng thái đơn hàng chuẩn:
- Pending: khách vừa tạo đơn/chờ xác nhận thanh toán.
- Processing: đã thanh toán, shop đang chuẩn bị hàng.
- Shipped: shop đã bàn giao vận chuyển, hàng đang trên đường.
- Delivered: nhà xe/đơn vị vận chuyển báo đã giao tới khách, chờ khách kiểm tra và xác nhận.
- Completed: khách xác nhận đã nhận hàng, đơn hoàn tất và doanh thu shop được ghi nhận.
- Dispute: khách khiếu nại từ trạng thái Delivered.
- AdminReview: shop từ chối khiếu nại, chờ admin phán quyết.
- Refunded: khách thắng khiếu nại hoặc shop chấp nhận hoàn tiền.
- Cancelled: đơn bị hủy.

Quy tắc trạng thái đơn:
- Customer chỉ bấm “Đã nhận hàng” hoặc “Khiếu nại” khi đơn ở Delivered.
- Customer không thể xác nhận/khiếu nại khi đơn còn Shipped.
- Shop chỉ chuyển Pending -> Processing nếu PaymentStatus = PAID.
- Shop chuyển Processing -> Shipped khi cập nhật/bàn giao vận chuyển.
- Shop chuyển Shipped -> Delivered bằng thao tác ghi nhận nhà xe/đơn vị vận chuyển báo đã giao tới khách; có hỗ trợ chọn nhiều đơn Shipped.
- Customer chuyển Delivered -> Completed bằng xác nhận nhận hàng.
- Khi Completed, hệ thống tính phí sàn, NetEarnings, cộng tiền cho shop và tạo giao dịch shop.

Tracking vận chuyển:
- Tracking dùng OrderTrackingEvent, hiển thị timeline và có thể có map/toạ độ.
- Khi shop bàn giao vận chuyển, hệ thống tự tạo mốc chuẩn bị trước:
  - Hàng thường: đóng gói/kiểm tra đơn.
  - Cá Koi: kiểm tra sức khỏe, chuẩn bị oxy/nước vận chuyển.
  - Sau đó mới có mốc bàn giao đơn vị vận chuyển.
- Shop có thể thêm mốc tracking với tiêu đề, mô tả, thời gian, địa điểm, toạ độ, ảnh/video bằng chứng, người phụ trách, nhiệt độ nước/ghi chú oxy cho cá Koi.
- Khách xem tracking trong chi tiết đơn.

Khiếu nại và hoàn tiền:
- Khách chỉ gửi khiếu nại khi đơn ở Delivered.
- Khiếu nại yêu cầu lý do tối thiểu 10 ký tự và ít nhất 1 file bằng chứng; tối đa 6 file.
- Ảnh bằng chứng tối đa 15MB, video tối đa 150MB; hỗ trợ jpg/jpeg/png/gif/webp/mp4/webm/mov/m4v/avi.
- Khi khách khiếu nại, đơn chuyển Dispute và shop nhận thông báo.
- Shop có thể chấp nhận hoàn tiền: đơn Refunded, hoàn tiền vào ví khách và phạt shop theo logic hiện tại.
- Shop có thể từ chối: đơn chuyển AdminReview.
- Admin phán quyết:
  - shop_win: đơn Completed, shop nhận doanh thu sau phí sàn.
  - customer_win: đơn Refunded, khách được hoàn tiền, shop bị ghi nhận phí phạt.

Đánh giá, media và thưởng Koi xu:
- Sau khi khách xác nhận nhận hàng, API trả đường dẫn đến trang đánh giá sau mua.
- Review sản phẩm chỉ hợp lệ sau khi đơn Completed.
- Mỗi review sản phẩm được tối đa 6 media; ảnh 15MB, video 150MB.
- Shop/Admin có thể phản hồi review sản phẩm, tối đa 1000 ký tự.
- Có đánh giá shop theo đơn Completed gồm điểm dịch vụ, vận chuyển, đóng gói.
- Thưởng hiện tại: review sản phẩm +200 Koi xu, review shop +100 Koi xu.
- Koi xu được cộng trực tiếp vào Users.AccountBalance và ghi CustomerTransactions dạng deposit; ReviewReward chống cộng trùng.

Chat với shop:
- Product detail và gian hàng công khai có nút chat với shop.
- Chat dùng Conversations, Messages, Attachments.
- Khi mở từ product detail, widget có ngữ cảnh sản phẩm gồm shop, ảnh, tên, giá và link; khách có thể gửi thẻ sản phẩm vào hội thoại.
- Đây là chat người dùng với shop, khác với chatbot AI trợ lý hệ thống.

Báo cáo và ví:
- Shop xuất CSV/Excel: doanh thu, đơn hàng, tồn kho/variant, khiếu nại.
- Admin xuất CSV/Excel: doanh thu nền tảng/GMV, hiệu suất shop, đơn toàn hệ thống, khiếu nại/refund, yêu cầu rút tiền.
- Ví KoiPay dùng AccountBalance. Shop có thêm DepositBalance/quỹ đảm bảo ở một số luồng.
- Shop/Admin có luồng rút tiền và quản lý giao dịch.

Auto-cancel:
- Admin có nút hủy đơn chưa thanh toán quá hạn 24 giờ.
- Chỉ xử lý Status Pending/Paid và PaymentStatus PENDING/FAILED, OrderDate quá 24 giờ.
- Không tự hủy Processing, Shipped, Delivered, Completed, Dispute, AdminReview, Refunded.
- Tác vụ không hoàn tiền vì chỉ nhắm vào đơn chưa thanh toán.

GỢI Ý TRẢ LỜI NHANH THEO VAI TRÒ
- Nếu Customer hỏi “mua thế nào”: vào Cửa hàng -> chọn sản phẩm/phân loại -> thêm giỏ -> chọn dòng cần thanh toán -> checkout -> xác minh SĐT nếu cần -> chọn VietQR/VNPay/KoiPay -> theo dõi đơn.
- Nếu Customer hỏi “vì sao chưa bấm đã nhận hàng được”: chỉ bấm khi đơn Delivered; Shipped nghĩa là đang vận chuyển, còn Delivered là nhà xe đã báo giao tới khách.
- Nếu Customer hỏi “khi nào được review”: sau khi đơn Completed; thường bấm Đã nhận hàng từ Delivered thì có link review.
- Nếu Shop hỏi “xử lý đơn”: đơn PAID/Pending chuyển Processing, cập nhật vận chuyển để sang Shipped, khi nhà xe/đơn vị vận chuyển báo đã giao tới khách thì ghi nhận Delivered.
- Nếu Shop hỏi “tiền về ví khi nào”: khi đơn Completed hoặc shop thắng phán quyết; hệ thống tính phí sàn và cộng NetEarnings.
- Nếu Admin hỏi “tranh chấp”: xử lý ở Admin disputes, phán quyết shop_win hoặc customer_win theo bằng chứng.
TXT;
}

function kcs_chatbot_page_context(array $input): string
{
    $title = isset($input['page_title']) && is_string($input['page_title'])
        ? kcs_chatbot_limit_text($input['page_title'], 180)
        : '';
    $url = isset($input['page_url']) && is_string($input['page_url'])
        ? kcs_chatbot_limit_text($input['page_url'], 360)
        : '';

    if ($title === '' && $url === '') {
        return '';
    }

    $path = (string)(parse_url($url, PHP_URL_PATH) ?: '');
    $normalizedPath = mb_strtolower($path, 'UTF-8');
    $pageLabel = 'trang hiện tại';

    if (str_contains($normalizedPath, '/frontend/customer/shopping/shop.php')) {
        $pageLabel = 'gian hàng đang xem';
    } elseif (str_contains($normalizedPath, '/frontend/customer/shopping/product_detail.php')) {
        $pageLabel = 'trang chi tiết sản phẩm đang xem';
    } elseif (str_contains($normalizedPath, '/frontend/customer/shopping/products.php')) {
        $pageLabel = 'trang danh sách sản phẩm';
    } elseif (str_contains($normalizedPath, '/frontend/customer/shopping/cart.php')) {
        $pageLabel = 'giỏ hàng';
    } elseif (str_contains($normalizedPath, '/frontend/customer/shopping/checkout.php')) {
        $pageLabel = 'trang thanh toán';
    } elseif (str_contains($normalizedPath, '/frontend/customer/shopping/orders.php')) {
        $pageLabel = 'trang đơn mua';
    } elseif (str_contains($normalizedPath, '/frontend/customer/shopping/order_detail.php')) {
        $pageLabel = 'trang chi tiết đơn hàng';
    } elseif (str_contains($normalizedPath, '/frontend/customer/ponds.php')) {
        $pageLabel = 'trang hồ cá';
    } elseif (str_contains($normalizedPath, '/frontend/customer/kois.php')) {
        $pageLabel = 'trang cá Koi';
    }

    return "Ngữ cảnh trang hiện tại:\n- Trang: {$pageLabel}\n- Tiêu đề: "
        . ($title !== '' ? $title : 'không rõ')
        . "\n- Ghi chú: Không nhắc URL, query string hoặc ID kỹ thuật của trang trong câu trả lời, trừ khi người dùng hỏi kỹ thuật.";
}

function kcs_chatbot_extract_query_id(?string $pageUrl, array $keys): int
{
    if (!$pageUrl) {
        return 0;
    }

    $parts = parse_url($pageUrl);
    $query = [];
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $query);
    }

    foreach ($keys as $key) {
        if (isset($query[$key]) && is_scalar($query[$key])) {
            $id = (int)$query[$key];
            if ($id > 0) {
                return $id;
            }
        }
    }

    return 0;
}

function kcs_chatbot_prompt_mentions_page_context(string $prompt): bool
{
    return (bool)preg_match(
        '/\b(this|current|page|screen|here)\b|trang\s*nay|trang\s*này|hien\s*tai|hiện\s*tại|dang\s*xem|đang\s*xem|cai\s*nay|cái\s*này|muc\s*nay|mục\s*này|don\s*nay|đơn\s*này|san\s*pham\s*nay|sản\s*phẩm\s*này|hang\s*nay|hàng\s*này/iu',
        $prompt
    );
}

function kcs_chatbot_prompt_has_order_intent(string $prompt): bool
{
    return (bool)preg_match(
        '/\b(order|tracking|shipping|ship|checkout|refund|dispute|delivered|completed)\b|don\s*hang|đơn\s*hàng|don\b|đơn\b|van\s*chuyen|vận\s*chuyển|giao\s*hang|giao\s*hàng|khieu\s*nai|khiếu\s*nại|hoan\s*tien|hoàn\s*tiền|da\s*nhan|đã\s*nhận|trang\s*thai|trạng\s*thái/iu',
        $prompt
    );
}

function kcs_chatbot_prompt_has_product_intent(string $prompt): bool
{
    return (bool)preg_match(
        '/\b(product|sku|stock|variant|price)\b|san\s*pham|sản\s*phẩm|phan\s*loai|phân\s*loại|ton\s*kho|tồn\s*kho|con\s*hang|còn\s*hàng|het\s*hang|hết\s*hàng|gia\s*bao\s*nhieu|giá\s*bao\s*nhiêu|gia\b|giá\b|shop|gian\s*hang|gian\s*hàng/iu',
        $prompt
    );
}

function kcs_chatbot_extract_order_ids(string $prompt, ?string $pageUrl): array
{
    $ids = [];

    if (preg_match_all('/(?:đơn(?:\s+hàng)?|don(?:\s+hang)?|order(?:\s*id)?)\s*[:#-]?\s*(\d{1,10})/iu', $prompt, $matches)) {
        foreach ($matches[1] as $match) {
            $id = (int)$match;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
    }

    if (preg_match('/\b(đơn|don|order|tracking|vận\s*chuyển|van\s*chuyen|giao\s*hàng|giao\s*hang)\b/iu', $prompt)
        && preg_match_all('/#\s*(\d{1,10})/u', $prompt, $hashMatches)) {
        foreach ($hashMatches[1] as $match) {
            $id = (int)$match;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
    }

    $pageOrderId = kcs_chatbot_extract_query_id($pageUrl, ['id', 'order_id', 'order', 'orderCode']);
    $mayUsePageOrder = kcs_chatbot_prompt_has_order_intent($prompt) || kcs_chatbot_prompt_mentions_page_context($prompt);
    if ($mayUsePageOrder && $pageOrderId > 0 && preg_match('/order|checkout|thanks|cancel|review_order/i', (string)$pageUrl)) {
        $ids[] = $pageOrderId;
    }

    return array_values(array_unique(array_slice($ids, 0, 3)));
}

function kcs_chatbot_extract_product_id(string $prompt, ?string $pageUrl): int
{
    if (preg_match('/(?:sản\s*phẩm|san\s*pham|product)\s*[:#-]?\s*(\d{1,10})/iu', $prompt, $matches)) {
        return (int)$matches[1];
    }

    $pageProductId = kcs_chatbot_extract_query_id($pageUrl, ['id', 'product_id']);
    $mayUsePageProduct = kcs_chatbot_prompt_has_product_intent($prompt) || kcs_chatbot_prompt_mentions_page_context($prompt);
    if ($mayUsePageProduct && $pageProductId > 0 && preg_match('/product_detail/i', (string)$pageUrl)) {
        return $pageProductId;
    }

    return 0;
}

function kcs_chatbot_order_access_sql(string $role): string
{
    if ($role === 'Admin') {
        return '1=1';
    }
    if ($role === 'Shop') {
        return "EXISTS (
            SELECT 1
            FROM OrderDetail odx
            JOIN Product px ON px.ProductID = odx.ProductID
            WHERE odx.OrderID = o.OrderID AND px.ShopID = ?
        )";
    }

    return 'o.UserID = ?';
}

function kcs_chatbot_fetch_order_context(mysqli $conn, int $orderId, int $userId, string $role): string
{
    if ($orderId <= 0 || ($userId <= 0 && $role !== 'Admin')) {
        return '';
    }

    $accessSql = kcs_chatbot_order_access_sql($role);
    $sql = "
        SELECT
            o.OrderID, o.UserID, o.OrderDate, o.ReceiverName, o.ReceiverPhone, o.ReceiverAddress,
            o.SubTotal, o.VoucherDiscount, o.VoucherCodeSnapshot, o.TotalAmount,
            o.Status, o.PaymentMethod, o.PaymentStatus, o.ShippingCarrier, o.ShippingCode,
            o.EstimatedArrival, o.CompletedAt, o.DisputeReason,
            u.FullName AS CustomerName,
            GROUP_CONCAT(
                CONCAT(p.Name,
                    IF(od.VariantNameSnapshot IS NULL OR od.VariantNameSnapshot = '', '', CONCAT(' - ', od.VariantNameSnapshot)),
                    ' x', od.Quantity,
                    ' @', FORMAT(od.UnitPrice, 0)
                )
                ORDER BY od.OrderDetailID SEPARATOR ' | '
            ) AS Items
        FROM Orders o
        JOIN Users u ON u.UserID = o.UserID
        LEFT JOIN OrderDetail od ON od.OrderID = o.OrderID
        LEFT JOIN Product p ON p.ProductID = od.ProductID
        WHERE o.OrderID = ? AND {$accessSql}
        GROUP BY o.OrderID
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return '';
    }

    if ($role === 'Admin') {
        $stmt->bind_param('i', $orderId);
    } else {
        $stmt->bind_param('ii', $orderId, $userId);
    }
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        return "Không tìm thấy đơn #{$orderId} trong phạm vi quyền xem của người dùng hiện tại.";
    }

    $trackingLines = [];
    $track = $conn->prepare("
        SELECT Title, Description, LocationName, EventTime
        FROM OrderTrackingEvent
        WHERE OrderID = ?
        ORDER BY EventTime DESC, TrackingEventID DESC
        LIMIT 3
    ");
    if ($track) {
        $track->bind_param('i', $orderId);
        $track->execute();
        $result = $track->get_result();
        while ($row = $result->fetch_assoc()) {
            $trackingLines[] = '- ' . ($row['EventTime'] ?? '') . ': ' . ($row['Title'] ?? '') . (($row['LocationName'] ?? '') !== '' ? ' tại ' . $row['LocationName'] : '');
        }
        $track->close();
    }

    $historyLines = [];
    $history = $conn->prepare("
        SELECT OldStatus, NewStatus, Note, ChangedAt
        FROM OrderStatusHistory
        WHERE OrderID = ?
        ORDER BY ChangedAt DESC, HistoryID DESC
        LIMIT 4
    ");
    if ($history) {
        $history->bind_param('i', $orderId);
        $history->execute();
        $result = $history->get_result();
        while ($row = $result->fetch_assoc()) {
            $historyLines[] = '- ' . ($row['ChangedAt'] ?? '') . ': ' . ($row['OldStatus'] ?? 'NULL') . ' -> ' . ($row['NewStatus'] ?? '') . (($row['Note'] ?? '') !== '' ? ' (' . kcs_chatbot_limit_text((string)$row['Note'], 140) . ')' : '');
        }
        $history->close();
    }

    $lines = [
        "Dữ liệu đơn #{$order['OrderID']}:",
        "- Khách: " . ($order['CustomerName'] ?? 'không rõ') . "; người nhận: " . ($order['ReceiverName'] ?? 'chưa cập nhật'),
        "- Trạng thái: " . ($order['Status'] ?? 'không rõ') . "; thanh toán: " . ($order['PaymentStatus'] ?? 'không rõ') . "; phương thức: " . ($order['PaymentMethod'] ?? 'chưa chọn'),
        "- Tổng tiền: " . number_format((float)($order['TotalAmount'] ?? 0), 0, ',', '.') . 'đ' . ((float)($order['VoucherDiscount'] ?? 0) > 0 ? '; giảm voucher: ' . number_format((float)$order['VoucherDiscount'], 0, ',', '.') . 'đ' : ''),
        "- Vận chuyển: " . trim(($order['ShippingCarrier'] ?? 'chưa có') . (($order['ShippingCode'] ?? '') !== '' ? ' - mã ' . $order['ShippingCode'] : '')),
        "- Sản phẩm: " . kcs_chatbot_limit_text((string)($order['Items'] ?? 'chưa có dữ liệu'), 600),
    ];

    if (!empty($trackingLines)) {
        $lines[] = "Tracking gần nhất:\n" . implode("\n", $trackingLines);
    }
    if (!empty($historyLines)) {
        $lines[] = "Lịch sử trạng thái gần nhất:\n" . implode("\n", $historyLines);
    }
    if (!empty($order['DisputeReason'])) {
        $lines[] = "- Lý do khiếu nại: " . kcs_chatbot_limit_text((string)$order['DisputeReason'], 220);
    }

    return implode("\n", $lines);
}

function kcs_chatbot_fetch_latest_orders_context(mysqli $conn, int $userId, string $role): string
{
    if ($userId <= 0 || !in_array($role, ['Customer', 'Shop', 'Admin'], true)) {
        return '';
    }

    if ($role === 'Customer') {
        $sql = "
            SELECT OrderID, Status, PaymentStatus, PaymentMethod, TotalAmount, OrderDate, ShippingCarrier, ShippingCode
            FROM Orders
            WHERE UserID = ?
            ORDER BY OrderDate DESC, OrderID DESC
            LIMIT 3
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return '';
        $stmt->bind_param('i', $userId);
    } elseif ($role === 'Shop') {
        $sql = "
            SELECT DISTINCT o.OrderID, o.Status, o.PaymentStatus, o.PaymentMethod, o.TotalAmount, o.OrderDate, o.ShippingCarrier, o.ShippingCode
            FROM Orders o
            JOIN OrderDetail od ON od.OrderID = o.OrderID
            JOIN Product p ON p.ProductID = od.ProductID
            WHERE p.ShopID = ?
            ORDER BY o.OrderDate DESC, o.OrderID DESC
            LIMIT 3
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return '';
        $stmt->bind_param('i', $userId);
    } else {
        $sql = "
            SELECT OrderID, Status, PaymentStatus, PaymentMethod, TotalAmount, OrderDate, ShippingCarrier, ShippingCode
            FROM Orders
            ORDER BY OrderDate DESC, OrderID DESC
            LIMIT 3
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return '';
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $lines = [];
    while ($row = $result->fetch_assoc()) {
        $lines[] = '- #' . $row['OrderID'] . ': ' . $row['Status'] . ', thanh toán ' . $row['PaymentStatus'] . ', ' . number_format((float)$row['TotalAmount'], 0, ',', '.') . 'đ, tạo ' . $row['OrderDate'];
    }
    $stmt->close();

    if (empty($lines)) {
        return '';
    }

    return "Một số đơn gần nhất theo quyền hiện tại:\n" . implode("\n", $lines);
}

function kcs_chatbot_fetch_product_context(mysqli $conn, int $productId): string
{
    if ($productId <= 0) {
        return '';
    }

    $stmt = $conn->prepare("
        SELECT p.ProductID, p.Name, p.Description, p.Price, p.Stock, p.SoldCount, p.RatingAverage, p.RatingCount,
               c.CategoryName, u.FullName AS ShopName, u.Address AS ShopAddress
        FROM Product p
        LEFT JOIN Category c ON c.CategoryID = p.CategoryID
        LEFT JOIN Users u ON u.UserID = p.ShopID
        WHERE p.ProductID = ?
        LIMIT 1
    ");
    if (!$stmt) {
        return '';
    }
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$product) {
        return "Không tìm thấy sản phẩm #{$productId}.";
    }

    $variantLines = [];
    $variants = $conn->prepare("
        SELECT VariantID, SKU, VariantName, Price, Stock, IsDefault, Status
        FROM ProductVariant
        WHERE ProductID = ?
        ORDER BY IsDefault DESC, VariantID ASC
        LIMIT 8
    ");
    if ($variants) {
        $variants->bind_param('i', $productId);
        $variants->execute();
        $result = $variants->get_result();
        while ($row = $result->fetch_assoc()) {
            $variantLines[] = '- #' . $row['VariantID'] . ' ' . $row['VariantName'] . ' (' . ($row['SKU'] ?? 'không SKU') . '): ' . number_format((float)$row['Price'], 0, ',', '.') . 'đ, tồn ' . (int)$row['Stock'] . ', ' . $row['Status'] . ((int)$row['IsDefault'] === 1 ? ', mặc định' : '');
        }
        $variants->close();
    }

    $lines = [
        "Dữ liệu sản phẩm #{$product['ProductID']}:",
        "- Tên: " . ($product['Name'] ?? ''),
        "- Danh mục: " . ($product['CategoryName'] ?? 'chưa phân loại') . "; shop: " . ($product['ShopName'] ?? 'chưa rõ'),
        "- Giá hiển thị: " . number_format((float)($product['Price'] ?? 0), 0, ',', '.') . 'đ; tồn kho tổng: ' . (int)($product['Stock'] ?? 0),
        "- Đã bán: " . (int)($product['SoldCount'] ?? 0) . '; đánh giá: ' . (float)($product['RatingAverage'] ?? 0) . '/5 (' . (int)($product['RatingCount'] ?? 0) . ' lượt)',
    ];

    if (!empty($variantLines)) {
        $lines[] = "Phân loại:\n" . implode("\n", $variantLines);
    }

    return implode("\n", $lines);
}

function kcs_chatbot_fetch_cart_context(mysqli $conn, int $userId, string $prompt): string
{
    if ($userId <= 0 || !preg_match('/giỏ|gio|cart|checkout|thanh\s*toán|thanh\s*toan/iu', $prompt)) {
        return '';
    }

    $stmt = $conn->prepare("
        SELECT c.CartID, c.Quantity, p.Name, COALESCE(pv.VariantName, '') AS VariantName,
               COALESCE(pv.Price, p.Price) AS UnitPrice, COALESCE(pv.Stock, p.Stock) AS Stock
        FROM Cart c
        JOIN Product p ON p.ProductID = c.ProductID
        LEFT JOIN ProductVariant pv ON pv.VariantID = c.VariantID AND pv.ProductID = c.ProductID AND pv.Status = 'active'
        WHERE c.UserID = ?
        ORDER BY c.AddedAt DESC, c.CartID DESC
        LIMIT 8
    ");
    if (!$stmt) {
        return '';
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $lines = [];
    $total = 0.0;
    while ($row = $result->fetch_assoc()) {
        $lineTotal = (float)$row['UnitPrice'] * (int)$row['Quantity'];
        $total += $lineTotal;
        $variant = $row['VariantName'] !== '' ? ' - ' . $row['VariantName'] : '';
        $lines[] = '- CartID ' . $row['CartID'] . ': ' . $row['Name'] . $variant . ' x' . (int)$row['Quantity'] . ', ' . number_format($lineTotal, 0, ',', '.') . 'đ, tồn ' . (int)$row['Stock'];
    }
    $stmt->close();

    if (empty($lines)) {
        return 'Giỏ hàng hiện tại của người dùng đang trống hoặc chưa có dữ liệu đọc được.';
    }

    return "Giỏ hàng hiện tại theo quyền đăng nhập:\n" . implode("\n", $lines) . "\nTạm tính các dòng đọc được: " . number_format($total, 0, ',', '.') . 'đ';
}

function kcs_chatbot_dynamic_context(?mysqli $conn, string $prompt, array $input, int $userId, string $role): string
{
    $parts = [];
    $pageContext = kcs_chatbot_page_context($input);
    if ($pageContext !== '' && (
        kcs_chatbot_prompt_mentions_page_context($prompt)
        || kcs_chatbot_prompt_has_order_intent($prompt)
        || kcs_chatbot_prompt_has_product_intent($prompt)
        || preg_match('/cart|gio\s*hang|giỏ\s*hàng|checkout|thanh\s*toan|thanh\s*toán|vi\b|ví\b|wallet|pond|ho\s*ca|hồ\s*cá|koi/iu', $prompt)
    )) {
        $parts[] = $pageContext;
    }

    if (!$conn instanceof mysqli) {
        return implode("\n\n", $parts);
    }

    $pageUrl = isset($input['page_url']) && is_string($input['page_url']) ? $input['page_url'] : null;

    foreach (kcs_chatbot_extract_order_ids($prompt, $pageUrl) as $orderId) {
        $context = kcs_chatbot_fetch_order_context($conn, $orderId, $userId, $role);
        if ($context !== '') {
            $parts[] = $context;
        }
    }

    if (preg_match('/đơn|don|order|ship|giao|tracking|vận\s*chuyển|van\s*chuyen|khiếu\s*nại|khieu\s*nai|hoàn\s*tiền|hoan\s*tien|trạng\s*thái|trang\s*thai/iu', $prompt)) {
        $latest = kcs_chatbot_fetch_latest_orders_context($conn, $userId, $role);
        if ($latest !== '') {
            $parts[] = $latest;
        }
    }

    $productId = kcs_chatbot_extract_product_id($prompt, $pageUrl);
    if ($productId > 0) {
        $productContext = kcs_chatbot_fetch_product_context($conn, $productId);
        if ($productContext !== '') {
            $parts[] = $productContext;
        }
    }

    $cartContext = kcs_chatbot_fetch_cart_context($conn, $userId, $prompt);
    if ($cartContext !== '') {
        $parts[] = $cartContext;
    }

    return kcs_chatbot_limit_text(implode("\n\n", $parts), 7000);
}

function kcs_chatbot_system_instruction(int $userId, string $role, string $username, string $dynamicContext): string
{
    $userLine = 'Người đang hỏi: ' . kcs_chatbot_role_label($role)
        . ($userId > 0 ? " (đã đăng nhập, username {$username})" : ' (chưa đăng nhập)');

    return implode("\n\n", array_filter([
        'Bạn là Trợ lý AI KoiCareS, chuyên giải thích và hướng dẫn dùng hệ thống KoiCareS. Trả lời như nhân viên hỗ trợ hiểu rõ sản phẩm, đặc biệt nắm chắc module mua sắm.',
        $userLine,
        kcs_chatbot_project_knowledge(),
        $dynamicContext !== '' ? "NGỮ CẢNH ĐỘNG TỪ PHIÊN HIỆN TẠI\n{$dynamicContext}" : '',
        'Phong cách trả lời: ngắn gọn, tự nhiên, ưu tiên 2-5 câu hoặc tối đa 5 gạch đầu dòng. Không dùng dấu ** để bôi đậm. Không tự suy diễn người dùng đang hỏi về trang hiện tại nếu câu hỏi chỉ là chào hỏi hoặc hỏi chung.',
        'Khi trả lời, hãy ưu tiên thông tin trong NGỮ CẢNH ĐỘNG nếu có. Nếu thiếu dữ liệu cá nhân, yêu cầu người dùng đăng nhập hoặc cung cấp mã đơn/sản phẩm. Không nói rằng bạn được "huấn luyện bằng file" hay nhắc tên bảng DB trừ khi người dùng hỏi kỹ thuật. Không lộ URL nội bộ, query string, UserID, ShopID hoặc dạng shop.php?shop_id=...; hãy nói tự nhiên như "gian hàng hiện tại", "sản phẩm này" hoặc "trang bạn đang xem".',
    ]));
}

function kcs_chatbot_local_topics(): array
{
    return [
        [
            'patterns' => ['/trạng\s*thái|trang\s*thai|đơn|don|order|ship|giao|tracking|đã\s*nhận|da\s*nhan/iu'],
            'title' => 'Đơn hàng và trạng thái',
            'answer' => 'Đơn hàng đi theo luồng Pending -> Processing -> Shipped -> Delivered -> Completed. Shipped là đang vận chuyển; Delivered là nhà xe/đơn vị vận chuyển báo đã giao tới khách, chưa phải khách xác nhận hoàn tất. Khách chỉ bấm “Đã nhận hàng” hoặc “Khiếu nại” khi đơn ở Delivered; nếu muốn xem đơn cụ thể, hãy hỏi kèm mã như “đơn #154 đang ở đâu?”.',
        ],
        [
            'patterns' => ['/giỏ|gio|cart|checkout/iu'],
            'title' => 'Giỏ hàng và checkout',
            'answer' => 'Giỏ hàng hỗ trợ checkbox từng dòng, chọn tất cả, xóa một hoặc nhiều dòng. Checkout chỉ tạo đơn từ các CartID đã chọn; sau thanh toán thành công, hệ thống chỉ xóa đúng các dòng thuộc đơn vừa thanh toán, không xóa toàn bộ giỏ.',
        ],
        [
            'patterns' => ['/voucher|mã\s*giảm|ma\s*giam|ưu\s*đãi|uu\s*dai|khuyến\s*mãi|khuyen\s*mai/iu'],
            'title' => 'Voucher và ưu đãi',
            'answer' => 'Voucher có loại toàn sàn và loại riêng của shop. Khách có thể lưu voucher vào ví ở trang Ưu đãi hoặc gian hàng, sau đó chọn trong checkout. Backend tự kiểm tra hạn dùng, đơn tối thiểu, giới hạn lượt, shop áp dụng và chỉ tính lượt đã thanh toán PAID.',
        ],
        [
            'patterns' => ['/otp|số\s*điện\s*thoại|so\s*dien\s*thoai|firebase|xac\s*minh\s*sdt|xác\s*minh\s*sđt/iu'],
            'title' => 'OTP số điện thoại',
            'answer' => 'Checkout dùng Firebase Phone Authentication để xác minh số điện thoại nhận hàng. Nếu số đã xác minh và trùng số trong hồ sơ thì không cần OTP lại; nếu đổi số hoặc chưa xác minh thì phải gửi và nhập OTP. Hệ thống không dùng mã cứng 123456.',
        ],
        [
            'patterns' => ['/thanh\s*toán|thanh\s*toan|vietqr|vnpay|payos|koipay|ví|vi\b|free/iu'],
            'title' => 'Thanh toán',
            'answer' => 'KoiCareS hỗ trợ VietQR/PayOS, VNPay, ví KoiPay và nhánh đơn 0đ khi voucher giảm hết tiền. Khi thanh toán thành công, đơn chuyển Processing, PaymentStatus = PAID, tồn kho sản phẩm/phân loại bị trừ và dòng giỏ tương ứng được xóa. KoiPay yêu cầu ví đủ số dư.',
        ],
        [
            'patterns' => ['/khiếu\s*nại|khieu\s*nai|tranh\s*chấp|tranh\s*chap|hoàn\s*tiền|hoan\s*tien|refund|adminreview|dispute/iu'],
            'title' => 'Khiếu nại và hoàn tiền',
            'answer' => 'Khách chỉ gửi khiếu nại khi đơn ở Delivered. Khiếu nại cần lý do rõ và bằng chứng ảnh/video, tối đa 6 file. Shop có thể chấp nhận hoàn tiền hoặc từ chối để chuyển AdminReview; Admin phán quyết shop thắng hoặc khách thắng.',
        ],
        [
            'patterns' => ['/review|đánh\s*giá|danh\s*gia|koi\s*xu|thưởng|thuong|shop\s*review|product\s*review/iu'],
            'title' => 'Đánh giá và Koi xu',
            'answer' => 'Sau khi đơn Completed, khách đánh giá bằng nút/link đánh giá trong chi tiết đơn. Review sản phẩm được thưởng 200 Koi xu, review shop được thưởng 100 Koi xu; thưởng cộng trực tiếp vào ví KoiPay và ReviewReward chống cộng trùng.',
        ],
        [
            'patterns' => ['/variant|phân\s*loại|phan\s*loai|sku|tồn\s*kho|ton\s*kho|stock/iu'],
            'title' => 'Phân loại sản phẩm và tồn kho',
            'answer' => 'Sản phẩm có thể có phân loại/SKU riêng. Giỏ và đơn lưu ProductID + VariantID; OrderDetail còn lưu snapshot tên phân loại, thuộc tính và SKU. Giá/tồn kho ưu tiên theo variant và chỉ trừ sau thanh toán thành công.',
        ],
        [
            'patterns' => ['/shop|seller|bán\s*hàng|ban\s*hang|quản\s*lý\s*đơn|quan\s*ly\s*don|seller\s*center/iu'],
            'title' => 'Shop/Seller Center',
            'answer' => 'Shop quản lý sản phẩm, phân loại, voucher, đơn hàng, tracking, review, ví và báo cáo trong Seller Center. Luồng xử lý đơn chính: xác nhận đơn đã thanh toán sang Processing, cập nhật vận chuyển sang Shipped, ghi nhận Delivered khi nhà xe/đơn vị vận chuyển báo đã giao tới khách.',
        ],
        [
            'patterns' => ['/admin|quản\s*trị|quan\s*tri|người\s*dùng|nguoi\s*dung|tranh\s*chấp|bao\s*cao|báo\s*cáo/iu'],
            'title' => 'Admin',
            'answer' => 'Admin quản lý người dùng, nạp/rút tiền, dashboard, báo cáo, voucher hệ thống, tranh chấp và auto-cancel đơn chưa thanh toán quá hạn. Với tranh chấp, Admin xử lý đơn ở AdminReview và chọn shop_win hoặc customer_win theo bằng chứng.',
        ],
        [
            'patterns' => ['/wishlist|yêu\s*thích|yeu\s*thich|gợi\s*ý|goi\s*y|đề\s*xuất|de\s*xuat/iu'],
            'title' => 'Wishlist và gợi ý',
            'answer' => 'Wishlist cho phép lưu/bỏ lưu sản phẩm và thêm vào giỏ. Gợi ý sản phẩm cá nhân hóa nhẹ theo danh mục trong Wishlist; nếu không có tín hiệu thì hệ thống fallback theo đánh giá, số bán và sản phẩm mới.',
        ],
        [
            'patterns' => ['/chat\s*shop|nhắn\s*tin|nhan\s*tin|hội\s*thoại|hoi\s*thoai|conversation/iu'],
            'title' => 'Chat với shop',
            'answer' => 'Product detail và gian hàng công khai có nút chat với shop. Chat dùng Conversations, Messages, Attachments; khi mở từ chi tiết sản phẩm, widget có thể gửi kèm thẻ sản phẩm vào hội thoại.',
        ],
        [
            'patterns' => ['/hồ\s*cá|ho\s*ca|cá\s*koi|ca\s*koi|koi\s*fish|pond/iu'],
            'title' => 'Hồ cá và cá Koi',
            'answer' => 'Customer có thể quản lý hồ cá, danh sách cá Koi, lịch sử tăng trưởng và thông tin chăm sóc. Các trang chính nằm trong khu Customer, gồm Hồ cá, Cá Koi và các công cụ chăm sóc trong menu Công cụ.',
        ],
        [
            'patterns' => ['/nước|nuoc|thông\s*số|thong\s*so|muối|muoi|feeding|thức\s*ăn|thuc\s*an|sức\s*khỏe|suc\s*khoe|ai\s*sức|ai\s*suc/iu'],
            'title' => 'Công cụ chăm sóc và AI sức khỏe',
            'answer' => 'Hệ thống có công cụ thông số nước, tính lượng muối, tính lượng thức ăn và trang AI kiểm tra sức khỏe cá bằng ảnh. Các tư vấn sức khỏe chỉ hỗ trợ tham khảo; nếu cá có dấu hiệu nặng nên kiểm tra nước, cách ly và hỏi chuyên gia.',
        ],
        [
            'patterns' => ['/cộng\s*đồng|cong\s*dong|bài\s*viết|bai\s*viet|comment|bình\s*luận|binh\s*luan|report/iu'],
            'title' => 'Cộng đồng',
            'answer' => 'Module cộng đồng có bài viết, bình luận, báo cáo nội dung, cảnh báo người dùng và điểm hoạt động. Đây là phần trao đổi kinh nghiệm, tách với module mua sắm.',
        ],
        [
            'patterns' => ['/thông\s*báo|thong\s*bao|notification|chuông|chuong/iu'],
            'title' => 'Thông báo',
            'answer' => 'Thông báo hệ thống dùng chuông trên header và bảng SystemNotifications. Các sự kiện chính gồm đơn hàng, giao vận, khiếu nại, phán quyết admin, thưởng Koi xu và hủy đơn quá hạn.',
        ],
        [
            'patterns' => ['/auto\s*cancel|hủy\s*quá\s*hạn|huy\s*qua\s*han|24\s*giờ|24\s*gio/iu'],
            'title' => 'Auto-cancel',
            'answer' => 'Admin có tác vụ hủy đơn chưa thanh toán quá hạn 24 giờ. Tác vụ chỉ xử lý Pending/Paid với PaymentStatus PENDING/FAILED; không tự hủy Processing, Shipped, Delivered, Completed, Dispute, AdminReview hoặc Refunded.',
        ],
        [
            'patterns' => ['/excel|csv|xuất\s*báo\s*cáo|xuat\s*bao\s*cao|report/iu'],
            'title' => 'Báo cáo',
            'answer' => 'Shop có báo cáo doanh thu, đơn hàng, tồn kho/variant và khiếu nại. Admin có báo cáo GMV/doanh thu nền tảng, hiệu suất shop, đơn toàn hệ thống, refund/tranh chấp và rút tiền. Hỗ trợ CSV và Excel OpenXML.',
        ],
    ];
}

function kcs_chatbot_fallback_response(string $prompt, int $userId, string $role, string $dynamicContext = ''): string
{
    $p = mb_strtolower($prompt, 'UTF-8');
    $matches = [];

    if (preg_match('/^(hi|hello|hey|alo|chao|chào|xin chao|xin chào|chào bạn|good morning|good afternoon|good evening)[\s!?.]*$/iu', trim($p))) {
        return 'Chào bạn, mình là trợ lý KoiCareS. Bạn muốn mình hỗ trợ phần mua sắm, đơn hàng, hồ cá, ví KoiPay hay chat với shop?';
    }

    foreach (kcs_chatbot_local_topics() as $topic) {
        foreach ($topic['patterns'] as $pattern) {
            if (preg_match($pattern, $p)) {
                $matches[] = $topic;
                break;
            }
        }
        if (count($matches) >= 3) {
            break;
        }
    }

    $contextSummary = '';
    if ($dynamicContext !== '') {
        $lines = preg_split('/\R/', $dynamicContext) ?: [];
        $useful = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(Dữ liệu|Du lieu|Không tìm|Khong tim|Giỏ hàng|Gio hang|Tracking|Lịch sử|Lich su|Phân loại|Phan loai|- #|- Trạng thái|- Trang thai|- Tổng tiền|- Tong tien|- Sản phẩm|- San pham|- Vận chuyển|- Van chuyen|- Tên|- Ten|- Giá|- Gia|- Phân loại|- Phan loai)/iu', $line)) {
                $useful[] = $line;
            }
            if (count($useful) >= 8) {
                break;
            }
        }
        if (!empty($useful)) {
            $contextSummary = "Dữ liệu mình thấy trong phiên hiện tại:\n" . implode("\n", $useful);
        }
    }

    if (!empty($matches)) {
        $parts = [];
        if ($contextSummary !== '') {
            $parts[] = $contextSummary;
        }
        foreach ($matches as $topic) {
            $parts[] = $topic['title'] . ': ' . $topic['answer'];
            if (count($parts) >= 2) {
                break;
            }
        }
        return kcs_chatbot_limit_text(implode("\n\n", $parts), 1400);
    }

    return $userId > 0
        ? "Mình chưa có đủ dữ liệu để trả lời thật chính xác. Bạn gửi thêm mã đơn, mã sản phẩm hoặc mô tả thao tác đang vướng nhé."
        : "Mình có thể hướng dẫn cách dùng KoiCareS. Với dữ liệu cá nhân như đơn hàng, ví hoặc hồ cá, bạn cần đăng nhập để mình đọc đúng ngữ cảnh.";
}

function kcs_chatbot_store_history(?mysqli $conn, int $userId, string $prompt, string $response): void
{
    if (!$conn instanceof mysqli || $userId <= 0 || $prompt === '' || $response === '') {
        return;
    }

    $stmt = $conn->prepare("INSERT INTO ChatHistory (UserID, Message, Response) VALUES (?, ?, ?)");
    if (!$stmt) {
        return;
    }
    $message = kcs_chatbot_limit_text($prompt, 2000);
    $answer = kcs_chatbot_limit_text($response, 6000);
    $stmt->bind_param('iss', $userId, $message, $answer);
    $stmt->execute();
    $stmt->close();
}

function kcs_chatbot_gemini_like_response(string $text, array $meta = []): array
{
    return [
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        ['text' => $text],
                    ],
                    'role' => 'model',
                ],
            ],
        ],
        'meta' => $meta,
    ];
}
