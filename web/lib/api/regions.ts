import { cacheLife, cacheTag } from "next/cache";
import { apiGet } from "@/lib/api/client";
import type { ApiResource, District, Province, Regency, Village } from "@/lib/api/types";

/**
 * Data wilayah (provinces → regencies → districts → villages) bersifat
 * nasional dan hampir tidak pernah berubah — `cacheLife("days")` cukup
 * lama tanpa membuat perubahan administratif (pemekaran daerah) terjebak
 * permanen, karena tetap ada `expire` di profil "days" (skill cache Next.js).
 */

export async function getProvinces(): Promise<Province[]> {
  "use cache";
  cacheLife("days");
  cacheTag("regions");

  const res = await apiGet<ApiResource<Province[]>>("/api/regions/provinces");
  return res.data;
}

export async function getRegencies(provinceCode: string): Promise<Regency[]> {
  "use cache";
  cacheLife("days");
  cacheTag("regions");

  const res = await apiGet<ApiResource<Regency[]>>(
    `/api/regions/provinces/${provinceCode}/regencies`
  );
  return res.data;
}

export async function getDistricts(regencyCode: string): Promise<District[]> {
  "use cache";
  cacheLife("days");
  cacheTag("regions");

  const res = await apiGet<ApiResource<District[]>>(
    `/api/regions/regencies/${regencyCode}/districts`
  );
  return res.data;
}

export async function getVillages(districtCode: string): Promise<Village[]> {
  "use cache";
  cacheLife("days");
  cacheTag("regions");

  const res = await apiGet<ApiResource<Village[]>>(
    `/api/regions/districts/${districtCode}/villages`
  );
  return res.data;
}
