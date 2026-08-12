<?php

function review_reward_ensure_table(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS ReviewReward (
            RewardID INT AUTO_INCREMENT PRIMARY KEY,
            UserID INT NOT NULL,
            OrderID INT NOT NULL,
            OrderDetailID INT NULL,
            ProductReviewID INT NULL,
            ShopReviewID INT NULL,
            RewardType VARCHAR(40) NOT NULL,
            RewardKey VARCHAR(120) NOT NULL,
            Coins INT NOT NULL DEFAULT 0,
            CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_review_reward_user_key (UserID, RewardKey),
            INDEX idx_review_reward_user_order (UserID, OrderID),
            INDEX idx_review_reward_type (RewardType)
        )
    ");
}

function review_reward_total_for_user(mysqli $conn, int $userId): int
{
    $stmt = $conn->prepare("SELECT COALESCE(SUM(Coins), 0) AS total FROM ReviewReward WHERE UserID = ?");
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['total'] ?? 0);
}

function review_reward_for_order(mysqli $conn, int $userId, int $orderId): array
{
    $stmt = $conn->prepare("
        SELECT RewardType, RewardKey, Coins, CreatedAt
        FROM ReviewReward
        WHERE UserID = ? AND OrderID = ?
        ORDER BY CreatedAt ASC, RewardID ASC
    ");
    if (!$stmt) {
        return ['items' => [], 'coins' => 0];
    }

    $stmt->bind_param("ii", $userId, $orderId);
    $stmt->execute();
    $res = $stmt->get_result();
    $items = [];
    $coins = 0;
    while ($row = $res->fetch_assoc()) {
        $row['Coins'] = (int)($row['Coins'] ?? 0);
        $coins += $row['Coins'];
        $items[] = $row;
    }
    $stmt->close();

    return ['items' => $items, 'coins' => $coins];
}

function award_review_reward(
    mysqli $conn,
    int $userId,
    int $orderId,
    ?int $orderDetailId,
    ?int $productReviewId,
    ?int $shopReviewId,
    string $rewardType,
    string $rewardKey,
    int $coins,
    string $notificationLink
): array {
    if ($coins <= 0 || $userId <= 0 || $orderId <= 0 || $rewardKey === '') {
        return ['awarded' => false, 'coins' => 0, 'total_coins' => review_reward_total_for_user($conn, $userId)];
    }

    $stmt = $conn->prepare("
        INSERT IGNORE INTO ReviewReward
            (UserID, OrderID, OrderDetailID, ProductReviewID, ShopReviewID, RewardType, RewardKey, Coins, CreatedAt)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    if (!$stmt) {
        return ['awarded' => false, 'coins' => 0, 'total_coins' => review_reward_total_for_user($conn, $userId)];
    }

    $detail = $orderDetailId ?: null;
    $productReview = $productReviewId ?: null;
    $shopReview = $shopReviewId ?: null;
    $stmt->bind_param(
        "iiiiissi",
        $userId,
        $orderId,
        $detail,
        $productReview,
        $shopReview,
        $rewardType,
        $rewardKey,
        $coins
    );
    $stmt->execute();
    $awarded = $stmt->affected_rows > 0;
    $stmt->close();

    if ($awarded) {
        $amount = (float)$coins;
        $walletStmt = $conn->prepare("UPDATE Users SET AccountBalance = AccountBalance + ? WHERE UserID = ?");
        if ($walletStmt) {
            $walletStmt->bind_param("di", $amount, $userId);
            $walletStmt->execute();
            $walletStmt->close();
        }

        $txStmt = $conn->prepare("
            INSERT INTO CustomerTransactions (UserID, OrderID, Type, Amount, Description)
            VALUES (?, ?, 'deposit', ?, ?)
        ");
        if ($txStmt) {
            $description = 'Thưởng Koi xu đánh giá đơn #' . $orderId;
            $txStmt->bind_param("iids", $userId, $orderId, $amount, $description);
            $txStmt->execute();
            $txStmt->close();
        }

        $notiStmt = $conn->prepare("
            INSERT INTO SystemNotifications (UserID, Type, Title, Message, Link, IsRead, CreatedAt)
            VALUES (?, 'success', ?, ?, ?, 0, NOW())
        ");
        if ($notiStmt) {
            $title = 'Bạn vừa nhận Koi xu';
            $message = 'Cảm ơn bạn đã đánh giá đơn #' . $orderId . '. Hệ thống đã ghi nhận +' . $coins . ' Koi xu thưởng đánh giá.';
            $notiStmt->bind_param("isss", $userId, $title, $message, $notificationLink);
            $notiStmt->execute();
            $notiStmt->close();
        }
    }

    return [
        'awarded' => $awarded,
        'coins' => $awarded ? $coins : 0,
        'total_coins' => review_reward_total_for_user($conn, $userId),
    ];
}
