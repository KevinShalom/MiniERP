<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /** Rol => permisos. El admin no necesita lista: Gate::before le da acceso total. */
    public const MATRIX = [
        'admin' => [],
        'vendedor' => ['ventas.gestionar', 'reportes.ver'],
        'almacen' => ['productos.gestionar', 'inventario.gestionar', 'compras.gestionar', 'reportes.ver'],
    ];

    public const PERMISSIONS = [
        'productos.gestionar',
        'inventario.gestionar',
        'ventas.gestionar',
        'compras.gestionar',
        'reportes.ver',
        'usuarios.gestionar',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::MATRIX as $role => $permissions) {
            Role::findOrCreate($role, 'web')->syncPermissions($permissions);
        }
    }
}
