import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type { ApiResource, CatalogItem } from "@/lib/api/types";

/**
 * Pembungkus `apiFetchAuthed` khusus katalog dashboard (Phase 4 Tahap 2,
 * docs/phase4-progress.md — cerminan `EntityCatalogController::index()`).
 * Satu pembaca untuk pertanyaan "item katalog apa yang dimiliki entitas
 * ini", dipanggil dari server component `katalog/page.tsx` untuk data
 * awal — mutasi (tambah/ubah/hapus/urutkan/unggah gambar) lewat Route
 * Handler `app/api/entities/[ulid]/catalog/**`, pola yang sama dengan
 * `app/api/entities/[ulid]/media/route.ts`, karena `CatalogManager`
 * adalah client component yang perlu memanggil lewat `fetch` biasa
 * (cookie httpOnly tidak bisa dibaca di sana).
 */
export async function listCatalogItems(ulid: string): Promise<CatalogItem[]> {
  const res = await apiFetchAuthed<ApiResource<CatalogItem[]>>(
    `/api/entities/${ulid}/catalog`
  );
  return res.data;
}
