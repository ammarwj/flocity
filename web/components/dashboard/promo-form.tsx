"use client";

import { useRouter } from "next/navigation";
import { useEffect, useRef, useState, type ChangeEvent, type FormEvent } from "react";
import { toast } from "sonner";
import { UploadIcon } from "lucide-react";
import { PromoBanner } from "@/components/entity/promo-banner";
import { PlanLimitNote } from "@/components/dashboard/plan-limit-note";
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
import type { EntityDashboard, EntityPromo, PublicImage } from "@/lib/api/types";
import type { PlanOffer } from "@/lib/plan-upgrade";
import { formatTanggal } from "@/lib/utils";

type Payload = { ok: boolean; message?: string; errors?: Record<string, string[]>; data?: EntityPromo };
type Staged = PublicImage & { file: File };

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

const PHASE_TEXT: Record<EntityPromo["phase"], (promo: EntityPromo) => string> = {
  scheduled: (promo) => `Mulai tampil ${formatTanggal(promo.starts_on)}.`,
  running: (promo) => `Sedang tampil sampai ${formatTanggal(promo.ends_on)}.`,
  ended: (promo) => `Berakhir ${formatTanggal(promo.ends_on)} dan tidak tampil lagi. Ganti tanggalnya untuk memakainya lagi.`,
};

/**
 * Banner promo di profil publik. `can_set_promo` (izin + paket) dan `phase`
 * dijawab API; promo yang tersimpan tetap bisa dihapus walau paket turun.
 */
export function PromoForm({ entity, offer }: { entity: EntityDashboard; offer: PlanOffer }) {
  const router = useRouter();
  const saved = entity.promo ?? null;
  const [title, setTitle] = useState(saved?.title ?? "");
  const [url, setUrl] = useState(saved?.url ?? "");
  const [startsOn, setStartsOn] = useState(saved?.starts_on ?? "");
  const [endsOn, setEndsOn] = useState(saved?.ends_on ?? "");
  const [staged, setStaged] = useState<Staged | null>(null);
  const [imageRemoved, setImageRemoved] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [pending, setPending] = useState<"save" | "remove" | null>(null);
  const [confirming, setConfirming] = useState(false);
  const fileInput = useRef<HTMLInputElement>(null);

  const stagedUrl = staged?.url;
  useEffect(() => {
    if (!stagedUrl) return;
    return () => URL.revokeObjectURL(stagedUrl);
  }, [stagedUrl]);

  const image = staged ?? (imageRemoved ? null : (saved?.image ?? null));

  async function send(init: RequestInit): Promise<Payload> {
    try {
      const res = await fetch(`/api/entities/${entity.id}/promo`, init);
      return (await res.json()) as Payload;
    } catch {
      return { ok: false, message: "Tidak tersambung. Periksa koneksi, lalu coba lagi." };
    }
  }

  function pickFile(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    if (file.size > MAX_UPLOAD_BYTES) {
      setErrors((current) => ({ ...current, image: ["Ukuran berkas maksimal 10MB."] }));
      return;
    }
    // Ukurannya menentukan susunan banner, jadi dibaca sebelum pratinjau tampil.
    const objectUrl = URL.createObjectURL(file);
    const probe = new window.Image();
    probe.onload = () => {
      setErrors((current) => ({ ...current, image: [] }));
      setStaged({ file, url: objectUrl, width: probe.naturalWidth, height: probe.naturalHeight });
    };
    probe.onerror = () => {
      URL.revokeObjectURL(objectUrl);
      setErrors((current) => ({ ...current, image: ["Berkas bukan gambar yang valid."] }));
    };
    probe.src = objectUrl;
  }

  async function save(event: FormEvent) {
    event.preventDefault();
    const body = new FormData();
    body.set("title", title);
    body.set("url", url);
    body.set("starts_on", startsOn);
    body.set("ends_on", endsOn);
    if (staged) body.set("image", staged.file);
    else if (imageRemoved) body.set("remove_image", "1");

    setPending("save");
    const payload = await send({ method: "POST", body });
    setPending(null);
    setErrors(payload.errors ?? {});
    if (!payload.ok) {
      if (!payload.errors) toast.error(payload.message ?? "Gagal menyimpan promo.");
      return;
    }
    // Server bisa menambahkan `https://` di depan tautan.
    setUrl(payload.data?.url ?? "");
    setStaged(null);
    setImageRemoved(false);
    toast.success("Tersimpan");
    router.refresh();
  }

  async function remove() {
    setPending("remove");
    const payload = await send({ method: "DELETE" });
    setPending(null);
    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal menghapus promo.");
      return;
    }
    setConfirming(false);
    setTitle("");
    setUrl("");
    setStartsOn("");
    setEndsOn("");
    setStaged(null);
    setImageRemoved(false);
    setErrors({});
    toast.success("Promo dihapus");
    router.refresh();
  }

  const removeButton = saved && (
    <Button type="button" variant="outline" disabled={pending !== null} onClick={() => setConfirming(true)}>
      Hapus promo
    </Button>
  );

  return (
    <section
      aria-labelledby="promo-heading"
      className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5"
    >
      <h2 id="promo-heading" className="text-fc-h3-card font-semibold text-fc-ink">
        Banner promo
      </h2>
      <p className="mt-1 max-w-[70ch] text-fc-body-sm text-fc-muted">
        {saved && entity.can_set_promo
          ? PHASE_TEXT[saved.phase](saved)
          : "Satu promo di bagian atas profil. Hilang sendiri setelah tanggal selesai."}
      </p>

      {entity.can_set_promo ? (
        <form onSubmit={save} noValidate className="mt-6 flex flex-col gap-5">
          <div className="grid items-start gap-5 md:grid-cols-2">
            <div>
              <Label htmlFor="promo-title">Judul</Label>
              <Input
                id="promo-title"
                value={title}
                maxLength={80}
                placeholder="Diskon 20% akhir tahun"
                onChange={(event) => setTitle(event.target.value)}
                className="mt-2"
                aria-invalid={Boolean(errors.title?.length)}
              />
              <FieldError messages={errors.title} />
            </div>
            <div>
              <Label htmlFor="promo-url">Tautan (opsional)</Label>
              <Input
                id="promo-url"
                type="url"
                inputMode="url"
                value={url}
                maxLength={2048}
                placeholder="https://tokosaya.com/promo"
                onChange={(event) => setUrl(event.target.value)}
                className="mt-2"
                aria-invalid={Boolean(errors.url?.length)}
              />
              <FieldError messages={errors.url} />
            </div>
            <div>
              <Label htmlFor="promo-starts">Mulai</Label>
              <Input
                id="promo-starts"
                type="date"
                value={startsOn}
                onChange={(event) => setStartsOn(event.target.value)}
                className="mt-2"
                aria-invalid={Boolean(errors.starts_on?.length)}
              />
              <FieldError messages={errors.starts_on} />
            </div>
            <div>
              <Label htmlFor="promo-ends">Selesai</Label>
              <Input
                id="promo-ends"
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

          <div>
            <p className="text-sm font-medium text-fc-ink">Gambar (opsional)</p>
            <p className="mt-1 text-fc-body-sm text-fc-muted">
              Paling pas gambar lebar, misalnya 1600×500 piksel. Maksimal 10MB.
            </p>
            <div className="mt-3 flex flex-wrap gap-3">
              <Button type="button" variant="outline" onClick={() => fileInput.current?.click()}>
                <UploadIcon aria-hidden />
                {image ? "Ganti gambar" : "Tambah gambar"}
              </Button>
              {image && (
                <Button
                  type="button"
                  variant="ghost"
                  onClick={() => {
                    setStaged(null);
                    setImageRemoved(true);
                  }}
                >
                  Lepas gambar
                </Button>
              )}
            </div>
            <FieldError messages={errors.image} />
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

          {(image || title.trim()) && endsOn && (
            <div>
              <p className="mb-2 text-sm font-medium text-fc-ink">Pratinjau</p>
              <div inert className="rounded-panel bg-fc-bg-hero p-4">
                <PromoBanner
                  compact
                  promo={{ title: title.trim() || "Judul promo", url: url.trim() || null, image, ends_on: endsOn }}
                />
              </div>
            </div>
          )}

          <div className="flex flex-wrap gap-3">
            <Button type="submit" disabled={pending !== null}>
              {pending === "save" ? "Menyimpan..." : "Simpan promo"}
            </Button>
            {removeButton}
          </div>
        </form>
      ) : (
        <div className="mt-5">
          <PlanLimitNote
            entityId={entity.id}
            moduleName="Banner promo"
            unit="banner promo"
            planName={entity.plan?.name}
            limit={0}
            used={saved ? 1 : 0}
            offer={offer}
            note={saved ? `Promo "${saved.title}" tetap tersimpan, tetapi tidak tampil sampai paket ditingkatkan.` : undefined}
            variant="outline"
          />
          {removeButton && <div className="mt-3">{removeButton}</div>}
        </div>
      )}

      <Dialog open={confirming} onOpenChange={setConfirming}>
        <DialogContent className="sm:max-w-sm" showCloseButton={false}>
          <DialogHeader>
            <DialogTitle>Hapus promo?</DialogTitle>
            <DialogDescription>Promo dan gambarnya dihapus permanen.</DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setConfirming(false)}>
              Batal
            </Button>
            <Button variant="danger" disabled={pending !== null} onClick={remove}>
              {pending === "remove" ? "Menghapus..." : "Hapus"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </section>
  );
}
