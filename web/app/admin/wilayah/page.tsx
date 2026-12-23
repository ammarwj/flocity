import type { Metadata } from "next";
import Form from "next/form";
import Link from "next/link";
import { ChevronRightIcon, SearchIcon, XIcon } from "lucide-react";
import { PageHeader } from "@/components/shell/page-header";
import { AccessDenied } from "@/components/admin/access-denied";
import { RegionRenameDialog } from "@/components/admin/region-rename-dialog";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Pagination } from "@/components/ui/pagination";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { listAdminRegions } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { AdminRegion, AdminRegionCollection, RegionLevel } from "@/lib/api/admin-types";
import { cn } from "@/lib/cn";

/**
 * `instant = false`: halaman di balik login, alasan yang sama dengan
 * `app/admin/kategori/page.tsx`.
 */
export const instant = false;

export const metadata: Metadata = { title: "Wilayah" };

/** Param filter di URL web → param di API → kunci induk di baris. */
type FilterKey = "provinsi" | "kabupaten" | "kecamatan";
const FILTERS: { key: FilterKey; api: "province" | "regency" | "district"; label: string }[] = [
  { key: "provinsi", api: "province", label: "Provinsi" },
  { key: "kabupaten", api: "regency", label: "Kabupaten/Kota" },
  { key: "kecamatan", api: "district", label: "Kecamatan" },
];

type LevelSlug = "provinsi" | "kabupaten" | "kecamatan" | "desa";
type Level = { slug: LevelSlug; api: RegionLevel; label: string; plural: string; depth: number };
const LEVELS: Level[] = [
  { slug: "provinsi", api: "provinces", label: "Provinsi", plural: "provinsi", depth: 0 },
  { slug: "kabupaten", api: "regencies", label: "Kabupaten/Kota", plural: "kabupaten/kota", depth: 1 },
  { slug: "kecamatan", api: "districts", label: "Kecamatan", plural: "kecamatan", depth: 2 },
  { slug: "desa", api: "villages", label: "Desa/Kelurahan", plural: "desa/kelurahan", depth: 3 },
];

type State = {
  level: Level;
  filters: Partial<Record<FilterKey, string>>;
  q?: string;
  page: number;
};

function param(value: string | string[] | undefined): string | undefined {
  const raw = Array.isArray(value) ? value[0] : value;
  const trimmed = raw?.trim();
  return trimmed ? trimmed : undefined;
}

function href(next: { level: Level; filters: Partial<Record<FilterKey, string>>; q?: string; page?: number }): string {
  const qs = new URLSearchParams({ jenjang: next.level.slug });
  // Hanya filter yang berlaku untuk jenjang itu (provinsi tidak punya induk).
  for (const filter of FILTERS.slice(0, next.level.depth)) {
    const code = next.filters[filter.key];
    if (code) qs.set(filter.key, code);
  }
  if (next.q) qs.set("q", next.q);
  if (next.page && next.page > 1) qs.set("page", String(next.page));
  return `/admin/wilayah?${qs}`;
}

/** Tautan turun satu jenjang dari sebuah baris: rantai induknya + baris itu sendiri. */
function childHref(level: Level, row: AdminRegion): string | null {
  const child = LEVELS[level.depth + 1];
  if (!child) return null;
  const chain = [row.province?.code, row.regency?.code, row.district?.code].slice(0, level.depth);
  const filters: Partial<Record<FilterKey, string>> = {};
  FILTERS.slice(0, level.depth).forEach((filter, index) => {
    if (chain[index]) filters[filter.key] = chain[index];
  });
  filters[FILTERS[level.depth].key] = row.code;
  return href({ level: child, filters });
}

async function loadRegions(state: State): Promise<AdminRegionCollection | "forbidden" | "not-found"> {
  try {
    return await listAdminRegions(state.level.api, {
      q: state.q,
      province: state.filters.provinsi,
      regency: state.filters.kabupaten,
      district: state.filters.kecamatan,
      page: state.page,
    });
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    if (error instanceof ApiError && error.status === 404) return "not-found";
    throw error;
  }
}

/**
 * Daftar wilayah per jenjang: tab jenjang, filter induk, pencarian nama
 * atau kode, dan halaman. Semua state di URL, jadi hasil penelusuran bisa
 * dikirim ke staf lain. Tidak ada tambah/hapus: API hanya menyediakan
 * ubah nama (`PUT /api/admin/regions/{level}/{code}`).
 */
export default async function AdminRegionsPage(props: PageProps<"/admin/wilayah">) {
  const searchParams = await props.searchParams;

  const filters: Partial<Record<FilterKey, string>> = {};
  for (const filter of FILTERS) {
    const code = param(searchParams[filter.key]);
    if (code) filters[filter.key] = code;
  }
  // Tanpa `jenjang`: satu jenjang di bawah filter terdalam, supaya
  // `?provinsi=11` langsung membuka kabupaten/kota di Aceh.
  const deepest = FILTERS.reduce((depth, filter, index) => (filters[filter.key] ? index + 1 : depth), 0);
  const level = LEVELS.find((item) => item.slug === param(searchParams.jenjang)) ?? LEVELS[deepest];

  const state: State = {
    level,
    filters,
    q: param(searchParams.q),
    page: Number(param(searchParams.page) ?? 1) || 1,
  };

  const result = await loadRegions(state);

  const header = (
    <PageHeader
      title="Wilayah"
      description="Cari wilayah lewat nama atau kode, lalu ubah nama yang keliru. Kode wilayah tidak bisa diubah."
    />
  );

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        {header}
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak mengelola data wilayah." />
        </div>
      </div>
    );
  }

  if (result === "not-found") {
    return (
      <div className="fc-page">
        {header}
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">Wilayah induk dengan kode itu tidak ditemukan.</p>
          <Link
            href="/admin/wilayah"
            className="mt-3 inline-flex min-h-11 items-center font-semibold text-fc-primary hover:underline"
          >
            Kembali ke daftar provinsi
          </Link>
        </div>
      </div>
    );
  }

  const activeFilters = FILTERS.slice(0, level.depth).filter((filter) => result.filters[filter.api]);
  // Kolom induk yang sudah dikunci filter tidak perlu diulang di setiap baris.
  const parentColumns = FILTERS.slice(0, level.depth)
    .filter((filter) => !result.filters[filter.api])
    .reverse();
  const child = LEVELS[level.depth + 1];

  return (
    <div className="fc-page">
      {header}

      <nav aria-label="Jenjang wilayah" className="mt-7 overflow-x-auto">
        <ul className="inline-flex gap-1 rounded-pill bg-fc-surface p-1 shadow-fc-card">
          {LEVELS.map((item) => {
            const active = item.slug === level.slug;
            return (
              <li key={item.slug}>
                <Link
                  href={href({ level: item, filters })}
                  aria-current={active ? "page" : undefined}
                  className={cn(
                    "inline-flex min-h-11 items-center whitespace-nowrap rounded-pill px-5 text-fc-body-sm font-semibold transition-colors",
                    active ? "bg-fc-primary text-white" : "text-fc-ink-soft hover:bg-fc-bg-hero"
                  )}
                >
                  {item.label}
                </Link>
              </li>
            );
          })}
        </ul>
      </nav>

      <div className="mt-5 flex flex-wrap items-center gap-2.5">
        <Form action="/admin/wilayah" role="search" className="flex min-w-0 flex-1 basis-[22rem] gap-2.5">
          <input type="hidden" name="jenjang" value={level.slug} />
          {activeFilters.map((filter) => (
            <input key={filter.key} type="hidden" name={filter.key} value={filters[filter.key]} />
          ))}
          <div className="relative min-w-0 flex-1">
            <SearchIcon
              aria-hidden
              className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-fc-muted"
            />
            <Input
              type="search"
              name="q"
              defaultValue={state.q}
              placeholder={`Nama atau kode ${level.plural}`}
              aria-label={`Cari ${level.plural} lewat nama atau kode`}
              className="h-11 pl-10"
            />
          </div>
          <Button type="submit" variant="outline">
            Cari
          </Button>
        </Form>
      </div>

      {activeFilters.length > 0 && (
        <ul aria-label="Filter wilayah induk" className="mt-4 flex flex-wrap gap-2">
          {activeFilters.map((filter, index) => {
            // Melepas satu induk ikut melepas yang di bawahnya: kecamatan
            // tanpa kabupatennya tetap menyaring, dan itu membingungkan.
            const kept: Partial<Record<FilterKey, string>> = {};
            activeFilters.slice(0, index).forEach((item) => (kept[item.key] = filters[item.key]));
            const summary = result.filters[filter.api]!;
            return (
              <li key={filter.key}>
                <Link
                  href={href({ level, filters: kept, q: state.q })}
                  aria-label={`Lepas filter ${filter.label} ${summary.name}`}
                  className="inline-flex min-h-11 items-center gap-2 rounded-pill bg-fc-bg-hero px-4 text-fc-body-sm text-fc-ink-soft hover:bg-fc-line"
                >
                  <span>
                    {filter.label}: <span className="font-semibold text-fc-ink">{summary.name}</span>
                  </span>
                  <XIcon aria-hidden className="size-4" />
                </Link>
              </li>
            );
          })}
        </ul>
      )}

      <p className="mt-4 text-fc-body-sm text-fc-muted">
        <span className="tabular-nums">{result.meta.total.toLocaleString("id-ID")}</span> {level.plural}
        {state.q && <> cocok dengan &ldquo;{state.q}&rdquo;</>}
      </p>

      {result.data.length === 0 ? (
        <div className="mt-4 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            {state.q
              ? `Tidak ada ${level.plural} yang cocok. Periksa ejaannya, atau cari lewat kode wilayah.`
              : `Belum ada data ${level.plural} di sini.`}
          </p>
        </div>
      ) : (
        <div className="mt-4 flex flex-col gap-4">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead className="w-[130px]">Kode</TableHead>
                <TableHead>{level.label}</TableHead>
                {parentColumns.map((filter) => (
                  <TableHead key={filter.key}>{filter.label}</TableHead>
                ))}
                {child && <TableHead>Wilayah di bawahnya</TableHead>}
                <TableHead className="text-right">Ubah nama</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.data.map((row) => {
                const drill = childHref(level, row);
                return (
                  <TableRow key={row.code}>
                    <TableCell className="tabular-nums text-fc-muted">{row.code}</TableCell>
                    <TableCell className="font-medium text-fc-ink">{row.name}</TableCell>
                    {parentColumns.map((filter) => (
                      <TableCell key={filter.key} className="text-fc-muted">
                        {row[filter.api]?.name ?? "-"}
                      </TableCell>
                    ))}
                    {child && drill && (
                      <TableCell>
                        <Link
                          href={drill}
                          aria-label={`Lihat ${child.plural} di ${row.name}`}
                          className="inline-flex min-h-11 items-center gap-1 whitespace-nowrap font-semibold text-fc-primary hover:underline"
                        >
                          Lihat {child.plural}
                          <ChevronRightIcon aria-hidden className="size-4" />
                        </Link>
                      </TableCell>
                    )}
                    <TableCell className="text-right">
                      <RegionRenameDialog
                        level={level.api}
                        levelLabel={level.label}
                        code={row.code}
                        name={row.name}
                      />
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>

          <Pagination
            currentPage={result.meta.current_page}
            lastPage={result.meta.last_page}
            buildHref={(page) => href({ level, filters, q: state.q, page })}
          />
        </div>
      )}
    </div>
  );
}
