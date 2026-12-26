"use server";

import { redirect } from "next/navigation";
import { revalidatePath, updateTag } from "next/cache";
import {
  createAdminPublicService,
  deleteAdminPublicService,
  publishAdminPublicService,
  unpublishAdminPublicService,
  updateAdminPublicService,
  verifyAdminPublicService,
} from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { AdminPublicServiceInput } from "@/lib/api/admin-types";
import type { PublicServiceActionState, PublicServiceFormState } from "./form-state";

const OPERATING_HOURS_DAYS = ["mon", "tue", "wed", "thu", "fri", "sat", "sun"] as const;

function readOptionalString(formData: FormData, key: string): string | null {
  const value = String(formData.get(key) ?? "").trim();
  return value === "" ? null : value;
}

/**
 * Nomor alternatif diisi SATU PER BARIS di satu textarea, bukan daftar
 * input yang ditambah/kurangi dinamis — `alt_phones` di API sudah
 * dibatasi maksimal 5 elemen (`ValidatesOperatingHours::altPhonesRules`,
 * docs/phase3-progress.md Tahap 3), jadi baris ke-6 dan seterusnya
 * dibuang di sini sebelum sampai ke server.
 */
function readAltPhones(formData: FormData): string[] | null {
  const raw = String(formData.get("alt_phones_text") ?? "");
  const lines = raw
    .split("\n")
    .map((line) => line.trim())
    .filter((line) => line.length > 0)
    .slice(0, 5);
  return lines.length > 0 ? lines : null;
}

/**
 * Cerminan bentuk yang divalidasi `ValidatesOperatingHours` (API):
 * objek berkunci `mon`..`sun`, nilainya `null` (tutup) atau
 * `{open, close}`, plus `always_open` opsional. Hari yang kedua
 * inputnya kosong dan tidak ditandai "Tutup" dikirim sebagai `null`
 * juga — formulir ini tidak punya keadaan "belum diisi" untuk jam
 * operasional, hanya "tutup" atau "buka jam sekian".
 */
function readOperatingHours(formData: FormData): Record<string, unknown> | null {
  const alwaysOpen = formData.get("operating_hours_always_open") === "on";
  const result: Record<string, unknown> = {};
  let hasContent = alwaysOpen;

  for (const day of OPERATING_HOURS_DAYS) {
    const open = String(formData.get(`operating_hours_${day}_open`) ?? "").trim();
    const close = String(formData.get(`operating_hours_${day}_close`) ?? "").trim();

    if (open && close) {
      result[day] = { open, close };
      hasContent = true;
    } else {
      result[day] = null;
    }
  }

  if (alwaysOpen) result.always_open = true;

  return hasContent ? result : null;
}

function buildInput(formData: FormData): AdminPublicServiceInput {
  return {
    name: String(formData.get("name") ?? "").trim(),
    category: String(formData.get("category") ?? "").trim(),
    phone: String(formData.get("phone") ?? "").trim(),
    description: readOptionalString(formData, "description"),
    alt_phones: readAltPhones(formData),
    website_url: readOptionalString(formData, "website_url"),
    address: readOptionalString(formData, "address"),
    source: readOptionalString(formData, "source"),
    operating_hours: readOperatingHours(formData),
    province_code: readOptionalString(formData, "province_code"),
    regency_code: readOptionalString(formData, "regency_code"),
    district_code: readOptionalString(formData, "district_code"),
    village_code: readOptionalString(formData, "village_code"),
  };
}

export async function createPublicServiceAction(
  _prevState: PublicServiceFormState,
  formData: FormData
): Promise<PublicServiceFormState> {
  let ulid: string;
  try {
    const service = await createAdminPublicService(buildInput(formData));
    ulid = service.ulid;
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }

  revalidatePath("/admin/layanan");
  redirect(`/admin/layanan/${ulid}`);
}

export async function updatePublicServiceAction(
  ulid: string,
  _prevState: PublicServiceFormState,
  formData: FormData
): Promise<PublicServiceFormState> {
  try {
    await updateAdminPublicService(ulid, buildInput(formData));
    revalidatePath("/admin/layanan");
    revalidatePath(`/admin/layanan/${ulid}`);
    updateTag("public-services-home");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}

export async function deletePublicServiceAction(ulid: string): Promise<{ message: string | null }> {
  try {
    await deleteAdminPublicService(ulid);
  } catch (error) {
    if (error instanceof ApiError) return { message: error.message };
    throw error;
  }

  revalidatePath("/admin/layanan");
  updateTag("public-services-home");
  redirect("/admin/layanan");
}

/**
 * Dipanggil langsung dari client component (pola `decideVerificationAction`
 * + `VerificationDecision`, BUKAN `useActionState` — tidak ada field
 * form di sini). Menolak 422 ber-field `source`/`last_verified_at`
 * kalau belum layak terbit — ditangkap di `errors` dan ditampilkan
 * INLINE di pemanggil, bukan toast (docs/phase3-progress.md §0.4,
 * instruksi tugas: "422 publish bukan error tak terduga"). Admin
 * ber-`manage`-saja (tanpa `publish`) mendapat 403 di sini juga;
 * pesannya diteruskan apa adanya dari API, bukan ditebak dari role di
 * klien.
 */
export async function publishPublicServiceAction(ulid: string): Promise<PublicServiceActionState> {
  try {
    await publishAdminPublicService(ulid);
    revalidatePath("/admin/layanan");
    revalidatePath(`/admin/layanan/${ulid}`);
    updateTag("public-services-home");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}

export async function unpublishPublicServiceAction(ulid: string): Promise<PublicServiceActionState> {
  try {
    await unpublishAdminPublicService(ulid);
    revalidatePath("/admin/layanan");
    revalidatePath(`/admin/layanan/${ulid}`);
    updateTag("public-services-home");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}

/**
 * Tanpa body: `verified_by` SELALU aktor yang login, dibaca server
 * dari token — tidak ada jalan mengirim aktor lain dari sini (§0.1).
 */
export async function verifyPublicServiceAction(ulid: string): Promise<PublicServiceActionState> {
  try {
    await verifyAdminPublicService(ulid);
    revalidatePath("/admin/layanan");
    revalidatePath(`/admin/layanan/${ulid}`);
    updateTag("public-services-home");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}
