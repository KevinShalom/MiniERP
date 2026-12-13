<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Rol con nombre visible y descripción, para el editor de roles.
 *
 * @property string|null $label
 * @property string|null $description
 */
class Role extends SpatieRole
{
    public function displayName(): string
    {
        return $this->label ?: ucfirst($this->name);
    }
}
