"use client";

import Link from "next/link";
import {
  useEffect,
  useRef,
  useState,
  type ChangeEvent,
  type CSSProperties,
  type KeyboardEvent,
  type PointerEvent,
  type ReactNode,
} from "react";
import { DownloadIcon, UploadIcon } from "lucide-react";
import { toast } from "sonner";
import { CardFace, type CardImages, type WrapField } from "@/components/business-card/card-face";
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
import { Switch } from "@/components/ui/switch";
import {
  CARD_DESIGNS,
  CARD_FIELDS,
  CARD_HEIGHT,
  CARD_WIDTH,
  cardFormData,
  type BusinessCard,
  type CardField,
  type CardFieldKey,
  type CardFieldLimit,
} from "@/lib/business-card";
import { cn } from "@/lib/cn";
import type { PlanOffer } from "@/lib/plan-upgrade";

type Payload = { ok: boolean; message?: string; errors?: Record<string, string[]>; data?: BusinessCard };

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;
const OFFLINE = "Tidak tersambung. Periksa koneksi, lalu coba lagi.";
const ARROWS: Record<string, [number, number]> = {
  ArrowLeft: [-1, 0],
  ArrowRight: [1, 0],
  ArrowUp: [0, -1],
  ArrowDown: [0, 1],
};

/**
 * Editor kartu nama. Template Flocity punya tata letak tetap, jadi hanya
 * isinya yang diatur; di desain sendiri isian juga bisa digeser (tetikus,
 * sentuhan, atau tombol panah) dan diatur ukurannya.
 *
 * `enabled` (paket) dan `limits` dijawab API.
 */
export function BusinessCardEditor({
  ulid,
  initial,
  enabled,
  limits,
  planName,
  offer,
}: {
  ulid: string;
  initial: BusinessCard;
  enabled: boolean;
  limits: Record<CardFieldKey, CardFieldLimit>;
  planName?: string | null;
  offer: PlanOffer;
}) {
  const [card, setCard] = useState(initial);
  const [dirty, setDirty] = useState(false);
  const [staged, setStaged] = useState<{ file: File; url: string } | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [pending, setPending] = useState<"save" | "download" | "remove" | null>(null);
  const [confirming, setConfirming] = useState(false);
  const fileInput = useRef<HTMLInputElement>(null);

  const stagedUrl = staged?.url;
  useEffect(() => {
    if (!stagedUrl) return;
    return () => URL.revokeObjectURL(stagedUrl);
  }, [stagedUrl]);

  const images: CardImages = {
    logo: card.logo_url,
    qr: `/api/entities/${ulid}/qr`,
    background: stagedUrl ?? card.image_url,
    // Berkas petanya hitam; di PNG warnanya sudah diganti sebelum digambar.
    map: { src: "/map-indonesia-dots.svg", style: { filter: "invert(1)" } },
  };
  const custom = card.design === "custom";

  function change(changes: Partial<BusinessCard>) {
    setCard((current) => ({ ...current, ...changes }));
    setDirty(true);
  }

  function changeField(key: CardFieldKey, changes: Partial<CardField>) {
    setCard((current) => ({
      ...current,
      fields: { ...current.fields, [key]: { ...current.fields[key], ...changes } },
    }));
    setDirty(true);
  }

  /** Kartu dari server menggantikan seluruh isi formulir. */
  function apply(next: BusinessCard) {
    setCard(next);
    setStaged(null);
    setDirty(false);
    setErrors({});
  }

  async function send(init: RequestInit): Promise<Payload> {
    try {
      const res = await fetch(`/api/entities/${ulid}/business-card`, init);
      return (await res.json()) as Payload;
    } catch {
      return { ok: false, message: OFFLINE };
    }
  }

  async function store(): Promise<boolean> {
    const payload = await send({ method: "POST", body: cardFormData(card, staged?.file ?? null) });
    if (!payload.ok || !payload.data) {
      setErrors(payload.errors ?? {});
      toast.error(payload.errors ? "Periksa isian yang ditandai." : (payload.message ?? "Gagal menyimpan kartu nama."));
      return false;
    }
    apply(payload.data);
    return true;
  }

  async function save() {
    setPending("save");
    if (await store()) toast.success("Tersimpan");
    setPending(null);
  }

  /** Yang diunduh adalah kartu tersimpan, jadi perubahan disimpan dulu. */
  async function download() {
    setPending("download");
    if ((!dirty && card.saved) || (await store())) {
      try {
        const res = await fetch(`/api/entities/${ulid}/business-card/download`);
        if (res.ok) {
          const url = URL.createObjectURL(await res.blob());
          const link = document.createElement("a");
          link.href = url;
          link.download = `kartu-nama-${card.slug}.png`;
          link.click();
          // Jeda: sebagian browser baru membaca blob sesudah klik selesai.
          setTimeout(() => URL.revokeObjectURL(url), 10_000);
        } else {
          const body = (await res.json().catch(() => null)) as { message?: string } | null;
          toast.error(body?.message ?? "Gagal mengunduh kartu nama.");
        }
      } catch {
        toast.error(OFFLINE);
      }
    }
    setPending(null);
  }

  async function remove() {
    setPending("remove");
    const payload = await send({ method: "DELETE" });
    setPending(null);
    if (!payload.ok || !payload.data) {
      toast.error(payload.message ?? "Gagal menghapus kartu nama.");
      return;
    }
    setConfirming(false);
    apply(payload.data);
    toast.success("Kartu nama dihapus");
  }

  function pickFile(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    if (file.size > MAX_UPLOAD_BYTES) {
      setErrors((current) => ({ ...current, image: ["Ukuran berkas maksimal 10MB."] }));
      return;
    }
    const url = URL.createObjectURL(file);
    const probe = new window.Image();
    probe.onload = () => {
      setErrors((current) => ({ ...current, image: [] }));
      setStaged({ file, url });
      setDirty(true);
    };
    probe.onerror = () => {
      URL.revokeObjectURL(url);
      setErrors((current) => ({ ...current, image: ["Berkas bukan gambar yang valid."] }));
    };
    probe.src = url;
  }

  const removeButton = card.saved && (
    <Button type="button" variant="ghost" disabled={pending !== null} onClick={() => setConfirming(true)}>
      Hapus kartu
    </Button>
  );

  return (
    <div className="mt-7 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_440px]">
      <section aria-label="Desain kartu" className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5 xl:sticky xl:top-[calc(var(--fc-top-bar)+24px)]">
        {!enabled && (
          <div className="mb-6">
            <PlanLimitNote
              entityId={ulid}
              moduleName="Kartu nama"
              unit="kartu nama"
              planName={planName}
              limit={0}
              used={card.saved ? 1 : 0}
              offer={offer}
              note="Kartu Anda tetap tersimpan, tetapi tidak bisa diubah atau diunduh sampai paket ditingkatkan."
            />
            {card.saved ? (
              <div className="mt-3">{removeButton}</div>
            ) : (
              <p className="mt-4 text-fc-body-sm text-fc-muted">Ini contohnya dengan isi profil Anda.</p>
            )}
          </div>
        )}

        <div className="mx-auto max-w-[680px]">
          <ScaledCard className="rounded-dot border border-fc-line shadow-fc-float">
            {(scale) => (
              <CardFace
                card={card}
                images={images}
                scale={scale}
                fontFamily="inherit"
                wrapField={
                  enabled
                    ? movable(scale, (key, x, y) => changeField(key, { x, y }))
                    : undefined
                }
              />
            )}
          </ScaledCard>
          {custom && enabled && (
            <p className="mt-3 text-fc-body-sm text-fc-muted">
              {images.background
                ? "Geser isian langsung di kartu, atau pilih satu lalu tekan tombol panah."
                : "Unggah gambar desain Anda, lalu geser isian ke tempatnya."}
            </p>
          )}
        </div>

        <fieldset disabled={!enabled} className="mt-6">
          <legend className="text-sm font-medium text-fc-ink">Desain</legend>
          <div className="mt-3 grid grid-cols-2 gap-3 md:grid-cols-4">
            {CARD_DESIGNS.map(({ key, label }) => (
              <button
                key={key}
                type="button"
                aria-pressed={card.design === key}
                onClick={() => change({ design: key })}
                className={cn(
                  "rounded-float border-2 p-2 text-left transition-colors duration-200",
                  card.design === key ? "border-fc-primary" : "border-fc-line enabled:hover:border-fc-step"
                )}
              >
                <span aria-hidden className="block">
                  {key === "custom" && !images.background ? (
                    <span className="flex aspect-[90/55] items-center justify-center rounded-dot bg-fc-bg-hero text-fc-primary">
                      <UploadIcon className="size-5" />
                    </span>
                  ) : (
                    <ScaledCard className="rounded-dot border border-fc-line">
                      {(scale) => (
                        <CardFace card={{ ...card, design: key }} images={images} scale={scale} fontFamily="inherit" />
                      )}
                    </ScaledCard>
                  )}
                </span>
                <span
                  className={cn(
                    "mt-2 block px-1 text-fc-body-sm",
                    card.design === key ? "font-semibold text-fc-primary" : "font-medium text-fc-ink-soft"
                  )}
                >
                  {label}
                </span>
              </button>
            ))}
          </div>
          <FieldError messages={errors.design} />

          {custom && (
            <div className="mt-5 flex flex-wrap items-end gap-x-6 gap-y-4">
              <div>
                <Button type="button" variant="outline" onClick={() => fileInput.current?.click()}>
                  <UploadIcon aria-hidden />
                  {images.background ? "Ganti gambar" : "Unggah gambar"}
                </Button>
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
              <div className="flex items-center gap-3">
                <Label htmlFor="card-text-color">Warna teks</Label>
                <input
                  id="card-text-color"
                  type="color"
                  value={card.text_color}
                  onChange={(event) => change({ text_color: event.target.value })}
                  className="h-11 w-14 cursor-pointer rounded-dot border border-fc-line bg-fc-surface p-1"
                />
              </div>
              <p className="basis-full text-fc-body-sm text-fc-muted">
                Paling pas 2160 × 1320 piksel; rasio lain terpotong di tepinya. Maksimal 10MB. Kalau tulisan sudah
                ada di gambar Anda, sembunyikan isian yang tidak perlu.
              </p>
            </div>
          )}
          <FieldError messages={errors.image} />
        </fieldset>

        {enabled && (
          <div className="mt-6 flex flex-wrap gap-3 border-t border-fc-line pt-6">
            <Button type="button" disabled={pending !== null} onClick={download}>
              <DownloadIcon aria-hidden />
              {pending === "download" ? "Menyiapkan..." : dirty || !card.saved ? "Simpan dan unduh" : "Unduh kartu"}
            </Button>
            <Button type="button" variant="outline" disabled={pending !== null || (!dirty && card.saved)} onClick={save}>
              {pending === "save" ? "Menyimpan..." : "Simpan"}
            </Button>
            {removeButton}
          </div>
        )}
      </section>

      <section aria-labelledby="card-fields-heading" className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <h2 id="card-fields-heading" className="text-fc-h3-card font-semibold text-fc-ink">
          Isi kartu
        </h2>
        <p className="mt-1 text-fc-body-sm text-fc-muted">
          {card.saved
            ? "Mengubah isi di sini tidak mengubah profil Anda."
            : "Diisi dari profil Anda. Mengubahnya di sini tidak mengubah profil."}
        </p>
        <fieldset disabled={!enabled} className="mt-3 divide-y divide-fc-line">
          {CARD_FIELDS.map(({ key, label }) => {
            const field = card.fields[key];
            const limit = limits[key];
            const id = `card-${key}`;
            const missingLogo = key === "logo" && !card.logo_url;
            const textErrors = errors[`fields.${key}.text`];

            return (
              <div key={key} className="py-4">
                <div className="flex min-h-6 items-center justify-between gap-4">
                  {limit.max_length === null ? (
                    <span className="text-sm font-medium text-fc-ink">{label}</span>
                  ) : (
                    <Label htmlFor={id}>{label}</Label>
                  )}
                  <Switch
                    aria-label={`Tampilkan ${label}`}
                    checked={field.show && !missingLogo}
                    disabled={!enabled || missingLogo}
                    onCheckedChange={(show) => changeField(key, { show })}
                  />
                </div>
                {missingLogo && (
                  <p className="mt-1 text-fc-body-sm text-fc-muted">
                    Belum ada logo.{" "}
                    <Link href={`/dashboard/entitas/${ulid}/profil`} className="inline-flex min-h-11 items-center font-semibold text-fc-primary underline">
                      Unggah di Profil
                    </Link>
                  </p>
                )}
                {limit.max_length !== null && field.show && (
                  <>
                    <Input
                      id={id}
                      value={field.text ?? ""}
                      maxLength={limit.max_length}
                      onChange={(event) => changeField(key, { text: event.target.value })}
                      className="mt-2"
                      aria-invalid={Boolean(textErrors?.length)}
                    />
                    <FieldError messages={textErrors} />
                  </>
                )}
                {custom && field.show && !missingLogo && (
                  <div className="mt-2 flex items-center gap-3">
                    <Label htmlFor={`${id}-size`} className="text-fc-body-sm text-fc-muted">
                      Ukuran
                    </Label>
                    <input
                      id={`${id}-size`}
                      type="range"
                      min={limit.min_size}
                      max={limit.max_size}
                      value={field.size}
                      onChange={(event) => changeField(key, { size: Number(event.target.value) })}
                      className="h-11 flex-1 cursor-pointer accent-fc-primary"
                    />
                  </div>
                )}
              </div>
            );
          })}
        </fieldset>
      </section>

      <Dialog open={confirming} onOpenChange={setConfirming}>
        <DialogContent className="sm:max-w-sm" showCloseButton={false}>
          <DialogHeader>
            <DialogTitle>Hapus kartu nama?</DialogTitle>
            <DialogDescription>
              Isi dan gambar yang Anda unggah dihapus permanen. Kartu kembali ke isi profil.
            </DialogDescription>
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
    </div>
  );
}

/** Kotak berasio kartu yang mengukur lebarnya sendiri, lalu memberi skala ke isinya. */
function ScaledCard({ className, children }: { className?: string; children: (scale: number) => ReactNode }) {
  const box = useRef<HTMLSpanElement>(null);
  const [scale, setScale] = useState(0);

  useEffect(() => {
    const element = box.current;
    if (!element) return;
    const observer = new ResizeObserver(() => setScale(element.clientWidth / CARD_WIDTH));
    observer.observe(element);
    return () => observer.disconnect();
  }, []);

  return (
    <span ref={box} className={cn("block aspect-[90/55] overflow-hidden", className)}>
      {scale > 0 && children(scale)}
    </span>
  );
}

function movable(scale: number, onMove: (key: CardFieldKey, x: number, y: number) => void): WrapField {
  return function MovableField(key, style, children) {
    return (
      <Movable key={key} fieldKey={key} style={style} scale={scale} onMove={onMove}>
        {children}
      </Movable>
    );
  };
}

function Movable({
  fieldKey,
  style,
  scale,
  onMove,
  children,
}: {
  fieldKey: CardFieldKey;
  style: CSSProperties;
  scale: number;
  onMove: (key: CardFieldKey, x: number, y: number) => void;
  children: ReactNode;
}) {
  const grab = useRef<{ x: number; y: number } | null>(null);
  const left = Number(style.left);
  const top = Number(style.top);

  /** Dalam piksel pratinjau; dijaga supaya isian tidak keluar dari kartu. */
  function moveTo(element: HTMLElement, x: number, y: number) {
    const clamp = (value: number, max: number) => Math.min(Math.max(value, 0), Math.max(max, 0));
    onMove(
      fieldKey,
      Math.round(clamp(x / scale, CARD_WIDTH - element.offsetWidth / scale)),
      Math.round(clamp(y / scale, CARD_HEIGHT - element.offsetHeight / scale))
    );
  }

  function onPointerDown(event: PointerEvent<HTMLDivElement>) {
    if (event.button !== 0) return;
    event.currentTarget.setPointerCapture(event.pointerId);
    grab.current = { x: event.clientX - left, y: event.clientY - top };
  }

  function onPointerMove(event: PointerEvent<HTMLDivElement>) {
    if (!grab.current) return;
    moveTo(event.currentTarget, event.clientX - grab.current.x, event.clientY - grab.current.y);
  }

  function onKeyDown(event: KeyboardEvent<HTMLDivElement>) {
    const arrow = ARROWS[event.key];
    if (!arrow) return;
    event.preventDefault();
    const step = (event.shiftKey ? 25 : 5) * scale;
    moveTo(event.currentTarget, left + arrow[0] * step, top + arrow[1] * step);
  }

  const label = CARD_FIELDS.find((field) => field.key === fieldKey)?.label;

  return (
    <div
      role="button"
      tabIndex={0}
      aria-label={`Geser ${label}`}
      style={{ ...style, touchAction: "none" }}
      className="cursor-grab outline-offset-2 select-none hover:outline-2 hover:outline-fc-primary hover:outline-dashed active:cursor-grabbing"
      onPointerDown={onPointerDown}
      onPointerMove={onPointerMove}
      onPointerUp={() => (grab.current = null)}
      onPointerCancel={() => (grab.current = null)}
      onKeyDown={onKeyDown}
    >
      {children}
    </div>
  );
}
