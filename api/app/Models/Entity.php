<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use App\Support\TsQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ERD §3 `entities`. TIDAK ADA global scope keanggotaan di sini secara
 * sengaja — lihat tiga konteks akses eksplisit di bawah, dan docblock
 * panjang sebelum method `accessibleBy()`.
 *
 * Route binding publik memakai `slug` (CITEXT), bukan `id` auto-increment
 * (CLAUDE.md "Slug, QR Code, dan URL publik").
 */
class Entity extends Model
{
    use HasFactory, HasUlid, SoftDeletes;

    protected $fillable = [
        'slug', 'name', 'primary_category_id', 'short_description',
        'status', 'published_at', 'created_by',
    ];

    /** Bentuk katalog dan artikel di profil publik; cerminan CHECK di database. */
    public const PROFILE_LAYOUTS = ['list', 'grid'];

    /**
     * Sengaja di luar `$fillable`: penulisnya satu per kolom,
     * `updateLayout()` di `EntityCatalogController` dan
     * `EntityArticleController`, bukan formulir profil.
     */
    protected $attributes = [
        'catalog_layout' => 'list',
        'article_layout' => 'list',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Route model binding menerima SLUG (publik, PRD §9.2 aturan 9) ATAU
     * ULID (kontrak API §3: "Entitas di API dashboard | ulid") pada
     * parameter route YANG SAMA. Dua alasan dipertahankan sekaligus,
     * bukan satu:
     *
     * - Test yang sudah ada (`EntityIsolationTest`,
     *   `EntityIsolationViaJwtTest`, `PublicRouteNoGuardTest` — 27 test
     *   baseline tugas ini) memanggil `/api/entities/{slug}` dan WAJIB
     *   tidak berubah hasilnya (instruksi tugas: "jangan memerahkan satu
     *   pun").
     * - docs/api-contract.md §3 menetapkan identifier dashboard adalah
     *   `ulid`, bukan slug — klien baru (web) memakainya.
     *
     * Dicatat di laporan tugas sebagai keputusan yang disengaja, bukan
     * tebakan diam-diam.
     */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        if ($field !== null) {
            return parent::resolveRouteBindingQuery($query, $value, $field);
        }

        return $query->where('slug', $value)->orWhere('ulid', $value);
    }

    public function primaryCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'primary_category_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'entity_categories');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function entityMembers(): HasMany
    {
        return $this->hasMany(EntityMember::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'entity_members')
            ->withPivot(['entity_role_id', 'invited_by', 'accepted_at']);
    }

    public function entitySlugs(): HasMany
    {
        return $this->hasMany(EntitySlug::class);
    }

    public function entityDetail(): HasOne
    {
        return $this->hasOne(EntityDetail::class);
    }

    public function entityPages(): HasMany
    {
        return $this->hasMany(EntityPage::class);
    }

    public function entityPromo(): HasOne
    {
        return $this->hasOne(EntityPromo::class);
    }

    public function entityLinks(): HasMany
    {
        return $this->hasMany(EntityLink::class);
    }

    public function entityLocation(): HasOne
    {
        return $this->hasOne(EntityLocation::class);
    }

    public function entityMedia(): HasMany
    {
        return $this->hasMany(EntityMedia::class);
    }

    public function entityVerification(): HasOne
    {
        return $this->hasOne(EntityVerification::class);
    }

    /**
     * Phase 4 Tahap 2 — katalog produk & layanan (ERD perubahan 1).
     * Pemotongan untuk tampilan publik lewat `PlanVisibleSlice`, tidak
     * di sini — relasi ini hanya memuat baris, tidak memutuskan berapa
     * yang tampil.
     */
    public function entityCatalogItems(): HasMany
    {
        return $this->hasMany(EntityCatalogItem::class);
    }

    /**
     * Phase 4 Tahap 3 — artikel & publikasi (ERD perubahan 2). Sama
     * seperti `entityCatalogItems()`: pemotongan tampilan publik akibat
     * `articles_max` lewat `PlanVisibleSlice`, TIDAK di sini — relasi
     * ini hanya memuat baris (termasuk `draft`), tidak memutuskan
     * mana yang tampil.
     */
    public function entityArticles(): HasMany
    {
        return $this->hasMany(EntityArticle::class);
    }

    /**
     * Phase 4 Tahap 5 — formulir kustom (ERD perubahan 3). Pemotongan
     * tampilan publik akibat `custom_forms` lewat
     * `EntityFormService::publicSlice()`, TIDAK di sini.
     */
    public function entityForms(): HasMany
    {
        return $this->hasMany(EntityForm::class);
    }

    /**
     * ERD §5 `subscriptions` — satu baris per entitas. Entitas tanpa
     * baris di sini memakai paket default (`plans.is_default`), lihat
     * `FeatureResolver`. Relasi ini TIDAK menjawab "paket efektif" —
     * itu pekerjaan `FeatureResolver`, bukan Eloquent accessor di sini.
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /**
     * Pemilik entitas ini — anggota ber-role `owner` yang undangannya
     * SUDAH diterima (`accepted_at` terisi; undangan tertunda bukan
     * keanggotaan, lihat `User::entityMembershipFor()`). Dipakai untuk
     * MENGIRIM notifikasi penagihan (Phase 2 Tahap 6) — owner yang
     * bertanggung jawab atas pembayaran paket, bukan setiap anggota.
     *
     * Ini SALAH SATU tempat sah yang boleh memeriksa `slug` role
     * (CLAUDE.md: "soal kepemilikan" boleh, "soal wewenang" tidak) —
     * mencari SIAPA pemiliknya, bukan memutuskan wewenang berdasarkan
     * nama role.
     */
    public function ownerUser(): ?User
    {
        return $this->entityMembers()
            ->whereNotNull('accepted_at')
            ->whereHas('entityRole', fn (Builder $q) => $q->where('slug', 'owner'))
            ->with('user')
            ->first()
            ?->user;
    }

    /**
     * Konteks PUBLIK — siapapun boleh panggil, tidak menyaring
     * keanggotaan sama sekali. Dipakai direktori & profil publik.
     * Lihat CLAUDE.md "setiap akses ke data entitas tersaring
     * keanggotaan" — scope ini sengaja BUKAN jawaban untuk itu, ia
     * hanya menjawab "layak tampil ke pengunjung anonim".
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    /**
     * PENJAWAB TUNGGAL — konteks ANGGOTA: "entitas apa saja yang boleh
     * diakses user ini lewat entity_members". Dipakai di semua
     * controller dashboard entitas. JANGAN dipasang sebagai global
     * scope otomatis ke Entity:: — itu akan ikut menyaring query
     * direktori publik (anon wajib lihat semua entitas published) dan
     * query admin platform (admin wajib lihat semua entitas termasuk
     * non-published untuk moderasi).
     *
     * Konteks ADMIN PLATFORM tidak lewat method ini sama sekali — lihat
     * `EntityPolicy::before()` yang mengecek `platform_role_id` dulu
     * sebelum jatuh ke pengecekan keanggotaan.
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        return $query->whereHas('entityMembers', function (Builder $q) use ($user): void {
            // `whereNotNull('accepted_at')`: undangan yang belum diterima
            // bukan keanggotaan — aturan yang sama dengan
            // `User::entityMembershipFor()` dan
            // `PermissionResolver::entityMember()`. Tanpa ini, entitas
            // draft orang lain muncul di `GET /api/entities` milik siapa
            // pun yang kebetulan diundang.
            $q->where('user_id', $user->id)->whereNotNull('accepted_at');
        });
    }

    /**
     * docs/api-contract.md §7 Search — PostgreSQL FTS kolom
     * `search_vector` (tsvector tersimpan+generated, migration 000072)
     * dengan config `simple`, OR trigram similarity pada `name` untuk
     * toleransi salah ketik ringan, OR nama kategori primer (kontrak
     * §7: "yang dicari: nama entitas, deskripsi singkat, nama
     * kategori"). TIDAK memanggil `published()` sendiri — pemanggil
     * (SearchController/DirectoryController) WAJIB merangkainya,
     * supaya search dashboard admin (yang boleh melihat draft) tidak
     * diam-diam tersaring kalau suatu hari dipakai di sana. Lihat
     * peringatan kontrak §7: "Query search yang lupa published()
     * membocorkan draft".
     */
    public function scopeMatching(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        $tsQuery = TsQuery::toTsQuery($term);

        return $query->where(function (Builder $q) use ($term, $tsQuery): void {
            if ($tsQuery !== '') {
                $q->whereRaw("search_vector @@ to_tsquery('simple', ?)", [$tsQuery]);
            }

            $q->orWhereRaw('name % ?', [$term])
                ->orWhereHas('primaryCategory', function (Builder $categoryQuery) use ($term): void {
                    $categoryQuery->where('name', 'ILIKE', "%{$term}%");
                });
        });
    }

    /*
     * Sanitasi `to_tsquery` DIPINDAHKAN ke `App\Support\TsQuery::toTsQuery()`
     * (docs/phase3-progress.md §0.6, Tahap 2) — satu pemilik, dipakai
     * juga oleh `PublicService::scopeMatching()`. Jangan tulis salinan
     * kedua di sini.
     */
}
