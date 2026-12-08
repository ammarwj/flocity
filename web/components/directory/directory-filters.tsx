"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";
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

      <Select value={province} onValueChange={(value) => setProvince(value ?? "")}>
        <SelectTrigger
          aria-label="Filter provinsi"
          className="h-13 min-h-[46px] flex-1 basis-40 border-0 shadow-none max-[900px]:basis-full max-[900px]:w-full"
        >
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

      <Button type="submit" className="px-9 max-[900px]:w-full">
        Cari
      </Button>
    </form>
  );
}
