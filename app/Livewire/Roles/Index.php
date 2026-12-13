<?php

namespace App\Livewire\Roles;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLog;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Roles al estilo Discord: lista ordenada por jerarquía a la izquierda y, a la derecha,
 * el rol seleccionado con sus pestañas de apariencia, permisos y miembros.
 */
#[Layout('components.layouts.app')]
#[Title('Roles y permisos')]
class Index extends Component
{
    use HasFlashMessages;

    #[Url(as: 'rol')]
    public ?int $roleId = null;

    #[Url(except: 'apariencia')]
    public string $tab = 'apariencia';

    #[Url(except: 'roles')]
    public string $view = 'roles';

    public string $label = '';

    public string $color = 'zinc';

    public string $description = '';

    /** @var list<string> */
    public array $selected = [];

    /** @var array{label:string, color:string, description:string, selected:list<string>} */
    public array $original = ['label' => '', 'color' => 'zinc', 'description' => '', 'selected' => []];

    public string $memberSearch = '';

    public function mount(): void
    {
        $this->authorize('usuarios.gestionar');

        $role = $this->roleId ? Role::find($this->roleId) : null;
        $role ??= Role::where('name', '!=', 'admin')->orderByDesc('position')->first();
        $this->select($role->id ?? 0);
    }

    public function select(int $roleId): void
    {
        $role = Role::with('permissions')->find($roleId);
        if (! $role) {
            return;
        }

        $this->resetValidation();
        $this->roleId = $role->id;
        $this->label = $role->displayName();
        $this->color = $role->color;
        $this->description = (string) $role->description;
        $this->selected = $role->name === 'admin' ? Permissions::all() : $role->permissions->pluck('name')->sort()->values()->all();
        $this->original = ['label' => $this->label, 'color' => $this->color, 'description' => $this->description, 'selected' => $this->selected];
        $this->memberSearch = '';

        if ($this->tab === 'miembros' && $role->isEveryone()) {
            $this->tab = 'apariencia';
        }
    }

    public function isDirty(): bool
    {
        $now = ['label' => $this->label, 'color' => $this->color, 'description' => $this->description, 'selected' => collect($this->selected)->sort()->values()->all()];

        return $now != $this->original;
    }

    /** Crea "nuevo rol" al instante, justo arriba de @todos, como en Discord. */
    public function createRole(): void
    {
        $this->authorize('usuarios.gestionar');

        $role = DB::transaction(function () {
            Role::where('position', '>=', 1)->increment('position');
            $n = Role::where('name', 'like', 'nuevo-rol%')->count();

            return Role::query()->create([
                'name' => 'nuevo-rol'.($n ? '-'.($n + 1) : ''),
                'guard_name' => 'web',
                'label' => 'nuevo rol'.($n ? ' '.($n + 1) : ''),
                'color' => 'zinc',
                'position' => 1,
            ]);
        });

        AuditLog::record($role, 'creado', 'Rol creado: '.$role->displayName(), logName: 'usuarios');
        $this->tab = 'apariencia';
        $this->select($role->id);
    }

    /** Crea una copia del rol con sus permisos, justo arriba de @todos. */
    public function duplicate(int $roleId): void
    {
        $this->authorize('usuarios.gestionar');
        $source = Role::with('permissions')->findOrFail($roleId);

        $copy = DB::transaction(function () use ($source) {
            Role::where('position', '>=', 1)->increment('position');
            $copy = Role::query()->create([
                'name' => str($source->name)->append('-copia-'.str()->lower(str()->random(4)))->value(),
                'guard_name' => 'web',
                'label' => $source->displayName().' (copia)',
                'description' => $source->description,
                'color' => $source->color,
                'position' => 1,
            ]);
            $copy->syncPermissions($this->grantable($source->name === 'admin' ? Permissions::all() : $source->permissions->pluck('name')->all()));

            return $copy;
        });

        AuditLog::record($copy, 'creado', 'Rol creado como copia de '.$source->displayName(), logName: 'usuarios');
        $this->select($copy->id);
    }

    /** Al activar un permiso se activan los que necesita (gestionar implica ver). */
    public function updatedSelected(): void
    {
        $this->selected = Permissions::expand($this->selected);
    }

    public function toggleGroup(string $group): void
    {
        $permissions = array_keys(Permissions::GROUPS[$group] ?? []);
        $allOn = array_diff($permissions, $this->selected) === [];

        $this->selected = $allOn
            ? array_values(array_diff($this->selected, $permissions))
            : Permissions::expand(array_merge($this->selected, $permissions));
    }

    public function resetForm(): void
    {
        $this->select((int) $this->roleId);
    }

    public function save(): void
    {
        $this->authorize('usuarios.gestionar');
        $role = Role::findOrFail($this->roleId);

        if ($reason = $this->lockReason($role)) {
            $this->failure($reason);

            return;
        }

        $this->validate([
            'label' => ['required', 'string', 'max:40', Rule::unique('roles', 'label')->ignore($role->id)],
            'color' => ['required', Rule::in(array_keys(Permissions::COLORS))],
            'description' => ['nullable', 'string', 'max:160'],
            'selected.*' => [Rule::in(Permissions::all())],
        ], ['label.unique' => 'Ya hay un rol con ese nombre.'], ['label' => 'nombre', 'description' => 'descripción']);

        $permissions = Permissions::expand($this->selected);
        $notMine = array_diff($permissions, $this->grantable($permissions));

        if ($notMine !== []) {
            $this->failure('No puedes dar permisos que tú no tienes: '.implode(', ', array_map([Permissions::class, 'label'], $notMine)).'.');

            return;
        }

        $before = $role->permissions()->pluck('name')->all();
        $role->forceFill(['label' => $this->label, 'color' => $this->color, 'description' => $this->description ?: null])->save();
        $role->syncPermissions($permissions);

        AuditLog::record($role, 'actualizado', 'Rol '.$role->displayName().' actualizado', null, [
            'agregados' => array_values(array_diff($permissions, $before)),
            'quitados' => array_values(array_diff($before, $permissions)),
        ], logName: 'usuarios');

        $this->success('Cambios guardados en '.$role->displayName().'.');
        $this->select($role->id);
    }

    /** Sube o baja el rol un lugar en la jerarquía. */
    public function move(int $roleId, string $direction): void
    {
        $this->authorize('usuarios.gestionar');
        $role = Role::findOrFail($roleId);

        $neighbor = Role::query()
            ->whereNotIn('name', ['admin', Permissions::EVERYONE])
            ->where('position', $direction === 'up' ? '>' : '<', $role->position)
            ->orderBy('position', $direction === 'up' ? 'asc' : 'desc')
            ->first();

        if (! $neighbor) {
            return;
        }

        foreach ([$role, $neighbor] as $r) {
            if ($reason = $this->lockReason($r)) {
                $this->failure($reason);

                return;
            }
        }

        DB::transaction(function () use ($role, $neighbor) {
            [$a, $b] = [$role->position, $neighbor->position];
            $role->forceFill(['position' => $b])->save();
            $neighbor->forceFill(['position' => $a])->save();
        });

        AuditLog::record($role, 'actualizado', 'Rol '.$role->displayName().($direction === 'up' ? ' subió' : ' bajó').' en la jerarquía', logName: 'usuarios');
    }

    public function delete(int $roleId): void
    {
        $this->authorize('usuarios.gestionar');
        $role = Role::withCount('users')->findOrFail($roleId);

        if ($role->isBase()) {
            $this->failure('Los roles base no se pueden borrar.');

            return;
        }

        if ($reason = $this->lockReason($role)) {
            $this->failure($reason);

            return;
        }

        AuditLog::record($role, 'eliminado', 'Rol eliminado: '.$role->displayName().($role->users_count ? " (se quitó a {$role->users_count} miembro(s))" : ''), logName: 'usuarios');
        $role->delete();
        $this->success('Rol eliminado. Sus miembros conservan sus demás roles.');
        $this->select((int) Role::where('name', '!=', 'admin')->orderByDesc('position')->value('id'));
    }

    public function addMember(int $userId): void
    {
        $this->authorize('usuarios.gestionar');
        $role = Role::findOrFail($this->roleId);
        $user = User::findOrFail($userId);

        if ($role->isEveryone() || ! auth()->user()->canManageRole($role) || ! auth()->user()->canManageUser($user)) {
            $this->failure('No puedes darle este rol a ese usuario.');

            return;
        }

        $user->assignRole($role);
        AuditLog::record($user, 'asignado', "Rol {$role->displayName()} asignado a {$user->name}");
        $this->memberSearch = '';
        $this->success("{$user->name} ahora tiene el rol {$role->displayName()}.");
    }

    public function removeMember(int $userId): void
    {
        $this->authorize('usuarios.gestionar');
        $role = Role::findOrFail($this->roleId);
        $user = User::findOrFail($userId);

        if ($role->isEveryone() || ! auth()->user()->canManageRole($role) || ! auth()->user()->canManageUser($user)) {
            $this->failure('No puedes quitarle este rol a ese usuario.');

            return;
        }

        $user->removeRole($role);
        AuditLog::record($user, 'asignado', "Rol {$role->displayName()} retirado a {$user->name}");
        $this->success("Se quitó el rol {$role->displayName()} a {$user->name}.");
    }

    /** Motivo por el que el usuario actual no puede editar el rol, o null. */
    private function lockReason(Role $role): ?string
    {
        return match (true) {
            $role->name === 'admin' => 'El administrador siempre tiene todos los permisos.',
            ! auth()->user()->canManageRole($role) => 'Solo puedes editar roles que estén por debajo de tu rol más alto.',
            config('app.demo') && $role->isBase() => 'En la demo los roles base son de solo lectura. Crea un rol nuevo o duplica uno para editarlo.',
            default => null,
        };
    }

    /**
     * Permisos que el usuario actual puede otorgar: los que él mismo tiene.
     *
     * @param  array<int, string>  $permissions
     * @return list<string>
     */
    private function grantable(array $permissions): array
    {
        $user = auth()->user();

        return array_values(array_filter($permissions, fn ($p) => $user->can($p)));
    }

    public function render()
    {
        $roles = Role::with('permissions')->withCount('users')->orderByDesc('position')->get();
        $role = $roles->firstWhere('id', $this->roleId);
        $user = auth()->user();

        $members = $role && ! $role->isEveryone() ? $role->users()->with('roles')->orderBy('name')->get() : collect();
        $candidates = $role && ! $role->isEveryone() && trim($this->memberSearch) !== ''
            ? User::whereNotIn('id', $members->pluck('id'))
                ->where(fn ($q) => $q->where('name', 'like', "%{$this->memberSearch}%")->orWhere('email', 'like', "%{$this->memberSearch}%"))
                ->with('roles')->orderBy('name')->limit(6)->get()
            : collect();

        return view('livewire.roles.index', [
            'roles' => $roles,
            'role' => $role,
            'lock' => $role ? $this->lockReason($role) : null,
            'members' => $members,
            'candidates' => $candidates,
            'canManageMembers' => $role && ! $role->isEveryone() && $user->canManageRole($role),
            'groups' => Permissions::GROUPS,
            'granted' => $roles->mapWithKeys(fn (Role $r) => [$r->id => $r->name === 'admin' ? Permissions::all() : $r->permissions->pluck('name')->all()]),
            'dirty' => $this->isDirty(),
        ]);
    }
}
