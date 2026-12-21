<?php

namespace App\Livewire\Pos;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Warehouse;
use App\Services\CashRegisterService;
use App\Services\PriceResolver;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Pantalla de mostrador: buscar o escanear, cobrar y entregar ticket. */
#[Layout('components.layouts.app')]
#[Title('Punto de venta')]
class Terminal extends Component
{
    use HasFlashMessages;

    // Apertura de caja
    public ?string $openWarehouseId = null;

    public string $openingAmount = '500';

    // Venta en curso
    public string $search = '';

    /** @var array<int, int> product_id => piezas */
    public array $cart = [];

    public ?string $customerId = null;

    public string $paymentForm = '01';

    public string $received = '';

    public ?string $reference = null;

    public ?int $lastSaleId = null;

    public bool $showReceipt = false;

    // Movimiento de efectivo
    public bool $showMovement = false;

    public string $movementType = 'retiro';

    public string $movementAmount = '';

    public string $movementReason = '';

    public function mount(CashRegisterService $register): void
    {
        $this->authorize('pos.usar');
        $this->openWarehouseId = (string) auth()->user()->defaultWarehouse()->id;
        $this->customerId = (string) Customer::publicoGeneral()->id;

        if ($session = $register->currentFor(auth()->user())) {
            $this->openWarehouseId = (string) $session->warehouse_id;
        }
    }

    private function session(): ?CashSession
    {
        return app(CashRegisterService::class)->currentFor(auth()->user());
    }

    public function openRegister(CashRegisterService $register): void
    {
        $this->authorize('pos.usar');
        $this->validate([
            'openWarehouseId' => ['required', 'exists:warehouses,id'],
            'openingAmount' => ['required', 'numeric', 'min:0', 'max:100000'],
        ], attributes: ['openWarehouseId' => 'almacén', 'openingAmount' => 'fondo de caja']);

        $this->attempt(
            fn () => $register->open(auth()->user(), Warehouse::findOrFail($this->openWarehouseId), (float) $this->openingAmount),
            'Caja abierta. ¡Buenas ventas!'
        );
    }

    /** Enter en el buscador: si coincide un SKU exacto (o hay un solo resultado) lo agrega. */
    public function scan(): void
    {
        $term = trim($this->search);
        if ($term === '') {
            return;
        }

        $product = Product::active()->where('sku', mb_strtoupper($term))->first();
        $results = $product ? collect([$product]) : $this->results();

        if ($results->count() === 1) {
            $this->add($results->first()->id);
            $this->search = '';
        } elseif ($results->isEmpty()) {
            $this->failure("No se encontró «{$term}».");
        }
    }

    public function add(int $productId): void
    {
        $this->authorize('pos.usar');
        $session = $this->session();
        $product = Product::active()->find($productId);

        if (! $session || ! $product) {
            return;
        }

        $qty = ($this->cart[$productId] ?? 0) + 1;
        $available = $product->stockIn($session->warehouse);

        if ($qty > $available) {
            $this->failure("Solo hay {$available} de {$product->name} en {$session->warehouse->code}.");

            return;
        }

        $this->cart[$productId] = $qty;
        $this->flashError = null;
        $this->showReceipt = false;
    }

    public function setQuantity(int $productId, int|string $qty): void
    {
        $qty = (int) $qty;

        if ($qty <= 0) {
            unset($this->cart[$productId]);

            return;
        }

        $session = $this->session();
        $product = Product::find($productId);
        $available = $session && $product ? $product->stockIn($session->warehouse) : 0;
        $this->cart[$productId] = min($qty, max($available, 1));

        if ($qty > $available) {
            $this->failure("Solo hay {$available} de {$product?->name} en este almacén.");
        }
    }

    public function decrement(int $productId): void
    {
        $this->setQuantity($productId, ($this->cart[$productId] ?? 0) - 1);
    }

    public function clearCart(): void
    {
        $this->reset(['cart', 'received', 'reference']);
        $this->paymentForm = '01';
        $this->customerId = (string) Customer::publicoGeneral()->id;
    }

    /** Montos rápidos para efectivo: exacto y billetes que cubren el total. */
    public function quickAmounts(float $total): array
    {
        if ($total <= 0) {
            return [];
        }

        $amounts = [round($total, 2)];
        foreach ([50, 100, 200, 500, 1000] as $bill) {
            $rounded = ceil($total / $bill) * $bill;
            if ($rounded > $total && ! in_array((float) $rounded, $amounts, true) && count($amounts) < 4) {
                $amounts[] = (float) $rounded;
            }
        }

        return $amounts;
    }

    public function charge(CashRegisterService $register): void
    {
        $this->authorize('pos.usar');
        $session = $this->session();

        if (! $session) {
            $this->failure('Abre la caja para cobrar.');

            return;
        }

        $this->validate([
            'cart' => ['required', 'array', 'min:1'],
            'customerId' => ['required', 'exists:customers,id'],
            'paymentForm' => ['required', Rule::in(array_keys(CashRegisterService::PAYMENT_FORMS))],
            'received' => [$this->paymentForm === '01' ? 'required' : 'nullable', 'nullable', 'numeric', 'min:0'],
            'reference' => ['nullable', 'string', 'max:60'],
        ], ['cart.required' => 'Agrega al menos un producto.', 'received.required' => 'Captura con cuánto paga el cliente.'], ['received' => 'efectivo recibido']);

        $items = collect($this->cart)->map(fn ($qty, $id) => ['product_id' => $id, 'quantity' => $qty])->values()->all();
        $sale = null;

        $ok = $this->attempt(function () use ($register, $session, $items, &$sale) {
            $sale = $register->checkout(
                $session,
                $items,
                $this->paymentForm,
                $this->received !== '' ? (float) $this->received : null,
                Customer::findOrFail($this->customerId),
                auth()->user(),
                reference: $this->reference ?: null,
            );
        });

        if ($ok && $sale) {
            $this->clearCart();
            $this->lastSaleId = $sale->id;
            $this->showReceipt = true;
            $this->flashSuccess = null;
        }
    }

    public function openMovement(string $type): void
    {
        $this->authorize('pos.usar');
        $this->resetValidation();
        $this->movementType = $type === 'entrada' ? 'entrada' : 'retiro';
        $this->movementAmount = '';
        $this->movementReason = '';
        $this->showMovement = true;
    }

    public function saveMovement(CashRegisterService $register): void
    {
        $this->authorize('pos.usar');
        $this->validate([
            'movementType' => ['required', Rule::in(array_keys(CashMovement::TYPES))],
            'movementAmount' => ['required', 'numeric', 'gt:0'],
            'movementReason' => ['required', 'string', 'max:120'],
        ], attributes: ['movementAmount' => 'monto', 'movementReason' => 'motivo']);

        $session = $this->session();
        $ok = $session && $this->attempt(
            fn () => $register->addMovement($session, $this->movementType, (float) $this->movementAmount, $this->movementReason, auth()->user()),
            CashMovement::TYPES[$this->movementType].' registrado.'
        );

        if ($ok) {
            $this->showMovement = false;
        }
    }

    /** @return Collection<int, Product> */
    private function results(): Collection
    {
        return Product::active()->search($this->search)->orderBy('name')->limit(12)->get();
    }

    public function render(CashRegisterService $register)
    {
        $session = $this->session();

        if (! $session) {
            return view('livewire.pos.open', [
                'warehouses' => Warehouse::active()->availableTo(auth()->user())->orderBy('code')->get(),
                'lastClosed' => CashSession::where('user_id', auth()->id())->whereNotNull('closed_at')->latest('closed_at')->first(),
            ]);
        }

        // Sin búsqueda se muestran los más vendidos de este almacén.
        $products = trim($this->search) !== ''
            ? $this->results()
            : Product::active()->whereIn('id', SaleItem::query()
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.warehouse_id', $session->warehouse_id)->where('sales.status', 'confirmada')
                ->groupBy('sale_items.product_id')->orderByRaw('SUM(sale_items.quantity) DESC')->limit(12)
                ->pluck('sale_items.product_id'))->get();

        if ($products->count() < 12 && trim($this->search) === '') {
            $products = $products->merge(Product::active()->whereNotIn('id', $products->pluck('id'))->orderBy('name')->limit(12 - $products->count())->get());
        }

        $products->load('stocks');
        $cartProducts = Product::whereIn('id', array_keys($this->cart))->get()->keyBy('id');
        // El precio sale de la lista del cliente elegido (mayoreo incluido), igual que al cobrar.
        $customer = Customer::with('priceList')->find($this->customerId);
        $resolver = app(PriceResolver::class);
        $lines = collect($this->cart)->filter(fn ($qty, $id) => $cartProducts->has($id))->map(function ($qty, $id) use ($cartProducts, $customer, $resolver) {
            $p = $cartProducts->get($id);
            $price = $resolver->resolve($p, $customer, $qty);
            $subtotal = round($qty * $price['price'], 2);

            return ['product' => $p, 'qty' => $qty, 'unit' => round($price['price'] * (1 + (float) $p->tax_rate), 2), 'special' => $price['price'] < $price['base'], 'source' => $price['source'],
                'subtotal' => $subtotal, 'tax' => round($subtotal * (float) $p->tax_rate, 2)];
        });

        $subtotal = $lines->sum('subtotal');
        $tax = $lines->sum('tax');
        $total = round($subtotal + $tax, 2);

        return view('livewire.pos.terminal', [
            'session' => $session,
            'summary' => $register->summary($session),
            'products' => $products,
            'lines' => $lines,
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => $total,
            'change' => $this->paymentForm === '01' && is_numeric($this->received) ? round((float) $this->received - $total, 2) : null,
            'quick' => $this->quickAmounts($total),
            'customers' => Customer::orderByRaw('rfc = ? DESC', [Customer::RFC_PUBLICO_GENERAL])->orderBy('name')->get(['id', 'name', 'rfc']),
            'lastSale' => $this->lastSaleId ? Sale::find($this->lastSaleId) : null,
        ]);
    }
}
