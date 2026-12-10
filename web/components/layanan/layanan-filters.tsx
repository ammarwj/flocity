"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState, type FormEvent } from "react";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  getDistrictsClient,
  getRegenciesClient,
  getVillagesClient,
} from "@/lib/api/regions-client";
import type {
  District,
  Province,
  PublicServiceCategory,
  Regency,
  Village,
} from "@/lib/api/types";

/**
 * Form filter `/layanan` — satu-satunya bagian interaktif di halaman
 * (skill design-system, invarian halaman publik server-rendered). Pola
 * sama dengan `DirectoryFilters` (pencarian nama + kategori di URL),
 * diperluas dengan wilayah BERJENJANG (province → regency → district →
 * village) memakai `lib/api/regions-client.ts` yang sama dipakai
 * `EditLocationForm` — cascading fetch client-side, bukan slugifier atau
 * klien wilayah baru.
 *
 * Tidak ada filter `emergency` di sini — halaman darurat adalah rute
 * terpisah (`/layanan/darurat`) yang sudah tersaring `is_emergency` di
 * server, bukan toggle di form yang sama.
 */
export function LayananFilters({
  categories,
  provinces,
}: {
  categories: PublicServiceCategory[];
  provinces: Province[];
}) {
  const router = useRouter();
  const searchParams = useSearchParams();

  const [q, setQ] = useState(searchParams.get("q") ?? "");
  const [category, setCategory] = useState(searchParams.get("category") ?? "");
  const [provinceCode, setProvinceCode] = useState(searchParams.get("province") ?? "");
  const [regencyCode, setRegencyCode] = useState(searchParams.get("regency") ?? "");
  const [districtCode, setDistrictCode] = useState(searchParams.get("district") ?? "");
  const [villageCode, setVillageCode] = useState(searchParams.get("village") ?? "");

  const [regencies, setRegencies] = useState<Regency[]>([]);
  const [districts, setDistricts] = useState<District[]>([]);
  const [villages, setVillages] = useState<Village[]>([]);

  // Muat anak awal dari parameter URL (kalau ada) supaya dropdown yang
  // sudah terisi lewat tautan berbagi tetap menampilkan opsinya — sama
  // alasan dengan `EditLocationForm`.
  useEffect(() => {
    if (provinceCode) {
      getRegenciesClient(provinceCode).then(setRegencies).catch(() => setRegencies([]));
    }
    if (regencyCode) {
      getDistrictsClient(regencyCode).then(setDistricts).catch(() => setDistricts([]));
    }
    if (districtCode) {
      getVillagesClient(districtCode).then(setVillages).catch(() => setVillages([]));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  async function handleProvinceChange(value: string) {
    setProvinceCode(value);
    setRegencyCode("");
    setDistrictCode("");
    setVillageCode("");
    setDistricts([]);
    setVillages([]);
    setRegencies(value ? await getRegenciesClient(value) : []);
  }

  async function handleRegencyChange(value: string) {
    setRegencyCode(value);
    setDistrictCode("");
    setVillageCode("");
    setVillages([]);
    setDistricts(value ? await getDistrictsClient(value) : []);
  }

  async function handleDistrictChange(value: string) {
    setDistrictCode(value);
    setVillageCode("");
    setVillages(value ? await getVillagesClient(value) : []);
  }

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const params = new URLSearchParams();
    if (q) params.set("q", q);
    if (category) params.set("category", category);
    if (provinceCode) params.set("province", provinceCode);
    if (regencyCode) params.set("regency", regencyCode);
    if (districtCode) params.set("district", districtCode);
    if (villageCode) params.set("village", villageCode);
    router.push(`/layanan${params.toString() ? `?${params}` : ""}`);
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2.5 rounded-pill bg-white p-2.5 shadow-fc-search max-[900px]:flex-col max-[900px]:items-stretch max-[900px]:rounded-[28px]">
        <Input
          aria-label="Cari nama layanan"
          placeholder="Cari nama layanan"
          value={q}
          onChange={(event) => setQ(event.target.value)}
          className="h-13 min-h-[46px] flex-1 basis-60 border-0 shadow-none focus-visible:border-transparent max-[900px]:basis-full"
        />

        <Select value={category} onValueChange={(value) => setCategory(value ?? "")}>
          <SelectTrigger
            aria-label="Filter kategori"
            className="h-13 min-h-[46px] flex-1 basis-40 border-0 shadow-none max-[900px]:basis-full max-[900px]:w-full"
          >
            <SelectValue placeholder="Semua kategori" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="">Semua kategori</SelectItem>
            {categories.map((item) => (
              <SelectItem key={item.slug} value={item.slug}>
                {item.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>

        <Button type="submit" className="px-9 max-[900px]:w-full">
          Cari
        </Button>
      </div>

      <div className="rounded-float bg-fc-surface p-4 shadow-fc-card">
        <p className="mb-3 text-fc-body-sm text-fc-muted">Filter wilayah</p>
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Select value={provinceCode} onValueChange={(value) => handleProvinceChange(value ?? "")}>
            <SelectTrigger aria-label="Filter provinsi" className="w-full">
              <SelectValue placeholder="Provinsi" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="">Seluruh Indonesia</SelectItem>
              {provinces.map((item) => (
                <SelectItem key={item.code} value={item.code}>
                  {item.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>

          <Select
            value={regencyCode}
            onValueChange={(value) => handleRegencyChange(value ?? "")}
            disabled={!provinceCode}
          >
            <SelectTrigger aria-label="Filter kabupaten/kota" className="w-full">
              <SelectValue placeholder="Kabupaten/Kota" />
            </SelectTrigger>
            <SelectContent>
              {regencies.map((item) => (
                <SelectItem key={item.code} value={item.code}>
                  {item.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>

          <Select
            value={districtCode}
            onValueChange={(value) => handleDistrictChange(value ?? "")}
            disabled={!regencyCode}
          >
            <SelectTrigger aria-label="Filter kecamatan" className="w-full">
              <SelectValue placeholder="Kecamatan" />
            </SelectTrigger>
            <SelectContent>
              {districts.map((item) => (
                <SelectItem key={item.code} value={item.code}>
                  {item.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>

          <Select
            value={villageCode}
            onValueChange={(value) => setVillageCode(value ?? "")}
            disabled={!districtCode}
          >
            <SelectTrigger aria-label="Filter desa/kelurahan" className="w-full">
              <SelectValue placeholder="Desa/Kelurahan" />
            </SelectTrigger>
            <SelectContent>
              {villages.map((item) => (
                <SelectItem key={item.code} value={item.code}>
                  {item.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </div>
    </form>
  );
}
