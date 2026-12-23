/**
 * State form "Tambah pengguna" + nilai awalnya.
 *
 * Sengaja TIDAK di `actions.ts`: berkas `"use server"` hanya boleh
 * mengekspor fungsi async (lihat `app/admin/wilayah/form-state.ts`).
 */
export type CreateUserFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
  /** Email akun yang baru dibuat, untuk toast. */
  createdEmail: string | null;
};

export const initialCreateUserFormState: CreateUserFormState = {
  errors: {},
  message: null,
  success: false,
  createdEmail: null,
};
