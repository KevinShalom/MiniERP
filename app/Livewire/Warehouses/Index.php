<?php

namespace App\Livewire\Warehouses;

use App\Enums\TransferStatus;
use App\Livewire\Concerns\HasFlashMessages;
use App\Models\ProductStock;
use App\Models\Transfer;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Almacenes')]
class Index extends Component
{
    use HasFlashMessages;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public ?string $address = null;

    public bool $is_default = false;

    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorize('inventario.gestionar');
    }

    public function create(): void
    {
        $this->authorize('inventario.gestionar');
        $this->resetValidation();
        $this->reset(['editingId', 'code', 'name', 'address', 'is_default', 'is_active']);
        $this->showForm = true;
    }

    public function edit(Warehouse $warehouse): void
    {
        $this->authorize('inventario.gestionar');
        $this->resetValidation();
        $this->editingId = $warehouse->id;
        $this->fill($warehouse->only(['code', 'name', 'address', 'is_default', 'is_active']));
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('inventario.gestionar');
        $this->code = mb_strtoupper(trim($this->code));

        $data = $this->validate([
            'code' => ['required', 'alpha_dash', 'max:10', Rule::unique('warehouses', 'code')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
        ], attributes: ['code' => 'clave', 'address' => 'dirección']);

        $current = $this->editingId ? Warehouse::findOrFail($this->editingId) : null;

        if ($current?->is_default && ! $data['is_default']) {
            $this->addError('is_default', 'Siempre debe haber un almacén predeterminado: marca otro como predeterminado.');

            return;
        }

        if ($current && ! $data['is_active'] && ProductStock::where('warehouse_id', $current->id)->where('stock', '>', 0)->exists()) {
            $this->addError('is_active', 'No se puede desactivar un almacén con existencias. Traspásalas primero.');

            return;
        }

        DB::transaction(function () use ($data) {
            if ($data['is_default']) {
                Warehouse::where('is_default', true)->update(['is_default' => false]);
                $data['is_active'] = true;
            }

            Warehouse::updateOrCreate(['id' => $this->editingId], $data);
        });

        $this->success($this->editingId ? 'Almacén actualizado.' : 'Almacén creado.');
        $this->showForm = false;
    }

    public function render()
    {
        $summary = ProductStock::query()
            ->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->whereNull('products.deleted_at')
            ->groupBy('product_stocks.warehouse_id')
            ->selectRaw('product_stocks.warehouse_id, SUM(product_stocks.stock) as pieces, SUM(product_stocks.stock * products.cost) as value, SUM(CASE WHEN product_stocks.stock > 0 THEN 1 ELSE 0 END) as skus')
            ->get()->keyBy('warehouse_id');

        $low = ProductStock::query()->low()->selectRaw('product_stocks.warehouse_id, COUNT(*) as c')
            ->groupBy('product_stocks.warehouse_id')->pluck('c', 'warehouse_id');

        $incoming = Transfer::where('status', TransferStatus::EnTransito)->selectRaw('to_warehouse_id, COUNT(*) as c')
            ->groupBy('to_warehouse_id')->pluck('c', 'to_warehouse_id');

        return view('livewire.warehouses.index', [
            'warehouses' => Warehouse::orderByDesc('is_default')->orderBy('code')->get(),
            'summary' => $summary,
            'low' => $low,
            'incoming' => $incoming,
        ]);
    }
}
