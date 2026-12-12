<?php

namespace App\Enums;

enum PurchaseStatus: string
{
    case Borrador = 'borrador';
    case Ordenada = 'ordenada';
    case Parcial = 'parcial';
    case Recibida = 'recibida';
    case Cancelada = 'cancelada';

    public function label(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Ordenada => 'Ordenada',
            self::Parcial => 'Recibida parcial',
            self::Recibida => 'Recibida',
            self::Cancelada => 'Cancelada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Borrador => 'zinc',
            self::Ordenada => 'blue',
            self::Parcial => 'amber',
            self::Recibida => 'green',
            self::Cancelada => 'red',
        };
    }

    public function canReceive(): bool
    {
        return in_array($this, [self::Ordenada, self::Parcial], true);
    }
}
