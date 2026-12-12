<?php

namespace App\Enums;

enum SaleStatus: string
{
    case Borrador = 'borrador';
    case Confirmada = 'confirmada';
    case Cancelada = 'cancelada';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Borrador => 'zinc',
            self::Confirmada => 'blue',
            self::Cancelada => 'red',
        };
    }
}
