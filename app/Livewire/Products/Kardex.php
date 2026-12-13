<?php

namespace App\Livewire\Products;

use App\Enums\TransferStatus;
use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\TransferItem;
use App\Models\Warehouse;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Kardex extends Component
{
    use HasFlashMessages, WithPagination;

    public Product $product;

    #[Url(except: '')]
    public string $warehouse = '';

    public bool $showStockForm = false;

    public ?int $stockWarehouseId = null;

    public ?string $min_stock = null;

    public ?string $location = null;

    public function mount(): void
    {
        $this->authorize('productos.ver');
    }

    public function updatedWarehouse(): void
    {
        $this->resetPage();
    }

    /** Edita el mínimo y la ubicación del producto en un almacén. */
    public function editStock(int $warehouseId): void
    {
        $this->authorize('productos.gestionar');
        $stock = ProductStock::firstOrNew(['product_id' => $this->product->id, 'warehouse_id' => $warehouseId]);
        $this->stockWarehouseId = $warehouseId;
        $this->min_stock = $stock->min_stock !== null ? (string) $stock->min_stock : null;
        $this->location = $stock->location;
        $this->resetValidation();
        $this->showStockForm = true;
    }

    public function saveStock(): void
    {
        $this->authorize('productos.gestionar');
        $data = $this->validate([
            'stockWarehouseId' => ['required', 'exists:warehouses,id'],
            'min_stock' => ['nullable', 'integer', 'min:0'],
            'location' => ['nullable', 'string', 'max:40'],
        ], attributes: ['min_stock' => 'stock mínimo', 'location' => 'ubicación']);

        if (! auth()->user()->canUseWarehouse((int) $data['stockWarehouseId'])) {
            $this->failure('No tienes acceso a ese almacén.');
            $this->showStockForm = false;

            return;
        }

        ProductStock::updateOrCreate(
            ['product_id' => $this->product->id, 'warehouse_id' => $data['stockWarehouseId']],
            ['min_stock' => $data['min_stock'] === null || $data['min_stock'] === '' ? null : (int) $data['min_stock'], 'location' => $data['location'] ?: null],
        );

        $this->showStockForm = false;
        $this->success('Mínimo y ubicación actualizados.');
    }

    public function render()
    {
        $warehouses = Warehouse::orderByDesc('is_default')->orderBy('code')->get();
        $stocks = $this->product->stocks()->get()->keyBy('warehouse_id');

        $inTransit = TransferItem::query()
            ->join('transfers', 'transfers.id', '=', 'transfer_items.transfer_id')
            ->where('transfers.status', TransferStatus::EnTransito->value)
            ->where('transfer_items.product_id', $this->product->id)
            ->selectRaw('transfers.to_warehouse_id, SUM(transfer_items.quantity) as qty')
            ->groupBy('transfers.to_warehouse_id')
            ->pluck('qty', 'to_warehouse_id');

        return view('livewire.products.kardex', [
            'movements' => $this->product->movements()->with(['user', 'sale', 'warehouse'])
                ->when($this->warehouse, fn ($q) => $q->where('warehouse_id', $this->warehouse))
                ->latest('id')->paginate(15),
            'warehouses' => $warehouses,
            'stocks' => $stocks,
            'inTransit' => $inTransit,
        ])->title('Kardex '.$this->product->sku);
    }
}
