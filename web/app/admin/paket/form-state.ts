/**
 * Bentuk state form paket + nilai awalnya.
 *
 * Sengaja TIDAK di `actions.ts`, alasan yang sama dengan
 * `app/admin/kategori/form-state.ts` dan `app/admin/wilayah/form-state.ts`:
 * berkas `"use server"` hanya boleh mengekspor fungsi async. Nilai
 * non-fungsi (`export const initialPlanFormState = {...}`) dibungkus
 * Next.js jadi referensi server action, bukan dikirim sebagai nilainya —
 * `useActionState(action, initialPlanFormState)` lalu menerima pembungkus
 * itu, `state.errors` jadi `undefined` di render pertama, dan render
 * langsung melempar `TypeError: Cannot read properties of undefined`.
 *
 * `bun run build` HIJAU karena ini error runtime, bukan tipe — halaman
 * tetap membalas 200 dan yang terlihat hanya overlay error Next.js.
 * Sudah terjadi dua kali di repo ini (`/admin/kategori`, `/admin/wilayah`).
 * Halaman paket punya paling banyak form di seluruh dashboard admin —
 * jangan jadi yang ketiga.
 */
export type PlanFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialPlanFormState: PlanFormState = {
  errors: {},
  message: null,
  success: false,
};

/**
 * State editor batas fitur (`PUT .../features`, sync bukan merge).
 * Dipisah dari `PlanFormState` karena dialognya berbeda dan tidak
 * berbagi field error dengan form data paket.
 */
export type PlanFeaturesFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialPlanFeaturesFormState: PlanFeaturesFormState = {
  errors: {},
  message: null,
  success: false,
};

/** State form katalog feature key (`StoreFeatureRequest`/`UpdateFeatureRequest`). */
export type FeatureFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialFeatureFormState: FeatureFormState = {
  errors: {},
  message: null,
  success: false,
};
