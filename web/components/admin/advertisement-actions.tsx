"use client";

import { useState } from "react";
import { toast } from "sonner";
import { PauseIcon, RadioIcon, TrashIcon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import {
  deleteAdvertisementAction,
  pauseAdvertisementAction,
  publishAdvertisementAction,
} from "@/app/admin/iklan/actions";
import { adState, formatWib } from "@/lib/ads-format";
import type { AdminAdvertisement } from "@/lib/api/admin-types";

/**
 * Status tayang + Tayangkan/Jeda/Hapus. Semua keadaan dibaca dari flag API
 * (`is_live`, `schedule_phase`, `status`, `can_publish`, `can_manage`) —
 * tidak ada perhitungan "boleh tayang" dari tanggal di klien.
 *
 * `can_publish === false`: tombol Tayangkan/Jeda DISEMBUNYIKAN, bukan
 * dikelabukan — admin ber-`ads.manage` saja tidak punya jalur yang
 * berhasil, dan kontrol yang pasti menjawab 403 hanya mengundang klik.
 * Satu kalimat menggantikannya supaya panel tidak kosong.
 * Penolakan reaktif (422 banner/tujuan/jadwal, 403) tetap ditangani
 * di handler: gate proaktif tidak menggantikan yang reaktif.
 */
export function AdvertisementActions({ ad }: { ad: AdminAdvertisement }) {
  const [pending, setPending] = useState<"publish" | "pause" | null>(null);
  const [errors, setErrors] = useState<string[]>([]);

  const state = adState(ad);
  const isActive = ad.status === "active";

  async function run(kind: "publish" | "pause") {
    setPending(kind);
    setErrors([]);
    const result =
      kind === "publish"
        ? await publishAdvertisementAction(ad.ulid)
        : await pauseAdvertisementAction(ad.ulid);
    setPending(null);

    if (!result.success) {
      const fieldMessages = Object.values(result.errors).flat();
      setErrors(fieldMessages.length > 0 ? fieldMessages : [result.message ?? "Gagal mengubah status iklan."]);
      return;
    }
    toast.success(kind === "publish" ? "Ditayangkan" : "Dijeda");
  }

  return (
    <div className="flex flex-col gap-4 rounded-card bg-fc-surface p-6 shadow-fc-card">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-fc-h3-card font-semibold text-fc-ink">Status tayang</h2>
        <Badge variant={state.tone}>{state.label}</Badge>
      </div>

      <dl className="grid gap-3 sm:grid-cols-2">
        <div>
          <dt className="text-fc-body-sm text-fc-muted">Mulai</dt>
          <dd className="mt-1 text-fc-body text-fc-ink">{formatWib(ad.starts_at)}</dd>
        </div>
        <div>
          <dt className="text-fc-body-sm text-fc-muted">Selesai</dt>
          <dd className="mt-1 text-fc-body text-fc-ink">{formatWib(ad.ends_at)}</dd>
        </div>
      </dl>

      {errors.length > 0 && (
        <ul role="alert" className="flex flex-col gap-1 rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          {errors.map((message) => (
            <li key={message}>{message}</li>
          ))}
        </ul>
      )}

      <div className="flex flex-wrap items-center gap-2.5">
        {ad.can_publish ? (
          isActive ? (
            <Button type="button" variant="outline" disabled={pending !== null} onClick={() => run("pause")}>
              <PauseIcon />
              {pending === "pause" ? "Menjeda..." : "Jeda"}
            </Button>
          ) : (
            <Button type="button" disabled={pending !== null} onClick={() => run("publish")}>
              <RadioIcon />
              {pending === "publish" ? "Menayangkan..." : "Tayangkan"}
            </Button>
          )
        ) : (
          <span className="text-fc-body-sm text-fc-muted">Penayangan iklan ini ditangani admin lain.</span>
        )}

        {ad.can_manage && <DeleteAdvertisementButton ulid={ad.ulid} title={ad.title} />}
      </div>
    </div>
  );
}

function DeleteAdvertisementButton({ ulid, title }: { ulid: string; title: string }) {
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);

  async function handleConfirm() {
    setPending(true);
    const result = await deleteAdvertisementAction(ulid);
    setPending(false);
    if (result.message) {
      toast.error(result.message);
      setOpen(false);
    }
    // Sukses: aksi mengalihkan ke /admin/iklan.
  }

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger render={<Button type="button" variant="outline" className="min-h-11" />}>
        <TrashIcon />
        Hapus
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Hapus {title}?</DialogTitle>
          <DialogDescription>
            Iklan berhenti tayang dan banner-nya dihapus dari penyimpanan. Statistik harian yang
            sudah tercatat tidak ikut dihapus dari database, tapi dashboard ini tidak punya tombol
            untuk memulihkannya.
          </DialogDescription>
        </DialogHeader>
        <DialogFooter className="-mx-0 -mb-0 rounded-none border-0 bg-transparent p-0">
          <Button type="button" variant="outline" disabled={pending} onClick={() => setOpen(false)}>
            Batal
          </Button>
          <Button type="button" variant="danger" disabled={pending} onClick={handleConfirm}>
            {pending ? "Menghapus..." : "Hapus"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
