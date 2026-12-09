"use client";

import type { ApiResource, District, Province, Regency, Village } from "@/lib/api/types";

/**
 * Wilayah berjenjang untuk form yang DIISI user (lokasi entitas) butuh
 * fetch bertahap saat user memilih — province dulu, baru regency, dst —
 * yang hanya bisa terjadi di client component. `lib/api/regions.ts`
 * (dengan `"use cache"`) tidak bisa dipanggil dari sana (directive server
 * component saja).
 *
 * Keputusan: fetch langsung ke `NEXT_PUBLIC_API_BASE_URL` di sini, BUKAN
 * lewat Route Handler proxy. Alasannya: `/api/regions/*` di Laravel sudah
 * rute **publik** (routes/api.php — di luar grup `auth:api`), tidak butuh
 * token, dan CORS API sudah mengizinkan origin web lewat `FRONTEND_URL`
 * (api/config/cors.php). Proxy hanya masuk akal untuk endpoint yang butuh
 * cookie httpOnly (auth) atau body biner (QR) — di sini tidak ada
 * keduanya, jadi proxy cuma menambah hop tanpa manfaat.
 *
 * Base URL tetap dari `NEXT_PUBLIC_API_BASE_URL` (prefiks itu memang
 * untuk nilai yang aman di browser, CLAUDE.md "Alamat & lingkungan") —
 * bukan hardcode.
 */
function getApiBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL;
  if (!baseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL belum di-set — lihat web/.env.example.");
  }
  return baseUrl;
}

async function getJson<T>(path: string): Promise<T> {
  const res = await fetch(`${getApiBaseUrl()}${path}`, {
    headers: { Accept: "application/json" },
  });
  if (!res.ok) {
    throw new Error(`Gagal memuat data wilayah (${res.status}).`);
  }
  return (await res.json()) as T;
}

export async function getProvincesClient(): Promise<Province[]> {
  const res = await getJson<ApiResource<Province[]>>("/api/regions/provinces");
  return res.data;
}

export async function getRegenciesClient(provinceCode: string): Promise<Regency[]> {
  const res = await getJson<ApiResource<Regency[]>>(
    `/api/regions/provinces/${provinceCode}/regencies`
  );
  return res.data;
}

export async function getDistrictsClient(regencyCode: string): Promise<District[]> {
  const res = await getJson<ApiResource<District[]>>(
    `/api/regions/regencies/${regencyCode}/districts`
  );
  return res.data;
}

export async function getVillagesClient(districtCode: string): Promise<Village[]> {
  const res = await getJson<ApiResource<Village[]>>(
    `/api/regions/districts/${districtCode}/villages`
  );
  return res.data;
}
