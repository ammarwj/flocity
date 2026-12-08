<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * ERD §2 — `scope` ('platform'|'entity') menjaga permission entitas
 * tidak terlekat ke role platform dan sebaliknya (lihat role_permissions
 * .role_scope). Kode mengenal permission lewat `slug`, bukan id.
 */
class Permission extends Model
{
    use HasFactory;

    protected $fillable = ['slug', 'scope', 'description'];
}
