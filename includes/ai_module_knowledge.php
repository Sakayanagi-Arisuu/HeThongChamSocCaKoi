<?php
declare(strict_types=1);

function kcs_ai_norm(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    $from = ['á','à','ả','ã','ạ','ă','ắ','ằ','ẳ','ẵ','ặ','â','ấ','ầ','ẩ','ẫ','ậ','đ','é','è','ẻ','ẽ','ẹ','ê','ế','ề','ể','ễ','ệ','í','ì','ỉ','ĩ','ị','ó','ò','ỏ','õ','ọ','ô','ố','ồ','ổ','ỗ','ộ','ơ','ớ','ờ','ở','ỡ','ợ','ú','ù','ủ','ũ','ụ','ư','ứ','ừ','ử','ữ','ự','ý','ỳ','ỷ','ỹ','ỵ'];
    $to   = ['a','a','a','a','a','a','a','a','a','a','a','a','a','a','a','a','a','d','e','e','e','e','e','e','e','e','e','e','e','i','i','i','i','i','o','o','o','o','o','o','o','o','o','o','o','o','o','o','o','o','o','u','u','u','u','u','u','u','u','u','u','u','y','y','y','y','y'];
    return str_replace($from, $to, $text);
}

function kcs_ai_core_brief(): string
{
    return <<<'TXT'
KoiCareS la he thong cham soc ca Koi va marketplace cho nguoi nuoi Koi.
Module chinh: tai khoan/phan quyen, ho ca, ca Koi, thong so nuoc, tinh muoi, lap lich cho an, AI suc khoe, cong dong, mua sam, don hang, thanh toan/vi KoiPay, chat shop, thong bao, Shop/Seller Center va Admin.
Nguyen tac bat buoc: tra loi tieng Viet, dung tinh nang dang co, khong bia route/luong nghiep vu, uu tien du lieu dong trong phien neu co, va neu thieu du lieu ca nhan thi yeu cau dang nhap hoac cung cap ma don/san pham/ho/ca.
TXT;
}

function kcs_ai_module_catalog(): array
{
    return [
        'shopping' => [
            'label' => 'Mua sam marketplace',
            'patterns' => ['cua hang','san pham','product','variant','phan loai','sku','ton kho','wishlist','yeu thich','gio hang','cart','checkout','voucher','ma giam','uu dai','koipay','vietqr','vnpay','payos','thanh toan','don hang','tracking','khieu nai','review','danh gia','seller','shop'],
            'routes' => ['/frontend/customer/shopping/', '/frontend/shop/products.php', '/frontend/shop/orders_manage.php', '/frontend/shop/order_detail.php', '/frontend/shop/vouchers.php'],
            'knowledge' => <<<'TXT'
MODULE MUA SAM - CHUYEN SAU
- Trang khach: danh sach san pham, chi tiet san pham, gian hang shop, uu dai/voucher, wishlist, gio hang, checkout, don mua, chi tiet don va danh gia sau mua.
- Trang shop/admin lien quan: quan ly san pham, quan ly don, chi tiet don, voucher, vi shop va tranh chap admin.
- Product la san pham goc; ProductVariant la phan loai/SKU. Gio hang va don luu ProductID + VariantID. OrderDetail luu snapshot VariantName, Attributes, SKU de don cu khong mat thong tin khi shop sua san pham.
- Gia/ton kho uu tien variant neu co. Ton kho chi tru sau thanh toan thanh cong, khong tru khi tao don.
- Gio hang ho tro checkbox tung dong, chon tat ca, xoa mot/nhieu dong. Checkout chi tao don tu CartID da chon. Sau thanh toan chi xoa dung dong gio thuoc don.
- Voucher co scope system/shop; shop voucher chi dung cho don cua shop do. Backend tu kiem tra han dung, don toi thieu, gioi han luot va chi tinh luot da PAID.
- OTP checkout dung Firebase Phone Authentication. Email OTP khong thay the phone OTP. Khong dung ma cung 123456.
- Thanh toan ho tro VietQR/PayOS, VNPay, KoiPay va don 0d/free do voucher. Thanh toan thanh cong: PaymentStatus=PAID, Status=Processing, tru ton kho, xoa dong gio tuong ung.
- Trang thai don: Pending -> Processing -> Shipped -> Delivered -> Completed. Dispute, AdminReview, Refunded, Cancelled la nhanh dac biet.
- Khach chi bam Da nhan hang hoac Khieu nai khi don Delivered. Shipped la dang van chuyen; Delivered la nha xe/don vi van chuyen bao da giao den khach, chua phai khach xac nhan hoan tat.
- Shop xu ly: Pending/PAID sang Processing; cap nhat van chuyen sang Shipped; ghi nhan Delivered khi nha xe/don vi van chuyen bao da giao den khach.
- Tracking dung OrderTrackingEvent. Don ca Koi co moc kiem tra suc khoe, oxy/nuoc truoc khi ban giao van chuyen.
- Khieu nai chi tu Delivered, can ly do va bang chung anh/video toi da 6 file. Shop co the refund hoac day len AdminReview. Admin phan quyet shop_win/customer_win.
- Review san pham sau Completed, toi da 6 media; review san pham +200 Koi xu, review shop +100 Koi xu, cong vao vi KoiPay.
TXT,
            'fallback' => 'Module mua sam gom san pham/variant, gio hang, checkout, OTP, voucher, thanh toan, don hang, tracking, khieu nai va review. Neu hoi don/san pham cu the, hay kem ma don hoac ma san pham de minh doc du lieu that.',
        ],
        'pond_koi' => [
            'label' => 'Ho ca va ca Koi',
            'patterns' => ['ho ca','pond','ca koi','koi fish','koi','fish','growth','tang truong','can nang','chieu dai','giong','variety','suc khoe ca'],
            'routes' => ['/frontend/customer/ponds.php', '/frontend/customer/kois.php', '/frontend/users/public_profile.php'],
            'knowledge' => <<<'TXT'
MODULE HO CA & CA KOI
- Customer quan ly ho tai trang Ho ca: ten ho, the tich, do sau, loai ho, drain/skimmer, cong suat bom, ghi chu, anh.
- Ca Koi quan ly tai trang Ca Koi: ten, tuoi, chieu dai, can nang, gioi tinh, variety, mau sac, tinh trang suc khoe, ngay vao ho, breeder, gia mua, ghi chu, anh, ca noi bat.
- KoiGrowthHistory luu lich su do chieu dai/can nang theo ngay; trigger cap nhat kich thuoc moi nhat len KoiFish.
- Ca thuoc ho, ho thuoc user. Khong tu y hien thi du lieu ho/ca rieng neu user khong co quyen.
- Public profile co the hien thi thong tin cong khai/featured fish, nhung tu van ca nhan nen dua vao du lieu session.
TXT,
            'fallback' => 'Ho ca quan ly thong tin ho; ca Koi quan ly ho so, suc khoe va lich su tang truong. Neu muon minh xem ho/ca cu the, hay hoi kem PondID hoac FishID.',
        ],
        'water' => [
            'label' => 'Thong so nuoc',
            'patterns' => ['nuoc','water','ph','ammonia','nitrite','nitrate','oxygen','oxy','co2','gh','kh','ch','phosphate','temperature','nhiet do','do cung','thong so'],
            'routes' => ['/frontend/customer/water_para.php', '/backend/api/customer/water_params/'],
            'knowledge' => <<<'TXT'
MODULE THONG SO NUOC
- WaterParameter luu pH, Temperature, Ammonia, Nitrite, Nitrate, Phosphate, Hardness, Salt, Oxygen, CO2, CH, GH, Note theo PondID va RecordedAt.
- Trang Thong so nuoc cho chon ho, xem/nhap/sua/xoa thong so nuoc.
- API co get_context/latest/list, check_and_notify de lay bo thong so gan nhat va canh bao.
- Khi tu van, uu tien noi ro hanh dong an toan: kiem tra lai test kit, tang oxy, thay nuoc tung phan, ngung cho an khi NH3/NO2 cao, theo doi ca.
- Day la tu van ho tro, khong thay the chuyen gia thuy san/thu y neu ca co dau hieu nang.
TXT,
            'fallback' => 'Thong so nuoc gom pH, nhiet do, ammonia, nitrite, nitrate, muoi, oxy, GH/KH/CH... Neu co PondID, minh co the doc bo thong so moi nhat va giai thich y nghia.',
        ],
        'salt' => [
            'label' => 'Tinh muoi',
            'patterns' => ['muoi','salt','do man','salinity','salt plan','salt dose','giam do man','thay nuoc'],
            'routes' => ['/frontend/customer/salt.php', '/backend/api/customer/salt/'],
            'knowledge' => <<<'TXT'
MODULE TINH MUOI
- SaltPlan lap ke hoach tang/giam muoi cho ho: mode main/hospital/dip, purpose stabilize/nitrite/treat/prophylaxis/dip, target %, step %, interval, co ca con/cay thuy sinh, snapshot the tich/ca/moi truong.
- SaltDoseStep chia lieu theo lich, luu muoi du kien, muoi da them, thay nuoc, do man do duoc va lien ket WaterParameter khi hoan tat.
- SaltSafetyAudit ghi nhan muc an toan/canh bao/override.
- He thong co trigger cap nhat WaterParameter.Salt khi hoan tat buoc lieu.
- Khi tra loi, can canh bao tang/giam muoi tu tu, khong soc ca; co ca con/cay thuy sinh thi than trong hon.
TXT,
            'fallback' => 'Tinh muoi dung SaltPlan va SaltDoseStep de chia lieu an toan theo ho. Can biet the tich ho, do man hien tai, muc tieu va tinh trang ca/cay truoc khi tinh chinh xac.',
        ],
        'feeding' => [
            'label' => 'Cho an va AI feeding',
            'patterns' => ['cho an','feeding','thuc an','feed','khau phan','feed rate','protein','leftover','thua thuc an','lich an'],
            'routes' => ['/frontend/customer/feeding.php', '/backend/api/customer/feeding/'],
            'knowledge' => <<<'TXT'
MODULE CHO AN
- FeedingPlan lap lich cho an theo PondID, objective growth/maintenance/color/recovery/custom, FeedRatePct, DailyFeedGrams, FishCount, AvgWeight, ProteinPct, WaterTemp, FeedType, Source ai/manual, Status.
- FeedingEvent la tung cu cho an: gio du kien, luong du kien, luong da cho, quan sat, leftover flag, nhiet do snapshot, can nang do duoc, auto feed, AIAdjusted.
- FeedingInsight hoc tu 7 ngay gan nhat: avg expected/given, overfeed/underfeed/stable days, growth %, suggested delta %, warning/advice.
- API co feeding_advisor, create_plan, list/get/clone/cancel/mark_done/update_event va ai_learn.
- Khi tu van cho an, can can nhiet do nuoc, muc tieu, trong luong trung binh, hanh vi an va thong so nuoc. Neu nuoc xau, nen giam/ngung cho an tam thoi.
TXT,
            'fallback' => 'Module cho an lap FeedingPlan va FeedingEvent theo ho, muc tieu, nhiet do nuoc, trong luong ca va quan sat thua thuc an. Co FeedingInsight de dieu chinh theo du lieu gan day.',
        ],
        'ai_health' => [
            'label' => 'AI suc khoe ca',
            'patterns' => ['ai suc khoe','kiem tra suc khoe','benh','disease','detect','loet','nam da','benh nam','nam mang','do dom','xuat huyet','lo do','health check','gemini'],
            'routes' => ['/frontend/ai-detect/health-check.php', '/backend/api/ai/'],
            'knowledge' => <<<'TXT'
MODULE AI SUC KHOE
- Trang kiem tra suc khoe gui anh den AI server local YOLO de phan tich dau hieu bat thuong.
- Ket qua AI co the luu vao AI_Analysis va cap nhat KoiFish.HealthStatus/Remarks qua save_analysis.php.
- Gemini health co the tu van sau khi co ket qua/phat hien.
- Loi ket noi AI server can kiem tra Flask/YOLO service, model best.pt, port 5000.
- Tu van AI chi tham khao. Neu ca lo loet, xuat huyet, nam nang, bo an, noi dau hoac thieu oxy, can cach ly, kiem tra nuoc va hoi chuyen gia.
TXT,
            'fallback' => 'AI suc khoe dung anh de phat hien dau hieu bat thuong va dua goi y tham khao. Ket qua khong thay the chuyen gia, nhat la khi ca co trieu chung nang.',
        ],
        'community' => [
            'label' => 'Cong dong',
            'patterns' => ['cong dong','community','bai viet','post','comment','binh luan','reaction','follow','report','bao cao','ban','warning','appeal','pin'],
            'routes' => ['/frontend/community/', '/backend/api/community/'],
            'knowledge' => <<<'TXT'
MODULE CONG DONG
- CommunityPost co content, privacy public/followers/private, status active/hidden/deleted, reaction/comment/share count, report/hidden/locked/pinned fields.
- Post media ho tro image/video. Reaction co like/love/care/haha/wow/sad/angry.
- Comment co reply cha-con, anh kem, hide/delete/report. Comment reaction rieng.
- Follow tao quan he FollowerID/FollowingID va thong bao follow.
- CommunityNotification thong bao reaction, comment, share, follow, report, ban/warn, pin/unpin.
- Admin co the xoa/an/khoa/ghim bai, ban user/comment, warn user, xu ly report va appeal.
TXT,
            'fallback' => 'Cong dong ho tro bai viet, media, reaction, comment/reply, follow, thong bao, report va quan tri noi dung. Admin co luong canh bao/ban/xu ly khang cao.',
        ],
        'wallet' => [
            'label' => 'Vi, giao dich, rut tien',
            'patterns' => ['vi','wallet','koipay','so du','nap tien','rut tien','withdraw','withdrawal','accountbalance','depositbalance','giao dich','transaction'],
            'routes' => ['/frontend/users/wallet.php', '/frontend/shop/wallet.php', '/frontend/admin/withdrawal_management.php', '/frontend/admin/deposit_management.php'],
            'knowledge' => <<<'TXT'
MODULE VI & GIAO DICH
- Users.AccountBalance la vi KoiPay dung cho khach va shop. Shop co them DepositBalance/quy dam bao trong mot so luong.
- CustomerTransactions ghi payment, deposit, refund, reward... cua khach.
- ShopTransactions ghi income, fee, refund/penalty... cua shop.
- WithdrawalRequests luu yeu cau rut tien: Pending, Processing, Completed, Rejected voi thong tin ngan hang va admin xu ly.
- KoiPay checkout tru truc tiep AccountBalance; review reward cong vao AccountBalance; refund cong lai cho khach; shop nhan NetEarnings khi don Completed/shop_win.
TXT,
            'fallback' => 'Vi KoiPay dung AccountBalance. Khach thanh toan/nhan refund/thuong Koi xu; shop nhan doanh thu sau phi san va co luong rut tien qua WithdrawalRequests.',
        ],
        'admin' => [
            'label' => 'Admin va quan tri he thong',
            'patterns' => ['admin','quan tri','nguoi dung','user management','deposit management','withdrawal','system settings','auto cancel','dashboard','bao cao','gmv','disputes'],
            'routes' => ['/frontend/admin/', '/backend/api/admin/'],
            'knowledge' => <<<'TXT'
MODULE ADMIN
- Admin dashboard theo doi he thong, doanh thu, don, shop, tranh chap, bao cao.
- Admin quan ly user, nap tien/quy shop, rut tien, system settings, disputes.
- Auto-cancel chi xu ly don Pending/Paid, PaymentStatus PENDING/FAILED, qua 24 gio; khong huy don dang xu ly/giao/hoan tat/tranh chap/refund.
- Admin disputes xu ly don AdminReview: shop_win chuyen Completed va ghi doanh thu shop; customer_win chuyen Refunded, hoan tien khach va phat shop.
- Bao cao admin gom revenue/GMV, shop performance, orders, disputes/refund, withdrawal requests; ho tro CSV/XLSX.
TXT,
            'fallback' => 'Admin quan ly user, tien, rut tien, dashboard, bao cao, tranh chap va auto-cancel don qua han. Cac thao tac tien/trang thai don phai theo dung dieu kien nghiep vu.',
        ],
        'auth_profile' => [
            'label' => 'Tai khoan, ho so, bao mat',
            'patterns' => ['dang nhap','login','dang ky','register','quen mat khau','forgot','email','profile','avatar','ho so','google','facebook','github','phone verified'],
            'routes' => ['/frontend/auth/', '/frontend/users/profile.php', '/backend/api/auth/', '/backend/api/users/profile/'],
            'knowledge' => <<<'TXT'
MODULE TAI KHOAN & HO SO
- Users co Role Admin/Shop/Customer, EmailVerified, IsPhoneVerified, AvatarURL, CoverURL, Bio, SocialLinks, AccountBalance, DepositBalance.
- Auth ho tro local va social provider google/facebook/github theo schema.
- Login dieu huong theo role: Admin dashboard, Shop dashboard, Customer ponds.
- Ho so user co avatar/cover/bio/social links va featured fish.
- Phone OTP cho checkout la Firebase Phone Authentication, khong thay the bang email OTP.
TXT,
            'fallback' => 'Tai khoan co role Admin/Shop/Customer, ho so ca nhan, xac minh email va xac minh so dien thoai cho checkout. Login se dieu huong theo vai tro.',
        ],
        'notifications' => [
            'label' => 'Thong bao',
            'patterns' => ['thong bao','notification','chuong','bell','unread','isread'],
            'routes' => ['/backend/api/notifications/', '/assets/js/common/notifications.js'],
            'knowledge' => <<<'TXT'
MODULE THONG BAO
- SystemNotifications la thong bao chung tren header: type danger/warning/success/info, title, message, link, is read.
- Dang co thong bao don hang, giao van, delivered, khieu nai, phan quyet admin, thuong Koi xu, huy don qua han.
- CommunityNotification rieng cho module cong dong: reaction/comment/share/follow/report/ban/warn/pin.
TXT,
            'fallback' => 'Thong bao he thong hien tren chuong header va gom don hang, giao van, khieu nai, phan quyet, Koi xu va auto-cancel. Cong dong co kenh thong bao rieng.',
        ],
    ];
}

function kcs_ai_detect_modules(string $prompt, array $input, string $role = 'guest', string $dynamicContext = ''): array
{
    $needle = kcs_ai_norm($prompt . ' ' . ($input['page_url'] ?? '') . ' ' . ($input['page_title'] ?? ''));
    $catalog = kcs_ai_module_catalog();
    $scores = [];

    foreach ($catalog as $key => $module) {
        $score = 0;
        foreach ($module['patterns'] as $pattern) {
            $normalizedPattern = kcs_ai_norm($pattern);
            if ($normalizedPattern === '') {
                continue;
            }
            $matched = strlen($normalizedPattern) <= 3
                ? (bool)preg_match('/\b' . preg_quote($normalizedPattern, '/') . '\b/u', $needle)
                : str_contains($needle, $normalizedPattern);
            if ($matched) {
                $score += 3;
            }
        }
        foreach ($module['routes'] as $route) {
            if ($route !== '' && str_contains($needle, kcs_ai_norm($route))) {
                $score += 6;
            }
        }
        if ($role === 'Admin' && $key === 'admin') {
            $score += 1;
        }
        if ($role === 'Shop' && $key === 'shopping') {
            $score += 1;
        }
        if ($score > 0) {
            $scores[$key] = $score;
        }
    }

    if (empty($scores)) {
        return ['shopping', 'pond_koi', 'water'];
    }

    arsort($scores);
    $selected = array_slice(array_keys($scores), 0, 4);
    if (!in_array('shopping', $selected, true)
        && preg_match('/\b(don|order|shop|voucher|gio|cart)\b|thanh\s*toan|san\s*pham/i', $needle)) {
        array_unshift($selected, 'shopping');
    }

    return array_values(array_unique(array_slice($selected, 0, 4)));
}

function kcs_ai_selected_knowledge(array $moduleKeys): string
{
    $catalog = kcs_ai_module_catalog();
    $chunks = [];
    foreach ($moduleKeys as $key) {
        if (!isset($catalog[$key])) {
            continue;
        }
        $chunks[] = '### ' . $catalog[$key]['label'] . "\n" . $catalog[$key]['knowledge'];
    }
    return implode("\n\n", $chunks);
}

function kcs_ai_build_system_instruction(int $userId, string $role, string $username, string $prompt, array $input, string $dynamicContext): string
{
    $modules = kcs_ai_detect_modules($prompt, $input, $role, $dynamicContext);
    $roleText = function_exists('kcs_chatbot_role_label') ? kcs_chatbot_role_label($role) : $role;
    $userLine = 'Nguoi dang hoi: ' . $roleText . ($userId > 0 ? " (da dang nhap, username {$username})" : ' (chua dang nhap)');

    return implode("\n\n", array_filter([
        'Ban la Tro ly AI KoiCareS. Ban co bo nho du an theo module va chi nap cac module lien quan cho cau hoi hien tai. Xung ho tu nhien la "minh" va "ban", khong xung "toi".',
        kcs_ai_core_brief(),
        $userLine,
        "MODULE DUOC NAP CHO CAU HOI NAY\n" . kcs_ai_selected_knowledge($modules),
        $dynamicContext !== '' ? "DU LIEU DONG DOC TU HE THONG\n{$dynamicContext}" : '',
        'Quy tac tra loi: tra loi ngan gon 2-5 cau hoac toi da 5 gach dau dong; khong dung dau ** de boi dam; neu cau hoi chi la chao hoi thi chao ngan va hoi ban can ho tro gi, khong ke module dai dong; neu co du lieu dong thi uu tien du lieu dong; neu khong co quyen/khong co ma thi noi ro can dang nhap hoac can ma don/san pham/ho/ca; khong nhac ten bang DB tru khi hoi ky thuat; khong lo URL noi bo, query string, UserID, ShopID hoac dang shop.php?shop_id=...; hay noi tu nhien nhu "gian hang hien tai", "san pham nay" hoac "trang ban dang xem"; voi thao tac hay tra loi theo buoc ngan; voi tien/trang thai don phai noi dung dieu kien.',
    ]));
}

function kcs_ai_extract_prompt_id(string $prompt, ?string $pageUrl, array $queryKeys, array $regexes, string $routeNeedle = ''): int
{
    foreach ($regexes as $regex) {
        if (preg_match($regex, $prompt, $m)) {
            $id = (int)($m[1] ?? 0);
            if ($id > 0) return $id;
        }
    }
    if (!$pageUrl || ($routeNeedle !== '' && !str_contains(kcs_ai_norm($pageUrl), kcs_ai_norm($routeNeedle)))) {
        return 0;
    }
    $parts = parse_url($pageUrl);
    $query = [];
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $query);
    }
    foreach ($queryKeys as $key) {
        if (isset($query[$key]) && (int)$query[$key] > 0) {
            return (int)$query[$key];
        }
    }
    return 0;
}

function kcs_ai_fetch_pond_context(mysqli $conn, int $pondId, int $userId, string $role): string
{
    if ($pondId <= 0 || ($userId <= 0 && $role !== 'Admin')) return '';
    $sql = "
        SELECT PondID, UserID, PondName, Volume, Depth, Type, DrainCount, SkimmerCount, PumpingCapacity, CreatedAt, Notes
        FROM Pond
        WHERE PondID = ?" . ($role === 'Admin' ? '' : ' AND UserID = ?') . "
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return '';
    $role === 'Admin' ? $stmt->bind_param('i', $pondId) : $stmt->bind_param('ii', $pondId, $userId);
    $stmt->execute();
    $pond = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$pond) return "Khong tim thay ho #{$pondId} trong pham vi quyen xem.";

    $fishCount = 0;
    $fishStmt = $conn->prepare("SELECT COUNT(*) AS Cnt, AVG(Weight) AS AvgWeight, AVG(Length) AS AvgLength FROM KoiFish WHERE PondID = ?");
    if ($fishStmt) {
        $fishStmt->bind_param('i', $pondId);
        $fishStmt->execute();
        $stats = $fishStmt->get_result()->fetch_assoc();
        $fishStmt->close();
        $fishCount = (int)($stats['Cnt'] ?? 0);
        $avgWeight = $stats['AvgWeight'] !== null ? number_format((float)$stats['AvgWeight'], 2, ',', '.') . 'kg' : 'chua co';
        $avgLength = $stats['AvgLength'] !== null ? number_format((float)$stats['AvgLength'], 1, ',', '.') . 'cm' : 'chua co';
    } else {
        $avgWeight = 'chua co';
        $avgLength = 'chua co';
    }

    $waterLine = '';
    $water = $conn->prepare("SELECT RecordedAt, pH, Temperature, Ammonia, Nitrite, Nitrate, Salt, Oxygen, GH, CH FROM WaterParameter WHERE PondID = ? ORDER BY RecordedAt DESC LIMIT 1");
    if ($water) {
        $water->bind_param('i', $pondId);
        $water->execute();
        $row = $water->get_result()->fetch_assoc();
        $water->close();
        if ($row) {
            $waterLine = "- Nuoc moi nhat {$row['RecordedAt']}: pH {$row['pH']}, nhiet {$row['Temperature']}C, NH3 {$row['Ammonia']}, NO2 {$row['Nitrite']}, NO3 {$row['Nitrate']}, muoi {$row['Salt']}%, oxy {$row['Oxygen']}, GH {$row['GH']}, CH {$row['CH']}";
        }
    }

    return implode("\n", array_filter([
        "Du lieu ho #{$pond['PondID']}: {$pond['PondName']}",
        "- The tich: " . number_format((float)$pond['Volume'], 0, ',', '.') . "L; sau: " . ($pond['Depth'] ?? 'chua co') . "m; loai: " . ($pond['Type'] ?? 'chua co'),
        "- Ca trong ho: {$fishCount}; can nang TB: {$avgWeight}; chieu dai TB: {$avgLength}",
        "- Bom/skimmer/drain: " . ($pond['PumpingCapacity'] ?? 'chua co') . " / " . ($pond['SkimmerCount'] ?? 'chua co') . " / " . ($pond['DrainCount'] ?? 'chua co'),
        $waterLine,
    ]));
}

function kcs_ai_fetch_user_ponds_context(mysqli $conn, int $userId, string $role): string
{
    if ($userId <= 0 && $role !== 'Admin') {
        return '';
    }

    $sql = "
        SELECT p.PondID, p.PondName, p.Volume, p.Type, COUNT(k.FishID) AS FishCount
        FROM Pond p
        LEFT JOIN KoiFish k ON k.PondID = p.PondID
        " . ($role === 'Admin' ? '' : 'WHERE p.UserID = ?') . "
        GROUP BY p.PondID, p.PondName, p.Volume, p.Type
        ORDER BY p.PondID ASC
        LIMIT 8
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return '';
    }
    if ($role !== 'Admin') {
        $stmt->bind_param('i', $userId);
    }
    $stmt->execute();
    $rs = $stmt->get_result();

    $lines = [];
    $pondCount = 0;
    $fishTotal = 0;
    while ($row = $rs->fetch_assoc()) {
        $pondCount++;
        $fishCount = (int)($row['FishCount'] ?? 0);
        $fishTotal += $fishCount;
        $volume = isset($row['Volume']) ? number_format((float)$row['Volume'], 0, ',', '.') . 'L' : 'chưa có thể tích';
        $type = trim((string)($row['Type'] ?? '')) !== '' ? $row['Type'] : 'chưa có loại hồ';
        $lines[] = "- Hồ #{$row['PondID']} {$row['PondName']}: {$fishCount} con, {$volume}, {$type}";
    }
    $stmt->close();

    if (!$lines) {
        return $role === 'Admin'
            ? 'Tổng quan hồ cá: hệ thống chưa có hồ nào.'
            : 'Tổng quan hồ cá của bạn: hiện chưa có hồ nào.';
    }

    $owner = $role === 'Admin' ? 'trong hệ thống' : 'của bạn';
    return "Tổng quan hồ cá {$owner}: {$pondCount} hồ, {$fishTotal} cá Koi.\n" . implode("\n", $lines);
}

function kcs_ai_fetch_fish_context(mysqli $conn, int $fishId, int $userId, string $role): string
{
    if ($fishId <= 0 || ($userId <= 0 && $role !== 'Admin')) return '';
    $sql = "
        SELECT k.*, p.PondName, p.UserID
        FROM KoiFish k
        JOIN Pond p ON p.PondID = k.PondID
        WHERE k.FishID = ?" . ($role === 'Admin' ? '' : ' AND p.UserID = ?') . "
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return '';
    $role === 'Admin' ? $stmt->bind_param('i', $fishId) : $stmt->bind_param('ii', $fishId, $userId);
    $stmt->execute();
    $fish = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$fish) return "Khong tim thay ca #{$fishId} trong pham vi quyen xem.";

    $growthLines = [];
    $growth = $conn->prepare("SELECT MeasuredAt, Length, Weight, Note FROM KoiGrowthHistory WHERE FishID = ? ORDER BY MeasuredAt DESC, GrowthID DESC LIMIT 3");
    if ($growth) {
        $growth->bind_param('i', $fishId);
        $growth->execute();
        $rs = $growth->get_result();
        while ($row = $rs->fetch_assoc()) {
            $growthLines[] = "- {$row['MeasuredAt']}: {$row['Length']}cm, {$row['Weight']}kg" . (($row['Note'] ?? '') !== '' ? " ({$row['Note']})" : '');
        }
        $growth->close();
    }

    return implode("\n", array_filter([
        "Du lieu ca #{$fish['FishID']}: {$fish['Name']} trong ho {$fish['PondName']}",
        "- Variety: " . ($fish['Variety'] ?? 'chua co') . "; tuoi: " . ($fish['Age'] ?? 'chua co') . "; gioi tinh: " . ($fish['Sex'] ?? 'Unknown'),
        "- Kich thuoc hien tai: " . ($fish['Length'] ?? 'chua co') . "cm, " . ($fish['Weight'] ?? 'chua co') . "kg; suc khoe: " . ($fish['HealthStatus'] ?? 'chua co'),
        "- Ghi chu: " . kcs_chatbot_limit_text((string)($fish['Remarks'] ?? ''), 220),
        !empty($growthLines) ? "Tang truong gan day:\n" . implode("\n", $growthLines) : '',
    ]));
}

function kcs_ai_fetch_latest_water_context(mysqli $conn, int $userId, string $role): string
{
    if ($userId <= 0 || !in_array($role, ['Customer', 'Admin'], true)) return '';
    $sql = $role === 'Admin'
        ? "SELECT wp.*, p.PondName FROM WaterParameter wp JOIN Pond p ON p.PondID = wp.PondID ORDER BY wp.RecordedAt DESC LIMIT 3"
        : "SELECT wp.*, p.PondName FROM WaterParameter wp JOIN Pond p ON p.PondID = wp.PondID WHERE p.UserID = ? ORDER BY wp.RecordedAt DESC LIMIT 3";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return '';
    if ($role !== 'Admin') $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rs = $stmt->get_result();
    $lines = [];
    while ($row = $rs->fetch_assoc()) {
        $lines[] = "- {$row['PondName']} {$row['RecordedAt']}: pH {$row['pH']}, NH3 {$row['Ammonia']}, NO2 {$row['Nitrite']}, NO3 {$row['Nitrate']}, O2 {$row['Oxygen']}, muoi {$row['Salt']}%";
    }
    $stmt->close();
    return $lines ? "Thong so nuoc gan nhat:\n" . implode("\n", $lines) : '';
}

function kcs_ai_fetch_feeding_context(mysqli $conn, int $pondId, int $userId, string $role): string
{
    if (($userId <= 0 && $role !== 'Admin')) return '';
    $where = $pondId > 0 ? 'fp.PondID = ?' : ($role === 'Admin' ? '1=1' : 'p.UserID = ?');
    $sql = "
        SELECT fp.PlanID, fp.PondID, p.PondName, fp.Objective, fp.FeedRatePct, fp.DailyFeedGrams, fp.FishCount, fp.AvgWeight, fp.WaterTemp, fp.FeedType, fp.Status, fp.CreatedAt
        FROM FeedingPlan fp
        JOIN Pond p ON p.PondID = fp.PondID
        WHERE {$where} AND fp.IsDeleted = 0
        ORDER BY fp.CreatedAt DESC, fp.PlanID DESC
        LIMIT 2
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return '';
    if ($pondId > 0) {
        $stmt->bind_param('i', $pondId);
    } elseif ($role !== 'Admin') {
        $stmt->bind_param('i', $userId);
    }
    $stmt->execute();
    $rs = $stmt->get_result();
    $lines = [];
    while ($row = $rs->fetch_assoc()) {
        $lines[] = "- Plan #{$row['PlanID']} ho {$row['PondName']}: {$row['Objective']}, {$row['DailyFeedGrams']}g/ngay, rate {$row['FeedRatePct']}%, temp {$row['WaterTemp']}C, status {$row['Status']}";
    }
    $stmt->close();
    return $lines ? "Ke hoach cho an gan nhat:\n" . implode("\n", $lines) : '';
}

function kcs_ai_fetch_wallet_context(mysqli $conn, int $userId, string $role): string
{
    if ($userId <= 0) return '';
    $stmt = $conn->prepare("SELECT AccountBalance, DepositBalance FROM Users WHERE UserID = ? LIMIT 1");
    if (!$stmt) return '';
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$user) return '';

    $table = $role === 'Shop' ? 'ShopTransactions' : 'CustomerTransactions';
    $lines = [];
    $tx = $conn->prepare("SELECT Type, Amount, Description, CreatedAt FROM {$table} WHERE UserID = ? ORDER BY CreatedAt DESC LIMIT 3");
    if ($tx) {
        $tx->bind_param('i', $userId);
        $tx->execute();
        $rs = $tx->get_result();
        while ($row = $rs->fetch_assoc()) {
            $lines[] = "- {$row['CreatedAt']}: {$row['Type']} " . number_format((float)$row['Amount'], 0, ',', '.') . "d - " . kcs_chatbot_limit_text((string)$row['Description'], 120);
        }
        $tx->close();
    }
    return "Vi hien tai: AccountBalance " . number_format((float)$user['AccountBalance'], 0, ',', '.') . "d; DepositBalance " . number_format((float)$user['DepositBalance'], 0, ',', '.') . "d" . ($lines ? "\nGiao dich gan nhat:\n" . implode("\n", $lines) : '');
}

function kcs_ai_fetch_community_post_context(mysqli $conn, int $postId, int $userId, string $role): string
{
    if ($postId <= 0) return '';
    $sql = "
        SELECT p.PostID, p.UserID, p.Content, p.Privacy, p.Status, p.CommentCount, p.ReactionCount, p.ShareCount, p.IsReported, p.ReportCount, p.IsPinned, p.CreatedAt, u.FullName
        FROM CommunityPost p
        JOIN Users u ON u.UserID = p.UserID
        WHERE p.PostID = ?
          AND p.Status <> 'deleted'
          AND (? = 'Admin' OR p.Privacy = 'public' OR p.UserID = ?)
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return '';
    $stmt->bind_param('isi', $postId, $role, $userId);
    $stmt->execute();
    $post = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$post) return "Khong tim thay bai viet #{$postId} trong pham vi quyen xem.";
    return "Bai viet #{$post['PostID']} cua {$post['FullName']}: status {$post['Status']}, privacy {$post['Privacy']}, reaction {$post['ReactionCount']}, comment {$post['CommentCount']}, share {$post['ShareCount']}, report {$post['ReportCount']}. Noi dung: " . kcs_chatbot_limit_text((string)$post['Content'], 300);
}

function kcs_ai_fetch_admin_context(mysqli $conn, string $role): string
{
    if ($role !== 'Admin') return '';
    $queries = [
        'users' => "SELECT COUNT(*) AS Cnt FROM Users WHERE IsDeleted = 0",
        'shops' => "SELECT COUNT(*) AS Cnt FROM Users WHERE Role = 'Shop' AND IsDeleted = 0",
        'pending_disputes' => "SELECT COUNT(*) AS Cnt FROM Orders WHERE Status = 'AdminReview'",
        'pending_withdrawals' => "SELECT COUNT(*) AS Cnt FROM WithdrawalRequests WHERE Status = 'Pending'",
        'reported_posts' => "SELECT COUNT(*) AS Cnt FROM CommunityPostReport WHERE Status = 'pending'",
    ];
    $parts = [];
    foreach ($queries as $label => $sql) {
        $rs = $conn->query($sql);
        if ($rs) {
            $row = $rs->fetch_assoc();
            $parts[] = "{$label}: " . (int)($row['Cnt'] ?? 0);
        }
    }
    return $parts ? 'Tong quan admin nhanh: ' . implode('; ', $parts) : '';
}

function kcs_ai_rich_dynamic_context(?mysqli $conn, string $prompt, array $input, int $userId, string $role): string
{
    $base = function_exists('kcs_chatbot_dynamic_context') ? kcs_chatbot_dynamic_context($conn, $prompt, $input, $userId, $role) : '';
    if (!$conn instanceof mysqli) return $base;

    $pageUrl = isset($input['page_url']) && is_string($input['page_url']) ? $input['page_url'] : null;
    $norm = kcs_ai_norm($prompt . ' ' . (string)$pageUrl . ' ' . ($input['page_title'] ?? ''));
    $parts = [$base];

    $pondId = kcs_ai_extract_prompt_id($prompt, $pageUrl, ['pond_id', 'PondID', 'id'], ['/ho\s*#?\s*(\d+)/iu', '/pond\s*#?\s*(\d+)/iu'], 'pond');
    $pondKoiIntent = str_contains($norm, 'ho ca')
        || str_contains($norm, 'pond')
        || preg_match('/\b(ca koi|koi|fish)\b|bao nhieu con|so ca|may con|bao nhieu ca/i', $norm)
        || preg_match('/hồ\s*cá|cá\s*koi|bao\s*nhiêu\s*con|số\s*cá|mấy\s*con|bao\s*nhiêu\s*cá/iu', $prompt . ' ' . (string)($input['page_title'] ?? ''));
    if ($pondId > 0 || $pondKoiIntent) {
        if ($pondId > 0) {
            $parts[] = kcs_ai_fetch_pond_context($conn, $pondId, $userId, $role);
        } else {
            $parts[] = kcs_ai_fetch_user_ponds_context($conn, $userId, $role);
        }
    }

    $fishId = kcs_ai_extract_prompt_id($prompt, $pageUrl, ['fish_id', 'FishID', 'id'], ['/ca\s*#?\s*(\d+)/iu', '/fish\s*#?\s*(\d+)/iu', '/koi\s*#?\s*(\d+)/iu'], 'koi');
    if ($fishId > 0) {
        $parts[] = kcs_ai_fetch_fish_context($conn, $fishId, $userId, $role);
    }

    if (preg_match('/nuoc|water|\bph\b|ammonia|nitrite|nitrate|oxygen|oxy|\bgh\b|\bkh\b|\bch\b|thong so/i', $norm)) {
        if ($pondId <= 0) {
            $parts[] = kcs_ai_fetch_latest_water_context($conn, $userId, $role);
        }
    }

    if (preg_match('/feeding|cho an|thuc an|feed|khau phan|lich an/i', $norm)) {
        $parts[] = kcs_ai_fetch_feeding_context($conn, $pondId, $userId, $role);
    }

    if (preg_match('/vi|wallet|koipay|so du|rut tien|giao dich|transaction|withdraw/i', $norm)) {
        $parts[] = kcs_ai_fetch_wallet_context($conn, $userId, $role);
    }

    $postId = kcs_ai_extract_prompt_id($prompt, $pageUrl, ['post_id', 'PostID', 'id'], ['/bai\s*#?\s*(\d+)/iu', '/post\s*#?\s*(\d+)/iu'], 'post');
    if ($postId > 0) {
        $parts[] = kcs_ai_fetch_community_post_context($conn, $postId, $userId, $role);
    }

    if (preg_match('/admin|quan tri|dashboard|tranh chap|withdrawal|bao cao|report/i', $norm)) {
        $parts[] = kcs_ai_fetch_admin_context($conn, $role);
    }

    return kcs_chatbot_limit_text(implode("\n\n", array_filter($parts)), 9000);
}

function kcs_ai_context_summary(string $dynamicContext): string
{
    if ($dynamicContext === '') return '';
    $lines = preg_split('/\R/', $dynamicContext) ?: [];
    $useful = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (preg_match('/^(Du lieu|Dữ liệu|Khong tim|Không tìm|Gio hang|Giỏ hàng|Thong so|Thông số|Ke hoach|Kế hoạch|Vi hien|Ví hiện|Bai viet|Bài viết|Tong quan|Tổng quan|Tracking|Lich su|Lịch sử|Phan loai|Phân loại|- #|- The|- Ca|- Nuoc|- Vi|- Trang|- Tong|- San|- Van|- Ten|- Gia|- Da ban|- Variety|- Kich|- Ghi chu|- Plan|- pH|- Bom)/iu', $line)) {
            $useful[] = $line;
        }
        if (count($useful) >= 12) break;
    }
    return $useful ? "Dữ liệu liên quan mình đọc được:\n" . implode("\n", $useful) : '';
}

function kcs_ai_is_simple_greeting(string $prompt): bool
{
    $text = trim(mb_strtolower($prompt, 'UTF-8'));
    return $text !== '' && (bool)preg_match('/^(hi|hello|hey|alo|chao|chào|xin chao|xin chào|chieu ban|chào bạn|good morning|good afternoon|good evening)[\s!?.]*$/iu', $text);
}

function kcs_ai_is_pond_count_question(string $prompt): bool
{
    $norm = kcs_ai_norm($prompt);
    return (bool)(
        preg_match('/(bao nhieu|may|so|tong).{0,24}(con|ca)|ca.{0,24}trong.{0,12}ho|ho.{0,24}bao nhieu/i', $norm)
        || preg_match('/(bao\s*nhiêu|mấy|số|tổng).{0,24}(con|cá)|cá.{0,24}trong.{0,12}hồ|hồ.{0,24}bao\s*nhiêu/iu', $prompt)
    );
}

function kcs_ai_pond_count_fallback(string $prompt, int $userId, string $role, string $dynamicContext): string
{
    if (!kcs_ai_is_pond_count_question($prompt)) {
        return '';
    }

    $lines = [];
    if (preg_match('/Tổng quan hồ cá[^\n]*:\s*(\d+)\s*hồ,\s*(\d+)\s*cá Koi/iu', $dynamicContext, $m)) {
        $lines[] = "Bạn đang có {$m[1]} hồ với tổng {$m[2]} cá Koi.";
    } elseif (preg_match('/Tong quan ho ca[^\n]*:\s*(\d+)\s*ho,\s*(\d+)\s*ca Koi/iu', $dynamicContext, $m)) {
        $lines[] = "Bạn đang có {$m[1]} hồ với tổng {$m[2]} cá Koi.";
    }

    if (preg_match_all('/^-\s*(?:Hồ|Ho)\s*#(\d+)\s+(.+?):\s*(\d+)\s*con\b/mu', $dynamicContext, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $lines[] = "- Hồ #{$match[1]} {$match[2]}: {$match[3]} con";
        }
    } elseif (preg_match('/(?:Cá|Ca)\s*trong\s*(?:hồ|ho):\s*(\d+)/iu', $dynamicContext, $m)) {
        $lines[] = "Hồ này hiện có {$m[1]} con cá Koi.";
    }

    if ($lines) {
        return implode("\n", $lines) . "\n\nMuốn xem chi tiết hồ nào thì gửi thêm PondID hoặc mở hồ đó rồi hỏi tiếp.";
    }

    if (preg_match('/chưa có hồ|chua co ho/iu', $dynamicContext)) {
        return 'Mình thấy tài khoản này hiện chưa có hồ nào, nên chưa có cá Koi để đếm. Bạn tạo hồ trước, sau đó thêm cá vào hồ thì mình sẽ đọc được số cá ở đây.';
    }

    if ($userId <= 0 && $role !== 'Admin') {
        return 'Mình chưa đọc được danh sách hồ của bạn trong phiên này. Bạn hãy đăng nhập hoặc mở trang Hồ cá rồi hỏi lại; nếu muốn xem một hồ cụ thể thì gửi thêm PondID.';
    }

    return 'Mình chưa tìm thấy dữ liệu hồ/cá phù hợp để đếm. Bạn thử mở trang Hồ cá, hoặc gửi rõ PondID/FishID để mình tra đúng hồ.';
}

function kcs_ai_module_natural_answer(string $key, int $userId): string
{
    return match ($key) {
        'shopping' => 'Với mua sắm, mình có thể hỗ trợ tìm sản phẩm, chọn phân loại, giỏ hàng, checkout, OTP, voucher, thanh toán, đơn hàng, tracking, khiếu nại và review. Nếu bạn hỏi về một đơn hoặc sản phẩm cụ thể, gửi mã đơn/mã sản phẩm để mình tra đúng dữ liệu.',
        'pond_koi' => 'Với hồ cá và cá Koi, mình có thể xem thông tin hồ, số cá trong hồ, hồ sơ từng cá, sức khỏe và lịch sử tăng trưởng. Nếu câu hỏi cần dữ liệu riêng, hãy đăng nhập hoặc gửi PondID/FishID.',
        'water' => 'Với thông số nước, mình có thể đọc bộ đo mới nhất theo hồ và giải thích pH, nhiệt độ, ammonia, nitrite, nitrate, muối, oxy, GH/KH/CH. Nếu chưa có PondID, mình sẽ dùng các lần đo gần nhất mà bạn có quyền xem.',
        'salt' => 'Với tính muối, mình có thể giải thích kế hoạch tăng/giảm muối theo thể tích hồ, độ mặn hiện tại, mục tiêu và tình trạng cá/cây. Không nên tăng muối đột ngột vì dễ làm cá sốc.',
        'feeding' => 'Với cho ăn, mình có thể xem kế hoạch gần nhất theo hồ, lượng thức ăn mỗi ngày, nhiệt độ nước, mục tiêu nuôi và gợi ý điều chỉnh nếu có thức ăn thừa hoặc nước xấu.',
        'ai_health' => 'Với AI sức khỏe cá, mình có thể hướng dẫn dùng ảnh để kiểm tra dấu hiệu bất thường và đọc kết quả phân tích. Phần này chỉ hỗ trợ tham khảo; ca nặng vẫn nên cách ly, kiểm tra nước và hỏi chuyên gia.',
        'community' => 'Với cộng đồng, mình có thể giải thích bài viết, media, reaction, bình luận, follow, thông báo, báo cáo và luồng quản trị nội dung.',
        'wallet' => 'Với ví KoiPay, mình có thể xem số dư, giao dịch gần nhất, thanh toán, refund, thưởng Koi xu và luồng rút tiền nếu tài khoản của bạn có quyền xem.',
        'admin' => 'Với Admin, mình có thể tóm tắt người dùng, shop, tranh chấp, rút tiền, báo cáo và auto-cancel đơn quá hạn. Các thao tác liên quan tiền hoặc trạng thái đơn cần đi đúng điều kiện nghiệp vụ.',
        'auth_profile' => 'Với tài khoản và hồ sơ, mình có thể hướng dẫn đăng nhập, đăng ký, phân quyền, hồ sơ cá nhân, avatar/cover và xác minh số điện thoại cho checkout.',
        'notifications' => 'Với thông báo, mình có thể giải thích thông báo đơn hàng, vận chuyển, khiếu nại, phán quyết, thưởng Koi xu, auto-cancel và thông báo cộng đồng.',
        default => '',
    };
}

function kcs_ai_smart_fallback_response(string $prompt, int $userId, string $role, string $dynamicContext = '', array $input = []): string
{
    if (kcs_ai_is_simple_greeting($prompt)) {
        return 'Chào bạn, mình là trợ lý KoiCareS. Bạn muốn mình hỗ trợ phần mua sắm, đơn hàng, hồ cá, ví KoiPay hay chat với shop?';
    }

    $pondCountAnswer = kcs_ai_pond_count_fallback($prompt, $userId, $role, $dynamicContext);
    if ($pondCountAnswer !== '') {
        return $pondCountAnswer;
    }

    $modules = kcs_ai_detect_modules($prompt, $input, $role, $dynamicContext);
    $catalog = kcs_ai_module_catalog();
    $parts = [];
    $summary = kcs_ai_context_summary($dynamicContext);
    if ($summary !== '') {
        $parts[] = $summary;
    }
    foreach ($modules as $key) {
        if (!isset($catalog[$key])) continue;
        $answer = kcs_ai_module_natural_answer($key, $userId);
        if ($answer !== '') {
            $parts[] = $answer;
        }
        if (count($parts) >= 2) break;
    }
    if (empty($parts)) {
        $parts[] = $userId > 0
            ? 'Mình chưa có đủ dữ liệu để trả lời thật chính xác. Bạn gửi thêm mã đơn, mã sản phẩm hoặc mô tả thao tác đang vướng nhé.'
            : 'Mình có thể hướng dẫn cách dùng KoiCareS. Với dữ liệu cá nhân như đơn hàng, ví hoặc hồ cá, bạn cần đăng nhập để mình đọc đúng ngữ cảnh.';
    }
    return kcs_chatbot_limit_text(implode("\n\n", array_values(array_unique($parts))), 1400);
}
