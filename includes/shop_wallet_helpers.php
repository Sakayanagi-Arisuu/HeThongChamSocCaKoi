<?php
declare(strict_types=1);

if (!function_exists('kcs_shop_guarantee_target')) {
    function kcs_shop_guarantee_target(): float
    {
        return 2000000.0;
    }
}

if (!function_exists('kcs_shop_log_transaction')) {
    function kcs_shop_log_transaction(
        mysqli $conn,
        int $shopId,
        ?int $orderId,
        string $type,
        float $amount,
        string $description
    ): void {
        if (abs($amount) < 0.01) {
            return;
        }

        $stmt = $conn->prepare("
            INSERT INTO ShopTransactions (UserID, OrderID, Type, Amount, Description)
            VALUES (?, ?, ?, ?, ?)
        ");
        if (!$stmt) {
            throw new RuntimeException('Khong the ghi giao dich vi shop.');
        }
        $stmt->bind_param('iisds', $shopId, $orderId, $type, $amount, $description);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('kcs_shop_credit_order_revenue')) {
    function kcs_shop_credit_order_revenue(
        mysqli $conn,
        int $shopId,
        int $orderId,
        float $grossRevenue,
        float $platformFee,
        float $netEarnings,
        string $incomeDescription,
        string $feeDescription
    ): array {
        $grossRevenue = max(0.0, $grossRevenue);
        $platformFee = max(0.0, $platformFee);
        $netEarnings = max(0.0, $netEarnings);

        $stmt = $conn->prepare("
            SELECT AccountBalance, DepositBalance
            FROM Users
            WHERE UserID = ?
            FOR UPDATE
        ");
        if (!$stmt) {
            throw new RuntimeException('Khong the khoa vi shop.');
        }
        $stmt->bind_param('i', $shopId);
        $stmt->execute();
        $wallet = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$wallet) {
            throw new RuntimeException('Khong tim thay vi shop.');
        }

        $accountBalance = (float)($wallet['AccountBalance'] ?? 0);
        $depositBalance = max(0.0, (float)($wallet['DepositBalance'] ?? 0));
        $target = kcs_shop_guarantee_target();
        $outstandingDebt = max(0.0, -$accountBalance);
        $debtClear = min($netEarnings, $outstandingDebt);
        $remainingEarnings = $netEarnings - $debtClear;
        $reserveDeficit = max(0.0, $target - $depositBalance);
        $reserveTopUp = min($remainingEarnings, $reserveDeficit);
        $availableCredit = $remainingEarnings - $reserveTopUp;
        $accountCredit = $debtClear + $availableCredit;

        $update = $conn->prepare("
            UPDATE Users
            SET AccountBalance = AccountBalance + ?,
                DepositBalance = DepositBalance + ?
            WHERE UserID = ?
        ");
        if (!$update) {
            throw new RuntimeException('Khong the cap nhat vi shop.');
        }
        $update->bind_param('ddi', $accountCredit, $reserveTopUp, $shopId);
        $update->execute();
        $update->close();

        kcs_shop_log_transaction($conn, $shopId, $orderId, 'income', $grossRevenue, $incomeDescription);
        kcs_shop_log_transaction($conn, $shopId, $orderId, 'fee', $platformFee, $feeDescription);

        if ($reserveTopUp > 0) {
            kcs_shop_log_transaction(
                $conn,
                $shopId,
                $orderId,
                'reserve',
                $reserveTopUp,
                "Bu quy bao dam tu doanh thu don #{$orderId}"
            );
        }

        return [
            'gross_revenue' => $grossRevenue,
            'platform_fee' => $platformFee,
            'net_earnings' => $netEarnings,
            'available_credit' => $availableCredit,
            'debt_clear' => $debtClear,
            'reserve_top_up' => $reserveTopUp,
            'reserve_deficit_before' => $reserveDeficit,
        ];
    }
}

if (!function_exists('kcs_shop_apply_seller_liability')) {
    function kcs_shop_apply_seller_liability(
        mysqli $conn,
        int $shopId,
        ?int $orderId,
        float $amount,
        string $description
    ): array {
        $amount = max(0.0, $amount);
        if ($amount <= 0) {
            return ['available_debit' => 0.0, 'reserve_debit' => 0.0];
        }

        $stmt = $conn->prepare("
            SELECT AccountBalance, DepositBalance
            FROM Users
            WHERE UserID = ?
            FOR UPDATE
        ");
        if (!$stmt) {
            throw new RuntimeException('Khong the khoa vi shop.');
        }
        $stmt->bind_param('i', $shopId);
        $stmt->execute();
        $wallet = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$wallet) {
            throw new RuntimeException('Khong tim thay vi shop.');
        }

        $available = max(0.0, (float)($wallet['AccountBalance'] ?? 0));
        $reserveAvailable = max(0.0, (float)($wallet['DepositBalance'] ?? 0));
        $availableDebit = min($available, $amount);
        $remainingLiability = $amount - $availableDebit;
        $reserveDebit = min($reserveAvailable, $remainingLiability);
        $uncoveredLiability = $remainingLiability - $reserveDebit;

        $update = $conn->prepare("
            UPDATE Users
            SET AccountBalance = AccountBalance - ? - ?,
                DepositBalance = DepositBalance - ?
            WHERE UserID = ?
        ");
        if (!$update) {
            throw new RuntimeException('Khong the cap nhat phat vi shop.');
        }
        $update->bind_param('dddi', $availableDebit, $uncoveredLiability, $reserveDebit, $shopId);
        $update->execute();
        $update->close();

        $parts = [];
        if ($availableDebit > 0) {
            $parts[] = 'tru so du kha dung ' . number_format($availableDebit, 0, ',', '.') . 'd';
        }
        if ($reserveDebit > 0) {
            $parts[] = 'tru quy bao dam ' . number_format($reserveDebit, 0, ',', '.') . 'd';
        }
        if ($uncoveredLiability > 0) {
            $parts[] = 'ghi cong no ' . number_format($uncoveredLiability, 0, ',', '.') . 'd';
        }
        $detail = $parts ? ' (' . implode(', ', $parts) . ')' : '';
        kcs_shop_log_transaction($conn, $shopId, $orderId, 'fee', $amount, $description . $detail);

        return [
            'available_debit' => $availableDebit,
            'reserve_debit' => $reserveDebit,
            'uncovered_liability' => $uncoveredLiability,
        ];
    }
}
