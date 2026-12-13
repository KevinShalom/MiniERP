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
    case TraspasoSalida = 'traspaso_salida';
    case TraspasoEntrada = 'traspaso_entrada';
    case Devolucion = 'devolucion';

    public function label(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada',
            self::Salida => 'Salida',
            self::Ajuste => 'Ajuste',
            self::Venta => 'Venta',
            self::Cancelacion => 'Cancelación de venta',
            self::Compra => 'Recepción de compra',
            self::TraspasoSalida => 'Traspaso (salida)',
            self::TraspasoEntrada => 'Traspaso (entrada)',
            self::Devolucion => 'Devolución de cliente',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Entrada, self::Cancelacion, self::Devolucion => 'green',
            self::Compra => 'emerald',
            self::TraspasoSalida, self::TraspasoEntrada => 'violet',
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
