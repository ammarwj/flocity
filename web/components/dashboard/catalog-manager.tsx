"use client";

import { useRef, useState, type ChangeEvent, type FormEvent } from "react";
import { toast } from "sonner";
import Image from "next/image";
import Link from "next/link";
import { motion, useReducedMotion } from "motion/react";
import {
  ChevronDownIcon,
  ChevronUpIcon,
  ImageIcon,
  PencilIcon,
  PlusIcon,
  Trash2Icon,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Switch } from "@/components/ui/switch";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { FieldError } from "@/components/ui/field-error";
import { formatRupiah } from "@/lib/utils";
import { FC_ACTION_TRANSITION } from "@/lib/motion";
import type { CatalogCtaType, CatalogItem, CatalogItemType } from "@/lib/api/types";

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

type FormValues = {
  type: CatalogItemType;
  name: string;
  description: string;
  price: string;
  priceNote: string;
  isAvailable: boolean;
  ctaEnabled: boolean;
  ctaType: CatalogCtaType;
  ctaLabel: string;
  ctaUrl: string;
};

function blankForm(): FormValues {
  return {
    type: "product",
    name: "",
    description: "",
    price: "",
    priceNote: "",
    isAvailable: true,
    ctaEnabled: false,
    ctaType: "whatsapp",
    ctaLabel: "",
    ctaUrl: "",
  };
}

function formFromItem(item: CatalogItem): FormValues {
  return {
    type: item.type,
    name: item.name,
    description: item.description ?? "",
    price: item.price !== null ? String(item.price) : "",
    priceNote: item.price_note ?? "",
    isAvailable: item.is_available,
    ctaEnabled: item.cta !== null,
    ctaType: item.cta?.type ?? "whatsapp",
    ctaLabel: item.cta?.label ?? "",
    ctaUrl: item.cta?.url ?? "",
  };
}

type ApiErrorPayload = {
  ok: false;
  message?: string;
  errors?: Record<string, string[]>;
  feature?: string;
  limit?: number;
};

/**
 * Pengelola katalog produk & layanan (Phase 4 Tahap 2,
 * docs/phase4-progress.md). Pola state mengikuti `GalleryManager`:
 * client component yang memanggil Route Handler `app/api/entities/
 * [ulid]/catalog/**` lewat `fetch` biasa, bukan Server Action — lihat
 * docblock `app/api/entities/[ulid]/catalog/route.ts`.
 *
 * Gate proaktif TERBATAS dengan sengaja (dicatat di laporan akhir):
 * kontrak dashboard `GET /api/entities/{ulid}` (`EntityDashboard`)
 * BELUM punya flag `can_manage_catalog`/`catalog_limit` — berbeda dari
 * galeri yang sudah punya `can_upload_photo`/`gallery_limit`. Tombol
 * tulis karena itu tampil dulu (optimis) dan menyembunyikan dirinya
 * REAKTIF begitu server membalas 403: `feature` terisi → batas paket
 * (banner + tautan upgrade, tombol tetap hilang sampai reload);
 * `feature` kosong → bukan izin (`entity.catalog.manage`), seluruh
 * kontrol tulis disembunyikan untuk sisa sesi ini. Dua tempat, dua
 * alasan, tidak pernah dikelabukan jadi disabled saja.
 */
export function CatalogManager({ ulid, initialItems }: { ulid: string; initialItems: CatalogItem[] }) {
  const [items, setItems] = useState<CatalogItem[]>(
    [...initialItems].sort((a, b) => a.sort_order - b.sort_order)
  );
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editing, setEditing] = useState<CatalogItem | null>(null);
  const [form, setForm] = useState<FormValues>(blankForm());
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [pending, setPending] = useState(false);

  const [deleteTarget, setDeleteTarget] = useState<CatalogItem | null>(null);
  const [deletePending, setDeletePending] = useState(false);

  const [limitMessage, setLimitMessage] = useState<string | null>(null);
  const [forbidden, setForbidden] = useState(false);
  const [reorderPending, setReorderPending] = useState(false);
  const [uploadingId, setUploadingId] = useState<string | null>(null);
  const fileInputs = useRef<Record<string, HTMLInputElement | null>>({});

  const shouldReduceMotion = useReducedMotion();
  const canWrite = !forbidden && !limitMessage;

  function openCreate() {
    setEditing(null);
    setForm(blankForm());
    setErrors({});
    setDialogOpen(true);
  }

  function openEdit(item: CatalogItem) {
    setEditing(item);
    setForm(formFromItem(item));
    setErrors({});
    setDialogOpen(true);
  }

  function buildPayload() {
    return {
      type: form.type,
      name: form.name.trim(),
      description: form.description.trim() || null,
      price: form.price.trim() === "" ? null : Number(form.price),
      price_note: form.priceNote.trim() || null,
      is_available: form.isAvailable,
      cta: form.ctaEnabled
        ? { label: form.ctaLabel.trim(), url: form.ctaUrl.trim(), type: form.ctaType }
        : null,
    };
  }

  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    setPending(true);
    setErrors({});

    const isEdit = editing !== null;
    const url = isEdit ? `/api/entities/${ulid}/catalog/${editing!.id}` : `/api/entities/${ulid}/catalog`;

    const res = await fetch(url, {
      method: isEdit ? "PUT" : "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(buildPayload()),
    });
    const payload = (await res.json()) as { ok: true; data: CatalogItem } | ApiErrorPayload;
    setPending(false);

    if (!payload.ok) {
      handleWriteFailure(payload);
      return;
    }

    if (isEdit) {
      setItems((prev) => prev.map((i) => (i.id === payload.data.id ? payload.data : i)));
      toast.success("Item diperbarui");
    } else {
      setItems((prev) => [...prev, payload.data]);
      toast.success("Item ditambahkan");
    }
    setDialogOpen(false);
  }

  function handleWriteFailure(payload: ApiErrorPayload) {
    if (payload.feature) {
      setLimitMessage(payload.message ?? "Paket Anda belum mencakup ini.");
      setDialogOpen(false);
      return;
    }
    if (payload.errors) {
      setErrors(payload.errors);
      return;
    }
    // 403 polos — bukan batas paket, bukan validasi: anggota ini tidak
    // punya `entity.catalog.manage`. Tidak ada jalan lain selain owner
    // memberi izin, jadi kontrol tulis disembunyikan untuk sisa sesi.
    setForbidden(true);
    setDialogOpen(false);
    toast.error(payload.message ?? "Anda tidak berhak mengubah katalog entitas ini.");
  }

  async function handleDelete() {
    if (!deleteTarget) return;
    setDeletePending(true);

    const res = await fetch(`/api/entities/${ulid}/catalog/${deleteTarget.id}`, { method: "DELETE" });
    const payload = (await res.json()) as { ok: true } | ApiErrorPayload;
    setDeletePending(false);

    if (!payload.ok) {
      if (!payload.feature) setForbidden(true);
      toast.error(payload.message ?? "Gagal menghapus item.");
      setDeleteTarget(null);
      return;
    }

    setItems((prev) => prev.filter((i) => i.id !== deleteTarget.id));
    toast.success("Item dihapus");
    setDeleteTarget(null);
  }

  async function handleMove(index: number, direction: -1 | 1) {
    const targetIndex = index + direction;
    if (targetIndex < 0 || targetIndex >= items.length) return;

    const reordered = [...items];
    [reordered[index], reordered[targetIndex]] = [reordered[targetIndex], reordered[index]];

    setReorderPending(true);
    const res = await fetch(`/api/entities/${ulid}/catalog/reorder`, {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        items: reordered.map((item, i) => ({ item_ulid: item.id, sort_order: i })),
      }),
    });
    const payload = (await res.json()) as { ok: true } | ApiErrorPayload;
    setReorderPending(false);

    if (!payload.ok) {
      if (!payload.feature) setForbidden(true);
      toast.error(payload.message ?? "Gagal menyimpan urutan.");
      return;
    }

    setItems(reordered.map((item, i) => ({ ...item, sort_order: i })));
    toast.success("Urutan disimpan");
  }

  async function handleImageChange(item: CatalogItem, event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;

    if (file.size > MAX_UPLOAD_BYTES) {
      toast.error("Ukuran berkas maksimal 10MB.");
      return;
    }

    setUploadingId(item.id);
    const formData = new FormData();
    formData.append("file", file);

    const res = await fetch(`/api/entities/${ulid}/catalog/${item.id}/image`, {
      method: "POST",
      body: formData,
    });
    const payload = (await res.json()) as { ok: true; data: CatalogItem } | ApiErrorPayload;
    setUploadingId(null);

    if (!payload.ok) {
      if (!payload.feature) setForbidden(true);
      toast.error(payload.message ?? "Gagal mengunggah gambar.");
      return;
    }

    setItems((prev) => prev.map((i) => (i.id === payload.data.id ? payload.data : i)));
    toast.success("Gambar diperbarui");
  }

  return (
    <div className="flex flex-col gap-6">
      <p className="text-fc-body-sm text-fc-muted">
        Produk atau layanan yang tampil di profil publik Anda. Harga hanya ditampilkan — Flo City
        bukan toko, jadi tidak ada pembayaran atau stok di sini. Gambar maksimal 10MB per berkas,
        dikonversi otomatis ke WebP.
      </p>

      {forbidden && (
        <div className="rounded-float bg-fc-danger-bg px-4 py-3">
          <p className="text-fc-body-sm text-fc-danger-cta">
            Anda tidak berhak mengubah katalog entitas ini. Minta pemilik entitas memberi izin
            &quot;Kelola katalog&quot;.
          </p>
        </div>
      )}

      {limitMessage && (
        <div className="flex flex-wrap items-center gap-3 rounded-float bg-fc-danger-bg px-4 py-3">
          <p className="text-fc-body-sm text-fc-danger-cta">{limitMessage}</p>
          <Button variant="outline" size="sm" className="min-h-11" render={<Link href="/paket" />}>
            Lihat paket
          </Button>
        </div>
      )}

      {canWrite && (
        <Button type="button" variant="outline" onClick={openCreate} className="self-start">
          <PlusIcon />
          Tambah Item
        </Button>
      )}

      {items.length === 0 ? (
        <p className="text-fc-body text-fc-muted">
          Belum ada produk atau layanan ditambahkan. Tambah item pertama Anda untuk menampilkannya
          di profil publik.
        </p>
      ) : (
        <ul className="flex flex-col gap-3">
          {items.map((item, index) => (
            <motion.li
              key={item.id}
              layout={!shouldReduceMotion}
              transition={shouldReduceMotion ? { duration: 0 } : FC_ACTION_TRANSITION}
              className="flex flex-wrap items-start gap-4 rounded-float border border-fc-line p-4"
            >
              <div className="relative size-20 shrink-0 overflow-hidden rounded-float bg-fc-bg-hero">
                {item.image ? (
                  <Image
                    src={item.image.url}
                    alt={item.name}
                    fill
                    sizes="80px"
                    className="object-cover"
                  />
                ) : (
                  <div className="flex size-full items-center justify-center text-fc-muted">
                    <ImageIcon className="size-6" />
                  </div>
                )}
              </div>

              <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-2">
                  <Badge variant={item.type === "product" ? "default" : "outline"}>
                    {item.type === "product" ? "Produk" : "Layanan"}
                  </Badge>
                  {!item.is_available && <Badge variant="outline">Tidak tersedia</Badge>}
                </div>
                <h3 className="mt-1.5 text-fc-h3-card font-semibold text-fc-ink">{item.name}</h3>
                {item.description && (
                  <p className="mt-1 line-clamp-2 text-fc-body-sm text-fc-muted">
                    {item.description}
                  </p>
                )}
                {item.price !== null && (
                  <p className="mt-1.5 text-fc-body font-medium text-fc-ink">
                    {formatRupiah(item.price)}
                    {item.price_note && (
                      <span className="font-normal text-fc-muted"> · {item.price_note}</span>
                    )}
                  </p>
                )}
                {item.cta && (
                  <p className="mt-1 text-fc-body-sm text-fc-muted">
                    Tombol aksi: {item.cta.label} ({ctaTypeLabel(item.cta.type)})
                  </p>
                )}

                {canWrite && (
                  <div className="mt-3 flex flex-wrap items-center gap-2">
                    <input
                      ref={(el) => {
                        fileInputs.current[item.id] = el;
                      }}
                      type="file"
                      accept="image/jpeg,image/png,image/webp,image/gif"
                      onChange={(event) => handleImageChange(item, event)}
                      className="sr-only"
                    />
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      disabled={uploadingId === item.id}
                      onClick={() => fileInputs.current[item.id]?.click()}
                    >
                      {uploadingId === item.id ? "Mengunggah..." : item.image ? "Ganti gambar" : "Tambah gambar"}
                    </Button>
                  </div>
                )}
              </div>

              <div className="flex items-center gap-1">
                <div className="flex flex-col">
                  <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label="Naikkan urutan item ini"
                    disabled={index === 0 || reorderPending || !canWrite}
                    onClick={() => handleMove(index, -1)}
                  >
                    <ChevronUpIcon />
                  </Button>
                  <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label="Turunkan urutan item ini"
                    disabled={index === items.length - 1 || reorderPending || !canWrite}
                    onClick={() => handleMove(index, 1)}
                  >
                    <ChevronDownIcon />
                  </Button>
                </div>
                {canWrite && (
                  <>
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon"
                      aria-label={`Ubah ${item.name}`}
                      onClick={() => openEdit(item)}
                    >
                      <PencilIcon />
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon"
                      aria-label={`Hapus ${item.name}`}
                      onClick={() => setDeleteTarget(item)}
                    >
                      <Trash2Icon />
                    </Button>
                  </>
                )}
              </div>
            </motion.li>
          ))}
        </ul>
      )}

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent className="sm:max-w-md">
          <form onSubmit={handleSubmit} className="flex flex-col gap-4">
            <DialogHeader>
              <DialogTitle>{editing ? "Ubah item katalog" : "Tambah item katalog"}</DialogTitle>
            </DialogHeader>

            <div>
              <Label htmlFor="catalog-type">Jenis</Label>
              <Select
                value={form.type}
                onValueChange={(value) => setForm((f) => ({ ...f, type: (value as CatalogItemType) ?? "product" }))}
              >
                <SelectTrigger id="catalog-type" className="mt-2 w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="product">Produk</SelectItem>
                  <SelectItem value="service">Layanan</SelectItem>
                </SelectContent>
              </Select>
              <FieldError messages={errors.type} />
            </div>

            <div>
              <Label htmlFor="catalog-name">Nama</Label>
              <Input
                id="catalog-name"
                value={form.name}
                onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
                aria-invalid={Boolean(errors.name)}
                className="mt-2"
                required
              />
              <FieldError messages={errors.name} />
            </div>

            <div>
              <Label htmlFor="catalog-description">Deskripsi (opsional)</Label>
              <Textarea
                id="catalog-description"
                value={form.description}
                onChange={(e) => setForm((f) => ({ ...f, description: e.target.value }))}
                className="mt-2"
              />
              <FieldError messages={errors.description} />
            </div>

            <div className="flex gap-3">
              <div className="flex-1">
                <Label htmlFor="catalog-price">Harga (opsional)</Label>
                <Input
                  id="catalog-price"
                  type="number"
                  min={0}
                  inputMode="numeric"
                  placeholder="Contoh: 25000"
                  value={form.price}
                  onChange={(e) => setForm((f) => ({ ...f, price: e.target.value }))}
                  aria-invalid={Boolean(errors.price)}
                  className="mt-2"
                />
                <FieldError messages={errors.price} />
              </div>
              <div className="flex-1">
                <Label htmlFor="catalog-price-note">Keterangan harga (opsional)</Label>
                <Input
                  id="catalog-price-note"
                  placeholder="mulai dari, per porsi"
                  value={form.priceNote}
                  onChange={(e) => setForm((f) => ({ ...f, priceNote: e.target.value }))}
                  className="mt-2"
                />
                <FieldError messages={errors.price_note} />
              </div>
            </div>

            <div className="flex items-center justify-between">
              <Label htmlFor="catalog-available" className="cursor-pointer">
                Tersedia
              </Label>
              <Switch
                id="catalog-available"
                checked={form.isAvailable}
                onCheckedChange={(checked) => setForm((f) => ({ ...f, isAvailable: checked }))}
              />
            </div>

            <div className="flex items-center justify-between">
              <Label htmlFor="catalog-cta-enabled" className="cursor-pointer">
                Tombol aksi (WhatsApp, telepon, atau tautan)
              </Label>
              <Switch
                id="catalog-cta-enabled"
                checked={form.ctaEnabled}
                onCheckedChange={(checked) => setForm((f) => ({ ...f, ctaEnabled: checked }))}
              />
            </div>

            {form.ctaEnabled && (
              <div className="flex flex-col gap-3 rounded-float border border-fc-line p-4">
                <div>
                  <Label htmlFor="catalog-cta-type">Jenis tombol</Label>
                  <Select
                    value={form.ctaType}
                    onValueChange={(value) =>
                      setForm((f) => ({ ...f, ctaType: (value as CatalogCtaType) ?? "whatsapp" }))
                    }
                  >
                    <SelectTrigger id="catalog-cta-type" className="mt-2 w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="whatsapp">WhatsApp</SelectItem>
                      <SelectItem value="call">Telepon</SelectItem>
                      <SelectItem value="link">Tautan</SelectItem>
                    </SelectContent>
                  </Select>
                  <FieldError messages={errors["cta.type"]} />
                </div>
                <div>
                  <Label htmlFor="catalog-cta-label">Label tombol</Label>
                  <Input
                    id="catalog-cta-label"
                    placeholder="Pesan via WhatsApp"
                    value={form.ctaLabel}
                    onChange={(e) => setForm((f) => ({ ...f, ctaLabel: e.target.value }))}
                    className="mt-2"
                  />
                  <FieldError messages={errors["cta.label"]} />
                </div>
                <div>
                  <Label htmlFor="catalog-cta-url">
                    {form.ctaType === "call" ? "Nomor (contoh: tel:0812xxxxxxx)" : "Tautan"}
                  </Label>
                  <Input
                    id="catalog-cta-url"
                    placeholder={ctaUrlPlaceholder(form.ctaType)}
                    value={form.ctaUrl}
                    onChange={(e) => setForm((f) => ({ ...f, ctaUrl: e.target.value }))}
                    className="mt-2"
                  />
                  <FieldError messages={errors["cta.url"]} />
                </div>
                <FieldError messages={errors.cta} />
              </div>
            )}

            <DialogFooter>
              <Button type="submit" disabled={pending}>
                {pending ? "Menyimpan..." : editing ? "Simpan perubahan" : "Tambah item"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
        <DialogContent className="sm:max-w-sm">
          <DialogHeader>
            <DialogTitle>Hapus item ini?</DialogTitle>
          </DialogHeader>
          <p className="text-fc-body text-fc-muted">
            &quot;{deleteTarget?.name}&quot; akan hilang dari profil publik dan tidak bisa
            dikembalikan.
          </p>
          <DialogFooter>
            <Button type="button" variant="danger" disabled={deletePending} onClick={handleDelete}>
              {deletePending ? "Menghapus..." : "Hapus item"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

function ctaTypeLabel(type: CatalogCtaType): string {
  switch (type) {
    case "whatsapp":
      return "WhatsApp";
    case "call":
      return "Telepon";
    default:
      return "Tautan";
  }
}

function ctaUrlPlaceholder(type: CatalogCtaType): string {
  switch (type) {
    case "whatsapp":
      return "https://wa.me/6281234567890";
    case "call":
      return "tel:0812345678";
    default:
      return "https://contoh.id";
  }
}
