<?php

namespace App\Livewire\Products;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Productos')]
class Index extends Component
{
    use HasFlashMessages, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $categoryId = '';

    #[Url(except: false)]
    public bool $lowStock = false;

    #[Url(except: '')]
    public string $warehouse = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    // Campos del formulario
    public string $sku = '';

    public string $name = '';

    public ?string $description = null;

    public ?string $category_id = null;

    public string $sat_product_key = '01010101';

    public string $sat_unit_key = 'H87';

    public string $cost = '0';

    public string $price = '';

    public string $tax_rate = '0.16';

    public int $min_stock = 0;

    public int $initial_stock = 0;

    public ?string $initial_warehouse_id = null;

    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorize('productos.ver');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'categoryId', 'lowStock', 'warehouse'])) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->authorize('productos.gestionar');
        $this->resetForm();
        $this->initial_warehouse_id = (string) auth()->user()->defaultWarehouse()->id;
        $this->showForm = true;
    }

    public function edit(Product $product): void
    {
        $this->authorize('productos.gestionar');
        $this->resetForm();
        $this->editingId = $product->id;
        $this->fill($product->only([
            'sku', 'name', 'description', 'sat_product_key', 'sat_unit_key', 'min_stock', 'is_active',
        ]));
        $this->category_id = $product->category_id ? (string) $product->category_id : null;
        $this->cost = (string) $product->cost;
        $this->price = (string) $product->price;
        $this->tax_rate = (string) (float) $product->tax_rate;
        $this->showForm = true;
    }

    public function save(InventoryService $inventory): void
    {
        $this->authorize('productos.gestionar');

        $data = $this->validate([
            'sku' => ['required', 'string', 'max:40', Rule::unique('products', 'sku')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'sat_product_key' => ['required', 'digits:8'],
            'sat_unit_key' => ['required', Rule::in(array_keys(config('sat.unidades')))],
            'cost' => ['required', 'numeric', 'min:0'],
            'price' => ['required', 'numeric', 'gt:0'],
            'tax_rate' => ['required', Rule::in(['0', '0.08', '0.16'])],
            'min_stock' => ['required', 'integer', 'min:0'],
            'initial_stock' => ['integer', 'min:0'],
            'initial_warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'is_active' => ['boolean'],
        ], attributes: [
            'sat_product_key' => 'clave SAT del producto',
            'sat_unit_key' => 'clave de unidad',
            'price' => 'precio',
            'cost' => 'costo',
        ]);

        $initialStock = (int) ($data['initial_stock'] ?? 0);
        $initialWarehouse = Warehouse::find($data['initial_warehouse_id'] ?? null) ?? auth()->user()->defaultWarehouse();

        if ($initialStock > 0 && ! auth()->user()->canUseWarehouse($initialWarehouse)) {
            $this->addError('initial_warehouse_id', 'No tienes acceso a ese almacén.');

            return;
        }
        unset($data['initial_stock'], $data['initial_warehouse_id']);
        $data['sku'] = mb_strtoupper($data['sku']);

        // Sin permiso de costos el campo no se muestra: no se toca el costo existente.
        if (! auth()->user()->can('costos.ver')) {
            unset($data['cost']);
        }

        if ($this->editingId) {
            Product::findOrFail($this->editingId)->update($data);
            $this->success('Producto actualizado.');
        } else {
            $product = Product::create($data);

            if ($initialStock > 0) {
                $inventory->entry($product, $initialStock, (float) ($data['cost'] ?? 0), 'Inventario inicial', auth()->user(), $initialWarehouse);
            }

            $this->success('Producto creado.');
        }

        $this->showForm = false;
    }

    public function toggleActive(Product $product): void
    {
        $this->authorize('productos.gestionar');
        $product->update(['is_active' => ! $product->is_active]);
        $this->success($product->is_active ? 'Producto activado.' : 'Producto desactivado.');
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset([
            'editingId', 'sku', 'name', 'description', 'category_id', 'sat_product_key', 'sat_unit_key',
            'cost', 'price', 'tax_rate', 'min_stock', 'initial_stock', 'initial_warehouse_id', 'is_active',
        ]);
    }

    public function render()
    {
        $warehouse = $this->warehouse ? Warehouse::find($this->warehouse) : null;

        $products = Product::query()
            ->with(['category', 'stocks.warehouse'])
            ->search($this->search)
            ->when($this->categoryId, fn ($q) => $q->where('category_id', $this->categoryId))
            ->when($this->lowStock && ! $warehouse, fn ($q) => $q->active()->whereIn('id', ProductStock::query()->low()->pluck('product_stocks.product_id')))
            ->when($this->lowStock && $warehouse, fn ($q) => $q->active()->whereIn('id', ProductStock::query()->low()->where('product_stocks.warehouse_id', $warehouse->id)->pluck('product_stocks.product_id')))
            ->orderBy('name')
            ->paginate(12);

        return view('livewire.products.index', [
            'products' => $products,
            'categories' => Category::orderBy('name')->get(),
            'warehouses' => Warehouse::active()->orderBy('code')->get(),
            'myWarehouses' => Warehouse::active()->availableTo(auth()->user())->orderBy('code')->get(),
            'selectedWarehouse' => $warehouse,
        ]);
    }
}
