<?php

namespace App\Livewire\Sales;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\PriceResolver;
use App\Services\SaleService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * @property-read Collection<int, Product> $products
 * @property-read array<string, mixed> $totals
 */
#[Layout('components.layouts.app')]
class Form extends Component
{
    use HasFlashMessages;

    public ?Sale $sale = null;

    public ?string $customer_id = null;

    public ?string $warehouse_id = null;

    public string $issued_at = '';

    public string $payment_method = 'PUE';

    public string $payment_form = '01';

    public ?string $notes = null;

    /** @var array<int, array{product_id: string|null, quantity: int|string, unit_price: string}> */
    public array $items = [];

    public function mount(?Sale $sale = null): void
    {
        $this->authorize('ventas.gestionar');

        if ($sale?->exists) {
            if (! $sale->isDraft()) {
                $this->redirectRoute('sales.show', $sale, navigate: true);

                return;
            }

            $this->sale = $sale;
            $this->customer_id = (string) $sale->customer_id;
            $this->warehouse_id = (string) ($sale->warehouse_id ?? Warehouse::default()->id);
            $this->issued_at = $sale->issued_at->toDateString();
            $this->payment_method = $sale->payment_method;
            $this->payment_form = $sale->payment_form;
            $this->notes = $sale->notes;
            $this->items = $sale->items->map(fn ($i) => [
                'uid' => Str::random(8),
                'product_id' => (string) $i->product_id,
                'quantity' => $i->quantity,
                'unit_price' => (string) $i->unit_price,
                'discount_percent' => (string) (float) $i->discount_percent,
                'manual' => $i->list_price !== null && (float) $i->unit_price !== (float) $i->list_price,
                'source' => null,
            ])->all();
            $this->repriceAll();
        } else {
            $this->issued_at = now()->toDateString();
            $this->warehouse_id = (string) auth()->user()->defaultWarehouse()->id;
            $this->addItem();
        }
    }

    public function addItem(): void
    {
        $this->items[] = ['uid' => Str::random(8), 'product_id' => null, 'quantity' => 1, 'unit_price' => '', 'discount_percent' => '0', 'manual' => false, 'source' => null];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);

        if ($this->items === []) {
            $this->addItem();
        }
    }

    public function updatedCustomerId(): void
    {
        // Contado -> PUE/efectivo; crédito -> PPD/por definir (regla del SAT).
        $customer = Customer::find($this->customer_id);

        if ($customer) {
            $this->payment_method = $customer->credit_days > 0 ? 'PPD' : 'PUE';
            $this->payment_form = $customer->credit_days > 0 ? '99' : '01';
        }

        // Cada cliente puede tener su lista de precios: se vuelven a calcular las líneas.
        $this->repriceAll();
    }

    /** Precio de la línea según la lista del cliente y la cantidad (mayoreo). */
    private function reprice(int $index): void
    {
        $item = $this->items[$index] ?? null;
        $product = $item ? $this->products->firstWhere('id', (int) $item['product_id']) : null;

        if (! $product) {
            $this->items[$index]['source'] = null;

            return;
        }

        $resolved = app(PriceResolver::class)->resolve($product, Customer::with('priceList')->find($this->customer_id), max(1, (int) $item['quantity']));
        $this->items[$index]['source'] = $resolved['source'];

        if (! ($item['manual'] ?? false) || ! auth()->user()->can('precios.gestionar')) {
            $this->items[$index]['unit_price'] = number_format($resolved['price'], 2, '.', '');
            $this->items[$index]['manual'] = false;
        }
    }

    private function repriceAll(): void
    {
        foreach (array_keys($this->items) as $index) {
            $this->reprice($index);
        }
    }

    public function updatedPaymentMethod(): void
    {
        if ($this->payment_method === 'PPD') {
            $this->payment_form = '99';
        } elseif ($this->payment_form === '99') {
            $this->payment_form = '01';
        }
    }

    public function updatedItems($value, string $key): void
    {
        $index = (int) explode('.', $key)[0];

        // Al elegir producto o cambiar la cantidad, propone el precio de la lista del cliente.
        if (str_ends_with($key, '.product_id')) {
            $this->items[$index]['manual'] = false;
            $this->reprice($index);
        } elseif (str_ends_with($key, '.quantity')) {
            $this->reprice($index);
        } elseif (str_ends_with($key, '.unit_price')) {
            $this->items[$index]['manual'] = true;
        }
    }

    #[Computed]
    public function products()
    {
        return Product::active()->with('stocks')->orderBy('name')->get(['id', 'sku', 'name', 'price', 'tax_rate', 'stock']);
    }

    #[Computed]
    public function totals(): array
    {
        $subtotal = 0;
        $tax = 0;
        $discount = 0;
        $lines = [];

        foreach ($this->items as $i => $item) {
            $product = $this->products->firstWhere('id', (int) $item['product_id']);
            $gross = round((int) $item['quantity'] * (float) $item['unit_price'], 2);
            $lineDiscount = round($gross * min(100, max(0, (float) ($item['discount_percent'] ?? 0))) / 100, 2);
            $line = round($gross - $lineDiscount, 2);
            $lineTax = $product ? round($line * (float) $product->tax_rate, 2) : 0;
            $discount += $lineDiscount;
            $ws = $product?->stocks->firstWhere('warehouse_id', (int) $this->warehouse_id);
            $available = $ws instanceof ProductStock ? $ws->stock : 0;
            $lines[$i] = [
                'subtotal' => $line,
                'stock' => $available,
                'short' => $product && (int) $item['quantity'] > $available,
            ];
            $subtotal += $line;
            $tax += $lineTax;
        }

        return ['lines' => $lines, 'gross' => $subtotal + $discount, 'discount' => $discount, 'subtotal' => $subtotal, 'tax' => $tax, 'total' => $subtotal + $tax];
    }

    public function save(bool $confirm = false): void
    {
        $this->authorize('ventas.gestionar');
        $service = app(SaleService::class);

        $this->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'issued_at' => ['required', 'date'],
            'payment_method' => ['required', Rule::in(array_keys(config('sat.metodos_pago')))],
            'payment_form' => ['required', Rule::in(array_keys(config('sat.formas_pago')))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'gt:0'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:'.(auth()->user()->can('precios.gestionar') ? 100 : PriceResolver::maxDiscount())],
        ], [
            'items.*.product_id.required' => 'Elige un producto.',
            'items.*.product_id.distinct' => 'Producto repetido: ajusta la cantidad en una sola línea.',
        ], [
            'customer_id' => 'cliente',
            'items.*.quantity' => 'cantidad',
            'items.*.unit_price' => 'precio',
            'items.*.discount_percent' => 'descuento',
        ]);

        $sale = null;

        $ok = $this->attempt(function () use ($service, $confirm, &$sale) {
            auth()->user()->ensureWarehouse((int) $this->warehouse_id);
            $sale = $service->saveDraft($this->sale, [
                'customer_id' => (int) $this->customer_id,
                'warehouse_id' => (int) $this->warehouse_id,
                'issued_at' => $this->issued_at,
                'payment_method' => $this->payment_method,
                'payment_form' => $this->payment_form,
                'notes' => $this->notes,
            ], $this->items, auth()->user());

            $this->sale = $sale;

            if ($confirm) {
                $service->confirm($sale, auth()->user());
            }
        });

        if ($ok) {
            session()->flash('sale.success', $confirm ? 'Venta confirmada: se descontó el inventario.' : 'Borrador guardado.');
            $this->redirectRoute('sales.show', $sale, navigate: true);
        }
    }

    public function render()
    {
        return view('livewire.sales.form', [
            'customers' => Customer::orderBy('name')->get(['id', 'name', 'rfc', 'credit_days']),
            'warehouses' => Warehouse::active()->availableTo(auth()->user())->orderBy('code')->get(),
        ])->title($this->sale ? 'Editar '.$this->sale->displayFolio() : 'Nueva venta');
    }
}
