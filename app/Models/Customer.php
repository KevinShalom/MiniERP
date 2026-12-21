<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property string $rfc
 */
class Customer extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    /** RFC genérico del SAT para ventas a público en general. */
    /** @return BelongsTo<PriceList, $this> */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public const RFC_PUBLICO_GENERAL = 'XAXX010101000';

    /** Cliente genérico del mostrador; se crea si no existe. */
    public static function publicoGeneral(): self
    {
        return static::firstOrCreate(['rfc' => self::RFC_PUBLICO_GENERAL], [
            'name' => 'Público en general',
            'tax_regime' => '616',
            'cfdi_use' => 'S01',
            'zip_code' => config('minierp.emisor.lugar_expedicion'),
            'credit_days' => 0,
        ]);
    }

    protected $fillable = [
        'name', 'rfc', 'email', 'phone', 'tax_regime', 'zip_code', 'cfdi_use', 'credit_days', 'price_list_id',
    ];

    protected function casts(): array
    {
        return ['credit_days' => 'integer'];
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    protected function rfc(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => mb_strtoupper(trim($value)),
        );
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'rfc', 'email', 'tax_regime', 'zip_code', 'cfdi_use', 'credit_days'])->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('clientes');
    }
}
