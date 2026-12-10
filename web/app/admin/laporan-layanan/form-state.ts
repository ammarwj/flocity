/**
 * Bentuk state aksi tindak laporan. Sengaja TIDAK di `actions.ts` —
 * berkas `"use server"` hanya boleh mengekspor fungsi async (lihat
 * docblock sama di `app/admin/layanan/form-state.ts`, kejadian dua kali
 * sebelumnya di `/admin/kategori` dan `/admin/wilayah`).
 */
export type PublicServiceReportActionState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialPublicServiceReportActionState: PublicServiceReportActionState = {
  errors: {},
  message: null,
  success: false,
};
