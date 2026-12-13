<?php

namespace App\Livewire\Roles;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Role;
use App\Services\AuditLog;
use App\Support\Permissions;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Editor de roles: matriz de permisos por módulo, roles personalizados y
 * duplicado de roles existentes como punto de partida.
 */
#[Layout('components.layouts.app')]
#[Title('Roles y permisos')]
class Index extends Component
{
    use HasFlashMessages;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $label = '';

    public string $description = '';

    /** @var list<string> */
    public array $selected = [];

    public function mount(): void
    {
        $this->authorize('usuarios.gestionar');
    }

    /** Abre el formulario vacío o copiando los permisos de otro rol. */
    public function create(?int $copyFrom = null): void
    {
        $this->authorize('usuarios.gestionar');
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'label', 'description', 'selected']);

        if ($copyFrom && $source = Role::with('permissions')->find($copyFrom)) {
            $this->label = ($source->label ?: ucfirst($source->name)).' (copia)';
            $this->description = (string) $source->description;
            $this->selected = $source->name === 'admin' ? Permissions::all() : $source->permissions->pluck('name')->all();
        }

        $this->showForm = true;
    }

    public function edit(int $roleId): void
    {
        $this->authorize('usuarios.gestionar');
        $role = Role::with('permissions')->findOrFail($roleId);

        if ($reason = $this->lockReason($role)) {
            $this->failure($reason);

            return;
        }

        $this->resetValidation();
        $this->editingId = $role->id;
        $this->name = $role->name;
        $this->label = $role->label ?: ucfirst($role->name);
        $this->description = (string) $role->description;
        $this->selected = $role->permissions->pluck('name')->all();
        $this->showForm = true;
    }

    /** Al marcar un permiso se marcan también los que necesita (gestionar ventas implica verlas). */
    public function updatedSelected(): void
    {
        $this->selected = Permissions::expand($this->selected);
    }

    /** Marca o desmarca todos los permisos de un módulo. */
    public function toggleGroup(string $group): void
    {
        $permissions = array_keys(Permissions::GROUPS[$group] ?? []);
        $allOn = array_diff($permissions, $this->selected) === [];

        $this->selected = $allOn
            ? array_values(array_diff($this->selected, $permissions))
            : Permissions::expand(array_merge($this->selected, $permissions));
    }

    public function save(): void
    {
        $this->authorize('usuarios.gestionar');

        if (! $this->editingId) {
            $this->name = str($this->label)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '-')->trim('-')->value();
        }

        $this->validate([
            'name' => ['required', 'max:40', 'regex:/^[a-z0-9-]+$/', Rule::unique('roles', 'name')->ignore($this->editingId)],
            'label' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'selected' => ['array', 'min:1'],
            'selected.*' => [Rule::in(Permissions::all())],
        ], [
            'name.unique' => 'Ya existe un rol con ese nombre.',
            'selected.min' => 'Marca al menos un permiso.',
        ], ['label' => 'nombre', 'description' => 'descripción', 'selected' => 'permisos']);

        $role = $this->editingId ? Role::findOrFail($this->editingId) : new Role(['name' => $this->name, 'guard_name' => 'web']);

        if ($reason = $this->lockReason($role)) {
            $this->failure($reason);

            return;
        }

        $before = $role->exists ? $role->permissions()->pluck('name')->all() : [];
        $permissions = Permissions::expand($this->selected);

        $role->forceFill(['label' => $this->label, 'description' => $this->description ?: null])->save();
        $role->syncPermissions($permissions);

        AuditLog::record($role, $this->editingId ? 'actualizado' : 'creado', ($this->editingId ? 'Permisos actualizados del rol ' : 'Rol creado: ').$this->label, null, [
            'agregados' => array_values(array_diff($permissions, $before)),
            'quitados' => array_values(array_diff($before, $permissions)),
        ], logName: 'usuarios');

        $this->success($this->editingId ? "Rol {$this->label} actualizado." : "Rol {$this->label} creado. Ya puedes asignarlo en Usuarios.");
        $this->showForm = false;
    }

    public function delete(int $roleId): void
    {
        $this->authorize('usuarios.gestionar');
        $role = Role::withCount('users')->findOrFail($roleId);

        if (Permissions::isBaseRole($role->name)) {
            $this->failure('Los roles base no se pueden borrar.');

            return;
        }

        if ($role->users_count > 0) {
            $this->failure("No se puede borrar: {$role->users_count} usuario(s) tienen este rol. Cámbiales el rol primero.");

            return;
        }

        AuditLog::record($role, 'eliminado', 'Rol eliminado: '.($role->label ?: $role->name), logName: 'usuarios');
        $role->delete();
        $this->success('Rol eliminado.');
    }

    /** Motivo por el que un rol no se puede editar, o null si sí se puede. */
    private function lockReason(Role $role): ?string
    {
        return match (true) {
            $role->name === 'admin' => 'El administrador siempre tiene todos los permisos.',
            config('app.demo') && Permissions::isBaseRole($role->name) => 'En la demo los roles base son de solo lectura para que todos vean lo mismo. Duplica el rol y edita la copia.',
            default => null,
        };
    }

    public function render()
    {
        $roles = Role::with('permissions')->withCount('users')->get()
            ->sortBy(fn (Role $r) => [Permissions::isBaseRole($r->name) ? array_search($r->name, array_keys(Permissions::BASE_ROLES), true) : 99, $r->name])
            ->values();

        return view('livewire.roles.index', [
            'roles' => $roles,
            'groups' => Permissions::GROUPS,
            'granted' => $roles->mapWithKeys(fn (Role $r) => [$r->id => $r->name === 'admin' ? Permissions::all() : $r->permissions->pluck('name')->all()]),
        ]);
    }
}
