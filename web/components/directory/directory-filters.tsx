"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useState, type FormEvent } from "react";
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
import type { Category, Province } from "@/lib/api/types";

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
 * Provinsi bisa diketik untuk dicari (`SearchableSelect`) — 38 provinsi
 * terlalu panjang untuk di-scroll. `Select` kategori diberi `items`
 * supaya trigger menampilkan nama, bukan slug mentah (perilaku Base UI).
 */
export function DirectoryFilters({
  categories,
  provinces,
}: {
  categories: Category[];
  provinces: Province[];
}) {
  const router = useRouter();
  const searchParams = useSearchParams();

  const [query, setQuery] = useState(searchParams.get("q") ?? "");
  const [category, setCategory] = useState(searchParams.get("category") ?? "");
  const [province, setProvince] = useState(searchParams.get("province") ?? "");

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const params = new URLSearchParams();
    if (query) params.set("q", query);
    if (category) params.set("category", category);
    if (province) params.set("province", province);
    router.push(`/direktori${params.toString() ? `?${params}` : ""}`);
  }

  const categoryItems = [
    { value: "", label: "Semua kategori" },
    ...categories.map((item) => ({ value: item.slug, label: item.name })),
  ];
  const provinceOptions = provinces.map((item) => ({ value: item.code, label: item.name }));

  return (
    <form
      onSubmit={handleSubmit}
      className="flex flex-wrap items-center gap-2.5 rounded-pill bg-white p-2.5 shadow-fc-search max-[900px]:flex-col max-[900px]:items-stretch max-[900px]:rounded-[28px]"
    >
      <Input
        aria-label="Cari nama entitas"
        placeholder="Cari nama"
        value={query}
        onChange={(event) => setQuery(event.target.value)}
        className="h-13 min-h-[46px] flex-1 basis-44 border-0 shadow-none focus-visible:border-transparent max-[900px]:basis-full"
      />

      <Select items={categoryItems} value={category} onValueChange={(value) => setCategory(value ?? "")}>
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

      <SearchableSelect
        aria-label="Filter provinsi"
        placeholder="Seluruh Indonesia"
        options={provinceOptions}
        value={province}
        onValueChange={setProvince}
        className="flex-[1.4] basis-56 max-[900px]:basis-full max-[900px]:w-full"
        inputClassName="border-0 focus-visible:border-transparent"
      />

      <Button type="submit" className="px-9 max-[900px]:w-full">
        Cari
      </Button>
    </form>
  );
}
