/**
 * State form tautan footer + nilai awalnya. Sengaja TIDAK di `actions.ts`:
 * berkas `"use server"` hanya boleh mengekspor fungsi async (lihat
 * `app/admin/kategori/form-state.ts`).
 */
export type FooterLinkFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialFooterLinkFormState: FooterLinkFormState = {
  errors: {},
  message: null,
  success: false,
};
