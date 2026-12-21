<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Application settings: the defaults below, overridden by the rows of the
 * settings table. Loaded once per request.
 */
class Settings
{
    public const DEFAULTS = [
        'company.name' => null,
        'company.address' => null,
        'company.city' => null,
        'company.phone' => null,
        'company.email' => null,
        'company.website' => null,
        'company.ice' => null,
        'company.tax_id' => null, // IF
        'company.trade_register' => null, // RC
        'company.bank_name' => null,
        'company.rib' => null,
        'company.logo' => null, // path on the "local" disk

        'finance.currencies' => ['MAD', 'EUR', 'USD'],
        'finance.default_currency' => 'MAD',
        'finance.tax_rates' => [0, 7, 10, 14, 20], // Moroccan VAT rates
        'finance.default_tax_rate' => 20,

        'sales.invoice_due_days' => 30,
        'sales.quotation_validity_days' => 30,
        'sales.delivery_days' => 7,
        'sales.notes' => null,
        'sales.terms' => null,
        'purchases.payment_days' => 30,
        'purchases.notes' => null,
        'purchases.terms' => null,
    ];

    private static ?array $values = null;

    public static function all(): array
    {
        return self::$values ??= array_merge(
            self::DEFAULTS,
            Setting::all()->pluck('value', 'key')->all()
        );
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            foreach ($values as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => $value]);
            }
        });

        self::flush();
    }

    /** Forget the loaded values, so the next read comes from the database. */
    public static function flush(): void
    {
        self::$values = null;
    }

    /** @return array<int,string> */
    public static function currencies(): array
    {
        return self::get('finance.currencies');
    }

    public static function defaultCurrency(): string
    {
        return self::get('finance.default_currency');
    }

    /** @return array<int,int|float> */
    public static function taxRates(): array
    {
        return self::get('finance.tax_rates');
    }

    public static function defaultTaxRate(): int|float
    {
        return self::get('finance.default_tax_rate');
    }

    public static function companyName(): string
    {
        return self::get('company.name') ?: 'Business MS';
    }

    /** Null without a logo. The version changes with the file, so browsers never show an old one. */
    public static function logoUrl(): ?string
    {
        $logo = self::get('company.logo');

        return $logo ? route('company.logo', ['v' => substr(md5($logo), 0, 8)]) : null;
    }
}
