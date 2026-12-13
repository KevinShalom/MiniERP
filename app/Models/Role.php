<?php

namespace App\Models;

use App\Support\Permissions;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Rol al estilo Discord: nombre visible, color y posición en la jerarquía.
 * Un usuario puede tener varios; sus permisos se suman.
 *
 * @property string|null $label
 * @property string|null $description
 * @property string $color
 * @property int $position
 */
class Role extends SpatieRole
{
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function displayName(): string
    {
        return $this->label ?: ucfirst($this->name);
    }

    public function hex(): string
    {
        return Permissions::COLORS[$this->color] ?? Permissions::COLORS['zinc'];
    }

    public function isEveryone(): bool
    {
        return $this->name === Permissions::EVERYONE;
    }

    public function isBase(): bool
    {
        return Permissions::isBaseRole($this->name);
    }
}
