<?php

namespace App\Livewire\Users;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuditLog;
use App\Support\Permissions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Miembros: cada usuario con sus roles (varios a la vez) y los almacenes donde opera. */
#[Layout('components.layouts.app')]
#[Title('Usuarios')]
class Index extends Component
{
    use HasFlashMessages;

    #[Url(except: '')]
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    /** @var list<string> */
    public array $roleIds = [];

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
        $this->reset(['editingId', 'name', 'email', 'password', 'roleIds', 'warehouseIds']);
        $this->showForm = true;
    }

    public function edit(int $userId): void
    {
        $this->authorize('usuarios.gestionar');
        $user = User::with(['roles', 'warehouses'])->findOrFail($userId);

        if (! auth()->user()->canManageUser($user)) {
            $this->failure($user->is(auth()->user()) ? 'No puedes editar tu propia cuenta desde aquí; usa Configuración.' : 'Solo puedes editar usuarios con un rol más bajo que el tuyo.');

            return;
        }

        $this->resetValidation();
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->roleIds = $user->roles->reject(fn ($r) => $r->getAttribute('name') === Permissions::EVERYONE)->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
        $this->warehouseIds = $user->warehouses->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('usuarios.gestionar');
        $me = auth()->user();
        $user = $this->editingId ? User::findOrFail($this->editingId) : null;

        if ($user && ! $me->canManageUser($user)) {
            $this->failure('Solo puedes editar usuarios con un rol más bajo que el tuyo.');

            return;
        }

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingId)],
            'password' => [$this->editingId ? 'nullable' : 'required', Password::defaults()],
            'roleIds' => ['array'],
            'roleIds.*' => ['exists:roles,id'],
            'warehouseIds' => ['array'],
            'warehouseIds.*' => ['exists:warehouses,id'],
        ], attributes: ['name' => 'nombre', 'email' => 'correo', 'password' => 'contraseña', 'roleIds' => 'roles']);

        // Solo se tocan los roles que el usuario actual puede administrar; los demás se conservan.
        $manageable = Role::all()->filter(fn (Role $r) => ! $r->isEveryone() && $me->canManageRole($r));
        $wanted = $manageable->whereIn('id', array_map('intval', $data['roleIds']));

        if (count($data['roleIds']) !== $wanted->count()) {
            $this->failure('Incluiste un rol que no puedes asignar.');

            return;
        }

        if ($user) {
            if ($user->isDemoAccount() && ($data['email'] !== $user->email || $data['password'])) {
                $this->failure('En las cuentas demo no se cambia el correo ni la contraseña. Sus roles y almacenes sí.');

                return;
            }

            $user->fill(['name' => $data['name'], 'email' => $data['email']]);
            if ($data['password']) {
                $user->password = Hash::make($data['password']);
            }
            $user->save();
        } else {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password'])]);
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $keep = $user->roles()->get()->reject(fn ($r) => $manageable->contains('id', $r->getKey()))->pluck('name');
        $user->syncRoles($keep->merge($wanted->pluck('name'))->push(Permissions::EVERYONE)->unique()->all());
        $user->warehouses()->sync($data['warehouseIds']);

        $roles = $wanted->map(fn (Role $r) => $r->displayName())->join(', ') ?: 'solo @todos';
        $warehouses = Warehouse::whereIn('id', $data['warehouseIds'])->pluck('code')->join(', ') ?: 'todos';
        AuditLog::record($user, $this->editingId ? 'actualizado' : 'creado', "Usuario {$user->name}: roles {$roles}; almacenes {$warehouses}");

        $this->success($this->editingId ? "Usuario {$user->name} actualizado." : "Usuario {$user->name} creado. Ya puede entrar con su correo.");
        $this->showForm = false;
    }

    /** Agrega un rol desde el botón "+" de la fila. */
    public function addRole(int $userId, int $roleId): void
    {
        $this->authorize('usuarios.gestionar');
        $user = User::findOrFail($userId);
        $role = Role::findOrFail($roleId);

        if ($role->isEveryone() || ! auth()->user()->canManageRole($role) || ! auth()->user()->canManageUser($user)) {
            $this->failure('No puedes darle ese rol a este usuario.');

            return;
        }

        $user->assignRole($role);
        AuditLog::record($user, 'asignado', "Rol {$role->displayName()} asignado a {$user->name}");
        $this->success("{$user->name} ahora tiene el rol {$role->displayName()}.");
    }

    /** Quita un rol con la "x" de su etiqueta. */
    public function removeRole(int $userId, int $roleId): void
    {
        $this->authorize('usuarios.gestionar');
        $user = User::findOrFail($userId);
        $role = Role::findOrFail($roleId);

        if ($role->isEveryone() || ! auth()->user()->canManageRole($role) || ! auth()->user()->canManageUser($user)) {
            $this->failure('No puedes quitarle ese rol a este usuario.');

            return;
        }

        $user->removeRole($role);
        AuditLog::record($user, 'asignado', "Rol {$role->displayName()} retirado a {$user->name}");
        $this->success("Se quitó el rol {$role->displayName()} a {$user->name}.");
    }

    public function render()
    {
        $me = auth()->user();
        $roles = Role::orderByDesc('position')->get();

        return view('livewire.users.index', [
            'users' => User::with(['roles', 'warehouses'])
                ->when($this->search, fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$this->search}%")->orWhere('email', 'like', "%{$this->search}%")))
                ->orderBy('name')->get()
                ->sortByDesc(fn (User $u) => $u->topRolePosition())->values(),
            'assignable' => $roles->filter(fn (Role $r) => ! $r->isEveryone() && $me->canManageRole($r))->values(),
            'warehouses' => Warehouse::active()->orderBy('code')->get(),
        ]);
    }
}
