<?php

namespace App\Livewire\Customers;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\Sale;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Clientes')]
class Index extends Component
{
    use HasFlashMessages, WithPagination;

    /** Formato de RFC: 3 letras (moral) o 4 (física), fecha AAMMDD y homoclave. */
    public const RFC_REGEX = '/^([A-ZÑ&]{3,4})(\d{2})(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])([A-Z\d]{3})$/u';

    #[Url(except: '')]
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $rfc = '';

    public ?string $email = null;

    public ?string $phone = null;

    public string $tax_regime = '616';

    public string $zip_code = '';

    public string $cfdi_use = 'G03';

    public int $credit_days = 0;

    public ?string $price_list_id = null;

    public function mount(): void
    {
        $this->authorize('ventas.ver');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('ventas.gestionar');
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'rfc', 'email', 'phone', 'tax_regime', 'zip_code', 'cfdi_use', 'credit_days', 'price_list_id']);
        $this->showForm = true;
    }

    public function edit(Customer $customer): void
    {
        $this->authorize('ventas.gestionar');
        $this->resetValidation();
        $this->editingId = $customer->id;
        $this->fill($customer->only(['name', 'rfc', 'email', 'phone', 'tax_regime', 'zip_code', 'cfdi_use', 'credit_days']));
        $this->price_list_id = $customer->price_list_id ? (string) $customer->price_list_id : null;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('ventas.gestionar');
        $this->rfc = mb_strtoupper(trim($this->rfc));

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'rfc' => ['required', 'regex:'.self::RFC_REGEX],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'tax_regime' => ['required', Rule::in(array_keys(config('sat.regimenes')))],
            'zip_code' => ['required', 'digits:5'],
            'cfdi_use' => ['required', Rule::in(array_keys(config('sat.usos_cfdi')))],
            'credit_days' => ['required', 'integer', 'min:0', 'max:180'],
            'price_list_id' => ['nullable', 'exists:price_lists,id'],
        ], [
            'rfc.regex' => 'El RFC no tiene un formato válido (ej. XAXX010101000 o ABC010203XY1).',
        ], [
            'name' => 'nombre o razón social',
            'zip_code' => 'código postal',
            'credit_days' => 'días de crédito',
        ]);

        // La lista de precios solo la cambia quien administra precios.
        if (! auth()->user()->can('precios.gestionar')) {
            unset($data['price_list_id']);
        }

        Customer::updateOrCreate(['id' => $this->editingId], $data);
        $this->success($this->editingId ? 'Cliente actualizado.' : 'Cliente creado.');
        $this->showForm = false;
    }

    public function render()
    {
        $customers = Customer::query()->with('priceList')
            ->addSelect(['balance' => Sale::query()
                ->selectRaw('COALESCE(SUM(total - paid_total - credited_total), 0)')
                ->whereColumn('customer_id', 'customers.id')
                ->where('status', 'confirmada')])
            ->when($this->search, fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('rfc', 'like', "%{$this->search}%")))
            ->orderBy('name')
            ->paginate(12);

        return view('livewire.customers.index', ['customers' => $customers, 'priceLists' => PriceList::active()->orderBy('name')->get()]);
    }
}
