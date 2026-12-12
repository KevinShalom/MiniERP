<?php

namespace App\Enums;

enum TransferStatus: string
{
    case Borrador = 'borrador';
    case EnTransito = 'en_transito';
    case Recibido = 'recibido';
    case Cancelado = 'cancelado';

    public function label(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::EnTransito => 'En tránsito',
            self::Recibido => 'Recibido',
            self::Cancelado => 'Cancelado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Borrador => 'zinc',
            self::EnTransito => 'amber',
            self::Recibido => 'green',
            self::Cancelado => 'red',
        };
    }
}
