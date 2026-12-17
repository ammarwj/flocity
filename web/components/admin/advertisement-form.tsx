"use client";

import { useActionState, useEffect, useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/field-error";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { createAdvertisementAction, updateAdvertisementAction } from "@/app/admin/iklan/actions";
// Nilai awal dari modul BIASA, bukan dari berkas `"use server"` — lihat form-state.ts.
import { initialAdFormState } from "@/app/admin/iklan/form-state";
import { PLACEMENT_OPTIONS, toWibInput } from "@/lib/ads-format";
import type { AdPlacement, AdminAdvertisement, AdminAdvertiser } from "@/lib/api/admin-types";

type Destination = "url" | "entity";

/**
 * Form buat/ubah iklan (Phase 4 Tahap 7). `status` TIDAK ada di sini:
 * satu-satunya penulisnya `AdvertisementPublishingService` lewat tombol
 * Tayangkan/Jeda (`AdvertisementActions`), dan API tidak mengenal field
 * itu di request.
 *
 * Peringatan "kembali ke draft" ditampilkan SEBELUM admin menyimpan, bukan
 * sesudah (keputusan tahap): iklan `active` yang judul, penempatan, atau
 * tujuannya diubah (atau banner-nya diganti) kehilangan persetujuan
 * penerbit dan berhenti tayang sampai diterbitkan ulang. `contentChanged`
 * di bawah mencerminkan himpunan field itu hanya untuk memilih kalimat
 * dan label tombol — gerbangnya tetap di API, yang menjalankan aturannya
 * sendiri apa pun yang dikirim form ini. Jadwal dan pengiklan tidak ikut
 * mencabut persetujuan.
 */
export function AdvertisementForm({
  mode,
  advertisers,
  ad,
}: {
  mode: "create" | "edit";
  advertisers: AdminAdvertiser[];
  ad?: AdminAdvertisement;
}) {
  const action =
    mode === "create" ? createAdvertisementAction : updateAdvertisementAction.bind(null, ad!.ulid);
  const [state, formAction, pending] = useActionState(action, initialAdFormState);

  const initial = {
    title: ad?.title ?? "",
    placement: (ad?.placement ?? "home") as AdPlacement,
    destination: (ad?.target_entity ? "entity" : "url") as Destination,
    targetUrl: ad?.target_url ?? "",
    targetEntity: ad?.target_entity?.slug ?? "",
  };

  const [advertiser, setAdvertiser] = useState(ad?.advertiser?.ulid ?? "");
  const [title, setTitle] = useState(initial.title);
  const [placement, setPlacement] = useState<AdPlacement>(initial.placement);
  const [destination, setDestination] = useState<Destination>(initial.destination);
  const [targetUrl, setTargetUrl] = useState(initial.targetUrl);
  const [targetEntity, setTargetEntity] = useState(initial.targetEntity);

  useEffect(() => {
    if (mode === "edit" && state.success) toast.success("Tersimpan");
  }, [state.success, mode]);

  const isActive = ad?.status === "active";
  const contentChanged =
    mode === "edit" &&
    (title !== initial.title ||
      placement !== initial.placement ||
      destination !== initial.destination ||
      (destination === "url" ? targetUrl !== initial.targetUrl : targetEntity !== initial.targetEntity));
  const willRevert = isActive && contentChanged;

  const advertiserName = advertisers.find((item) => item.ulid === advertiser)?.name;
  const placementLabel = PLACEMENT_OPTIONS.find((item) => item.value === placement)?.label;

  return (
    <form action={formAction} className="flex flex-col gap-6 rounded-card bg-fc-surface p-7 shadow-fc-card">
      {state.message && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {state.message}
        </p>
      )}

      <div>
        <Label htmlFor="advertiser">Pengiklan</Label>
        <Select name="advertiser" value={advertiser} onValueChange={(value) => setAdvertiser(value ?? "")}>
          <SelectTrigger id="advertiser" className="mt-2 w-full" aria-invalid={Boolean(state.errors.advertiser)}>
            <SelectValue placeholder="Pilih pengiklan">{advertiserName}</SelectValue>
          </SelectTrigger>
          <SelectContent>
            {advertisers.map((item) => (
              <SelectItem key={item.ulid} value={item.ulid}>
                {item.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <FieldError messages={state.errors.advertiser} />
      </div>

      <div>
        <Label htmlFor="title">Judul iklan</Label>
        <Input
          id="title"
          name="title"
          required
          maxLength={150}
          value={title}
          onChange={(event) => setTitle(event.target.value)}
          className="mt-2"
          aria-invalid={Boolean(state.errors.title)}
        />
        <FieldError messages={state.errors.title} />
      </div>

      <div>
        <Label htmlFor="placement">Tempat tayang</Label>
        <Select name="placement" value={placement} onValueChange={(value) => setPlacement((value ?? "home") as AdPlacement)}>
          <SelectTrigger id="placement" className="mt-2 w-full" aria-invalid={Boolean(state.errors.placement)}>
            <SelectValue>{placementLabel}</SelectValue>
          </SelectTrigger>
          <SelectContent>
            {PLACEMENT_OPTIONS.map((item) => (
              <SelectItem key={item.value} value={item.value}>
                {item.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <FieldError messages={state.errors.placement} />
      </div>

      <fieldset>
        <legend className="text-fc-body-sm font-medium text-fc-ink">Tujuan klik</legend>
        <div className="mt-2 flex flex-wrap gap-x-6">
          {(
            [
              { value: "url", label: "Situs luar" },
              { value: "entity", label: "Profil entitas di Flo City" },
            ] as const
          ).map((option) => (
            <label key={option.value} className="inline-flex min-h-11 cursor-pointer items-center gap-2 text-fc-body text-fc-ink">
              <input
                type="radio"
                name="destination"
                value={option.value}
                checked={destination === option.value}
                onChange={() => setDestination(option.value)}
                className="size-4 accent-fc-primary"
              />
              {option.label}
            </label>
          ))}
        </div>

        {destination === "url" ? (
          <div className="mt-2">
            <Label htmlFor="target_url" className="sr-only">
              Alamat situs tujuan
            </Label>
            <Input
              id="target_url"
              name="target_url"
              type="url"
              inputMode="url"
              required
              placeholder="https://contoh.com/promo"
              value={targetUrl}
              onChange={(event) => setTargetUrl(event.target.value)}
              aria-invalid={Boolean(state.errors.target_url)}
            />
            <p className="mt-1.5 text-fc-body-sm text-fc-muted">
              Harus diawali https:// atau http://, dan bukan alamat flocity.id.
            </p>
            <FieldError messages={state.errors.target_url} />
          </div>
        ) : (
          <div className="mt-2">
            <Label htmlFor="target_entity" className="sr-only">
              Alamat entitas tujuan
            </Label>
            <Input
              id="target_entity"
              name="target_entity"
              required
              placeholder="warung-kopi-uji"
              value={targetEntity}
              onChange={(event) => setTargetEntity(event.target.value)}
              aria-invalid={Boolean(state.errors.target_entity)}
            />
            <p className="mt-1.5 text-fc-body-sm text-fc-muted">
              Alamat profil, seperti yang tampil di halaman Entitas. Hanya entitas yang sudah
              dipublikasikan yang bisa jadi tujuan.
            </p>
            <FieldError messages={state.errors.target_entity} />
          </div>
        )}
      </fieldset>

      <div className="grid gap-4 sm:grid-cols-2">
        <div>
          <Label htmlFor="starts_at">Mulai tayang (WIB)</Label>
          <Input
            id="starts_at"
            name="starts_at"
            type="datetime-local"
            required
            defaultValue={ad ? toWibInput(ad.starts_at) : undefined}
            className="mt-2"
            aria-invalid={Boolean(state.errors.starts_at)}
          />
          <FieldError messages={state.errors.starts_at} />
        </div>
        <div>
          <Label htmlFor="ends_at">Selesai tayang (WIB)</Label>
          <Input
            id="ends_at"
            name="ends_at"
            type="datetime-local"
            required
            defaultValue={ad ? toWibInput(ad.ends_at) : undefined}
            className="mt-2"
            aria-invalid={Boolean(state.errors.ends_at)}
          />
          <FieldError messages={state.errors.ends_at} />
        </div>
      </div>

      {isActive && (
        <div
          role="status"
          className={`rounded-float px-4 py-3 text-fc-body-sm ${
            willRevert ? "bg-fc-sponsor-bg text-fc-sponsor-ink" : "bg-fc-bg text-fc-muted"
          }`}
        >
          <p className="font-medium">
            {willRevert
              ? "Iklan ini akan berhenti tayang begitu disimpan."
              : "Iklan ini sedang berstatus tayang."}
          </p>
          <p className="mt-1">
            Mengubah judul, tempat tayang, tujuan klik, atau banner mengembalikannya ke draft:
            persetujuan penayangan gugur dan iklan harus ditayangkan ulang oleh admin yang berhak
            menayangkan. Mengubah jadwal atau pengiklan tidak mengembalikannya.
          </p>
          {ad && !ad.can_publish && (
            <p className="mt-1">Anda tidak punya izin menayangkan, jadi ia tetap berhenti sampai admin lain melakukannya.</p>
          )}
        </div>
      )}

      <div>
        <Button type="submit" disabled={pending || advertisers.length === 0}>
          {pending
            ? "Menyimpan..."
            : mode === "create"
              ? "Tambah iklan"
              : willRevert
                ? "Simpan dan kembalikan ke draft"
                : "Simpan"}
        </Button>
      </div>
    </form>
  );
}
