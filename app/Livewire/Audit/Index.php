<?php

namespace App\Livewire\Audit;

use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;

#[Layout('components.layouts.app')]
#[Title('Bitácora')]
class Index extends Component
{
    use WithPagination;

    public const MODULES = [
        'ventas' => 'Ventas', 'cobranza' => 'Cobranza', 'compras' => 'Compras',
        'traspasos' => 'Traspasos', 'almacenes' => 'Almacenes',
        'productos' => 'Productos', 'clientes' => 'Clientes', 'proveedores' => 'Proveedores',
        'devoluciones' => 'Devoluciones', 'cuentas-por-pagar' => 'Cuentas por pagar', 'caja' => 'Punto de venta',
        'usuarios' => 'Usuarios y roles', 'precios' => 'Listas de precios', 'bancos' => 'Caja y bancos', 'importaciones' => 'Importaciones',
    ];

    public const EVENT_LABELS = [
        'created' => ['Creó', 'green'], 'updated' => ['Editó', 'blue'], 'deleted' => ['Eliminó', 'red'],
        'confirmada' => ['Confirmó', 'blue'], 'cancelada' => ['Canceló', 'red'], 'pago' => ['Cobró', 'green'],
        'ordenada' => ['Ordenó', 'blue'], 'recibida' => ['Recibió', 'green'], 'enviada' => ['Envió', 'zinc'],
        'enviado' => ['Envió', 'amber'], 'recibido' => ['Recibió', 'green'], 'cancelado' => ['Canceló', 'red'],
        'creado' => ['Creó', 'green'], 'actualizado' => ['Editó', 'blue'], 'eliminado' => ['Eliminó', 'red'],
        'asignado' => ['Asignó', 'blue'], 'cerrada' => ['Cerró', 'zinc'],
        'retiro' => ['Retiró', 'amber'], 'entrada' => ['Ingresó', 'green'],
    ];

    #[Url(except: '')]
    public string $module = '';

    #[Url(except: '')]
    public string $userId = '';

    #[Url(except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('bitacora.ver');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    /** Traduce los nombres de campo que guarda el log para mostrarlos. */
    public static function fieldLabel(string $field): string
    {
        return __('validation.attributes.'.$field) !== 'validation.attributes.'.$field
            ? __('validation.attributes.'.$field)
            : str_replace('_', ' ', $field);
    }

    public function render()
    {
        return view('livewire.audit.index', [
            'activities' => Activity::query()
                ->with(['causer', 'subject'])
                ->when($this->module, fn ($q) => $q->where('log_name', $this->module))
                ->when($this->userId, fn ($q) => $q->where('causer_id', $this->userId)->where('causer_type', User::class))
                ->when($this->search, fn ($q) => $q->where('description', 'like', "%{$this->search}%"))
                ->latest()
                ->latest('id')
                ->paginate(20),
            'users' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
