"use server";

import { redirect } from "next/navigation";
import { revalidatePath, updateTag } from "next/cache";
import {
  createAdvertisement,
  deleteAdvertisement,
  pauseAdvertisement,
  publishAdvertisement,
  rejectAdvertisement,
  updateAdvertisement,
} from "@/lib/api/admin-ads";
import { ApiError, isNotFound } from "@/lib/api/client";
import { getPublicEntity } from "@/lib/api/directory";
import { fromWibInput } from "@/lib/ads-format";
import type { AdminAdvertisementInput, AdPlacement } from "@/lib/api/admin-types";
import type { AdFormState } from "./form-state";

function fail(error: unknown): AdFormState {
  if (error instanceof ApiError) {
    return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
  }
  throw error;
}

/**
 * Admin mengetik ALAMAT entitas (`warung-kopi-uji`, atau salinan URL
 * profilnya), bukan kode internal. API butuh ULID dan hanya menerima
 * entitas `published` — endpoint profil publik menjawab keduanya sekaligus
 * (404 untuk draft), jadi ia dipakai sebagai penerjemah, bukan aturan baru.
 */
async function resolveEntityUlid(raw: string): Promise<{ ulid: string } | { error: string }> {
  const slug = raw.trim().replace(/\/+$/, "").split("/").pop() ?? "";
  if (!slug) return { error: "Isi alamat entitas tujuan." };
  try {
    const entity = await getPublicEntity(slug);
    return { ulid: entity.id };
  } catch (error) {
    if (isNotFound(error)) {
      return { error: "Entitas dengan alamat ini tidak ditemukan atau belum dipublikasikan." };
    }
    throw error;
  }
}

async function buildInput(
  formData: FormData
): Promise<{ input: AdminAdvertisementInput } | { errors: Record<string, string[]> }> {
  const destination = String(formData.get("destination") ?? "url");
  const input: AdminAdvertisementInput = {
    advertiser: String(formData.get("advertiser") ?? ""),
    title: String(formData.get("title") ?? "").trim(),
    placement: String(formData.get("placement") ?? "") as AdPlacement,
    starts_at: formData.get("starts_at") ? fromWibInput(String(formData.get("starts_at"))) : "",
    ends_at: formData.get("ends_at") ? fromWibInput(String(formData.get("ends_at"))) : "",
  };

  if (destination === "entity") {
    const resolved = await resolveEntityUlid(String(formData.get("target_entity") ?? ""));
    if ("error" in resolved) return { errors: { target_entity: [resolved.error] } };
    input.target_entity = resolved.ulid;
  } else {
    input.target_url = String(formData.get("target_url") ?? "").trim();
  }

  return { input };
}

function touchAds(ulid?: string) {
  revalidatePath("/admin/iklan");
  if (ulid) revalidatePath(`/admin/iklan/${ulid}`);
  // Slot publik dicache (`getAds`, tag "ads"): tanpa ini admin yang
  // menayangkan atau menjeda iklan menunggu TTL untuk melihat hasilnya.
  updateTag("ads");
}

export async function createAdvertisementAction(
  _prev: AdFormState,
  formData: FormData
): Promise<AdFormState> {
  const built = await buildInput(formData);
  if ("errors" in built) return { errors: built.errors, message: null, success: false };

  let ulid: string;
  try {
    ulid = (await createAdvertisement(built.input)).ulid;
  } catch (error) {
    return fail(error);
  }

  touchAds();
  redirect(`/admin/iklan/${ulid}`);
}

export async function updateAdvertisementAction(
  ulid: string,
  _prev: AdFormState,
  formData: FormData
): Promise<AdFormState> {
  const built = await buildInput(formData);
  if ("errors" in built) return { errors: built.errors, message: null, success: false };

  try {
    await updateAdvertisement(ulid, built.input);
  } catch (error) {
    return fail(error);
  }

  touchAds(ulid);
  return { errors: {}, message: null, success: true };
}

export async function deleteAdvertisementAction(ulid: string): Promise<{ message: string | null }> {
  try {
    await deleteAdvertisement(ulid);
  } catch (error) {
    if (error instanceof ApiError) return { message: error.message };
    throw error;
  }

  touchAds();
  redirect("/admin/iklan");
}

/**
 * Publikasi & jeda dipanggil langsung dari `onClick` (tidak ada field
 * form). 422 ber-field (`media`, `target_url`, `ends_at`, `status`)
 * dikembalikan di `errors` dan ditampilkan INLINE oleh pemanggil — itu
 * keadaan normal ("banner belum diunggah"), bukan error tak terduga.
 */
export async function publishAdvertisementAction(ulid: string): Promise<AdFormState> {
  try {
    await publishAdvertisement(ulid);
  } catch (error) {
    return fail(error);
  }
  touchAds(ulid);
  return { errors: {}, message: null, success: true };
}

export async function rejectAdvertisementAction(ulid: string, reason: string): Promise<AdFormState> {
  try {
    await rejectAdvertisement(ulid, reason);
  } catch (error) {
    return fail(error);
  }
  touchAds(ulid);
  return { errors: {}, message: null, success: true };
}

export async function pauseAdvertisementAction(ulid: string): Promise<AdFormState> {
  try {
    await pauseAdvertisement(ulid);
  } catch (error) {
    return fail(error);
  }
  touchAds(ulid);
  return { errors: {}, message: null, success: true };
}
