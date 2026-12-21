<?php

namespace App\Livewire\PriceLists;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Listas de precios: % general, precios especiales por producto y cantidad, y clientes asignados. */
#[Layout('components.layouts.app')]
#[Title('Listas de precios')]
class Index extends Component
{
    use HasFlashMessages;

    #[Url(as: 'lista')]
    public ?int $listId = null;

    public string $name = '';

    public ?string $description = null;

    public string $discount_percent = '0';

    public bool $is_active = true;

    // Nuevo precio especial
    public ?string $itemProductId = null;

    public string $itemMinQuantity = '1';

    public string $itemPrice = '';

    public ?string $customerToAdd = null;

    public function mount(): void
    {
        $this->authorize('precios.gestionar');
        $this->select($this->listId ?? (int) PriceList::orderBy('name')->value('id'));
    }

    public function select(int $listId): void
    {
        $list = PriceList::find($listId);
        $this->resetValidation();

        if (! $list) {
            $this->listId = null;

            return;
        }

        $this->listId = $list->id;
        $this->name = $list->name;
        $this->description = $list->description;
        $this->discount_percent = (string) (float) $list->discount_percent;
        $this->is_active = $list->is_active;
        $this->reset(['itemProductId', 'itemPrice', 'customerToAdd']);
        $this->itemMinQuantity = '1';
    }

    public function create(): void
    {
        $this->authorize('precios.gestionar');
        $n = PriceList::where('name', 'like', 'Nueva lista%')->count();
        $list = PriceList::create(['name' => 'Nueva lista'.($n ? ' '.($n + 1) : ''), 'discount_percent' => 0]);
        $this->select($list->id);
        $this->success('Lista creada: ponle nombre, un % general o precios especiales.');
    }

    public function save(): void
    {
        $this->authorize('precios.gestionar');
        $list = PriceList::findOrFail($this->listId);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('price_lists', 'name')->ignore($list->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:90'],
            'is_active' => ['boolean'],
        ], attributes: ['name' => 'nombre', 'discount_percent' => '% general']);

        $list->update($data);
        $this->success("Lista {$list->name} guardada.");
    }

    /** Agrega o actualiza el precio especial de un producto desde cierta cantidad. */
    public function addItem(): void
    {
        $this->authorize('precios.gestionar');
        $this->validate([
            'itemProductId' => ['required', 'exists:products,id'],
            'itemMinQuantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'itemPrice' => ['required', 'numeric', 'gt:0'],
        ], attributes: ['itemProductId' => 'producto', 'itemMinQuantity' => 'cantidad mínima', 'itemPrice' => 'precio']);

        $product = Product::findOrFail($this->itemProductId);

        if ((float) $this->itemPrice < (float) $product->cost && auth()->user()->can('costos.ver')) {
            $this->failure("Ese precio queda por debajo del costo de {$product->sku}.");

            return;
        }

        PriceList::findOrFail($this->listId)->items()->updateOrCreate(
            ['product_id' => $product->id, 'min_quantity' => (int) $this->itemMinQuantity],
            ['price' => round((float) $this->itemPrice, 2)],
        );

        $this->reset(['itemProductId', 'itemPrice']);
        $this->itemMinQuantity = '1';
        $this->success("Precio especial guardado para {$product->name}.");
    }

    public function removeItem(int $itemId): void
    {
        $this->authorize('precios.gestionar');
        PriceListItem::where('price_list_id', $this->listId)->whereKey($itemId)->delete();
    }

    public function assignCustomer(): void
    {
        $this->authorize('precios.gestionar');
        $this->validate(['customerToAdd' => ['required', 'exists:customers,id']], attributes: ['customerToAdd' => 'cliente']);
        Customer::whereKey($this->customerToAdd)->update(['price_list_id' => $this->listId]);
        $this->customerToAdd = null;
    }

    public function unassignCustomer(int $customerId): void
    {
        $this->authorize('precios.gestionar');
        Customer::whereKey($customerId)->where('price_list_id', $this->listId)->update(['price_list_id' => null]);
    }

    public function delete(): void
    {
        $this->authorize('precios.gestionar');
        $list = PriceList::withCount('customers')->findOrFail($this->listId);
        $list->delete();
        $this->success("Lista {$list->name} eliminada".($list->customers_count ? "; {$list->customers_count} cliente(s) vuelven al precio base." : '.'));
        $this->select((int) PriceList::orderBy('name')->value('id'));
    }

    public function render()
    {
        $list = $this->listId ? PriceList::with(['items.product', 'customers'])->find($this->listId) : null;

        return view('livewire.price-lists.index', [
            'lists' => PriceList::withCount(['items', 'customers'])->orderBy('name')->get(),
            'list' => $list,
            'products' => Product::active()->orderBy('name')->get(['id', 'sku', 'name', 'price', 'cost', 'tax_rate']),
            'otherCustomers' => Customer::where(fn ($q) => $q->whereNull('price_list_id')->orWhere('price_list_id', '!=', $this->listId))
                ->where('rfc', '!=', Customer::RFC_PUBLICO_GENERAL)->orderBy('name')->get(['id', 'name', 'price_list_id']),
            'showCosts' => auth()->user()->can('costos.ver'),
        ]);
    }
}
