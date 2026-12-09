/**
 * Bentuk state form wilayah + nilai awalnya.
 *
 * Sengaja TIDAK di `actions.ts`, alasan yang sama dengan
 * `app/admin/kategori/form-state.ts`: berkas `"use server"` hanya boleh
 * mengekspor fungsi async. Nilai non-fungsi dibungkus Next.js jadi
 * referensi server action, jadi `useActionState` menerima pembungkus itu
 * dan `state.errors` menjadi `undefined` pada render pertama.
 *
 * `bun run build` tidak menangkapnya — ini error runtime, bukan tipe.
 */
export type RegionFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  result: { code: string; name: string } | null;
};

export const initialRegionFormState: RegionFormState = {
  errors: {},
  message: null,
  result: null,
};
