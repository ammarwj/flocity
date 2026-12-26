"use client";

import Image from "next/image";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState, type ChangeEvent, type FormEvent } from "react";
import { toast } from "sonner";
import { PencilIcon, PlusIcon, Trash2Icon, UploadIcon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { FieldError } from "@/components/ui/field-error";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import type { EntityBanner } from "@/lib/api/types";
import { formatTanggal } from "@/lib/utils";

type Placement = EntityBanner["placement"];
type Payload = { ok: boolean; message?: string; errors?: Record<string, string[]> };

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

const PLACEMENTS: { value: Placement; label: string; hint: string }[] = [
  { value: "home", label: "Beranda", hint: "Halaman depan Flocity." },
  { value: "directory", label: "Direktori", hint: "Di atas daftar entitas." },
  { value: "profile", label: "Profil entitas lain", hint: "Di profil entitas yang paketnya belum bebas iklan." },
];

const STATES: Record<
  EntityBanner["state"],
  { label: string; tone: "ok" | "default" | "outline" | "sponsor"; note?: string }
> = {
  live: { label: "Tayang", tone: "ok" },
  scheduled: { label: "Terjadwal", tone: "default" },
  review: { label: "Menunggu persetujuan", tone: "sponsor" },
  rejected: { label: "Ditolak", tone: "outline" },
  paused: { label: "Dijeda admin", tone: "outline" },
  ended: { label: "Selesai", tone: "outline" },
  unpublished: { label: "Belum tayang", tone: "outline", note: "Terbitkan profil Anda supaya banner ini tayang." },
  blocked: { label: "Dihentikan admin", tone: "outline" },
  over_plan: { label: "Tidak tayang", tone: "outline", note: "Melebihi jatah paket saat ini." },
};

/**
 * Banner sponsor buatan pemilik. Jatah (`limit`, `used`) dan `state` dijawab
 * API; yang tersimpan tetap terlihat dan bisa dihapus walau paket turun.
 */
export function BannerManager({
  ulid,
  banners,
  limit,
  used,
}: {
  ulid: string;
  banners: EntityBanner[];
  limit: number;
  used: number;
}) {
  const router = useRouter();
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editing, setEditing] = useState<EntityBanner | null>(null);
  const [title, setTitle] = useState("");
  const [placement, setPlacement] = useState<Placement>("home");
  const [startsOn, setStartsOn] = useState("");
  const [endsOn, setEndsOn] = useState("");
  const [staged, setStaged] = useState<{ file: File; url: string } | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [deleting, setDeleting] = useState<EntityBanner | null>(null);
  const [pending, setPending] = useState(false);
  const fileInput = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (!staged) return;
    return () => URL.revokeObjectURL(staged.url);
  }, [staged]);

  const image = staged?.url ?? editing?.image?.url ?? null;
  const canAdd = used < limit;
  const needsReview =
    !editing || editing.state === "rejected" || Boolean(staged) || title.trim() !== editing.title || placement !== editing.placement;

  async function send(path: string, init: RequestInit): Promise<Payload> {
    setPending(true);
    try {
      const res = await fetch(`/api/entities/${ulid}/banners${path}`, init);
      return (await res.json()) as Payload;
    } catch {
      return { ok: false, message: "Tidak tersambung. Periksa koneksi, lalu coba lagi." };
    } finally {
      setPending(false);
    }
  }

  function open(banner: EntityBanner | null) {
    setEditing(banner);
    setTitle(banner?.title ?? "");
    setPlacement(banner?.placement ?? "home");
    setStartsOn(banner?.starts_on ?? "");
    setEndsOn(banner?.ends_on ?? "");
    setStaged(null);
    setErrors({});
    setDialogOpen(true);
  }

  function pickFile(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    if (file.size > MAX_UPLOAD_BYTES) {
      setErrors((current) => ({ ...current, file: ["Ukuran berkas maksimal 10MB."] }));
      return;
    }
    setErrors((current) => ({ ...current, file: [] }));
    setStaged({ file, url: URL.createObjectURL(file) });
  }

  async function save(event: FormEvent) {
    event.preventDefault();
    const form = new FormData();
    form.set("title", title);
    form.set("placement", placement);
    form.set("starts_on", startsOn);
    form.set("ends_on", endsOn);
    if (staged) form.set("file", staged.file);

    const payload = await send(editing ? `/${editing.id}` : "", { method: "POST", body: form });
    setErrors(payload.errors ?? {});
    if (!payload.ok) {
      if (!payload.errors) toast.error(payload.message ?? "Gagal menyimpan banner.");
      return;
    }
    setDialogOpen(false);
    toast.success(needsReview ? "Dikirim untuk disetujui" : "Tersimpan");
    router.refresh();
  }

  async function remove() {
    if (!deleting) return;
    const payload = await send(`/${deleting.id}`, { method: "DELETE" });
    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal menghapus banner.");
      return;
    }
    setDeleting(null);
    toast.success("Banner dihapus");
    router.refresh();
  }

  return (
    <div>
      <div className="flex flex-col gap-x-8 gap-y-4 md:flex-row md:items-start md:justify-between">
        <div className="max-w-[540px]">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Banner sponsor</h2>
          <p className="mt-1 text-fc-body-sm text-fc-muted">
            {limit === 0
              ? "Tampil bergantian dengan iklan lain, selalu berlabel Sponsor."
              : `${used} dari ${limit} banner terpakai. Yang sudah selesai tidak dihitung.`}
          </p>
        </div>
        {canAdd && banners.length > 0 && (
          <Button type="button" onClick={() => open(null)} className="self-start md:shrink-0">
            <PlusIcon />
            Tambah banner
          </Button>
        )}
      </div>

      {limit === 0 && (
        <div className="mt-5 flex flex-wrap items-center gap-3 rounded-float bg-fc-bg-hero px-4 py-3">
          <p className="flex-1 basis-60 text-fc-body-sm text-fc-ink-soft">
            {banners.length > 0
              ? "Banner ini tersimpan, tetapi tidak tayang karena paket saat ini tidak mencakupnya."
              : "Paket Anda saat ini belum mencakup banner sponsor."}
          </p>
          <Button variant="outline" render={<Link href={`/dashboard/entitas/${ulid}/langganan`} />}>
            Lihat paket
          </Button>
        </div>
      )}

      {canAdd && banners.length === 0 && (
        <div className="mt-6 rounded-card bg-fc-bg-hero px-7 py-8 max-[900px]:px-5">
          <p className="max-w-[52ch] text-fc-body text-fc-ink-soft">
            Pasang banner di beranda, direktori, atau profil entitas lain. Banner tayang setelah disetujui tim Flocity.
          </p>
          <Button type="button" onClick={() => open(null)} className="mt-5">
            <PlusIcon />
            Tambah banner pertama
          </Button>
        </div>
      )}

      {banners.length > 0 && (
        <ul className="mt-4">
          {banners.map((banner) => {
            const state = STATES[banner.state];
            const note = banner.state === "rejected" ? banner.review_note && `Alasan: ${banner.review_note}` : state.note;
            return (
              <li
                key={banner.id}
                className="flex items-center gap-x-5 gap-y-3 border-b border-fc-line py-5 last:border-b-0 max-[760px]:flex-wrap"
              >
                {banner.image && (
                  <div className="relative h-20 w-44 shrink-0 overflow-hidden rounded-icon bg-fc-bg-hero max-[760px]:h-28 max-[760px]:w-full">
                    <Image src={banner.image.url} alt="" fill sizes="(min-width: 760px) 176px, 100vw" className="object-contain" />
                  </div>
                )}
                <div className="min-w-0 flex-1 max-[760px]:basis-full">
                  <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <p className="font-semibold [overflow-wrap:anywhere] text-fc-ink">{banner.title}</p>
                    <Badge variant={state.tone}>{state.label}</Badge>
                  </div>
                  <p className="mt-1 text-fc-body-sm text-fc-muted">
                    {PLACEMENTS.find((item) => item.value === banner.placement)?.label},{" "}
                    {formatTanggal(banner.starts_on)} sampai {formatTanggal(banner.ends_on)}
                  </p>
                  {note && <p className="mt-1 text-fc-body-sm [overflow-wrap:anywhere] text-fc-ink-soft">{note}</p>}
                  {banner.state !== "review" && banner.state !== "rejected" && (
                    <p className="mt-1 text-fc-body-sm text-fc-muted tabular-nums">
                      Dilihat {banner.impressions.toLocaleString("id-ID")} kali, diklik{" "}
                      {banner.clicks.toLocaleString("id-ID")} kali
                    </p>
                  )}
                </div>
                <div className="flex shrink-0 gap-1 max-[760px]:-ml-3">
                  {limit > 0 && (
                    <Button type="button" variant="ghost" aria-label={`Ubah ${banner.title}`} onClick={() => open(banner)} className="text-fc-primary">
                      <PencilIcon />
                      Ubah
                    </Button>
                  )}
                  <Button type="button" variant="ghost" size="icon" aria-label={`Hapus ${banner.title}`} onClick={() => setDeleting(banner)} className="text-fc-muted hover:text-fc-danger-cta">
                    <Trash2Icon />
                  </Button>
                </div>
              </li>
            );
          })}
        </ul>
      )}

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent className="flex max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-clip p-0 sm:max-w-[640px]">
          <form onSubmit={save} noValidate className="flex min-h-0 flex-1 flex-col">
            <DialogHeader className="px-7 pt-7 pb-5 max-[900px]:px-5 max-[900px]:pt-5">
              <DialogTitle>{editing ? "Ubah banner" : "Tambah banner"}</DialogTitle>
              <DialogDescription>
                {needsReview
                  ? "Tayang setelah disetujui tim Flocity."
                  : "Mengubah judul, tempat, atau gambar perlu persetujuan lagi. Mengubah tanggal tidak."}
              </DialogDescription>
            </DialogHeader>

            <div className="relative flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto px-7 pb-7 max-[900px]:px-5">
              <div>
                <p className="text-sm font-medium text-fc-ink">Gambar</p>
                <p className="mt-1 text-fc-body-sm text-fc-muted">
                  Paling pas gambar lebar, misalnya 1600×500 piksel. Maksimal 10MB.
                </p>
                {image && (
                  <Image
                    src={image}
                    alt=""
                    width={editing?.image?.width ?? 1600}
                    height={editing?.image?.height ?? 500}
                    unoptimized
                    className="mt-3 h-auto max-h-52 w-auto max-w-full rounded-float"
                  />
                )}
                <Button type="button" variant="outline" className="mt-3" onClick={() => fileInput.current?.click()}>
                  <UploadIcon aria-hidden />
                  {image ? "Ganti gambar" : "Pilih gambar"}
                </Button>
                <FieldError messages={errors.file} />
                <input
                  ref={fileInput}
                  type="file"
                  accept="image/jpeg,image/png,image/webp,image/gif"
                  className="sr-only"
                  tabIndex={-1}
                  aria-hidden
                  onChange={pickFile}
                />
              </div>

              <div>
                <Label htmlFor="banner-title">Judul</Label>
                <Input
                  id="banner-title"
                  value={title}
                  maxLength={80}
                  placeholder="Jahit seragam mulai Rp75.000"
                  onChange={(event) => setTitle(event.target.value)}
                  className="mt-2"
                  aria-invalid={Boolean(errors.title?.length)}
                />
                <FieldError messages={errors.title} />
              </div>

              <div>
                <Label htmlFor="banner-placement">Tempat tayang</Label>
                <Select items={PLACEMENTS} value={placement} onValueChange={(value) => setPlacement(value ?? "home")}>
                  <SelectTrigger id="banner-placement" className="mt-2 w-full">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {PLACEMENTS.map((item) => (
                      <SelectItem key={item.value} value={item.value}>
                        {item.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                <p className="mt-1.5 text-fc-body-sm text-fc-muted">
                  {PLACEMENTS.find((item) => item.value === placement)?.hint}
                </p>
                <FieldError messages={errors.placement} />
              </div>

              <div className="grid items-start gap-5 sm:grid-cols-2">
                <div>
                  <Label htmlFor="banner-starts">Mulai</Label>
                  <Input
                    id="banner-starts"
                    type="date"
                    value={startsOn}
                    onChange={(event) => setStartsOn(event.target.value)}
                    className="mt-2"
                    aria-invalid={Boolean(errors.starts_on?.length)}
                  />
                  <FieldError messages={errors.starts_on} />
                </div>
                <div>
                  <Label htmlFor="banner-ends">Selesai</Label>
                  <Input
                    id="banner-ends"
                    type="date"
                    value={endsOn}
                    min={startsOn || undefined}
                    onChange={(event) => setEndsOn(event.target.value)}
                    className="mt-2"
                    aria-invalid={Boolean(errors.ends_on?.length)}
                  />
                  <FieldError messages={errors.ends_on} />
                </div>
              </div>
            </div>

            <DialogFooter className="mx-0 mb-0 px-7 py-4 max-[900px]:px-5">
              <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                Batal
              </Button>
              <Button type="submit" disabled={pending}>
                {pending ? "Menyimpan..." : needsReview ? "Kirim untuk disetujui" : "Simpan"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={deleting !== null} onOpenChange={(next) => !next && setDeleting(null)}>
        <DialogContent className="sm:max-w-sm" showCloseButton={false}>
          <DialogHeader>
            <DialogTitle>Hapus banner?</DialogTitle>
            <DialogDescription>
              &quot;{deleting?.title}&quot; berhenti tayang dan gambarnya dihapus permanen.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDeleting(null)}>
              Batal
            </Button>
            <Button variant="danger" disabled={pending} onClick={remove}>
              {pending ? "Menghapus..." : "Hapus"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
