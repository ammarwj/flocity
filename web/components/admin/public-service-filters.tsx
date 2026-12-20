"use client";

import { useRouter, useSearchParams } from "next/navigation";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import type { PublicServiceCategory } from "@/lib/api/types";

/**
 * Filter status + kategori di `/admin/layanan`. TIDAK ADA filter
 * "perlu verifikasi ulang" di sini — itu bukan fitur terpisah, ia
 * ADALAH urutan baris bawaan `GET /api/admin/public-services`
 * (`ORDER BY last_verified_at ASC NULLS FIRST`, docs/phase3-progress.md
 * §0.10). Menambah toggle untuk "urutan" yang server sudah tetapkan
 * akan jadi dua pembaca satu aturan.
 */
export function PublicServiceFilters({ categories }: { categories: PublicServiceCategory[] }) {
  const router = useRouter();
  const searchParams = useSearchParams();

  const published = searchParams.get("published") ?? "";
  const category = searchParams.get("category") ?? "";

  function navigate(next: { published?: string; category?: string }) {
    const params = new URLSearchParams();
    const nextPublished = next.published ?? published;
    const nextCategory = next.category ?? category;
    if (nextPublished) params.set("published", nextPublished);
    if (nextCategory) params.set("category", nextCategory);
    router.push(`/admin/layanan${params.toString() ? `?${params}` : ""}`);
  }

  return (
    <div className="flex flex-wrap gap-2.5">
      <Select
        value={published}
        onValueChange={(v) => navigate({ published: v ?? "" })}
        items={[
          { value: "", label: "Semua status" },
          { value: "1", label: "Terbit" },
          { value: "0", label: "Draf" },
        ]}
      >
        <SelectTrigger aria-label="Filter status" className="w-full sm:w-48">
          <SelectValue placeholder="Semua status" />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value="">Semua status</SelectItem>
          <SelectItem value="1">Terbit</SelectItem>
          <SelectItem value="0">Draf</SelectItem>
        </SelectContent>
      </Select>

      <Select
        value={category}
        onValueChange={(v) => navigate({ category: v ?? "" })}
        items={[
          { value: "", label: "Semua kategori" },
          ...categories.map((item) => ({ value: item.slug, label: item.name })),
        ]}
      >
        <SelectTrigger aria-label="Filter kategori" className="w-full sm:w-56">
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
    </div>
  );
}
