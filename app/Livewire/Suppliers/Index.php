<?php

namespace App\Livewire\Suppliers;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Proveedores')]
class Index extends Component
{
    use HasFlashMessages, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public ?string $rfc = null;

    public ?string $contact_name = null;

    public ?string $email = null;

    public ?string $phone = null;

    public int $payment_days = 0;

    public int $lead_time_days = 3;

    public function mount(): void
    {
        $this->authorize('compras.ver');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('compras.gestionar');
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'rfc', 'contact_name', 'email', 'phone', 'payment_days', 'lead_time_days']);
        $this->showForm = true;
    }

    public function edit(Supplier $supplier): void
    {
        $this->authorize('compras.gestionar');
        $this->resetValidation();
        $this->editingId = $supplier->id;
        $this->fill($supplier->only(['name', 'rfc', 'contact_name', 'email', 'phone', 'payment_days', 'lead_time_days']));
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('compras.gestionar');
        $this->rfc = $this->rfc ? mb_strtoupper(trim($this->rfc)) : null;

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'rfc' => ['nullable', 'regex:'.\App\Livewire\Customers\Index::RFC_REGEX],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'payment_days' => ['required', 'integer', 'min:0', 'max:180'],
            'lead_time_days' => ['required', 'integer', 'min:0', 'max:90'],
        ], ['rfc.regex' => 'El RFC no tiene un formato válido.'], [
            'name' => 'nombre o razón social',
            'payment_days' => 'días de crédito',
            'lead_time_days' => 'días de entrega',
            'contact_name' => 'contacto',
        ]);

        Supplier::updateOrCreate(['id' => $this->editingId], $data);
        $this->success($this->editingId ? 'Proveedor actualizado.' : 'Proveedor creado.');
        $this->showForm = false;
    }

    public function render()
    {
        return view('livewire.suppliers.index', [
            'suppliers' => Supplier::query()
                ->withCount(['purchaseOrders as open_orders' => fn ($q) => $q->whereIn('status', ['ordenada', 'parcial'])])
                ->addSelect(['purchased' => PurchaseOrder::query()
                    ->selectRaw('COALESCE(SUM(total), 0)')
                    ->whereColumn('supplier_id', 'suppliers.id')
                    ->whereIn('status', ['parcial', 'recibida'])])
                ->addSelect(['balance' => PurchaseOrder::query()
                    ->selectRaw('COALESCE(SUM(payable_total - paid_total), 0)')
                    ->whereColumn('supplier_id', 'suppliers.id')])
                ->when($this->search, fn ($q) => $q->where(fn ($q) => $q
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('rfc', 'like', "%{$this->search}%")))
                ->orderBy('name')
                ->paginate(12),
        ]);
    }
}
