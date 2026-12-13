<?php

namespace App\Support;

/**
 * Catálogo único de permisos del sistema.
 *
 * Cada módulo separa "ver" de "gestionar" y algunos permisos implican otros
 * (quien gestiona ventas necesita poder verlas). El editor de roles, el seeder
 * y las pruebas leen de aquí, así que un permiso nuevo se agrega en un solo lugar.
 */
final class Permissions
{
    /** Módulo => [permiso => descripción]. */
    public const GROUPS = [
        'Productos' => [
            'productos.ver' => 'Ver catálogo, existencias y kardex',
            'productos.gestionar' => 'Crear y editar productos y categorías',
        ],
        'Inventario' => [
            'inventario.ver' => 'Ver movimientos, almacenes y traspasos',
            'inventario.gestionar' => 'Ajustar existencias, administrar almacenes y traspasos',
        ],
        'Ventas' => [
            'ventas.ver' => 'Ver ventas, clientes y descargar PDF/XML',
            'ventas.gestionar' => 'Cotizar, facturar, cancelar y editar clientes',
            'devoluciones.gestionar' => 'Registrar devoluciones y notas de crédito',
        ],
        'Punto de venta' => [
            'pos.usar' => 'Vender en mostrador y hacer su propio corte de caja',
            'caja.supervisar' => 'Ver y revisar los cortes de todas las cajas',
        ],
        'Compras' => [
            'compras.ver' => 'Ver órdenes de compra y proveedores',
            'compras.gestionar' => 'Crear, enviar y recibir órdenes de compra',
        ],
        'Finanzas' => [
            'cobranza.gestionar' => 'Registrar cobros de clientes',
            'pagos.gestionar' => 'Cuentas por pagar y pagos a proveedores',
        ],
        'Datos sensibles' => [
            'costos.ver' => 'Ver costos, márgenes y valor del inventario',
        ],
        'Análisis' => [
            'reportes.ver' => 'Consultar y exportar reportes',
        ],
        'Administración' => [
            'usuarios.gestionar' => 'Usuarios, roles y permisos',
            'bitacora.ver' => 'Consultar la bitácora de auditoría',
        ],
    ];

    /** Permiso => permisos que se otorgan automáticamente con él. */
    public const IMPLIES = [
        'productos.gestionar' => ['productos.ver'],
        'inventario.ver' => ['productos.ver'],
        'inventario.gestionar' => ['inventario.ver', 'productos.ver'],
        'ventas.ver' => ['productos.ver'],
        'ventas.gestionar' => ['ventas.ver', 'productos.ver'],
        'devoluciones.gestionar' => ['ventas.ver', 'productos.ver'],
        'pos.usar' => ['productos.ver'],
        'caja.supervisar' => ['productos.ver'],
        'compras.ver' => ['productos.ver'],
        'compras.gestionar' => ['compras.ver', 'productos.ver'],
        'cobranza.gestionar' => ['ventas.ver', 'productos.ver'],
        'pagos.gestionar' => ['compras.ver', 'productos.ver'],
    ];

    /** Roles base: no se pueden borrar ni renombrar desde la interfaz. */
    public const BASE_ROLES = [
        'admin' => ['label' => 'Administrador', 'description' => 'Acceso total, incluidos usuarios y permisos.', 'permissions' => []],
        'gerente' => [
            'label' => 'Gerente',
            'description' => 'Ve y opera todo el negocio, pero no administra usuarios.',
            'permissions' => [
                'productos.gestionar', 'inventario.gestionar', 'ventas.gestionar', 'devoluciones.gestionar',
                'pos.usar', 'caja.supervisar', 'compras.gestionar', 'cobranza.gestionar', 'pagos.gestionar',
                'costos.ver', 'reportes.ver', 'bitacora.ver',
            ],
        ],
        'vendedor' => [
            'label' => 'Vendedor',
            'description' => 'Cotiza, vende, cobra y hace devoluciones. No ve costos ni márgenes.',
            'permissions' => ['inventario.ver', 'ventas.gestionar', 'devoluciones.gestionar', 'cobranza.gestionar', 'pos.usar', 'reportes.ver'],
        ],
        'cajero' => [
            'label' => 'Cajero',
            'description' => 'Solo punto de venta y su propio corte de caja.',
            'permissions' => ['pos.usar'],
        ],
        'almacen' => [
            'label' => 'Almacén',
            'description' => 'Productos, existencias, traspasos y compras.',
            'permissions' => ['productos.gestionar', 'inventario.gestionar', 'compras.gestionar', 'costos.ver', 'reportes.ver'],
        ],
        'finanzas' => [
            'label' => 'Finanzas',
            'description' => 'Cobranza, cuentas por pagar, cortes de caja y reportes. No toca inventario.',
            'permissions' => ['ventas.ver', 'compras.ver', 'cobranza.gestionar', 'pagos.gestionar', 'caja.supervisar', 'costos.ver', 'reportes.ver'],
        ],
        'consulta' => [
            'label' => 'Consulta',
            'description' => 'Solo lectura de todo, para socios o auditores.',
            'permissions' => ['productos.ver', 'inventario.ver', 'ventas.ver', 'compras.ver', 'caja.supervisar', 'costos.ver', 'reportes.ver', 'bitacora.ver'],
        ],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(array_merge(...array_values(self::GROUPS)));
    }

    public static function label(string $permission): string
    {
        foreach (self::GROUPS as $permissions) {
            if (isset($permissions[$permission])) {
                return $permissions[$permission];
            }
        }

        return $permission;
    }

    /**
     * Agrega los permisos implícitos y descarta los que no existen.
     *
     * @param  array<int, string>  $permissions
     * @return list<string>
     */
    public static function expand(array $permissions): array
    {
        $result = [];

        foreach ($permissions as $permission) {
            $result[] = $permission;
            array_push($result, ...(self::IMPLIES[$permission] ?? []));
        }

        $valid = array_values(array_intersect(self::all(), array_unique($result)));
        sort($valid);

        return $valid;
    }

    public static function roleLabel(string $role): string
    {
        return self::BASE_ROLES[$role]['label'] ?? ucfirst($role);
    }

    public static function isBaseRole(string $role): bool
    {
        return isset(self::BASE_ROLES[$role]);
    }
}
