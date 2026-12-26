<?php

namespace App\Models\MasterData;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Product extends Model
{
    use HasFactory;

    protected $table = 'products';

    public const TYPES = [
        'stockable' => 'Stockable product',
        'consumable' => 'Consumable',
        'service' => 'Service',
    ];

    /** Ready-made lists shown above the products table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'low_stock' => ['label' => 'Low stock', 'icon' => 'bi-arrow-down-circle', 'color' => 'warning text-dark'],
        'out_of_stock' => ['label' => 'Out of stock', 'icon' => 'bi-x-octagon', 'color' => 'danger'],
        'at_a_loss' => ['label' => 'Sold at a loss', 'icon' => 'bi-graph-down-arrow', 'color' => 'danger'],
        'no_price' => ['label' => 'No sale price', 'icon' => 'bi-tag', 'color' => 'secondary'],
    ];

    /** Ready-made lists shown above the stock table (see scopeQuick). */
    public const STOCK_QUERIES = [
        'in_stock' => ['label' => 'In stock', 'icon' => 'bi-check2-circle', 'color' => 'success'],
        'low_stock' => self::QUICK_QUERIES['low_stock'],
        'out_of_stock' => self::QUICK_QUERIES['out_of_stock'],
        'over_max' => ['label' => 'Over the maximum', 'icon' => 'bi-arrow-up-circle', 'color' => 'primary'],
    ];

    /** SQL of the total stock of a product, all warehouses together. */
    public const STOCK_SQL = '(SELECT COALESCE(SUM(ws.quantity), 0) FROM warehouse_stocks ws WHERE ws.product_id = products.id)';

    protected $fillable = [
        'code', 'bar_code', 'type', 'name', 'description', 'brand',
        'category_id', 'unit_id',
        'purchase_price', 'sale_price', 'tax_rate',
        'track_stock', 'reorder_level', 'max_stock',
        'preferred_supplier_id', 'weight', 'notes', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'track_stock' => 'boolean',
        'reorder_level' => 'integer',
        'max_stock' => 'integer',
        'purchase_price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'weight' => 'decimal:3',
    ];

    protected static function booted(): void
    {
        // Auto-assign a code (PRD-00001) when none was typed in
        static::created(function (Product $product) {
            if (blank($product->code)) {
                $product->code = sprintf('PRD-%05d', $product->id);
                $product->saveQuietly();
            }
        });

        // Services never carry stock
        static::saving(function (Product $product) {
            if ($product->type === 'service') {
                $product->track_stock = false;
            }
        });
    }

    /* ---------------- Relations ---------------- */

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'unit_id');
    }

    public function preferredSupplier()
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }

    public function warehouseStocks()
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    /* ---------------- Scopes ---------------- */

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $like = '%' . $term . '%';
            $q->where('name', 'like', $like)
                ->orWhere('code', 'like', $like)
                ->orWhere('bar_code', 'like', $like)
                ->orWhere('brand', 'like', $like);
        });
    }

    /** Keep only the products of one of the QUICK_QUERIES or STOCK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        return match ($key) {
            // Same rules as stockStatus()
            'low_stock' => $query->where('track_stock', true)->where('reorder_level', '>', 0)
                ->whereRaw(self::STOCK_SQL . ' > 0 AND ' . self::STOCK_SQL . ' <= products.reorder_level'),
            'out_of_stock' => $query->where('track_stock', true)->whereRaw(self::STOCK_SQL . ' <= 0'),
            'in_stock' => $query->where('track_stock', true)->whereRaw(self::STOCK_SQL . ' > 0'),
            'over_max' => $query->where('track_stock', true)->where('max_stock', '>', 0)
                ->whereRaw(self::STOCK_SQL . ' > products.max_stock'),
            'at_a_loss' => $query->where('sale_price', '>', 0)->whereColumn('sale_price', '<', 'purchase_price'),
            'no_price' => $query->where('sale_price', '<=', 0),
            default => $query,
        };
    }

    /* ---------------- Helpers ---------------- */

    public function getCurrentStockAttribute(): float
    {
        return (float) $this->warehouseStocks()->sum('quantity');
    }

    /**
     * Whether a document line moves stock: it needs a product, and services and
     * other products without stock tracking never enter or leave a warehouse.
     */
    public static function lineMovesStock(Model $line): bool
    {
        return $line->product_id && ($line->product->track_stock ?? true);
    }

    /** Extra columns when choosing one in a form (partials.picker). */
    public function pickerDetails(): array
    {
        return [
            'Code' => $this->code,
            'Barcode' => $this->bar_code,
            'Category' => $this->category?->name,
            'Sale price' => number_format((float) $this->sale_price, 2, '.', ' '),
        ];
    }

    /** Short unit label for documents (abbreviation, else name). */
    public function getUnitLabelAttribute(): ?string
    {
        return $this->unit?->abbreviation ?: $this->unit?->name;
    }

    /** Sale price including VAT. */
    public function getSalePriceTtcAttribute(): float
    {
        return round((float) $this->sale_price * (1 + (float) $this->tax_rate / 100), 2);
    }

    /** Gross margin in % of the sale price (null when no sale price). */
    public function getMarginPercentAttribute(): ?float
    {
        $sale = (float) $this->sale_price;

        return $sale > 0 ? round(($sale - (float) $this->purchase_price) / $sale * 100, 1) : null;
    }

    /** ok | low | out | none (stock not tracked) for a given stock level. */
    public function stockStatus(float $stock): string
    {
        if (! $this->track_stock) {
            return 'none';
        }
        if ($stock <= 0) {
            return 'out';
        }

        return $this->reorder_level > 0 && $stock <= $this->reorder_level ? 'low' : 'ok';
    }

    /** True when the product appears in any stock movement or document line. */
    public function isUsed(): bool
    {
        if ($this->stockMovements()->exists() || $this->warehouseStocks()->where('quantity', '!=', 0)->exists()) {
            return true;
        }

        $lineTables = [
            'sales_quote_lines', 'sales_order_lines', 'sales_invoice_lines', 'sales_delivery_lines', 'sales_return_lines',
            'sale_delivery_lines', 'sale_return_lines',
            'purchase_request_lines', 'purchase_quotation_lines', 'purchase_order_lines', 'purchase_receipt_lines', 'purchase_invoice_lines', 'purchase_return_lines', 'purchase_credit_note_lines',
            'transfer_lines',
        ];

        foreach ($lineTables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('product_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
