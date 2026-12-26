"use server";

import { revalidatePath } from "next/cache";
import { updateEntityLocation } from "@/lib/api/entities";
import { ApiError } from "@/lib/api/client";

export type UpdateLocationState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export async function updateLocationAction(
  ulid: string,
  _prevState: UpdateLocationState,
  formData: FormData
): Promise<UpdateLocationState> {
  const address = String(formData.get("address") ?? "").trim();
  const mapsUrl = String(formData.get("maps_url") ?? "").trim();
  const provinceCode = String(formData.get("province_code") ?? "").trim();
  const regencyCode = String(formData.get("regency_code") ?? "").trim();
  const districtCode = String(formData.get("district_code") ?? "").trim();
  const villageCode = String(formData.get("village_code") ?? "").trim();

  try {
    await updateEntityLocation(ulid, {
      address: address || null,
      maps_url: mapsUrl || null,
      province_code: provinceCode || null,
      regency_code: regencyCode || null,
      district_code: districtCode || null,
      village_code: villageCode || null,
    });
    revalidatePath(`/dashboard/entitas/${ulid}/lokasi`);
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}
