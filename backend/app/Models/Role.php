<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Spatie\Permission\Models\Role as SpatieRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class Role extends SpatieRole
{
    use HasFactory , HasUuids;

    protected $fillable = [
        'id',
        'name',
        'guard_name',
    ];

    public function resolveRouteBinding($value, $field = null)
    {
        if ($field !== null) {
            return parent::resolveRouteBinding($value, $field);
        }

        return $this->newQuery()
            ->where('guard_name', 'api')
            ->where(fn ($query) => Str::isUuid((string) $value)
                ? $query->whereKey($value)
                : $query->where('name', $value))
            ->firstOrFail();
    }
}