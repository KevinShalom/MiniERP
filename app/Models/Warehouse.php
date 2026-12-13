<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Warehouse extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = ['code', 'name', 'address', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    /** Almacén predeterminado; si no existe ninguno se crea el almacén principal. */
    public static function default(): self
    {
        return static::where('is_default', true)->first()
            ?? static::firstOrCreate(['code' => 'PRI'], ['name' => 'Almacén principal', 'is_default' => true]);
    }

    /** @return HasMany<ProductStock, $this> */
    public function stocks(): HasMany
    {
        return $this->hasMany(ProductStock::class);
    }

    /** @param Builder<Warehouse> $query */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Almacenes en los que el usuario puede operar.
     *
     * @param  Builder<Warehouse>  $query
     */
    public function scopeAvailableTo(Builder $query, User $user): Builder
    {
        $ids = $user->allowedWarehouseIds();

        return $ids === null ? $query : $query->whereIn('warehouses.id', $ids);
    }

    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'name', 'address', 'is_default', 'is_active'])
            ->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('almacenes');
    }
}
