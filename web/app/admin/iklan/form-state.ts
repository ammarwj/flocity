/**
 * Bentuk state form iklan + nilai awalnya. Sengaja TIDAK di `actions.ts`:
 * berkas `"use server"` hanya boleh mengekspor fungsi async, ekspor lain
 * dibungkus Next.js jadi referensi server action (lihat catatan di
 * `app/admin/layanan/form-state.ts` — sudah terjadi dua kali).
 */
export type AdFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialAdFormState: AdFormState = {
  errors: {},
  message: null,
  success: false,
};
