<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Crea el catálogo de permisos y los roles base. Es idempotente: se puede
 * volver a correr para sincronizar los roles base sin tocar los personalizados.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permissions::all() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        // Permisos de versiones anteriores que ya no existen.
        Permission::whereNotIn('name', Permissions::all())->delete();

        foreach (Permissions::BASE_ROLES as $name => $definition) {
            $role = Role::findOrCreate($name, 'web');
            $role->forceFill(['label' => $definition['label'], 'description' => $definition['description']])->save();
            $role->syncPermissions(Permissions::expand($definition['permissions']));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
