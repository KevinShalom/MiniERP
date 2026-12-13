<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Exceptions\BusinessRuleException;
use App\Support\Permissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable // implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Cuentas de la demo: no se pueden editar ni borrar para que la demo siga funcionando. */
    public function isDemoAccount(): bool
    {
        return config('app.demo') && str_ends_with($this->email, '@minierp.test');
    }

    protected static function booted(): void
    {
        // Como @everyone en Discord: todo usuario nuevo recibe el rol base.
        static::created(function (User $user) {
            if (Role::where('name', Permissions::EVERYONE)->exists()) {
                $user->assignRole(Permissions::EVERYONE);
            }
        });
    }

    /** Posición de su rol más alto. El administrador está por encima de todos. */
    public function topRolePosition(): int
    {
        return $this->hasRole('admin') ? PHP_INT_MAX : (int) $this->roles->max('position');
    }

    /** Su rol más alto sin contar @todos (el que se muestra junto a su nombre). */
    public function topRole(): ?Role
    {
        $top = $this->roles->reject(fn ($r) => $r->getAttribute('name') === Permissions::EVERYONE)->sortByDesc('position')->first();

        return $top instanceof Role ? $top : null;
    }

    /** Puede dar, quitar o editar este rol: solo los que están por debajo de su rol más alto. */
    public function canManageRole(Role $role): bool
    {
        if (! $this->can('usuarios.gestionar')) {
            return false;
        }

        // Solo un administrador puede nombrar a otro administrador.
        if ($role->name === 'admin') {
            return $this->hasRole('admin');
        }

        return $this->hasRole('admin') || $role->position < $this->topRolePosition();
    }

    /** Puede cambiar los roles de este usuario: nunca los suyos ni los de alguien a su nivel o arriba. */
    public function canManageUser(User $user): bool
    {
        if ($user->is($this) || ! $this->can('usuarios.gestionar')) {
            return false;
        }

        return $this->hasRole('admin') || $user->topRolePosition() < $this->topRolePosition();
    }

    /**
     * Almacenes donde puede operar. Si no tiene ninguno asignado, opera en todos.
     *
     * @return BelongsToMany<Warehouse, $this>
     */
    public function warehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class, 'user_warehouse');
    }

    /**
     * IDs de almacenes permitidos, o null si puede operar en todos.
     *
     * @return list<int>|null
     */
    public function allowedWarehouseIds(): ?array
    {
        if ($this->hasRole('admin')) {
            return null;
        }

        $ids = $this->relationLoaded('warehouses')
            ? $this->warehouses->pluck('id')
            : $this->warehouses()->pluck('warehouses.id');

        return $ids->isEmpty() ? null : $ids->map(fn ($id) => (int) $id)->values()->all();
    }

    public function canUseWarehouse(Warehouse|int|null $warehouse): bool
    {
        if ($warehouse === null) {
            return true;
        }

        $allowed = $this->allowedWarehouseIds();

        return $allowed === null || in_array($warehouse instanceof Warehouse ? $warehouse->id : $warehouse, $allowed, true);
    }

    /** Lanza un error de negocio si el usuario no puede operar en ese almacén. */
    public function ensureWarehouse(Warehouse|int|null $warehouse): void
    {
        if (! $this->canUseWarehouse($warehouse)) {
            $model = $warehouse instanceof Warehouse ? $warehouse : Warehouse::find($warehouse);

            throw new BusinessRuleException('No tienes acceso al almacén '.($model?->label() ?? '#'.$warehouse).'.');
        }
    }

    /** Almacén con el que arranca sus formularios: el predeterminado si puede usarlo, si no el primero suyo. */
    public function defaultWarehouse(): Warehouse
    {
        $default = Warehouse::default();

        return $this->canUseWarehouse($default)
            ? $default
            : Warehouse::query()->availableTo($this)->orderBy('code')->firstOrFail();
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }
}
