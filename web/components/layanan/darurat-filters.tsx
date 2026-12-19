"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState, type FormEvent } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { getRegenciesClient } from "@/lib/api/regions-client";
import type { Province, PublicServiceCategory, Regency } from "@/lib/api/types";

/**
 * Filter halaman darurat — pencarian nama, kategori darurat, dan
 * province + regency (dua level, bukan empat). Sengaja lebih ringan dari
 * `LayananFilters`: ini halaman yang dibuka saat panik. Kolom cari ADA
 * tapi opsional — daftar sudah tampil sebelum apa pun diketik atau
 * disentuh, jadi tetap "nol pencarian yang harus diketik lebih dulu"
 * (brief Tahap 4).
 *
 * Tiap `Select` diberi `items` (nilai → label). Tanpa itu Base UI
 * menampilkan NILAI MENTAH di trigger — kode wilayah `53.71` alih-alih
 * "Kota Kupang".
 *
 * `categories` yang diterima SUDAH kategori darurat saja (`is_emergency`
 * — §0.8); pemanggil menyaringnya, bukan di sini, supaya komponen ini
 * tidak perlu tahu arti `is_emergency`.
 */
export function DaruratFilters({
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
  const [regencies, setRegencies] = useState<Regency[]>([]);

  useEffect(() => {
    if (provinceCode) {
      getRegenciesClient(provinceCode).then(setRegencies).catch(() => setRegencies([]));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  async function handleProvinceChange(value: string) {
    setProvinceCode(value);
    setRegencyCode("");
    setRegencies(value ? await getRegenciesClient(value) : []);
  }

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const params = new URLSearchParams();
    const query = q.trim();
    if (query) params.set("q", query);
    if (category) params.set("category", category);
    if (provinceCode) params.set("province", provinceCode);
    if (regencyCode) params.set("regency", regencyCode);
    router.push(`/layanan/darurat${params.toString() ? `?${params}` : ""}`);
  }

  const categoryItems = [
    { value: "", label: "Semua jenis" },
    ...categories.map((item) => ({ value: item.slug, label: item.name })),
  ];
  const provinceItems = [
    { value: "", label: "Seluruh Indonesia" },
    ...provinces.map((item) => ({ value: item.code, label: item.name })),
  ];
  const regencyItems = [
    { value: "", label: "Semua kabupaten/kota" },
    ...regencies.map((item) => ({ value: item.code, label: item.name })),
  ];

  return (
    <form
      onSubmit={handleSubmit}
      className="flex flex-wrap items-center gap-2.5 rounded-float bg-white p-3 shadow-fc-card max-[900px]:flex-col max-[900px]:items-stretch"
    >
      <Input
        type="search"
        aria-label="Cari nama layanan darurat"
        placeholder="Cari nama layanan, mis. RSUD"
        value={q}
        onChange={(event) => setQ(event.target.value)}
        className="h-13 min-h-[46px] flex-1 basis-60 max-[900px]:basis-auto"
      />

      <Select items={categoryItems} value={category} onValueChange={(value) => setCategory(value ?? "")}>
        <SelectTrigger aria-label="Filter jenis layanan darurat" className="flex-1 basis-40 max-[900px]:w-full">
          <SelectValue placeholder="Semua jenis" />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value="">Semua jenis</SelectItem>
          {categories.map((item) => (
            <SelectItem key={item.slug} value={item.slug}>
              {item.name}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>

      <Select items={provinceItems} value={provinceCode} onValueChange={(value) => handleProvinceChange(value ?? "")}>
        <SelectTrigger aria-label="Filter provinsi" className="flex-1 basis-40 max-[900px]:w-full">
          <SelectValue placeholder="Seluruh Indonesia" />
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
        items={regencyItems}
        value={regencyCode}
        onValueChange={(value) => setRegencyCode(value ?? "")}
        disabled={!provinceCode}
      >
        <SelectTrigger aria-label="Filter kabupaten/kota" className="flex-1 basis-40 max-[900px]:w-full">
          <SelectValue placeholder="Kabupaten/Kota" />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value="">Semua kabupaten/kota</SelectItem>
          {regencies.map((item) => (
            <SelectItem key={item.code} value={item.code}>
              {item.name}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>

      <Button type="submit" variant="outline" className="max-[900px]:w-full">
        Cari
      </Button>
    </form>
  );
}
