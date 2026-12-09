/**
 * Bentuk state form kategori + nilai awalnya.
 *
 * Sengaja TIDAK di `actions.ts`. Berkas `"use server"` hanya boleh
 * mengekspor fungsi async — setiap ekspor lain dibungkus Next.js jadi
 * referensi server action, bukan dikirim sebagai nilainya. Akibatnya
 * `useActionState(action, initialCategoryFormState)` menerima objek
 * pembungkus, `state.errors` jadi `undefined`, dan render pertama
 * langsung melempar `TypeError: Cannot read properties of undefined`.
 *
 * Gejalanya menyesatkan: `bun run build` hijau (ini error runtime, bukan
 * tipe), halaman membalas 200, dan yang terlihat hanya overlay error
 * Next.js dengan tombol "Reload"/"Back". Ditemukan 2026-12-09 lewat
 * pengukuran CDP yang menandai dua tombol 32px — tombol overlay itu.
 */
export type CategoryFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialCategoryFormState: CategoryFormState = {
  errors: {},
  message: null,
  success: false,
};
