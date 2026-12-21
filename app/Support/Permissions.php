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
            'precios.gestionar' => 'Listas de precios y descuentos sin límite',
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
            'bancos.ver' => 'Ver cuentas, movimientos y flujo de efectivo',
            'bancos.gestionar' => 'Registrar gastos, transferencias y conciliar',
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
        'precios.gestionar' => ['ventas.ver', 'productos.ver'],
        'pos.usar' => ['productos.ver'],
        'caja.supervisar' => ['productos.ver'],
        'compras.ver' => ['productos.ver'],
        'compras.gestionar' => ['compras.ver', 'productos.ver'],
        'cobranza.gestionar' => ['ventas.ver', 'productos.ver'],
        'pagos.gestionar' => ['compras.ver', 'productos.ver'],
        'bancos.gestionar' => ['bancos.ver'],
    ];

    /** Roles base: no se pueden borrar ni renombrar desde la interfaz. */
    public const BASE_ROLES = [
        'admin' => ['color' => 'red', 'position' => 8, 'label' => 'Administrador', 'description' => 'Acceso total, incluidos usuarios y permisos.', 'permissions' => []],
        'gerente' => [
            'color' => 'violet',
            'position' => 7,
            'label' => 'Gerente',
            'description' => 'Ve y opera todo el negocio, pero no administra usuarios.',
            'permissions' => [
                'productos.gestionar', 'inventario.gestionar', 'ventas.gestionar', 'devoluciones.gestionar', 'precios.gestionar',
                'pos.usar', 'caja.supervisar', 'compras.gestionar', 'cobranza.gestionar', 'pagos.gestionar', 'bancos.gestionar',
                'costos.ver', 'reportes.ver', 'bitacora.ver',
            ],
        ],
        'vendedor' => [
            'color' => 'sky',
            'position' => 4,
            'label' => 'Vendedor',
            'description' => 'Cotiza, vende, cobra y hace devoluciones. No ve costos ni márgenes.',
            'permissions' => ['inventario.ver', 'ventas.gestionar', 'devoluciones.gestionar', 'cobranza.gestionar', 'pos.usar', 'reportes.ver'],
        ],
        'cajero' => [
            'color' => 'teal',
            'position' => 3,
            'label' => 'Cajero',
            'description' => 'Solo punto de venta y su propio corte de caja.',
            'permissions' => ['pos.usar'],
        ],
        'almacen' => [
            'color' => 'amber',
            'position' => 5,
            'label' => 'Almacén',
            'description' => 'Productos, existencias, traspasos y compras.',
            'permissions' => ['productos.gestionar', 'inventario.gestionar', 'compras.gestionar', 'costos.ver', 'reportes.ver'],
        ],
        'finanzas' => [
            'color' => 'emerald',
            'position' => 6,
            'label' => 'Finanzas',
            'description' => 'Cobranza, cuentas por pagar, caja y bancos, cortes y reportes. No toca inventario.',
            'permissions' => ['ventas.ver', 'compras.ver', 'cobranza.gestionar', 'pagos.gestionar', 'bancos.gestionar', 'caja.supervisar', 'costos.ver', 'reportes.ver'],
        ],
        'consulta' => [
            'color' => 'zinc',
            'position' => 2,
            'label' => 'Consulta',
            'description' => 'Solo lectura de todo, para socios o auditores.',
            'permissions' => ['productos.ver', 'inventario.ver', 'ventas.ver', 'compras.ver', 'caja.supervisar', 'bancos.ver', 'costos.ver', 'reportes.ver', 'bitacora.ver'],
        ],
        // Lo tienen todos los usuarios y siempre está hasta abajo en la jerarquía.
        self::EVERYONE => [
            'color' => 'zinc',
            'position' => 0,
            'label' => '@todos',
            'description' => 'Lo tienen todos los usuarios. Sus permisos aplican a cualquiera que inicie sesión.',
            'permissions' => [],
        ],
    ];

    /** Rol que se asigna solo a cada usuario y no se puede quitar ni borrar. */
    public const EVERYONE = 'todos';

    /** Colores disponibles para los roles (nombre de Flux => hex para el punto de color). */
    public const COLORS = [
        'red' => '#ef4444', 'orange' => '#f97316', 'amber' => '#f59e0b', 'yellow' => '#eab308', 'lime' => '#84cc16',
        'green' => '#22c55e', 'emerald' => '#10b981', 'teal' => '#14b8a6', 'cyan' => '#06b6d4', 'sky' => '#0ea5e9',
        'blue' => '#3b82f6', 'indigo' => '#6366f1', 'violet' => '#8b5cf6', 'purple' => '#a855f7', 'fuchsia' => '#d946ef',
        'pink' => '#ec4899', 'rose' => '#f43f5e', 'zinc' => '#71717a',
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
