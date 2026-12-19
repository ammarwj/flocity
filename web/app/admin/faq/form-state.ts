/**
 * State form FAQ + nilai awalnya. Sengaja TIDAK di `actions.ts`: berkas
 * `"use server"` hanya boleh mengekspor fungsi async — nilai lain dibungkus
 * Next.js jadi referensi server action, dan `useActionState` menerima
 * pembungkus itu (lihat `app/admin/kategori/form-state.ts`).
 */
export type FaqFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialFaqFormState: FaqFormState = {
  errors: {},
  message: null,
  success: false,
};
