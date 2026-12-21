<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Lista de precios: % general sobre el precio base más precios especiales por producto y cantidad. */
class PriceList extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = ['name', 'description', 'discount_percent', 'is_active'];

    protected function casts(): array
    {
        return ['discount_percent' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('precios')->logOnly(['name', 'discount_percent', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /** @return HasMany<PriceListItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class)->orderBy('product_id')->orderBy('min_quantity');
    }

    /** @return HasMany<Customer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * @param  Builder<PriceList>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
