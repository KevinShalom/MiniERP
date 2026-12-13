<?php

namespace App\Livewire\Users;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuditLog;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Usuarios')]
class Index extends Component
{
    use HasFlashMessages;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $role = 'vendedor';

    /** Almacenes donde opera. Vacío = todos. @var list<string> */
    public array $warehouseIds = [];

    public function mount(): void
    {
        $this->authorize('usuarios.gestionar');
    }

    public function create(): void
    {
        $this->authorize('usuarios.gestionar');
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'email', 'password', 'role', 'warehouseIds']);
        $this->showForm = true;
    }

    public function edit(int $userId): void
    {
        $this->authorize('usuarios.gestionar');
        $user = User::with(['roles', 'warehouses'])->findOrFail($userId);

        if ($reason = $this->lockReason($user)) {
            $this->failure($reason);

            return;
        }

        $this->resetValidation();
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->role = (string) $user->getRoleNames()->first();
        $this->warehouseIds = $user->warehouses->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('usuarios.gestionar');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingId)],
            'password' => [$this->editingId ? 'nullable' : 'required', Password::defaults()],
            'role' => ['required', Rule::exists('roles', 'name')],
            'warehouseIds' => ['array'],
            'warehouseIds.*' => ['exists:warehouses,id'],
        ], attributes: ['name' => 'nombre', 'email' => 'correo', 'password' => 'contraseña', 'role' => 'rol']);

        if ($this->editingId) {
            $user = User::findOrFail($this->editingId);

            if ($reason = $this->lockReason($user)) {
                $this->failure($reason);

                return;
            }

            $user->fill(['name' => $data['name'], 'email' => $data['email']]);

            if ($data['password']) {
                $user->password = Hash::make($data['password']);
            }

            $user->save();
        } else {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $user->syncRoles([$data['role']]);
        $user->warehouses()->sync($data['warehouseIds']);

        $warehouses = Warehouse::whereIn('id', $data['warehouseIds'])->pluck('code')->join(', ') ?: 'todos';
        AuditLog::record($user, $this->editingId ? 'actualizado' : 'creado', "Usuario {$user->name}: rol {$data['role']}, almacenes {$warehouses}");

        $this->success($this->editingId ? "Usuario {$user->name} actualizado." : "Usuario {$user->name} creado.");
        $this->showForm = false;
    }

    /** Cambio rápido de rol desde la tabla. */
    public function changeRole(int $userId, string $role): void
    {
        $this->authorize('usuarios.gestionar');
        $user = User::findOrFail($userId);

        if ($reason = $this->lockReason($user)) {
            $this->failure($reason);

            return;
        }

        abort_unless(Role::where('name', $role)->exists(), 422);

        $user->syncRoles([$role]);
        AuditLog::record($user, 'asignado', "Rol de {$user->name} cambiado a {$role}");
        $this->success("Ahora {$user->name} tiene el rol {$role}.");
    }

    private function lockReason(User $user): ?string
    {
        return match (true) {
            $user->isDemoAccount() => 'Las cuentas demo no se pueden modificar. Crea un usuario nuevo para probar.',
            $user->is(auth()->user()) => 'No puedes cambiar tu propio rol ni tus almacenes.',
            default => null,
        };
    }

    public function render()
    {
        return view('livewire.users.index', [
            'users' => User::with(['roles', 'warehouses'])->orderBy('name')->get(),
            'roles' => Role::orderBy('name')->get(),
            'warehouses' => Warehouse::active()->orderBy('code')->get(),
        ]);
    }
}
