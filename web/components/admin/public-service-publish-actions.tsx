"use client";

import { useState } from "react";
import { toast } from "sonner";
import { CheckCircle2Icon, EyeOffIcon, RadioIcon, ShieldCheckIcon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  publishPublicServiceAction,
  unpublishPublicServiceAction,
  verifyPublicServiceAction,
} from "@/app/admin/layanan/actions";

function formatDate(value: string | null): string {
  if (!value) return "Belum pernah";
  return new Date(value).toLocaleDateString("id-ID", {
    day: "numeric",
    month: "long",
    year: "numeric",
  });
}

/**
 * Verifikasi + terbitkan/batalkan terbit (docs/phase3-progress.md
 * Tahap 1/3/5). Pola panggilan sama dengan `VerificationDecision` —
 * Server Action dipanggil LANGSUNG dari `onClick`, bukan lewat
 * `useActionState`, karena tidak ada field form di sini.
 *
 * `canPublish`/`isEligibleForPublishing` adalah `Admin\PublicServiceResource.can_publish`/
 * `.is_eligible_for_publishing` — dua flag TERPISAH karena dua pesan
 * yang TIDAK boleh tertukar: "kamu tidak berwenang" (izin) vs "layanan
 * ini belum lengkap" (data). Keduanya KENYAMANAN UI saja, bukan
 * gerbang baru — sumbernya persis `PublicServicePolicy::publish` dan
 * `PublicService::isEligibleForPublishing()`, bukan logika kedua yang
 * bisa bersilang dari aturan server.
 *
 * Penanganan reaktif (403/422 dari respons server) TETAP DIPERTAHANKAN
 * di `handlePublish`/`handleUnpublish` walau sudah ada gate proaktif
 * di sini — flag yang disabotase (mis. `can_publish` dipaksa `true`)
 * tidak pernah lolos di server, policy di sana tidak membaca resource
 * ini sama sekali. Proaktif membuat UI jujur SEBELUM diklik; reaktif
 * adalah gerbang sungguhan yang tidak percaya klien.
 */
export function PublicServicePublishActions({
  ulid,
  isPublished,
  source,
  lastVerifiedAt,
  canPublish,
  isEligibleForPublishing,
}: {
  ulid: string;
  isPublished: boolean;
  source: string | null;
  lastVerifiedAt: string | null;
  canPublish: boolean;
  isEligibleForPublishing: boolean;
}) {
  const [pending, setPending] = useState<"verify" | "publish" | "unpublish" | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [forbidden, setForbidden] = useState<string | null>(null);

  async function handleVerify() {
    setPending("verify");
    setFieldErrors({});
    setForbidden(null);
    const result = await verifyPublicServiceAction(ulid);
    setPending(null);

    if (!result.success) {
      if (Object.keys(result.errors).length > 0) setFieldErrors(result.errors);
      else setForbidden(result.message ?? "Gagal memverifikasi layanan.");
      return;
    }
    toast.success("Diverifikasi");
  }

  async function handlePublish() {
    setFieldErrors({});
    setForbidden(null);

    // Gerbang PROAKTIF dari flag server — menolak sebelum request kalau
    // layanan belum lengkap, pesannya menyebut field yang kurang (bukan
    // "kamu tidak berwenang", itu kasus `canPublish` di render di bawah).
    if (!isEligibleForPublishing) {
      const next: Record<string, string[]> = {};
      if (!source) next.source = ["Sumber data wajib diisi sebelum layanan ini bisa diterbitkan."];
      if (!lastVerifiedAt) {
        next.last_verified_at = ["Layanan ini belum diverifikasi, belum bisa diterbitkan."];
      }
      setFieldErrors(next);
      return;
    }

    setPending("publish");
    const result = await publishPublicServiceAction(ulid);
    setPending(null);

    if (!result.success) {
      if (Object.keys(result.errors).length > 0) setFieldErrors(result.errors);
      else setForbidden(result.message ?? "Gagal menerbitkan layanan.");
      return;
    }
    toast.success("Dipublikasikan");
  }

  async function handleUnpublish() {
    setPending("unpublish");
    setFieldErrors({});
    setForbidden(null);
    const result = await unpublishPublicServiceAction(ulid);
    setPending(null);

    if (!result.success) {
      setForbidden(result.message ?? "Gagal membatalkan terbit layanan.");
      return;
    }
    toast.success("Dibatalkan terbitnya");
  }

  return (
    <div className="flex flex-col gap-4 rounded-card border border-fc-line bg-fc-surface p-6 shadow-fc-card">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-fc-h3 font-semibold text-fc-ink">Status publikasi</h2>
        <Badge variant={isPublished ? "ok" : "outline"}>
          {isPublished ? "Terbit" : "Draft"}
        </Badge>
      </div>

      <dl className="grid gap-3 sm:grid-cols-2">
        <div>
          <dt className="text-fc-body-sm text-fc-muted">Sumber data</dt>
          <dd className="mt-1 text-fc-body text-fc-ink">
            {source ?? <span className="text-fc-muted">Belum diisi</span>}
          </dd>
        </div>
        <div>
          <dt className="text-fc-body-sm text-fc-muted">Terakhir diverifikasi</dt>
          <dd className="mt-1 text-fc-body text-fc-ink">{formatDate(lastVerifiedAt)}</dd>
        </div>
      </dl>

      {canPublish && !isEligibleForPublishing && (
        <p className="rounded-float bg-fc-bg px-4 py-3 text-fc-body-sm text-fc-muted">
          Belum layak terbit: isi <strong>sumber data</strong> di formulir, lalu klik{" "}
          <strong>Verifikasi</strong>. Keduanya wajib sebelum tombol Terbitkan berhasil.
        </p>
      )}

      {forbidden && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {forbidden}
        </p>
      )}

      {fieldErrors.source && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {fieldErrors.source[0]}
        </p>
      )}
      {fieldErrors.last_verified_at && (
        <p role="alert" className="rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {fieldErrors.last_verified_at[0]}
        </p>
      )}

      <div className="flex flex-wrap items-center gap-2.5">
        <Button type="button" variant="outline" disabled={pending !== null} onClick={handleVerify}>
          <ShieldCheckIcon />
          Verifikasi
        </Button>

        {/*
          `canPublish === false`: tombol DISEMBUNYIKAN, bukan ditampilkan
          nonaktif — admin tanpa `public_services.publish` tidak perlu
          melihat kontrol yang bukan urusannya (skill design-system
          "kontrol yang hanya bisa menjawab 403 disembunyikan"). Satu
          kalimat tenang menggantikannya, bukan silence total (panel
          kosong tidak menyisakan label sendirian).
        */}
        {canPublish ? (
          isPublished ? (
            <Button type="button" variant="outline" disabled={pending !== null} onClick={handleUnpublish}>
              <EyeOffIcon />
              Batalkan Terbit
            </Button>
          ) : (
            <Button type="button" disabled={pending !== null} onClick={handlePublish}>
              <RadioIcon />
              Terbitkan
            </Button>
          )
        ) : (
          <span className="text-fc-body-sm text-fc-muted">
            Penerbitan layanan ini ditangani admin lain.
          </span>
        )}

        {isPublished && (
          <span className="inline-flex min-h-11 items-center gap-1.5 text-fc-body-sm text-fc-muted">
            <CheckCircle2Icon className="size-4" />
            Tampil di halaman publik
          </span>
        )}
      </div>
    </div>
  );
}
