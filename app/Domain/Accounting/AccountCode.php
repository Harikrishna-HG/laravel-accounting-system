<?php

namespace App\Domain\Accounting;

/**
 * Codes of the system accounts the posting rules use (seeded by the
 * create_double_entry_ledger migration), and how the form values of payment
 * methods and expense categories map onto them.
 */
final class AccountCode
{
    public const CASH = '1110';

    public const BANK = '1130';

    public const WALLETS = '1140';

    public const CARD_QR = '1150';

    public const RECEIVABLE = '1200';

    public const PAYABLE = '2100';

    public const VAT_PAYABLE = '2200';

    public const OTHER_TAX_PAYABLE = '2250';

    public const SALES = '4100';

    public const SALES_RETURNS = '4110';

    public const MISC_EXPENSE = '6190';

    /**
     * Payment method (as the forms submit it) → the account the money moves through.
     */
    private const METHODS = [
        'cash' => self::CASH,
        'bank' => self::BANK,
        'cheque' => self::BANK,
        'mobile' => self::WALLETS,
        'esewa' => self::WALLETS,
        'khalti' => self::WALLETS,
        'card' => self::CARD_QR,
        'qr' => self::CARD_QR,
    ];

    /**
     * Expense category (as the expense form offers it) → expense account.
     */
    private const EXPENSE_CATEGORIES = [
        'office supplies' => '6110',
        'utilities' => '6120',
        'rent' => '6130',
        'salaries' => '6140',
        'transportation' => '6150',
        'marketing' => '6160',
        'maintenance' => '6170',
        'food & beverage' => '6180',
    ];

    /**
     * Unknown or missing methods are treated as cash, which is how every payment
     * without a method was understood before the ledger existed.
     */
    public static function forPaymentMethod(?string $method): string
    {
        return self::METHODS[strtolower(trim((string) $method))] ?? self::CASH;
    }

    public static function forExpenseCategory(?string $category): string
    {
        return self::EXPENSE_CATEGORIES[strtolower(trim((string) $category))] ?? self::MISC_EXPENSE;
    }
}
