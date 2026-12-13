<?php

namespace App\Livewire\Purchases;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\PurchaseService;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * @property-read array<string, mixed> $totals
 */
#[Layout('components.layouts.app')]
class Form extends Component
{
    use HasFlashMessages;

    public ?PurchaseOrder $order = null;

    public ?string $supplier_id = null;

    public ?string $warehouse_id = null;

    public ?string $expected_at = null;

    public ?string $notes = null;

    /** @var array<int, array{uid:string, product_id:string|null, quantity:int|string, unit_cost:string}> */
    public array $items = [];

    public function mount(?PurchaseOrder $order = null): void
    {
        $this->authorize('compras.gestionar');

        if ($order?->exists) {
            if (! $order->isDraft()) {
                $this->redirectRoute('purchases.show', $order, navigate: true);

                return;
            }

            $this->order = $order;
            $this->supplier_id = (string) $order->supplier_id;
            $this->warehouse_id = (string) ($order->warehouse_id ?? Warehouse::default()->id);
            $this->expected_at = $order->expected_at?->toDateString();
            $this->notes = $order->notes;
            $this->items = $order->items->map(fn ($i) => [
                'uid' => Str::random(8),
                'product_id' => (string) $i->product_id,
                'quantity' => $i->quantity,
                'unit_cost' => (string) $i->unit_cost,
            ])->all();
        }

        $this->warehouse_id ??= (string) auth()->user()->defaultWarehouse()->id;

        if ($this->order) {
            return;
        }

        if (request()->boolean('sugerida')) {
            $this->fillSuggested();
        } else {
            $this->addItem();
        }
    }

    public function addItem(): void
    {
        $this->items[] = ['uid' => Str::random(8), 'product_id' => null, 'quantity' => 1, 'unit_cost' => ''];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);

        if ($this->items === []) {
            $this->addItem();
        }
    }

    /** Agrega los productos en o bajo su mínimo con la cantidad para llegar al doble del mínimo. */
    public function fillSuggested(): void
    {
        $this->authorize('compras.gestionar');
        $existing = collect($this->items)->pluck('product_id')->filter()->all();
        $suggested = collect(app(PurchaseService::class)->suggestedItems())
            ->reject(fn ($i) => in_array($i['product_id'], $existing, true))
            ->map(fn ($i) => $i + ['uid' => Str::random(8)]);

        $this->items = collect($this->items)->filter(fn ($i) => ! empty($i['product_id']))
            ->concat($suggested)->values()->all();

        if ($this->items === []) {
            $this->addItem();
            $this->failure('No hay productos con stock bajo.');
        } else {
            $this->success($suggested->count().' productos con stock bajo agregados.');
        }
    }

    public function updatedSupplierId(): void
    {
        if ($supplier = Supplier::find($this->supplier_id)) {
            $this->expected_at = now()->addDays($supplier->lead_time_days)->toDateString();
        }
    }

    public function updatedItems($value, string $key): void
    {
        if (str_ends_with($key, '.product_id')) {
            $index = (int) explode('.', $key)[0];
            $product = Product::find($value);
            $this->items[$index]['unit_cost'] = $product instanceof Product ? (string) $product->cost : '';
        }
    }

    #[Computed]
    public function totals(): array
    {
        $products = Product::whereIn('id', collect($this->items)->pluck('product_id')->filter())->get()->keyBy('id');
        $subtotal = 0;
        $tax = 0;
        $lines = [];

        foreach ($this->items as $i => $item) {
            $line = round((int) $item['quantity'] * (float) $item['unit_cost'], 2);
            $lines[$i] = $line;
            $subtotal += $line;
            $product = $products->get((int) $item['product_id']);
            $tax += round($line * (float) ($product instanceof Product ? $product->tax_rate : 0), 2);
        }

        return ['lines' => $lines, 'subtotal' => $subtotal, 'tax' => $tax, 'total' => $subtotal + $tax];
    }

    public function save(bool $place = false): void
    {
        $this->authorize('compras.gestionar');
        $this->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'expected_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ], [
            'items.*.product_id.required' => 'Elige un producto.',
            'items.*.product_id.distinct' => 'Producto repetido.',
        ], ['supplier_id' => 'proveedor', 'items.*.quantity' => 'cantidad', 'items.*.unit_cost' => 'costo']);

        $service = app(PurchaseService::class);
        $order = null;

        $ok = $this->attempt(function () use ($service, $place, &$order) {
            auth()->user()->ensureWarehouse((int) $this->warehouse_id);
            $order = $service->saveDraft($this->order, [
                'supplier_id' => (int) $this->supplier_id,
                'warehouse_id' => (int) $this->warehouse_id,
                'expected_at' => $this->expected_at ?: null,
                'notes' => $this->notes,
            ], $this->items, auth()->user());

            $this->order = $order;

            if ($place) {
                $service->place($order, auth()->user());
            }
        });

        if ($ok) {
            session()->flash('purchase.success', $place ? 'Orden enviada al proveedor.' : 'Borrador guardado.');
            $this->redirectRoute('purchases.show', $order, navigate: true);
        }
    }

    public function render()
    {
        return view('livewire.purchases.form', [
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name', 'lead_time_days']),
            'warehouses' => Warehouse::active()->availableTo(auth()->user())->orderBy('code')->get(),
        ])->title($this->order ? 'Editar '.$this->order->displayFolio() : 'Nueva orden de compra');
    }
}
