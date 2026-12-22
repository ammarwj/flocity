<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris = satu setelan yang DITIMPA super admin. Jangan dibaca
 * langsung: `App\Support\PlatformSettings` yang tahu default-nya, dan
 * baris yang absen berarti "ikut default", bukan "kosong".
 */
class PlatformSetting extends Model
{
    protected $fillable = ['key', 'value', 'updated_by'];
}
