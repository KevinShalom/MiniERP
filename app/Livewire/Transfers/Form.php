<?php

namespace App\Livewire\Transfers;

use App\Enums\TransferStatus;
use App\Livewire\Concerns\HasFlashMessages;
use App\Models\ProductStock;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Services\TransferService;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * @property-read array<int, int> $originStock
 */
#[Layout('components.layouts.app')]
class Form extends Component
{
    use HasFlashMessages;

    public ?Transfer $transfer = null;

    public ?string $from_warehouse_id = null;

    public ?string $to_warehouse_id = null;

    public ?string $notes = null;

    /** @var array<int, array{uid:string, product_id:string|null, quantity:int|string}> */
    public array $items = [];

    public function mount(?Transfer $transfer = null): void
    {
        $this->authorize('inventario.gestionar');

        if ($transfer?->exists) {
            if ($transfer->status !== TransferStatus::Borrador) {
                $this->redirectRoute('transfers.show', $transfer, navigate: true);

                return;
            }

            $this->transfer = $transfer;
            $this->from_warehouse_id = (string) $transfer->from_warehouse_id;
            $this->to_warehouse_id = (string) $transfer->to_warehouse_id;
            $this->notes = $transfer->notes;
            $this->items = $transfer->items->map(fn ($i) => ['uid' => Str::random(8), 'product_id' => (string) $i->product_id, 'quantity' => $i->quantity])->all();
        } else {
            $this->from_warehouse_id = (string) auth()->user()->defaultWarehouse()->id;
            $this->to_warehouse_id = request('to') ? (string) request('to') : null;
            $this->addItem();
        }
    }

    public function addItem(): void
    {
        $this->items[] = ['uid' => Str::random(8), 'product_id' => null, 'quantity' => 1];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);

        if ($this->items === []) {
            $this->addItem();
        }
    }

    /** Llena el traspaso con lo que el destino tiene en o bajo su mínimo, hasta el doble del mínimo (si el origen alcanza). */
    public function fillLowStock(): void
    {
        $this->authorize('inventario.gestionar');

        if (! $this->to_warehouse_id || ! $this->from_warehouse_id) {
            $this->failure('Elige primero el almacén de origen y el de destino.');

            return;
        }

        $origin = ProductStock::where('warehouse_id', $this->from_warehouse_id)->pluck('stock', 'product_id');
        $rows = ProductStock::query()->low()->with('product')->where('product_stocks.warehouse_id', $this->to_warehouse_id)->get()
            ->map(fn (ProductStock $s) => [
                'uid' => Str::random(8),
                'product_id' => (string) $s->product_id,
                'quantity' => min($s->effectiveMin() * 2 - $s->stock, (int) ($origin[$s->product_id] ?? 0)),
            ])->filter(fn ($r) => $r['quantity'] > 0)->values();

        if ($rows->isEmpty()) {
            $this->failure('El destino no tiene productos en stock bajo que el origen pueda surtir.');

            return;
        }

        $this->items = collect($this->items)->filter(fn ($i) => ! empty($i['product_id']))->concat($rows)->values()->all();
        $this->success($rows->count().' productos agregados para reabastecer el destino.');
    }

    #[Computed]
    public function originStock(): array
    {
        return $this->from_warehouse_id
            ? ProductStock::where('warehouse_id', $this->from_warehouse_id)->pluck('stock', 'product_id')->map(fn ($v) => (int) $v)->all()
            : [];
    }

    public function save(bool $send = false): void
    {
        $this->authorize('inventario.gestionar');

        $this->validate([
            'from_warehouse_id' => ['required', 'exists:warehouses,id'],
            'to_warehouse_id' => ['required', 'exists:warehouses,id', 'different:from_warehouse_id'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ], [
            'to_warehouse_id.different' => 'El destino debe ser distinto del origen.',
            'items.*.product_id.required' => 'Elige un producto.',
            'items.*.product_id.distinct' => 'Producto repetido.',
        ], ['from_warehouse_id' => 'origen', 'to_warehouse_id' => 'destino', 'items.*.quantity' => 'cantidad']);

        $service = app(TransferService::class);
        $transfer = null;

        $ok = $this->attempt(function () use ($service, $send, &$transfer) {
            auth()->user()->ensureWarehouse((int) $this->from_warehouse_id);
            $transfer = $service->saveDraft($this->transfer, [
                'from_warehouse_id' => $this->from_warehouse_id,
                'to_warehouse_id' => $this->to_warehouse_id,
                'notes' => $this->notes,
            ], $this->items, auth()->user());
            $this->transfer = $transfer;

            if ($send) {
                $service->send($transfer, auth()->user());
            }
        });

        if ($ok) {
            session()->flash('transfer.success', $send ? 'Traspaso enviado: la mercancía salió del origen.' : 'Borrador guardado.');
            $this->redirectRoute('transfers.show', $transfer, navigate: true);
        }
    }

    public function render()
    {
        return view('livewire.transfers.form', [
            'warehouses' => Warehouse::active()->orderBy('code')->get(),
            'originWarehouses' => Warehouse::active()->availableTo(auth()->user())->orderBy('code')->get(),
        ])->title($this->transfer ? 'Editar '.$this->transfer->displayFolio() : 'Nuevo traspaso');
    }
}
