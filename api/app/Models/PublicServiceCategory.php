<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PublicServiceCategory extends Model
{
    use HasFactory;

    protected $fillable = ['slug', 'name', 'icon', 'sort_order'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function publicServices(): HasMany
    {
        return $this->hasMany(PublicService::class, 'category_id');
    }
}
