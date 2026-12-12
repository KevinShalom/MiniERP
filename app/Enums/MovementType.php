<?php

namespace App\Enums;

enum MovementType: string
{
    case Entrada = 'entrada';
    case Salida = 'salida';
    case Ajuste = 'ajuste';
    case Venta = 'venta';
    case Cancelacion = 'cancelacion';
    case Compra = 'compra';

    public function label(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada',
            self::Salida => 'Salida',
            self::Ajuste => 'Ajuste',
            self::Venta => 'Venta',
            self::Cancelacion => 'Cancelación de venta',
            self::Compra => 'Recepción de compra',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Entrada, self::Cancelacion => 'green',
            self::Compra => 'emerald',
            self::Salida, self::Venta => 'red',
            self::Ajuste => 'amber',
        };
    }

    /** Tipos que un usuario puede registrar a mano desde la pantalla de inventario. */
    public static function manual(): array
    {
        return [self::Entrada, self::Salida, self::Ajuste];
    }
}
