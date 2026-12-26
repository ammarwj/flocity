"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState, type FormEvent } from "react";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";
import { SearchableSelect } from "@/components/ui/combobox";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  FilterDivider,
  FilterPanel,
  FilterRegionRow,
  FilterSearchRow,
  RegionStep,
  filterCategoryClass,
  filterQueryClass,
  filterSubmitClass,
  regionFieldClass,
  regionInputClass,
} from "@/components/site/filter-panel";
import { getRegenciesClient } from "@/lib/api/regions-client";
import type { Category, Province, Regency } from "@/lib/api/types";

/**
 * Form filter direktori — satu-satunya bagian interaktif di halaman
 * direktori (skill design-system, invarian "halaman publik di-render di
 * server"). Kategori dan provinsi diterima sebagai props dari server
 * component pemanggil (sudah dari API, bukan hardcode, CLAUDE.md "UI &
 * design system").
 *
 * Submit menavigasi ke `/direktori?q=...&category=...&province=...` —
 * state filter hidup di URL supaya halaman tetap bisa di-render server
 * dan link difilter bisa dibagikan/diindeks.
 *
 * Wilayah dua tingkat (provinsi › kabupaten/kota), sesuai yang diterima
 * `GET /api/directory` — kecamatan/desa tidak ditampilkan karena API
 * direktori tidak menyaringnya, dan filter yang tidak berefek adalah UI
 * yang berbohong. Keduanya bisa diketik untuk dicari (`SearchableSelect`). `Select` kategori diberi `items`
 * supaya trigger menampilkan nama, bukan slug mentah (perilaku Base UI).
 */
export function DirectoryFilters({
  categories,
  provinces,
  initial,
}: {
  categories: Category[];
  provinces: Province[];
  /** Halaman per kota dan kategori: pilihannya ada di alamat, bukan di `?category=`. */
  initial?: { category?: string; province?: string; regency?: string };
}) {
  const router = useRouter();
  const searchParams = useSearchParams();

  const [query, setQuery] = useState(searchParams.get("q") ?? "");
  const [category, setCategory] = useState(searchParams.get("category") ?? initial?.category ?? "");
  const [province, setProvince] = useState(searchParams.get("province") ?? initial?.province ?? "");
  const [regency, setRegency] = useState(searchParams.get("regency") ?? initial?.regency ?? "");
  const [regencies, setRegencies] = useState<Regency[]>([]);

  // Muat kabupaten/kota awal dari URL supaya tautan berfilter yang
  // dibagikan tetap menampilkan pilihannya.
  useEffect(() => {
    if (province) {
      getRegenciesClient(province).then(setRegencies).catch(() => setRegencies([]));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  async function handleProvinceChange(value: string) {
    setProvince(value);
    setRegency("");
    setRegencies(value ? await getRegenciesClient(value) : []);
  }

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const params = new URLSearchParams();
    if (query) params.set("q", query);
    if (category) params.set("category", category);
    if (province) params.set("province", province);
    if (regency) params.set("regency", regency);
    router.push(`/direktori${params.toString() ? `?${params}` : ""}`);
  }

  const categoryItems = [
    { value: "", label: "Semua kategori" },
    ...categories.map((item) => ({ value: item.slug, label: item.name })),
  ];
  const provinceOptions = provinces.map((item) => ({ value: item.code, label: item.name }));
  const regencyOptions = regencies.map((item) => ({ value: item.code, label: item.name }));

  return (
    <FilterPanel onSubmit={handleSubmit}>
      <FilterSearchRow>
        <Input
          aria-label="Cari nama entitas"
          placeholder="Cari nama"
          value={query}
          onChange={(event) => setQuery(event.target.value)}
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

      </FilterSearchRow>

      <FilterRegionRow
        levels={2}
        action={
          <Button type="submit" className={filterSubmitClass}>
            Cari
          </Button>
        }
      >
        <SearchableSelect
          aria-label="Provinsi"
          placeholder="Seluruh Indonesia"
          options={provinceOptions}
          value={province}
          onValueChange={(value) => void handleProvinceChange(value)}
          className={regionFieldClass}
          inputClassName={regionInputClass}
        />
        <RegionStep />
        <SearchableSelect
          aria-label="Kabupaten/kota"
          placeholder="Kabupaten/kota"
          options={regencyOptions}
          value={regency}
          onValueChange={setRegency}
          disabled={!province}
          className={regionFieldClass}
          inputClassName={regionInputClass}
        />
      </FilterRegionRow>
    </FilterPanel>
  );
}
