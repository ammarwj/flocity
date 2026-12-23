<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ERD §3 `categories` — self-referencing, route binding publik via slug
 * (CLAUDE.md "Slug, QR Code, dan URL publik": jangan bocorkan id
 * auto-increment).
 */
class Category extends Model
{
    use HasFactory;

    protected $fillable = ['slug', 'name', 'parent_id', 'tint', 'icon', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function primaryEntities(): HasMany
    {
        return $this->hasMany(Entity::class, 'primary_category_id');
    }

    public function entities(): BelongsToMany
    {
        return $this->belongsToMany(Entity::class, 'entity_categories');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
