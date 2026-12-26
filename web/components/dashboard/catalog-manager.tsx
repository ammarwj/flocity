"use client";

import { useEffect, useRef, useState, type ChangeEvent, type FormEvent, type ReactNode } from "react";
import { toast } from "sonner";
import Image from "next/image";
import { useRouter } from "next/navigation";
import { motion, useReducedMotion } from "motion/react";
import {
  ChevronDownIcon,
  ChevronUpIcon,
  ConciergeBellIcon,
  ImageIcon,
  LinkIcon,
  MessageCircleIcon,
  MinusIcon,
  PackageIcon,
  PencilIcon,
  PhoneIcon,
  PlusIcon,
  Trash2Icon,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Switch } from "@/components/ui/switch";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { FieldError } from "@/components/ui/field-error";
import { LayoutPicker } from "@/components/dashboard/layout-picker";
import { PlanLimitNote } from "@/components/dashboard/plan-limit-note";
import { CatalogRowBody, CatalogTileBody, catalogLayoutFor } from "@/components/entity/catalog-list";
import { cn } from "@/lib/cn";
import { FC_ACTION_TRANSITION } from "@/lib/motion";
import type { PlanOffer } from "@/lib/plan-upgrade";
import type {
  CatalogCtaType,
  CatalogItem,
  CatalogItemType,
  ProfileLayout,
  PublicCatalogItem,
} from "@/lib/api/types";

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;
const ACCEPT = "image/jpeg,image/png,image/webp,image/gif";

/** "none" hanya ada di form — API menerima `cta: null`, bukan jenis keempat. */
type CtaChoice = CatalogCtaType | "none";

type FormValues = {
  type: CatalogItemType;
  name: string;
  description: string;
  /** Digit saja; ditampilkan berpemisah ribuan. */
  price: string;
  priceNote: string;
  isAvailable: boolean;
  cta: CtaChoice;
  ctaLabel: string;
  /** Nomor (WhatsApp/telepon) atau tautan, sebagaimana diketik pemilik. */
  ctaTarget: string;
};

const DEFAULT_CTA_LABEL: Record<CatalogCtaType, string> = {
  whatsapp: "Pesan via WhatsApp",
  call: "Telepon",
  link: "Buka tautan",
};

function blankForm(): FormValues {
  return {
    type: "product",
    name: "",
    description: "",
    price: "",
    priceNote: "",
    isAvailable: true,
    cta: "none",
    ctaLabel: "",
    ctaTarget: "",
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
    cta: item.cta?.type ?? "none",
    ctaLabel: item.cta?.label ?? "",
    ctaTarget: item.cta ? targetFromUrl(item.cta.type, item.cta.url) : "",
  };
}

/**
 * Pemilik warung mengetik nomor, bukan URL. "0812 3456 7890" →
 * `https://wa.me/6281234567890` atau `tel:+6281234567890`. Yang sudah
 * berbentuk URL dilewatkan apa adanya. Ini kemudahan mengetik, bukan
 * aturan — validasi bentuknya tetap `ValidatesCatalogCta` di API.
 */
function urlFromTarget(type: CatalogCtaType, raw: string): string {
  const value = raw.trim();
  if (value === "" || type === "link" || /^(https?:|tel:)/i.test(value)) return value;

  let digits = value.replace(/\D/g, "");
  if (digits.startsWith("0")) digits = `62${digits.slice(1)}`;
  return type === "whatsapp" ? `https://wa.me/${digits}` : `tel:+${digits}`;
}

/** Kebalikan `urlFromTarget`; URL yang tidak dikenali ditampilkan utuh. */
function targetFromUrl(type: CatalogCtaType, url: string): string {
  const match =
    type === "whatsapp"
      ? url.match(/^https?:\/\/wa\.me\/(\d+)\/?$/)
      : type === "call"
        ? url.match(/^tel:\+?(\d+)$/)
        : null;
  if (!match) return url;
  return match[1].startsWith("62") ? `0${match[1].slice(2)}` : match[1];
}

function formatThousands(digits: string): string {
  return digits === "" ? "" : Number(digits).toLocaleString("id-ID");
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
 * docs/phase4-progress.md). Client component yang memanggil Route Handler
 * `app/api/entities/[ulid]/catalog/**` lewat `fetch` biasa, bukan Server
 * Action — lihat docblock `app/api/entities/[ulid]/catalog/route.ts`.
 *
 * Daftar di sini selalu berbentuk baris, karena di sinilah urutan diatur.
 * Bentuk di profil publik (`list` atau `grid`) dipilih lewat `LayoutPicker`,
 * dan pratinjau di editor mengikutinya dengan komponen yang sama dengan
 * `CatalogList`.
 *
 * Gate proaktif: `canManage` (izin) dan `limit` (batas paket), keduanya
 * dari server, menentukan apakah tombol tambah ADA. Batas paket hanya
 * menutup TAMBAH; ubah, hapus, dan urutkan tetap terbuka, sama dengan API.
 * Gate reaktif tetap ada kalau keadaannya berubah sesudah halaman dibuka:
 * 403 dengan `feature` = batas paket, 403 polos = bukan izin.
 *
 * Gambar dipilih di editor dan diunggah SESUDAH item tersimpan (endpoint
 * gambar butuh id item). Kalau simpan berhasil tetapi unggah gagal, item
 * tetap ada tanpa gambar dan pesannya mengatakan persis itu.
 */
export function CatalogManager({
  ulid,
  initialItems,
  initialLayout,
  canManage,
  limit,
  planName,
  offer,
  tint,
}: {
  ulid: string;
  initialItems: CatalogItem[];
  /** `undefined` = API belum mengenal pilihan ini; pemilihnya tidak tampil. */
  initialLayout?: ProfileLayout;
  canManage: boolean;
  /** Batas paket dari server; 0 = paket tidak mencakup modul ini. */
  limit: number;
  planName?: string | null;
  offer: PlanOffer;
  tint?: string | null;
}) {
  const [layout, setLayout] = useState<ProfileLayout>(initialLayout ?? "list");
  const [items, setItems] = useState<CatalogItem[]>(
    [...initialItems].sort((a, b) => a.sort_order - b.sort_order)
  );
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editing, setEditing] = useState<CatalogItem | null>(null);
  const [form, setForm] = useState<FormValues>(blankForm());
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [pending, setPending] = useState(false);

  const [staged, setStaged] = useState<{ file: File; url: string } | null>(null);
  const stagedFile = staged?.file ?? null;
  const stagedPreview = staged?.url ?? null;
  const fileInput = useRef<HTMLInputElement>(null);

  const [deleteTarget, setDeleteTarget] = useState<CatalogItem | null>(null);
  const [deletePending, setDeletePending] = useState(false);

  const [limitMessage, setLimitMessage] = useState<string | null>(null);
  const [forbidden, setForbidden] = useState(!canManage);
  const [reorderPending, setReorderPending] = useState(false);

  const router = useRouter();
  const shouldReduceMotion = useReducedMotion();
  const canWrite = !forbidden;
  const atLimit = limitMessage !== null || items.length >= limit;
  const canCreate = canWrite && !atLimit;

  // Object URL pratinjau dilepas saat diganti dan saat unmount.
  useEffect(() => {
    if (!staged) return;
    return () => URL.revokeObjectURL(staged.url);
  }, [staged]);

  function stage(file: File | null) {
    setStaged(file ? { file, url: URL.createObjectURL(file) } : null);
  }

  function set<K extends keyof FormValues>(key: K, value: FormValues[K]) {
    setForm((f) => ({ ...f, [key]: value }));
  }

  function openCreate() {
    setEditing(null);
    setForm(blankForm());
    setErrors({});
    stage(null);
    setDialogOpen(true);
  }

  function openEdit(item: CatalogItem) {
    setEditing(item);
    setForm(formFromItem(item));
    setErrors({});
    stage(null);
    setDialogOpen(true);
  }

  function ctaPayload() {
    if (form.cta === "none") return null;
    return {
      type: form.cta,
      label: form.ctaLabel.trim() || DEFAULT_CTA_LABEL[form.cta],
      url: urlFromTarget(form.cta, form.ctaTarget),
    };
  }

  function buildPayload() {
    return {
      type: form.type,
      name: form.name.trim(),
      description: form.description.trim() || null,
      price: form.price === "" ? null : Number(form.price),
      price_note: form.priceNote.trim() || null,
      is_available: form.isAvailable,
      cta: ctaPayload(),
    };
  }

  /** Bentuk publik dari isi form saat ini — untuk pratinjau. */
  function previewItem(): PublicCatalogItem {
    const payload = buildPayload();
    return {
      ...payload,
      id: editing?.id ?? "preview",
      name: payload.name || (form.type === "product" ? "Nama produk" : "Nama layanan"),
      image: stagedPreview ?? editing?.image?.url ?? null,
    };
  }

  function pickFile(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    if (file.size > MAX_UPLOAD_BYTES) {
      setErrors((e) => ({ ...e, file: ["Ukuran berkas maksimal 10MB."] }));
      return;
    }
    setErrors((e) => {
      const next = { ...e };
      delete next.file;
      return next;
    });
    stage(file);
  }

  async function uploadImage(itemId: string, file: File): Promise<CatalogItem | null> {
    const formData = new FormData();
    formData.append("file", file);
    const res = await fetch(`/api/entities/${ulid}/catalog/${itemId}/image`, {
      method: "POST",
      body: formData,
    });
    const payload = (await res.json()) as { ok: true; data: CatalogItem } | ApiErrorPayload;
    if (!payload.ok) {
      toast.error(
        `Item tersimpan, tetapi gambarnya gagal diunggah. ${payload.message ?? ""} Buka "Ubah" untuk mencoba lagi.`.trim()
      );
      return null;
    }
    return payload.data;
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

    if (!payload.ok) {
      setPending(false);
      handleWriteFailure(payload);
      return;
    }

    let saved = payload.data;
    if (stagedFile) {
      saved = (await uploadImage(saved.id, stagedFile)) ?? saved;
    }
    setPending(false);

    setItems((prev) =>
      isEdit ? prev.map((i) => (i.id === saved.id ? saved : i)) : [...prev, saved]
    );
    // Jatah baru saja habis: minta server menyertakan harga untuk modal paket.
    if (!isEdit && items.length + 1 >= limit) router.refresh();
    toast.success(isEdit ? "Perubahan disimpan" : "Item ditambahkan");
    setDialogOpen(false);
  }

  function handleWriteFailure(payload: ApiErrorPayload) {
    if (payload.feature) {
      setLimitMessage(payload.message ?? "Paket Anda belum mencakup ini.");
      router.refresh();
      setDialogOpen(false);
      return;
    }
    if (payload.errors) {
      setErrors(payload.errors);
      return;
    }
    // 403 polos — bukan batas paket, bukan validasi: anggota ini tidak
    // punya `entity.catalog.manage`.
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
    setLimitMessage(null);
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
  }

  const preview = previewItem();
  const previewLayout = catalogLayoutFor(
    [...items.filter((item) => item.id !== editing?.id), preview],
    layout
  );
  const currentImage = stagedPreview ?? editing?.image?.url ?? null;

  return (
    <div className="flex flex-col">
      <div className="flex flex-col gap-x-8 gap-y-4 md:flex-row md:items-start md:justify-between">
        <div className="max-w-[540px]">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Produk & layanan</h2>
          <p className="mt-1 text-fc-body-sm text-fc-muted">
            {items.length === 0 || limit === 0
              ? "Tampil di profil publik Anda lengkap dengan harganya."
              : `${items.length} item, tampil di profil publik dengan urutan ini. Flocity hanya menampilkan harga; pembayaran dan stok tetap di tangan Anda.`}
          </p>
        </div>
        {canCreate && items.length > 0 && (
          <Button type="button" onClick={openCreate} className="self-start md:shrink-0">
            <PlusIcon />
            Tambah item
          </Button>
        )}
      </div>

      {forbidden && (
        <p className="mt-5 rounded-float bg-fc-danger-bg px-4 py-3 text-fc-body-sm text-fc-danger-cta">
          Anda tidak berhak mengubah katalog entitas ini. Minta pemilik entitas memberi izin
          &quot;Kelola katalog&quot;.
        </p>
      )}

      {atLimit && !forbidden && (
        <div className="mt-5">
          <PlanLimitNote
            entityId={ulid}
            moduleName="Katalog"
            unit="item katalog"
            planName={planName}
            limit={limit}
            used={items.length}
            offer={offer}
            message={limitMessage}
          />
        </div>
      )}

      {initialLayout && !forbidden && limit > 0 && items.length > 0 && (
        <div className="mt-6">
          <LayoutPicker
            ulid={ulid}
            section="catalog"
            gridLabel="Foto"
            value={layout}
            onChange={setLayout}
            hint={
              layout === "grid" && catalogLayoutFor(items, layout) === "list"
                ? "Belum ada item berfoto, jadi profil masih menampilkan daftar. Tambahkan foto ke salah satu item."
                : undefined
            }
          />
        </div>
      )}

      {items.length === 0 ? (
        limit > 0 && (
          <div className="mt-6 rounded-card bg-fc-bg-hero px-7 py-8 max-[900px]:px-5">
            <p className="max-w-[48ch] text-fc-body text-fc-ink-soft">
              Belum ada produk atau layanan. Mulai dari yang paling sering ditanyakan pengunjung,
              misalnya menu andalan atau tarif layanan utama.
            </p>
            {canCreate && (
              <Button type="button" onClick={openCreate} className="mt-5">
                <PlusIcon />
                Tambah item pertama
              </Button>
            )}
          </div>
        )
      ) : (
        <ul className="mt-4">
          {items.map((item, index) => (
            <motion.li
              key={item.id}
              layout={!shouldReduceMotion}
              transition={shouldReduceMotion ? { duration: 0 } : FC_ACTION_TRANSITION}
              className="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-3 border-b border-fc-line py-4 last:border-b-0 max-[640px]:grid-cols-1"
            >
              {canWrite ? (
                <div className="-ml-2 flex flex-col max-[640px]:hidden">
                  <MoveButtons
                    name={item.name}
                    first={index === 0}
                    last={index === items.length - 1}
                    disabled={reorderPending}
                    onMove={(d) => handleMove(index, d)}
                  />
                </div>
              ) : (
                <span className="max-[640px]:hidden" />
              )}

              <div className="flex min-w-0 gap-4 pt-1">
                <CatalogRowBody item={toPublic(item)} tint={tint} reservePhoto={items.some((other) => other.image)} />
              </div>

              {canWrite && (
                <div className="flex gap-1 max-[640px]:mt-2 max-[640px]:-ml-3">
                  <div className="flex min-[641px]:hidden">
                    <MoveButtons
                      name={item.name}
                      first={index === 0}
                      last={index === items.length - 1}
                      disabled={reorderPending}
                      onMove={(d) => handleMove(index, d)}
                    />
                  </div>
                  <Button
                    type="button"
                    variant="ghost"
                    onClick={() => openEdit(item)}
                    aria-label={`Ubah ${item.name}`}
                    className="text-fc-primary"
                  >
                    <PencilIcon />
                    Ubah
                  </Button>
                  <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Hapus ${item.name}`}
                    onClick={() => setDeleteTarget(item)}
                    className="text-fc-muted hover:text-fc-danger-cta"
                  >
                    <Trash2Icon />
                  </Button>
                </div>
              )}
            </motion.li>
          ))}
        </ul>
      )}

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent className="flex max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-clip p-0 sm:max-w-[960px]">
          <form onSubmit={handleSubmit} className="flex min-h-0 flex-1 flex-col">
            <DialogHeader className="px-7 pt-7 pb-5 max-[900px]:px-5 max-[900px]:pt-5">
              <DialogTitle>{editing ? `Ubah ${editing.name}` : "Tambah item katalog"}</DialogTitle>
              <DialogDescription>
                Yang wajib hanya nama. Sisanya membantu pengunjung memutuskan.
              </DialogDescription>
            </DialogHeader>

            <div className="grid min-h-0 flex-1 grid-cols-[minmax(0,1fr)_380px] overflow-y-auto max-[900px]:grid-cols-1">
              <div className="flex flex-col gap-6 px-7 pb-7 max-[900px]:px-5">
                <ChoiceGroup legend="Jenis" columns={2}>
                  <Choice name="catalog-type" value="product" checked={form.type === "product"} onSelect={() => set("type", "product")} icon={<PackageIcon />}>
                    Produk
                  </Choice>
                  <Choice name="catalog-type" value="service" checked={form.type === "service"} onSelect={() => set("type", "service")} icon={<ConciergeBellIcon />}>
                    Layanan
                  </Choice>
                </ChoiceGroup>
                <FieldError messages={errors.type} />

                <div>
                  <Label htmlFor="catalog-name">Nama</Label>
                  <Input
                    id="catalog-name"
                    value={form.name}
                    onChange={(e) => set("name", e.target.value)}
                    placeholder={form.type === "product" ? "Contoh: Nasi ayam bakar" : "Contoh: Servis ringan motor"}
                    aria-invalid={Boolean(errors.name)}
                    maxLength={255}
                    className="mt-2"
                    required
                  />
                  <FieldError messages={errors.name} />
                </div>

                <div>
                  <Label htmlFor="catalog-description">
                    Keterangan <span className="font-normal text-fc-muted">(boleh dikosongkan)</span>
                  </Label>
                  <Textarea
                    id="catalog-description"
                    value={form.description}
                    onChange={(e) => set("description", e.target.value)}
                    placeholder="Isi, ukuran, atau apa yang didapat pengunjung."
                    maxLength={5000}
                    className="mt-2 min-h-20"
                  />
                  <FieldError messages={errors.description} />
                </div>

                <div className="grid grid-cols-2 gap-3 max-[520px]:grid-cols-1">
                  <div>
                    <Label htmlFor="catalog-price">Harga</Label>
                    <div className="relative mt-2">
                      <span aria-hidden className="pointer-events-none absolute top-1/2 left-5 -translate-y-1/2 text-base font-semibold text-fc-muted">
                        Rp
                      </span>
                      <Input
                        id="catalog-price"
                        inputMode="numeric"
                        autoComplete="off"
                        placeholder="25.000"
                        value={formatThousands(form.price)}
                        onChange={(e) => set("price", e.target.value.replace(/\D/g, "").slice(0, 12))}
                        aria-invalid={Boolean(errors.price)}
                        aria-describedby="catalog-price-hint"
                        className="pl-12 tabular-nums"
                      />
                    </div>
                    <p id="catalog-price-hint" className="mt-1.5 text-fc-body-sm text-fc-muted">
                      Kosongkan kalau harga tergantung permintaan.
                    </p>
                    <FieldError messages={errors.price} />
                  </div>
                  <div>
                    <Label htmlFor="catalog-price-note">Keterangan harga</Label>
                    <Input
                      id="catalog-price-note"
                      placeholder="per porsi, mulai dari"
                      value={form.priceNote}
                      onChange={(e) => set("priceNote", e.target.value)}
                      maxLength={255}
                      className="mt-2"
                    />
                    <FieldError messages={errors.price_note} />
                  </div>
                </div>

                <div>
                  <span className="text-sm font-medium text-fc-ink">Gambar</span>
                  <div className="mt-2 flex items-center gap-4">
                    <div className="relative grid size-18 shrink-0 place-items-center overflow-hidden rounded-icon bg-fc-tint-default text-fc-muted">
                      {currentImage ? (
                        <Image src={currentImage} alt="" fill sizes="72px" unoptimized={currentImage.startsWith("blob:")} className="object-cover" />
                      ) : (
                        <ImageIcon className="size-6" />
                      )}
                    </div>
                    <div className="relative min-w-0">
                      <input ref={fileInput} type="file" accept={ACCEPT} onChange={pickFile} className="sr-only" tabIndex={-1} aria-hidden />
                      <Button type="button" variant="outline" size="sm" className="min-h-11" onClick={() => fileInput.current?.click()}>
                        {currentImage ? "Ganti gambar" : "Pilih gambar"}
                      </Button>
                      <p className="mt-1.5 text-fc-body-sm text-fc-muted">
                        {stagedFile ? `${stagedFile.name}, diunggah saat disimpan.` : "JPG, PNG, WebP, atau GIF, maksimal 10MB."}
                      </p>
                    </div>
                  </div>
                  <FieldError messages={errors.file} />
                </div>

                <div className="relative flex items-center justify-between gap-4 rounded-float bg-fc-bg px-4 py-3">
                  <div>
                    <Label htmlFor="catalog-available" className="cursor-pointer">
                      Sedang tersedia
                    </Label>
                    <p className="mt-0.5 text-fc-body-sm text-fc-muted">
                      Kalau dimatikan, item tetap tampil dengan tanda &quot;Sedang tidak tersedia&quot;.
                    </p>
                  </div>
                  <Switch
                    id="catalog-available"
                    checked={form.isAvailable}
                    onCheckedChange={(checked) => set("isAvailable", checked)}
                  />
                </div>

                <div className="flex flex-col gap-4">
                  <ChoiceGroup legend="Tombol untuk pengunjung" columns={4}>
                    <Choice name="catalog-cta" value="none" checked={form.cta === "none"} onSelect={() => set("cta", "none")} icon={<MinusIcon />}>
                      Tidak ada
                    </Choice>
                    <Choice name="catalog-cta" value="whatsapp" checked={form.cta === "whatsapp"} onSelect={() => set("cta", "whatsapp")} icon={<MessageCircleIcon />}>
                      WhatsApp
                    </Choice>
                    <Choice name="catalog-cta" value="call" checked={form.cta === "call"} onSelect={() => set("cta", "call")} icon={<PhoneIcon />}>
                      Telepon
                    </Choice>
                    <Choice name="catalog-cta" value="link" checked={form.cta === "link"} onSelect={() => set("cta", "link")} icon={<LinkIcon />}>
                      Tautan
                    </Choice>
                  </ChoiceGroup>

                  {form.cta !== "none" && (
                    <div className="grid grid-cols-2 gap-3 max-[520px]:grid-cols-1">
                      <div>
                        <Label htmlFor="catalog-cta-target">
                          {form.cta === "link" ? "Alamat tautan" : form.cta === "whatsapp" ? "Nomor WhatsApp" : "Nomor telepon"}
                        </Label>
                        <Input
                          id="catalog-cta-target"
                          type={form.cta === "link" ? "url" : "tel"}
                          inputMode={form.cta === "link" ? "url" : "tel"}
                          placeholder={form.cta === "link" ? "https://contoh.id/menu" : "0812 3456 7890"}
                          value={form.ctaTarget}
                          onChange={(e) => set("ctaTarget", e.target.value)}
                          aria-invalid={Boolean(errors["cta.url"])}
                          className="mt-2"
                          required
                        />
                        <FieldError messages={errors["cta.url"]} />
                      </div>
                      <div>
                        <Label htmlFor="catalog-cta-label">Tulisan di tombol</Label>
                        <Input
                          id="catalog-cta-label"
                          placeholder={DEFAULT_CTA_LABEL[form.cta]}
                          value={form.ctaLabel}
                          onChange={(e) => set("ctaLabel", e.target.value)}
                          maxLength={50}
                          className="mt-2"
                        />
                        <FieldError messages={errors["cta.label"]} />
                      </div>
                    </div>
                  )}
                  <FieldError messages={errors["cta.type"] ?? errors.cta} />
                </div>
              </div>

              <aside
                aria-label="Pratinjau di profil publik"
                className="bg-fc-bg-hero px-6 py-6 max-[900px]:px-5"
              >
                <div className="min-[901px]:sticky min-[901px]:top-6">
                  <p className="text-fc-body-sm font-semibold text-fc-ink-soft">Tampil di profil seperti ini</p>
                  {previewLayout === "grid" ? (
                    <div inert className="mt-3 max-w-60">
                      <CatalogTileBody item={preview} tint={tint} />
                    </div>
                  ) : (
                    <ul inert className="mt-3 rounded-float bg-fc-surface px-4 shadow-fc-card">
                      <li className="flex gap-4 py-4">
                        <CatalogRowBody item={preview} tint={tint} reservePhoto={items.some((other) => other.image)} />
                      </li>
                    </ul>
                  )}
                  {form.cta !== "none" && form.ctaTarget.trim() !== "" && (
                    <p className="mt-3 text-fc-body-sm [overflow-wrap:anywhere] text-fc-muted">
                      Tombol membuka {urlFromTarget(form.cta, form.ctaTarget)}
                    </p>
                  )}
                </div>
              </aside>
            </div>

            <DialogFooter className="mx-0 mb-0 px-7 py-4 max-[900px]:px-5">
              <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                Batal
              </Button>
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

function MoveButtons({
  name,
  first,
  last,
  disabled,
  onMove,
}: {
  name: string;
  first: boolean;
  last: boolean;
  disabled: boolean;
  onMove: (direction: -1 | 1) => void;
}) {
  return (
    <>
      <Button type="button" variant="ghost" size="icon" aria-label={`Naikkan ${name}`} disabled={first || disabled} onClick={() => onMove(-1)}>
        <ChevronUpIcon />
      </Button>
      <Button type="button" variant="ghost" size="icon" aria-label={`Turunkan ${name}`} disabled={last || disabled} onClick={() => onMove(1)}>
        <ChevronDownIcon />
      </Button>
    </>
  );
}

function toPublic(item: CatalogItem): PublicCatalogItem {
  return { ...item, image: item.image?.url ?? null };
}

function ChoiceGroup({ legend, columns, children }: { legend: string; columns: 2 | 4; children: ReactNode }) {
  return (
    <fieldset>
      <legend className="text-sm font-medium text-fc-ink">{legend}</legend>
      <div className={cn("mt-2 grid gap-2", columns === 2 ? "grid-cols-2" : "grid-cols-4 max-[640px]:grid-cols-2")}>
        {children}
      </div>
    </fieldset>
  );
}

/**
 * Pilihan berbentuk ubin — radio asli di dalamnya, jadi panah keyboard,
 * pembaca layar, dan validasi form tetap milik browser.
 *
 * `relative` pada label WAJIB: tanpa itu radio `sr-only` (absolute)
 * diposisikan terhadap kotak dialog, dan fokus padanya menggulung kotak
 * dialog itu sendiri (181px di layar 700px) — judul hilang, ruang kosong
 * muncul di bawah footer. `overflow-clip` pada dialog jadi jaring kedua.
 */
function Choice({
  name,
  value,
  checked,
  onSelect,
  icon,
  children,
}: {
  name: string;
  value: string;
  checked: boolean;
  onSelect: () => void;
  icon: ReactNode;
  children: ReactNode;
}) {
  return (
    <label
      className={cn(
        "relative flex min-h-12 cursor-pointer items-center gap-2.5 rounded-icon border px-3.5 text-sm font-semibold transition-colors [&_svg]:size-4 [&_svg]:shrink-0",
        "has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-offset-3 has-[:focus-visible]:outline-fc-primary",
        checked
          ? "border-fc-primary bg-fc-tint-default text-fc-primary-ink"
          : "border-fc-line bg-fc-surface text-fc-ink-soft hover:border-fc-step"
      )}
    >
      <input type="radio" name={name} value={value} checked={checked} onChange={onSelect} className="sr-only" />
      {icon}
      {children}
    </label>
  );
}
