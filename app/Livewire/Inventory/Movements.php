<?php

namespace App\Livewire\Inventory;

use App\Enums\MovementType;
use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Product;
use App\Models\StockMovement;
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

    public bool $showForm = false;

    /** Cambia para reiniciar el buscador de productos al abrir el formulario. */
    public int $pickerKey = 0;

    // Formulario
    public ?string $productId = null;

    public string $movementType = 'entrada';

    public ?int $quantity = null;

    public ?string $unitCost = null;

    public ?string $notes = null;

    public function mount(): void
    {
        $this->authorize('inventario.gestionar');

        // Si llega desde el kardex con ?productId=, abre el formulario con ese producto.
        if ($id = request()->integer('productId')) {
            $this->productId = (string) $id;
            $this->showForm = true;
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['type', 'search'])) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->authorize('inventario.gestionar');
        $this->resetValidation();
        $this->reset(['productId', 'movementType', 'quantity', 'unitCost', 'notes']);
        $this->pickerKey++;
        $this->showForm = true;
    }

    public function save(InventoryService $inventory): void
    {
        $this->authorize('inventario.gestionar');
        $this->validate([
            'productId' => ['required', 'exists:products,id'],
            'movementType' => ['required', Rule::in(array_map(fn ($t) => $t->value, MovementType::manual()))],
            'quantity' => ['required', 'integer', $this->movementType === 'ajuste' ? 'min:0' : 'min:1'],
            'unitCost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], attributes: ['productId' => 'producto', 'quantity' => 'cantidad']);

        $product = Product::findOrFail($this->productId);
        $user = auth()->user();

        $ok = $this->attempt(fn () => match ($this->movementType) {
            'entrada' => $inventory->entry($product, $this->quantity, $this->unitCost !== null && $this->unitCost !== '' ? (float) $this->unitCost : null, $this->notes, $user),
            'salida' => $inventory->exit($product, $this->quantity, $this->notes, $user),
            'ajuste' => $inventory->adjustTo($product, $this->quantity, $this->notes, $user),
            default => abort(422),
        }, "Movimiento registrado. Nuevo stock de {$product->sku}: ");

        if ($ok) {
            $this->flashSuccess .= $product->fresh()->stock;
            $this->showForm = false;
        }
    }

    public function render()
    {
        $movements = StockMovement::query()
            ->with(['product', 'user'])
            ->when($this->type, fn ($q) => $q->where('type', $this->type))
            ->when($this->search, fn ($q) => $q->whereHas('product', fn ($p) => $p->withTrashed()->search($this->search)))
            ->latest('id')
            ->paginate(15);

        return view('livewire.inventory.movements', [
            'movements' => $movements,
            'selected' => $this->productId ? Product::find($this->productId) : null,
        ]);
    }
}
