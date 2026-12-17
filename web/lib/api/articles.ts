import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type { ApiResource, Article } from "@/lib/api/types";

/**
 * Pembungkus `apiFetchAuthed` khusus artikel dashboard (Phase 4 Tahap 3,
 * docs/phase4-progress.md — cerminan `EntityArticleController::index()`).
 * Satu pembaca untuk pertanyaan "artikel apa yang dimiliki entitas ini",
 * dipanggil dari server component `artikel/page.tsx` untuk data awal —
 * mutasi (tambah/ubah/hapus/terbitkan/batalkan terbit/unggah cover) lewat
 * Route Handler `app/api/entities/[ulid]/articles/**`, pola yang sama
 * dengan `lib/api/catalog.ts`, karena `ArticleManager` adalah client
 * component yang perlu memanggil lewat `fetch` biasa (cookie httpOnly
 * tidak bisa dibaca di sana).
 */
export async function listArticles(ulid: string): Promise<Article[]> {
  const res = await apiFetchAuthed<ApiResource<Article[]>>(`/api/entities/${ulid}/articles`);
  return res.data;
}
