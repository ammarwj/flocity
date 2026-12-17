/** Lihat catatan di `app/admin/iklan/form-state.ts` — kenapa bukan di `actions.ts`. */
export type AdvertiserFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialAdvertiserFormState: AdvertiserFormState = {
  errors: {},
  message: null,
  success: false,
};
