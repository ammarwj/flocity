/**
 * Bentuk state form kategori layanan publik + nilai awalnya. Sengaja
 * TIDAK di `actions.ts` — lihat alasannya di
 * `app/admin/layanan/form-state.ts` (berkas `"use server"` hanya boleh
 * mengekspor fungsi async).
 */
export type PublicServiceCategoryFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialPublicServiceCategoryFormState: PublicServiceCategoryFormState = {
  errors: {},
  message: null,
  success: false,
};
