"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { FieldError } from "@/components/ui/field-error";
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
import type { District, Province, PublicServiceCategory, Regency, Village } from "@/lib/api/types";
import type { AdminPublicService } from "@/lib/api/admin-types";
import { operatingHoursRows, regionLabel } from "@/lib/layanan-format";
import { createPublicServiceAction, updatePublicServiceAction } from "@/app/admin/layanan/actions";
// Nilai awal datang dari modul BIASA, bukan dari berkas `"use server"` —
// lihat alasannya di `form-state.ts`.
import { initialPublicServiceFormState } from "@/app/admin/layanan/form-state";

const DAYS: { key: "mon" | "tue" | "wed" | "thu" | "fri" | "sat" | "sun"; label: string }[] = [
  { key: "mon", label: "Senin" },
  { key: "tue", label: "Selasa" },
  { key: "wed", label: "Rabu" },
  { key: "thu", label: "Kamis" },
  { key: "fri", label: "Jumat" },
  { key: "sat", label: "Sabtu" },
  { key: "sun", label: "Minggu" },
];

/**
 * Form buat/ubah layanan publik (docs/phase3-progress.md Tahap 5).
 * Halaman tersendiri untuk BUAT dan UBAH (bukan dialog seperti
 * kategori entitas) — field-nya terlalu banyak (wilayah berjenjang,
 * jam operasional per hari) untuk muat nyaman di modal.
 *
 * `is_published`, `last_verified_at`, `verified_by` TIDAK ADA di form
 * ini sama sekali — API sendiri tidak mengenal field itu di
 * `StoreRequest`/`UpdateRequest` (§0.1), dan mengirimkannya di sini
 * tidak berbuat apa-apa. Keduanya punya tombol aksi terpisah
 * (`PublicServicePublishActions`, hanya tampil di halaman ubah).
 */
export function PublicServiceForm({
  mode,
  service,
  categories,
  provinces,
  canManage = true,
}: {
  mode: "create" | "edit";
  service?: AdminPublicService;
  categories: PublicServiceCategory[];
  provinces: Province[];
  /**
   * `Admin\PublicServiceResource.can_manage` — `false` untuk admin
   * `publish`-only (audit `qa` 2026-12-10, `PublicServicePolicy::view()`
   * kini longgar supaya mereka BISA membuka halaman ini, tapi `update()`
   * masih `manage`-saja). Form SUNGGUHAN tidak dirender sama sekali
   * (bukan input `disabled`) — kontrol yang pasti menjawab 403 disembunyikan,
   * bukan ditampilkan abu-abu (skill design-system §"kontrol yang hanya
   * bisa menjawab 422/403 disembunyikan").
   */
  canManage?: boolean;
}) {
  if (mode === "edit" && !canManage && service) {
    return <ReadOnlyPublicService service={service} />;
  }

  return <PublicServiceEditableForm mode={mode} service={service} categories={categories} provinces={provinces} />;
}

/**
 * Form SUNGGUHAN, dipisah dari `PublicServiceForm` supaya cabang
 * baca-saja di atas bisa `return` lebih dulu TANPA melanggar
 * `react-hooks/rules-of-hooks` — hook di bawah ini harus selalu
 * dipanggil di urutan yang sama, dan early return sebelum hook
 * pertama hanya valid kalau ia ada di komponen yang BERBEDA.
 */
function PublicServiceEditableForm({
  mode,
  service,
  categories,
  provinces,
}: {
  mode: "create" | "edit";
  service?: AdminPublicService;
  categories: PublicServiceCategory[];
  provinces: Province[];
}) {
  const action =
    mode === "create" ? createPublicServiceAction : updatePublicServiceAction.bind(null, service!.ulid);
  const [state, formAction, pending] = useActionState(action, initialPublicServiceFormState);

  useEffect(() => {
    if (mode === "edit" && state.success) toast.success("Tersimpan");
  }, [state.success, mode]);

  const region = service?.region;
  const [provinceCode, setProvinceCode] = useState(region?.province?.code ?? "");
  const [regencyCode, setRegencyCode] = useState(region?.regency?.code ?? "");
  const [districtCode, setDistrictCode] = useState(region?.district?.code ?? "");
  const [villageCode, setVillageCode] = useState(region?.village?.code ?? "");

  const [regencies, setRegencies] = useState<Regency[]>([]);
  const [districts, setDistricts] = useState<District[]>([]);
  const [villages, setVillages] = useState<Village[]>([]);

  useEffect(() => {
    if (region?.province?.code) {
      getRegenciesClient(region.province.code).then(setRegencies).catch(() => setRegencies([]));
    }
    if (region?.regency?.code) {
      getDistrictsClient(region.regency.code).then(setDistricts).catch(() => setDistricts([]));
    }
    if (region?.district?.code) {
      getVillagesClient(region.district.code).then(setVillages).catch(() => setVillages([]));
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

  const hours = service?.operating_hours;

  return (
    <form action={formAction} className="flex flex-col gap-6">
      {state.message && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {state.message}
        </p>
      )}

      <div className="grid gap-5 sm:grid-cols-2">
        <div>
          <Label htmlFor="name">Nama layanan</Label>
          <Input
            id="name"
            name="name"
            required
            maxLength={255}
            defaultValue={service?.name}
            className="mt-2"
            aria-invalid={Boolean(state.errors.name)}
          />
          <FieldError messages={state.errors.name} />
        </div>

        <div>
          <Label htmlFor="category">Kategori</Label>
          <Select
            name="category"
            defaultValue={service?.category?.slug ?? ""}
            items={categories.map((item) => ({ value: item.slug, label: item.name }))}
          >
            <SelectTrigger id="category" className="mt-2 w-full" aria-invalid={Boolean(state.errors.category)}>
              <SelectValue placeholder="Pilih kategori" />
            </SelectTrigger>
            <SelectContent>
              {categories.map((item) => (
                <SelectItem key={item.slug} value={item.slug}>
                  {item.name}
                  {item.is_emergency ? " (darurat)" : ""}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <FieldError messages={state.errors.category} />
        </div>

        <div>
          <Label htmlFor="phone">Nomor telepon utama</Label>
          <Input
            id="phone"
            name="phone"
            required
            maxLength={30}
            defaultValue={service?.phone}
            placeholder="0380-123456"
            className="mt-2"
            aria-invalid={Boolean(state.errors.phone)}
          />
          <FieldError messages={state.errors.phone} />
        </div>

        <div>
          <Label htmlFor="alt_phones_text">Nomor alternatif</Label>
          <Textarea
            id="alt_phones_text"
            name="alt_phones_text"
            rows={3}
            defaultValue={service?.alt_phones?.join("\n") ?? ""}
            placeholder={"Satu nomor per baris, maksimal 5."}
            className="mt-2"
            aria-invalid={Boolean(state.errors.alt_phones)}
          />
          <FieldError messages={state.errors.alt_phones} />
        </div>

        <div className="sm:col-span-2">
          <Label htmlFor="website_url">Alamat situs (opsional)</Label>
          {/* Bukan `type="url"`: browser menolak "dinkes.go.id", padahal API melengkapi `https://`. */}
          <Input
            id="website_url"
            name="website_url"
            inputMode="url"
            autoCapitalize="none"
            spellCheck={false}
            maxLength={2048}
            defaultValue={service?.website_url ?? ""}
            placeholder="https://dinkes.kupangkota.go.id"
            className="mt-2"
            aria-invalid={Boolean(state.errors.website_url)}
          />
          <FieldError messages={state.errors.website_url} />
        </div>
      </div>

      <div>
        <Label htmlFor="description">Deskripsi</Label>
        <Textarea
          id="description"
          name="description"
          rows={3}
          maxLength={5000}
          defaultValue={service?.description ?? ""}
          className="mt-2"
          aria-invalid={Boolean(state.errors.description)}
        />
        <FieldError messages={state.errors.description} />
      </div>

      <div>
        <Label htmlFor="address">Alamat</Label>
        <Textarea
          id="address"
          name="address"
          rows={2}
          maxLength={1000}
          defaultValue={service?.address ?? ""}
          placeholder="Nama jalan, nomor, RT/RW, patokan."
          className="mt-2"
          aria-invalid={Boolean(state.errors.address)}
        />
        <FieldError messages={state.errors.address} />
        {/*
          Bukan hiasan: tombol "Petunjuk arah" di halaman publik adalah
          TAUTAN KELUAR berbasis teks alamat ini (docs/phase3-progress.md
          §0.11, Tahap 4) — nol koordinat, nol SDK peta. Akurasinya
          bergantung SELURUHNYA pada kelengkapan teks di sini, dan tombol
          itu disembunyikan total kalau kolom ini kosong.
        */}
        <p className="mt-2 text-fc-body-sm text-fc-muted">
          Tombol &quot;Petunjuk arah&quot; di halaman publik membuka aplikasi peta dengan alamat
          ini sebagai kata kunci, bukan koordinat. Tulis selengkap mungkin (patokan, RT/RW);
          alamat yang kabur menghasilkan arah yang kabur, dan tombolnya disembunyikan kalau
          kolom ini kosong.
        </p>
      </div>

      <div className="rounded-float border border-fc-line bg-fc-surface p-4">
        <p className="mb-3 text-fc-body-sm font-medium text-fc-ink">Wilayah</p>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <Label htmlFor="province_code">Provinsi</Label>
            <Select
              name="province_code"
              items={provinces.map((item) => ({ value: item.code, label: item.name }))}
              value={provinceCode}
              onValueChange={(v) => handleProvinceChange(v ?? "")}
            >
              <SelectTrigger id="province_code" className="mt-2 w-full">
                <SelectValue placeholder="Pilih provinsi" />
              </SelectTrigger>
              <SelectContent>
                {provinces.map((item) => (
                  <SelectItem key={item.code} value={item.code}>
                    {item.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <FieldError messages={state.errors.province_code} />
          </div>

          <div>
            <Label htmlFor="regency_code">Kabupaten/Kota</Label>
            <Select
              name="regency_code"
              items={regencies.map((item) => ({ value: item.code, label: item.name }))}
              value={regencyCode}
              onValueChange={(v) => handleRegencyChange(v ?? "")}
              disabled={!provinceCode}
            >
              <SelectTrigger id="regency_code" className="mt-2 w-full">
                <SelectValue placeholder="Pilih kabupaten/kota" />
              </SelectTrigger>
              <SelectContent>
                {regencies.map((item) => (
                  <SelectItem key={item.code} value={item.code}>
                    {item.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <FieldError messages={state.errors.regency_code} />
          </div>

          <div>
            <Label htmlFor="district_code">Kecamatan</Label>
            <Select
              name="district_code"
              items={districts.map((item) => ({ value: item.code, label: item.name }))}
              value={districtCode}
              onValueChange={(v) => handleDistrictChange(v ?? "")}
              disabled={!regencyCode}
            >
              <SelectTrigger id="district_code" className="mt-2 w-full">
                <SelectValue placeholder="Pilih kecamatan" />
              </SelectTrigger>
              <SelectContent>
                {districts.map((item) => (
                  <SelectItem key={item.code} value={item.code}>
                    {item.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <FieldError messages={state.errors.district_code} />
          </div>

          <div>
            <Label htmlFor="village_code">Desa/Kelurahan</Label>
            <Select
              name="village_code"
              items={villages.map((item) => ({ value: item.code, label: item.name }))}
              value={villageCode}
              onValueChange={(v) => setVillageCode(v ?? "")}
              disabled={!districtCode}
            >
              <SelectTrigger id="village_code" className="mt-2 w-full">
                <SelectValue placeholder="Pilih desa/kelurahan" />
              </SelectTrigger>
              <SelectContent>
                {villages.map((item) => (
                  <SelectItem key={item.code} value={item.code}>
                    {item.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <FieldError messages={state.errors.village_code} />
          </div>
        </div>
      </div>

      <div className="rounded-float border border-fc-line bg-fc-surface p-4">
        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
          <p className="text-fc-body-sm font-medium text-fc-ink">Jam operasional</p>
          {/*
            `<label>` membungkus kotak + teks, bukan `<Label htmlFor>` di
            sebelah kotak 20px — target sentuh ≥44px (skill design-system
            §7) butuh AREA klik setinggi itu, bukan hanya kotak centangnya
            sendiri. `min-h-11` di label memberi tinggi itu; kotaknya
            tetap 20px secara visual.
          */}
          <label
            htmlFor="operating_hours_always_open"
            className="flex min-h-11 cursor-pointer items-center gap-2"
          >
            <input
              id="operating_hours_always_open"
              name="operating_hours_always_open"
              type="checkbox"
              defaultChecked={Boolean(hours?.always_open)}
              className="size-5 rounded border-fc-line accent-fc-primary"
            />
            <span className="text-fc-body-sm text-fc-ink">Buka 24 jam</span>
          </label>
        </div>
        <div className="flex flex-col gap-2.5">
          {DAYS.map((day) => {
            const slot = hours?.[day.key];
            return (
              <div key={day.key} className="grid grid-cols-[88px_1fr_auto_1fr] items-center gap-2.5">
                <Label htmlFor={`operating_hours_${day.key}_open`} className="font-normal">
                  {day.label}
                </Label>
                <Input
                  id={`operating_hours_${day.key}_open`}
                  name={`operating_hours_${day.key}_open`}
                  type="time"
                  defaultValue={slot?.open ?? ""}
                />
                <span aria-hidden="true" className="text-fc-muted">
                  –
                </span>
                <Input
                  id={`operating_hours_${day.key}_close`}
                  name={`operating_hours_${day.key}_close`}
                  type="time"
                  defaultValue={slot?.close ?? ""}
                />
              </div>
            );
          })}
        </div>
        <p className="mt-3 text-fc-body-sm text-fc-muted">
          Kosongkan jam buka dan tutup pada hari yang memang tutup. Nol dua kolom berarti tutup,
          bukan belum diisi.
        </p>
        <FieldError messages={state.errors.operating_hours} />
      </div>

      <div>
        <Label htmlFor="source">Sumber data</Label>
        <Input
          id="source"
          name="source"
          maxLength={255}
          defaultValue={service?.source ?? ""}
          placeholder="Contoh: Dinas Kesehatan Kota Kupang"
          className="mt-2"
          aria-invalid={Boolean(state.errors.source)}
        />
        <FieldError messages={state.errors.source} />
        <p className="mt-2 text-fc-body-sm text-fc-muted">
          Wajib diisi sebelum layanan ini bisa diterbitkan (bersama verifikasi). Tulis instansi
          atau dokumen yang jadi dasar data ini, bukan nama Anda sendiri.
        </p>
      </div>

      <Button type="submit" size="lg" disabled={pending} className="self-start">
        {pending ? "Menyimpan..." : mode === "create" ? "Simpan sebagai draft" : "Simpan"}
      </Button>
    </form>
  );
}

/**
 * Ditampilkan untuk admin `publish`-only — ia perlu MELIHAT `source`
 * dan jam operasional untuk memutuskan terbit (instruksi tugas: "itu
 * justru datanya yang dia perlukan"), tapi tidak boleh ada satu pun
 * elemen `<form>`/`<input>` di sini: tidak ada yang bisa dikirim ke
 * `PUT`/`DELETE` yang server tetap tolak 403 untuknya.
 */
function ReadOnlyPublicService({ service }: { service: AdminPublicService }) {
  const region = regionLabel(service.region);
  const hoursRows = operatingHoursRows(service.operating_hours);

  return (
    <div className="flex flex-col gap-5">
      <p className="rounded-float bg-fc-bg px-4 py-3 text-fc-body-sm text-fc-muted">
        Anda bisa melihat data layanan ini untuk memutuskan penerbitan, tapi mengubah datanya
        ditangani admin lain.
      </p>

      <dl className="grid gap-5 sm:grid-cols-2">
        <div>
          <dt className="text-fc-body-sm text-fc-muted">Nama layanan</dt>
          <dd className="mt-1 text-fc-body text-fc-ink">{service.name}</dd>
        </div>
        <div>
          <dt className="text-fc-body-sm text-fc-muted">Kategori</dt>
          <dd className="mt-1 text-fc-body text-fc-ink">{service.category?.name ?? "-"}</dd>
        </div>
        <div>
          <dt className="text-fc-body-sm text-fc-muted">Nomor telepon utama</dt>
          <dd className="mt-1 text-fc-body text-fc-ink">{service.phone}</dd>
        </div>
        {service.alt_phones && service.alt_phones.length > 0 && (
          <div>
            <dt className="text-fc-body-sm text-fc-muted">Nomor alternatif</dt>
            <dd className="mt-1 text-fc-body text-fc-ink">{service.alt_phones.join(", ")}</dd>
          </div>
        )}
        {service.website_url && (
          <div>
            <dt className="text-fc-body-sm text-fc-muted">Alamat situs</dt>
            <dd className="mt-1 text-fc-body text-fc-ink [overflow-wrap:anywhere]">{service.website_url}</dd>
          </div>
        )}
      </dl>

      {service.description && (
        <div>
          <dt className="text-fc-body-sm text-fc-muted">Deskripsi</dt>
          <dd className="mt-1 text-fc-body text-fc-ink-soft">{service.description}</dd>
        </div>
      )}

      <div>
        <dt className="text-fc-body-sm text-fc-muted">Alamat & wilayah</dt>
        <dd className="mt-1 text-fc-body text-fc-ink-soft">
          {[service.address, region].filter(Boolean).join(" · ") || "Belum diisi"}
        </dd>
      </div>

      <div>
        <dt className="text-fc-body-sm text-fc-muted">Jam operasional</dt>
        {hoursRows.length > 0 ? (
          <dl className="mt-1 flex flex-col gap-1 text-fc-body text-fc-ink-soft">
            {hoursRows.map((row) => (
              <div key={row.label} className="flex items-center justify-between gap-4 sm:max-w-xs">
                <dt>{row.label}</dt>
                <dd className="tabular-nums">{row.text}</dd>
              </div>
            ))}
          </dl>
        ) : (
          <dd className="mt-1 text-fc-body text-fc-muted">Belum diisi</dd>
        )}
      </div>
    </div>
  );
}
