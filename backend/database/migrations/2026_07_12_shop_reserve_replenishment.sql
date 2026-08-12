ALTER TABLE ShopTransactions
    MODIFY Type ENUM('income', 'fee', 'withdraw', 'refund', 'reserve') NOT NULL;
