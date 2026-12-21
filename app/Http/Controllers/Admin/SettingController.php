<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CRM\Prospect;
use App\Models\MasterData\Category;
use App\Models\MasterData\Customer;
use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\Purchases\PurchaseCreditNote;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Purchases\PurchaseQuotation;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\PurchaseRequest;
use App\Models\Purchases\PurchaseReturn;
use App\Models\Sales\SaleDelivery;
use App\Models\Sales\SaleInvoice;
use App\Models\Sales\SaleOrder;
use App\Models\Sales\SaleQuotation;
use App\Models\Sales\SaleReturn;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SettingController extends Controller
{
    public const SECTIONS = [
        'company' => ['label' => 'Company profile', 'icon' => 'bi-building'],
        'finance' => ['label' => 'Currency & VAT', 'icon' => 'bi-cash-coin'],
        'documents' => ['label' => 'Sales & purchase defaults', 'icon' => 'bi-file-earmark-text'],
    ];

    /** Everything that stores a currency code. */
    private const CURRENCY_MODELS = [
        Customer::class, Supplier::class, Prospect::class,
        SaleQuotation::class, SaleOrder::class, SaleDelivery::class, SaleInvoice::class, SaleReturn::class,
        PurchaseRequest::class, PurchaseQuotation::class, PurchaseOrder::class, PurchaseReceipt::class,
        PurchaseInvoice::class, PurchaseReturn::class, PurchaseCreditNote::class,
    ];

    public function index(string $section = 'company')
    {
        return view('admin.settings.index', [
            'section' => $section,
            'sections' => self::SECTIONS,
            'settings' => Settings::all(),
        ]);
    }

    public function update(Request $request, string $section)
    {
        match ($section) {
            'company' => $this->updateCompany($request),
            'finance' => $this->updateFinance($request),
            'documents' => $this->updateDocuments($request),
        };

        return redirect()->route('admin.settings.index', $section)->with('success', 'Settings saved.');
    }

    /** The logo is kept outside the public folder, so it works without "artisan storage:link". */
    public function logo()
    {
        $logo = Settings::get('company.logo');
        abort_unless($logo && Storage::disk('local')->exists($logo), 404);

        return Storage::disk('local')->response($logo, null, ['Cache-Control' => 'private, max-age=604800']);
    }

    private function updateCompany(Request $request): void
    {
        // Often typed or pasted with spaces
        $request->merge([
            'ice' => preg_replace('/\s+/', '', (string) $request->input('ice')) ?: null,
            'rib' => preg_replace('/\s+/', '', (string) $request->input('rib')) ?: null,
        ]);

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|string|max:255',
            'ice' => 'nullable|digits:15',
            'tax_id' => 'nullable|string|max:30',
            'trade_register' => 'nullable|string|max:50',
            'bank_name' => 'nullable|string|max:100',
            'rib' => 'nullable|digits:24',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
        ], [
            'ice.digits' => 'The ICE must be exactly 15 digits.',
            'rib.digits' => 'The RIB must be exactly 24 digits.',
        ]);

        unset($data['logo']);
        $oldLogo = Settings::get('company.logo');

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('company', 'local');
            if (! $path) {
                throw ValidationException::withMessages(['logo' => 'The logo could not be saved.']);
            }
            $data['logo'] = $path;
        } elseif ($request->boolean('remove_logo')) {
            $data['logo'] = null;
        }

        Settings::save(collect($data)->mapWithKeys(fn($value, $key) => ["company.$key" => $value])->all());

        if ($oldLogo && array_key_exists('logo', $data)) {
            Storage::disk('local')->delete($oldLogo);
        }
    }

    /** The default is sent as the key of the chosen row, so a row added just now can be the default. */
    private function updateFinance(Request $request): void
    {
        $request->merge([
            'currencies' => array_map(
                fn($code) => is_string($code) ? strtoupper(trim($code)) : $code,
                (array) $request->input('currencies')
            ),
        ]);

        $data = $request->validate([
            'currencies' => 'required|array|min:1|max:20',
            'currencies.*' => ['required', 'string', 'regex:/^[A-Z]{3}$/', 'distinct'],
            'default_currency' => 'required|integer',
            'tax_rates' => 'required|array|min:1|max:20',
            'tax_rates.*' => 'required|numeric|between:0,100|decimal:0,2|distinct',
            'default_tax_rate' => 'required|integer',
        ], [
            'currencies.*.regex' => 'A currency is a 3-letter code, for example MAD.',
            'currencies.*.distinct' => 'The same currency is listed twice.',
            'tax_rates.*.distinct' => 'The same VAT rate is listed twice.',
        ], [
            'currencies.*' => 'currency',
            'tax_rates.*' => 'VAT rate',
        ]);

        $currencies = $data['currencies'];
        $rates = array_map(fn($rate) => (float) $rate, $data['tax_rates']);
        $errors = [];

        if (! isset($currencies[$data['default_currency']])) {
            $errors['default_currency'] = 'Choose the default currency.';
        }
        if (! isset($rates[$data['default_tax_rate']])) {
            $errors['default_tax_rate'] = 'Choose the default VAT rate.';
        }

        // Editing a record whose value left the list would silently change it, so used values stay
        foreach (array_diff(Settings::currencies(), $currencies) as $removed) {
            if ($this->currencyInUse($removed)) {
                $errors['currencies'][] = "$removed cannot be removed: customers, suppliers or documents use it.";
            }
        }
        foreach (Settings::taxRates() as $rate) {
            if (! in_array((float) $rate, $rates, true) && $this->taxRateInUse($rate)) {
                $errors['tax_rates'][] = "$rate % cannot be removed: products or categories use it.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $defaultRate = $rates[$data['default_tax_rate']];
        sort($rates);

        Settings::save([
            'finance.currencies' => array_values($currencies),
            'finance.default_currency' => $currencies[$data['default_currency']],
            'finance.tax_rates' => $rates,
            'finance.default_tax_rate' => $defaultRate,
        ]);
    }

    private function updateDocuments(Request $request): void
    {
        $data = $request->validate([
            'invoice_due_days' => 'required|integer|between:0,365',
            'quotation_validity_days' => 'required|integer|between:0,365',
            'delivery_days' => 'required|integer|between:0,365',
            'sales_notes' => 'nullable|string|max:2000',
            'sales_terms' => 'nullable|string|max:5000',
            'payment_days' => 'required|integer|between:0,365',
            'purchase_notes' => 'nullable|string|max:2000',
            'purchase_terms' => 'nullable|string|max:5000',
        ]);

        Settings::save([
            'sales.invoice_due_days' => (int) $data['invoice_due_days'],
            'sales.quotation_validity_days' => (int) $data['quotation_validity_days'],
            'sales.delivery_days' => (int) $data['delivery_days'],
            'sales.notes' => $data['sales_notes'] ?? null,
            'sales.terms' => $data['sales_terms'] ?? null,
            'purchases.payment_days' => (int) $data['payment_days'],
            'purchases.notes' => $data['purchase_notes'] ?? null,
            'purchases.terms' => $data['purchase_terms'] ?? null,
        ]);
    }

    private function currencyInUse(string $currency): bool
    {
        foreach (self::CURRENCY_MODELS as $model) {
            if (DB::table((new $model)->getTable())->where('currency', $currency)->exists()) {
                return true;
            }
        }

        return false;
    }

    private function taxRateInUse(int|float $rate): bool
    {
        return DB::table((new Product)->getTable())->where('tax_rate', $rate)->exists()
            || DB::table((new Category)->getTable())->where('default_tax_rate', $rate)->exists();
    }
}
