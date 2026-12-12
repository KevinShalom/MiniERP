<?php

namespace App\Livewire;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Modelable;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * Buscador de productos con autocompletado (consulta en servidor, máx. 8 resultados).
 * Se usa con wire:model en el padre: <livewire:product-picker wire:model.live="items.0.product_id" />
 */
/**
 * @property-read Collection<int, Product> $results
 * @property-read Product|null $selected
 */
class ProductPicker extends Component
{
    #[Modelable]
    public ?string $value = null;

    public string $search = '';

    /** 'sale' muestra precio de venta; 'purchase' muestra costo. */
    public string $context = 'sale';

    public bool $invalid = false;

    /** Si se indica, las existencias mostradas son las de ese almacén. */
    #[Reactive]
    public ?string $warehouseId = null;

    #[Computed]
    public function results()
    {
        if (mb_strlen(trim($this->search)) < 1) {
            return Product::active()->with('stocks')->orderByDesc('updated_at')->limit(6)->get();
        }

        return Product::active()->with('stocks')->search(trim($this->search))->orderBy('name')->limit(8)->get();
    }

    #[Computed]
    public function selected(): ?Product
    {
        return $this->value ? Product::with('stocks')->find($this->value) : null;
    }

    /** Existencia a mostrar: del almacén elegido o el total. */
    public function stockFor(Product $product): int
    {
        return $this->warehouseId
            ? (int) $product->stocks->firstWhere('warehouse_id', (int) $this->warehouseId)?->stock
            : $product->stock;
    }

    public function select(int $id): void
    {
        $this->value = (string) $id;
        $this->search = '';
        unset($this->selected);
    }

    public function selectFirst(): void
    {
        if ($first = $this->results->first()) {
            $this->select($first->id);
        }
    }

    public function clear(): void
    {
        $this->value = null;
        unset($this->selected);
    }

    public function render()
    {
        return view('livewire.product-picker');
    }
}
