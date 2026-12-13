<?php

namespace App\Livewire\Inventory;

use App\Enums\MovementType;
use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Movimientos de inventario')]
class Movements extends Component
{
    use HasFlashMessages, WithPagination;

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $warehouse = '';

    public bool $showForm = false;

    /** Cambia para reiniciar el buscador de productos al abrir el formulario. */
    public int $pickerKey = 0;

    // Formulario
    public ?string $productId = null;

    public ?string $warehouseId = null;

    public string $movementType = 'entrada';

    public ?int $quantity = null;

    public ?string $unitCost = null;

    public ?string $notes = null;

    public function mount(): void
    {
        $this->authorize('inventario.ver');

        // Si llega desde el kardex con ?productId=, abre el formulario con ese producto.
        $this->warehouseId = (string) auth()->user()->defaultWarehouse()->id;

        if ($id = request()->integer('productId')) {
            $this->productId = (string) $id;
            $this->warehouseId = request('warehouseId') ? (string) request()->integer('warehouseId') : $this->warehouseId;
            $this->showForm = true;
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['type', 'search', 'warehouse'])) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->authorize('inventario.gestionar');
        $this->resetValidation();
        $this->reset(['productId', 'movementType', 'quantity', 'unitCost', 'notes']);
        $this->warehouseId = $this->warehouse && auth()->user()->canUseWarehouse((int) $this->warehouse) ? $this->warehouse : (string) auth()->user()->defaultWarehouse()->id;
        $this->pickerKey++;
        $this->showForm = true;
    }

    public function save(InventoryService $inventory): void
    {
        $this->authorize('inventario.gestionar');
        $this->validate([
            'productId' => ['required', 'exists:products,id'],
            'warehouseId' => ['required', 'exists:warehouses,id'],
            'movementType' => ['required', Rule::in(array_map(fn ($t) => $t->value, MovementType::manual()))],
            'quantity' => ['required', 'integer', $this->movementType === 'ajuste' ? 'min:0' : 'min:1'],
            'unitCost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], attributes: ['productId' => 'producto', 'quantity' => 'cantidad', 'warehouseId' => 'almacén']);

        $product = Product::findOrFail($this->productId);
        $warehouse = Warehouse::findOrFail($this->warehouseId);
        $user = auth()->user();

        if (! auth()->user()->canUseWarehouse($warehouse)) {
            $this->failure("No tienes acceso al almacén {$warehouse->label()}.");

            return;
        }

        $ok = $this->attempt(fn () => match ($this->movementType) {
            'entrada' => $inventory->entry($product, $this->quantity, $this->unitCost !== null && $this->unitCost !== '' ? (float) $this->unitCost : null, $this->notes, $user, $warehouse),
            'salida' => $inventory->exit($product, $this->quantity, $this->notes, $user, $warehouse),
            'ajuste' => $inventory->adjustTo($product, $this->quantity, $this->notes, $user, $warehouse),
            default => abort(422),
        }, "Movimiento registrado en {$warehouse->code}. Nuevo stock de {$product->sku} ahí: ");

        if ($ok) {
            $this->flashSuccess .= $inventory->stockOf($product, $warehouse);
            $this->showForm = false;
        }
    }

    public function render()
    {
        $movements = StockMovement::query()
            ->when(($ids = auth()->user()->allowedWarehouseIds()) !== null, fn ($q) => $q->whereIn('warehouse_id', $ids))
            ->with(['product', 'user', 'warehouse'])
            ->when($this->type, fn ($q) => $q->where('type', $this->type))
            ->when($this->warehouse, fn ($q) => $q->where('warehouse_id', $this->warehouse))
            ->when($this->search, fn ($q) => $q->whereHas('product', fn ($p) => $p->withTrashed()->search($this->search)))
            ->latest('id')
            ->paginate(15);

        return view('livewire.inventory.movements', [
            'movements' => $movements,
            'selected' => $this->productId ? Product::find($this->productId) : null,
            'selectedStock' => $this->productId && $this->warehouseId ? app(InventoryService::class)->stockOf(Product::findOrFail($this->productId), Warehouse::findOrFail($this->warehouseId)) : null,
            'warehouses' => Warehouse::active()->orderBy('code')->get(),
            'myWarehouses' => Warehouse::active()->availableTo(auth()->user())->orderBy('code')->get(),
        ]);
    }
}
