"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState, type FormEvent } from "react";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";
import { SearchableSelect } from "@/components/ui/combobox";
import {
  FilterDivider,
  FilterPanel,
  FilterRegionRow,
  FilterSearchRow,
  RegionStep,
  filterCategoryClass,
  filterQueryClass,
  regionFieldClass,
  regionInputClass,
} from "@/components/site/filter-panel";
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
 * Keempat level wilayah bisa diketik untuk dicari (`SearchableSelect`):
 * daftarnya terlalu panjang untuk di-scroll, terutama desa/kelurahan.
 * Kosongkan pilihan lewat tombol X. `Select` kategori diberi `items`
 * supaya trigger menampilkan nama, bukan slug mentah (perilaku Base UI).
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

  const categoryItems = [
    { value: "", label: "Semua kategori" },
    ...categories.map((item) => ({ value: item.slug, label: item.name })),
  ];
  const toOptions = (items: { code: string; name: string }[]) =>
    items.map((item) => ({ value: item.code, label: item.name }));

  return (
    <FilterPanel onSubmit={handleSubmit}>
      <FilterSearchRow>
        {/* Fokus langsung di kolom nama saat halaman dibuka (permintaan
            user 2026-12-20): orang datang ke /layanan untuk mencari satu
            layanan. Hanya saat mount pertama; sesudah "Cari" form tetap
            terpasang, jadi fokus tidak direbut ulang dari hasil. */}
        <Input
          autoFocus
          aria-label="Cari nama layanan"
          placeholder="Cari nama layanan"
          value={q}
          onChange={(event) => setQ(event.target.value)}
          className={filterQueryClass}
        />

        <FilterDivider />

        <Select items={categoryItems} value={category} onValueChange={(value) => setCategory(value ?? "")}>
          <SelectTrigger aria-label="Filter kategori" className={filterCategoryClass}>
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
      </FilterSearchRow>

      <FilterRegionRow levels={4}>
        <SearchableSelect
          aria-label="Provinsi"
          placeholder="Seluruh Indonesia"
          options={toOptions(provinces)}
          value={provinceCode}
          onValueChange={(value) => void handleProvinceChange(value)}
          className={regionFieldClass}
          inputClassName={regionInputClass}
        />
        <RegionStep />
        <SearchableSelect
          aria-label="Kabupaten/kota"
          placeholder={provinceCode ? "Semua kabupaten/kota" : "Kabupaten/kota"}
          options={toOptions(regencies)}
          value={regencyCode}
          onValueChange={(value) => void handleRegencyChange(value)}
          disabled={!provinceCode}
          className={regionFieldClass}
          inputClassName={regionInputClass}
        />
        <RegionStep />
        <SearchableSelect
          aria-label="Kecamatan"
          placeholder={regencyCode ? "Semua kecamatan" : "Kecamatan"}
          options={toOptions(districts)}
          value={districtCode}
          onValueChange={(value) => void handleDistrictChange(value)}
          disabled={!regencyCode}
          className={regionFieldClass}
          inputClassName={regionInputClass}
        />
        <RegionStep />
        <SearchableSelect
          aria-label="Desa/kelurahan"
          placeholder={districtCode ? "Semua desa/kelurahan" : "Desa/kelurahan"}
          options={toOptions(villages)}
          value={villageCode}
          onValueChange={setVillageCode}
          disabled={!districtCode}
          className={regionFieldClass}
          inputClassName={regionInputClass}
        />
      </FilterRegionRow>
    </FilterPanel>
  );
}
