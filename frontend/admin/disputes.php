<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\admin\disputes.php
session_start();
require_once '../../includes/db.php';
require_once '../../includes/check_login.php';
require_once '../../includes/dispute_helpers.php';

if ($_SESSION['role'] !== 'Admin') die("Access Denied");

$tab = isset($_GET['tab']) ? $_GET['tab'] : 'pending';

if ($tab === 'history') {
    $whereClause = "o.Status IN ('Completed', 'Refunded') AND o.DisputeReason IS NOT NULL";
} else {
    $whereClause = "o.Status = 'AdminReview'";
}

$sql = "
    SELECT o.*, u.FullName as CustomerName, s.FullName as ShopName,
    (
        SELECT Note
        FROM OrderStatusHistory
        WHERE OrderID = o.OrderID AND NewStatus = 'AdminReview'
        ORDER BY ChangedAt DESC LIMIT 1
    ) as ShopReason,
    (
        SELECT Note
        FROM OrderStatusHistory
        WHERE OrderID = o.OrderID AND (NewStatus = 'Completed' OR NewStatus = 'Refunded') AND Note LIKE 'Admin%'
        ORDER BY ChangedAt DESC LIMIT 1
    ) as AdminVerdict
    FROM Orders o
    JOIN Users u ON o.UserID = u.UserID
    JOIN OrderDetail od ON o.OrderID = od.OrderID
    JOIN Product p ON od.ProductID = p.ProductID
    JOIN Users s ON p.ShopID = s.UserID
    WHERE $whereClause
    GROUP BY o.OrderID
    ORDER BY o.OrderID DESC
";
$result = $conn->query($sql);
$caseCount = $result ? (int)$result->num_rows : 0;

$page_title = "Admin - Xá»­ lÃ½ tranh cháº¥p";
include '../../includes/header.php';
?>

<main class="admin-container dispute-workbench">
    <section class="dispute-hero">
        <div>
            <h1>PhÃ¡n quyáº¿t tranh cháº¥p</h1>
            <p>Äá»‘i chiáº¿u lÃ½ do khiáº¿u náº¡i, pháº£n há»“i cá»§a shop vÃ  báº±ng chá»©ng trÆ°á»›c khi cáº­p nháº­t hoÃ n tiá»n hoáº·c ghi nháº­n doanh thu.</p>
        </div>
        <div class="dispute-hero-stat">
            <strong><?= $caseCount ?></strong>
            <span><?= $tab === 'history' ? 'há»“ sÆ¡ Ä‘Ã£ xá»­ lÃ½' : 'há»“ sÆ¡ chá» xá»­ lÃ½' ?></span>
        </div>
    </section>

    <nav class="dispute-tabs" aria-label="Bá»™ lá»c tranh cháº¥p">
        <a href="?tab=pending" class="<?= $tab == 'pending' ? 'active' : '' ?>">
            <i class="fas fa-clock"></i>
            <span>Äang chá» xá»­ lÃ½</span>
        </a>
        <a href="?tab=history" class="<?= $tab == 'history' ? 'active' : '' ?>">
            <i class="fas fa-file-lines"></i>
            <span>Lá»‹ch sá»­ phÃ¡n quyáº¿t</span>
        </a>
    </nav>

    <?php if (!$result || $caseCount === 0): ?>
        <section class="dispute-empty">
            <strong>KhÃ´ng cÃ³ há»“ sÆ¡ tranh cháº¥p trong nhÃ³m nÃ y.</strong>
            <p>Nhá»¯ng Ä‘Æ¡n cáº§n admin xem xÃ©t sáº½ xuáº¥t hiá»‡n táº¡i Ä‘Ã¢y sau khi shop chuyá»ƒn khiáº¿u náº¡i lÃªn há»‡ thá»‘ng.</p>
        </section>
    <?php else: ?>
        <?php while ($row = $result->fetch_assoc()): ?>
            <?php
                $orderId = (int)$row['OrderID'];
                $amount = number_format((float)$row['TotalAmount'], 0, ',', '.') . ' Ä‘';
                $customerReason = trim((string)($row['DisputeReason'] ?? ''));
                $shopReason = trim((string)($row['ShopReason'] ?? ''));
                $evidenceItems = normalize_dispute_evidence($row['DisputeEvidence'] ?? '');
                $historyIsShopWin = ($row['Status'] ?? '') === 'Completed';
            ?>
            <article class="dispute-case">
                <header class="dispute-case-head">
                    <div>
                        <span class="dispute-case-kicker">
                            <i class="fas fa-scale-balanced"></i>
                            Há»“ sÆ¡ tranh cháº¥p
                        </span>
                        <h2 class="dispute-case-title">ÄÆ¡n hÃ ng #<?= $orderId ?></h2>
                        <div class="dispute-case-meta">
                            <span class="dispute-chip">
                                <i class="fas fa-receipt"></i>
                                GiÃ¡ trá»‹ <strong class="dispute-amount"><?= htmlspecialchars($amount) ?></strong>
                            </span>
                            <span class="dispute-chip">
                                <i class="fas fa-calendar-day"></i>
                                <?= !empty($row['OrderDate']) ? date('d/m/Y H:i', strtotime($row['OrderDate'])) : 'ChÆ°a cÃ³ thá»i gian' ?>
                            </span>
                        </div>
                    </div>
                    <span class="dispute-status-pill"><?= htmlspecialchars($row['Status']) ?></span>
                </header>

                <section class="dispute-party-grid">
                    <div class="dispute-party-card">
                        <i class="fas fa-user"></i>
                        <div>
                            <span>KhÃ¡ch khiáº¿u náº¡i</span>
                            <strong><?= htmlspecialchars($row['CustomerName']) ?></strong>
                        </div>
                    </div>
                    <div class="dispute-party-card">
                        <i class="fas fa-store"></i>
                        <div>
                            <span>Shop liÃªn quan</span>
                            <strong><?= htmlspecialchars($row['ShopName']) ?></strong>
                        </div>
                    </div>
                </section>

                <section class="dispute-evidence-grid">
                    <div class="dispute-panel customer">
                        <h3><i class="fas fa-triangle-exclamation"></i> LÃ½ do cá»§a khÃ¡ch</h3>
                        <div class="dispute-reason">
                            <?= nl2br(htmlspecialchars($customerReason !== '' ? $customerReason : 'KhÃ¡ch chÆ°a nháº­p lÃ½ do chi tiáº¿t.')) ?>
                        </div>

                        <h3 style="margin-top:16px;"><i class="fas fa-images"></i> Báº±ng chá»©ng</h3>
                        <?php if (empty($evidenceItems)): ?>
                            <div class="dispute-reason">ChÆ°a cÃ³ tá»‡p báº±ng chá»©ng Ä‘Æ°á»£c gá»­i kÃ¨m.</div>
                        <?php else: ?>
                            <div class="dispute-media-grid">
                                <?php foreach ($evidenceItems as $evidence): ?>
                                    <?php
                                        $safeUrl = htmlspecialchars($evidence['url']);
                                        $safeName = htmlspecialchars($evidence['name']);
                                        $safeSize = htmlspecialchars(format_dispute_file_size((int)$evidence['size']));
                                    ?>
                                    <a href="<?= $safeUrl ?>" target="_blank" class="dispute-media-card" title="<?= $safeName ?>">
                                        <?php if ($evidence['type'] === 'video'): ?>
                                            <video src="<?= $safeUrl ?>" muted preload="metadata"></video>
                                        <?php else: ?>
                                            <img src="<?= $safeUrl ?>" alt="<?= $safeName ?>">
                                        <?php endif; ?>
                                        <span><?= $safeName ?><?= $safeSize ? ' / ' . $safeSize : '' ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="dispute-panel shop">
                        <h3><i class="fas fa-store"></i> Pháº£n há»“i cá»§a shop</h3>
                        <div class="dispute-reason">
                            <?= nl2br(htmlspecialchars($shopReason !== '' ? $shopReason : 'Shop chÆ°a gá»­i pháº£n há»“i hoáº·c Ä‘Ã£ tá»± nguyá»‡n hoÃ n tiá»n.')) ?>
                        </div>
                        <h3 style="margin-top:16px;"><i class="fas fa-wallet"></i> TÃ¡c Ä‘á»™ng tÃ i chÃ­nh</h3>
                        <div class="dispute-reason">
                            Náº¿u cháº¥p nháº­n khiáº¿u náº¡i, há»‡ thá»‘ng hoÃ n tiá»n cho khÃ¡ch vÃ  ghi phÃ­ pháº¡t shop. Náº¿u bÃ¡c khiáº¿u náº¡i, Ä‘Æ¡n hoÃ n thÃ nh vÃ  doanh thu Ä‘Æ°á»£c ghi nháº­n cho shop.
                        </div>
                    </div>
                </section>

                <?php if ($tab === 'history'): ?>
                    <div class="verdict-box <?= $historyIsShopWin ? 'verdict-win' : 'verdict-refund' ?>">
                        <i class="fas <?= $historyIsShopWin ? 'fa-circle-check' : 'fa-rotate-left' ?>"></i>
                        <strong>Káº¿t quáº£:</strong>
                        <?= htmlspecialchars($row['AdminVerdict'] ?: 'Há»“ sÆ¡ Ä‘Ã£ Ä‘Æ°á»£c xá»­ lÃ½ xong.') ?>
                    </div>
                <?php else: ?>
                    <div class="dispute-actions">
                        <button class="dispute-action customer" onclick="openVerdictModal(<?= $orderId ?>, 'customer_win')">
                            <i class="fas fa-rotate-left"></i>
                            Cháº¥p nháº­n khiáº¿u náº¡i / HoÃ n tiá»n
                        </button>
                        <button class="dispute-action shop" onclick="openVerdictModal(<?= $orderId ?>, 'shop_win')">
                            <i class="fas fa-circle-check"></i>
                            BÃ¡c khiáº¿u náº¡i / Ghi nháº­n doanh thu
                        </button>
                    </div>
                <?php endif; ?>
            </article>
        <?php endwhile; ?>
    <?php endif; ?>
</main>

<div id="verdictModal" class="verdict-modal" role="dialog" aria-modal="true" aria-labelledby="verdictTitle">
    <div class="verdict-dialog">
        <h3 id="verdictTitle">XÃ¡c nháº­n phÃ¡n quyáº¿t</h3>
        <p>Quyáº¿t Ä‘á»‹nh nÃ y sáº½ cáº­p nháº­t sá»‘ dÆ° vÃ  tráº¡ng thÃ¡i Ä‘Æ¡n hÃ ng. Vui lÃ²ng ghi lÃ½ do rÃµ rÃ ng Ä‘á»ƒ khÃ¡ch vÃ  shop cÃ¹ng theo dÃµi.</p>
        <textarea id="verdictReason" placeholder="Nháº­p cÄƒn cá»© vÃ  lÃ½ do phÃ¡n quyáº¿t..."></textarea>
        <div class="verdict-dialog-actions">
            <button type="button" class="verdict-cancel" onclick="closeVerdictModal()">Há»§y</button>
            <button type="button" class="verdict-submit" id="verdictSubmit" onclick="submitVerdict()">XÃ¡c nháº­n phÃ¡n quyáº¿t</button>
        </div>
    </div>
</div>

<script>
let verdictOrderId = 0;
let verdictWinner = '';

function openVerdictModal(orderId, winner) {
    verdictOrderId = Number(orderId);
    verdictWinner = winner;
    document.getElementById('verdictReason').value = '';
    document.getElementById('verdictTitle').textContent = winner === 'customer_win'
        ? `Cháº¥p nháº­n khiáº¿u náº¡i Ä‘Æ¡n #${orderId}`
        : `BÃ¡c khiáº¿u náº¡i Ä‘Æ¡n #${orderId}`;
    document.getElementById('verdictModal').style.display = 'flex';
}

function closeVerdictModal() {
    document.getElementById('verdictModal').style.display = 'none';
}

function disputeToast(message, type = 'error') {
    let stack = document.getElementById('disputeToastStack');
    if (!stack) {
        stack = document.createElement('div');
        stack.id = 'disputeToastStack';
        stack.style.cssText = 'position:fixed;right:18px;bottom:18px;z-index:99999;display:grid;gap:10px;max-width:min(360px,calc(100vw - 32px));';
        document.body.appendChild(stack);
    }
    const item = document.createElement('div');
    const danger = type === 'error';
    item.style.cssText = `padding:13px 14px;border-radius:14px;border:1px solid ${danger ? '#fecdd3' : '#bbf7d0'};background:${danger ? '#fff1f2' : '#f0fdf4'};color:${danger ? '#9f1239' : '#166534'};box-shadow:0 18px 38px rgba(15,23,42,.18);font-weight:800;line-height:1.45;`;
    item.textContent = message;
    stack.appendChild(item);
    setTimeout(() => item.remove(), 4200);
}

function submitVerdict() {
    const reason = document.getElementById('verdictReason').value.trim();
    if (!reason) {
        document.getElementById('verdictReason').focus();
        disputeToast('Vui lòng nhập lý do phán quyết.');
        return;
    }
    const submit = document.getElementById('verdictSubmit');
    submit.disabled = true;
    submit.textContent = 'Đang xử lý...';

    fetch('/HeThongChamSocCaKoi/backend/api/admin/final_verdict.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ order_id: verdictOrderId, verdict: verdictWinner, reason: reason })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            location.reload();
            return;
        }
        disputeToast(data.error || 'Không thể xử lý tranh chấp.');
    })
    .catch(() => disputeToast('Không thể kết nối máy chủ.'))
    .finally(() => {
        submit.disabled = false;
        submit.textContent = 'Xác nhận phán quyết';
    });
}
</script>

<?php include '../../includes/footer.php'; ?>
