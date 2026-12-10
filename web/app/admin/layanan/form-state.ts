/**
 * Bentuk state form layanan publik + nilai awalnya.
 *
 * Sengaja TIDAK di `actions.ts`. Berkas `"use server"` hanya boleh
 * mengekspor fungsi async — setiap ekspor lain dibungkus Next.js jadi
 * referensi server action, bukan dikirim sebagai nilainya. Sudah
 * terjadi dua kali di project ini (`/admin/kategori`, `/admin/wilayah`):
 * `bun run build` tetap hijau (error runtime, bukan tipe), halaman
 * membalas 200, dan yang terlihat hanya overlay error Next.js.
 */
export type PublicServiceFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialPublicServiceFormState: PublicServiceFormState = {
  errors: {},
  message: null,
  success: false,
};

/**
 * State aksi tanpa field (verifikasi, terbitkan, batalkan terbit).
 * `errors` tetap ada: `publish` membalas 422 ber-field `source`/
 * `last_verified_at` saat layanan belum layak terbit (§0.1) — itu
 * keadaan normal, ditampilkan inline, bukan dilempar sebagai exception
 * tak terduga.
 */
export type PublicServiceActionState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialPublicServiceActionState: PublicServiceActionState = {
  errors: {},
  message: null,
  success: false,
};
