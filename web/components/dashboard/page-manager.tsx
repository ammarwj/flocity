"use client";

import dynamic from "next/dynamic";
import Image from "next/image";
import Link from "next/link";
import { motion, useReducedMotion } from "motion/react";
import { useEffect, useRef, useState, type ChangeEvent, type FormEvent } from "react";
import { toast } from "sonner";
import {
  ChevronDownIcon,
  ChevronUpIcon,
  ExternalLinkIcon,
  FileTextIcon,
  PencilIcon,
  PlusIcon,
  Trash2Icon,
  UploadIcon,
} from "lucide-react";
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
import type { EntityPage } from "@/lib/api/types";
import { htmlToText } from "@/lib/html-text";
import { FC_ACTION_TRANSITION } from "@/lib/motion";

type Payload = { ok: boolean; message?: string; errors?: Record<string, string[]>; data?: EntityPage };

// Pustaka editornya besar, jadi baru diunduh saat dialognya dibuka.
const RichTextEditor = dynamic(
  () => import("@/components/dashboard/rich-text-editor").then((mod) => mod.RichTextEditor),
  {
    ssr: false,
    loading: () => <div className="mt-2 h-64 animate-pulse rounded-float bg-fc-bg-hero motion-reduce:animate-none" />,
  }
);

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

/**
 * Sub halaman profil. `enabled` (paket) dan `max` dijawab API; halaman yang
 * tersimpan tetap terlihat dan bisa dihapus walau paket turun.
 */
export function PageManager({
  ulid,
  initialPages,
  enabled,
  max,
  publicBase,
}: {
  ulid: string;
  initialPages: EntityPage[];
  enabled: boolean;
  max: number;
  /** Alamat publik tanpa slug halaman; `null` selama entitas belum terbit. */
  publicBase: string | null;
}) {
  const reduceMotion = useReducedMotion();
  const [pages, setPages] = useState(initialPages);
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editing, setEditing] = useState<EntityPage | null>(null);
  const [title, setTitle] = useState("");
  const [body, setBody] = useState("");
  const [staged, setStaged] = useState<{ file: File; url: string } | null>(null);
  const [imageRemoved, setImageRemoved] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [deleting, setDeleting] = useState<EntityPage | null>(null);
  const [pending, setPending] = useState(false);
  const fileInput = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (!staged) return;
    return () => URL.revokeObjectURL(staged.url);
  }, [staged]);

  const image = staged?.url ?? (imageRemoved ? null : (editing?.image?.url ?? null));
  const full = pages.length >= max;

  async function send(path: string, init: RequestInit): Promise<Payload> {
    setPending(true);
    try {
      const res = await fetch(`/api/entities/${ulid}/pages${path}`, init);
      return (await res.json()) as Payload;
    } catch {
      return { ok: false, message: "Tidak tersambung. Periksa koneksi, lalu coba lagi." };
    } finally {
      setPending(false);
    }
  }

  function open(page: EntityPage | null) {
    setEditing(page);
    setTitle(page?.title ?? "");
    setBody(page?.body ?? "");
    setStaged(null);
    setImageRemoved(false);
    setErrors({});
    setDialogOpen(true);
  }

  function pickFile(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    if (file.size > MAX_UPLOAD_BYTES) {
      setErrors((current) => ({ ...current, image: ["Ukuran berkas maksimal 10MB."] }));
      return;
    }
    setErrors((current) => ({ ...current, image: [] }));
    setStaged({ file, url: URL.createObjectURL(file) });
  }

  async function save(event: FormEvent) {
    event.preventDefault();
    const form = new FormData();
    form.set("title", title);
    form.set("body", body);
    if (staged) form.set("image", staged.file);
    else if (imageRemoved) form.set("remove_image", "1");

    const payload = await send(editing ? `/${editing.id}` : "", { method: "POST", body: form });
    setErrors(payload.errors ?? {});
    if (!payload.ok || !payload.data) {
      if (!payload.errors) toast.error(payload.message ?? "Gagal menyimpan halaman.");
      return;
    }
    const saved = payload.data;
    setPages((current) =>
      editing ? current.map((page) => (page.id === saved.id ? saved : page)) : [...current, saved]
    );
    setDialogOpen(false);
    toast.success(editing ? "Perubahan disimpan" : "Halaman ditambahkan");
  }

  async function remove() {
    if (!deleting) return;
    const payload = await send(`/${deleting.id}`, { method: "DELETE" });
    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal menghapus halaman.");
      return;
    }
    setPages((current) => current.filter((page) => page.id !== deleting.id));
    setDeleting(null);
    toast.success("Halaman dihapus");
  }

  async function move(index: number, direction: -1 | 1) {
    const next = [...pages];
    [next[index], next[index + direction]] = [next[index + direction], next[index]];
    const payload = await send("/reorder", {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ items: next.map((page) => page.id) }),
    });
    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal menyimpan urutan.");
      return;
    }
    setPages(next);
  }

  return (
    <div>
      <div className="flex flex-col gap-x-8 gap-y-4 md:flex-row md:items-start md:justify-between">
        <div className="max-w-[540px]">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Halaman tambahan</h2>
          <p className="mt-1 text-fc-body-sm text-fc-muted">
            {pages.length === 0
              ? `Paling banyak ${max} halaman.`
              : enabled
                ? `${pages.length} dari ${max} halaman. Urutan ini dipakai di menu profil.`
                : `${pages.length} halaman tersimpan.`}
          </p>
        </div>
        {enabled && pages.length > 0 && !full && (
          <Button type="button" onClick={() => open(null)} className="self-start md:shrink-0">
            <PlusIcon />
            Tambah halaman
          </Button>
        )}
      </div>

      {!enabled && (
        <div className="mt-5 flex flex-wrap items-center gap-3 rounded-float bg-fc-bg-hero px-4 py-3">
          <p className="flex-1 basis-60 text-fc-body-sm text-fc-ink-soft">
            {pages.length > 0
              ? "Halaman ini tersimpan, tetapi tidak tampil karena paket saat ini tidak mencakupnya."
              : "Paket Anda saat ini belum mencakup halaman tambahan."}
          </p>
          <Button variant="outline" render={<Link href={`/dashboard/entitas/${ulid}/langganan`} />}>
            Lihat paket
          </Button>
        </div>
      )}

      {enabled && pages.length === 0 && (
        <div className="mt-6 rounded-card bg-fc-bg-hero px-7 py-8 max-[900px]:px-5">
          <p className="max-w-[48ch] text-fc-body text-fc-ink-soft">
            Belum ada halaman. Mulai dari yang sering ditanyakan, misalnya Tentang kami atau Fasilitas.
          </p>
          <Button type="button" onClick={() => open(null)} className="mt-5">
            <PlusIcon />
            Tambah halaman pertama
          </Button>
        </div>
      )}

      {pages.length > 0 && (
        <ul className="mt-4">
          {pages.map((page, index) => (
            <motion.li
              key={page.id}
              layout={!reduceMotion}
              transition={reduceMotion ? { duration: 0 } : FC_ACTION_TRANSITION}
              className="flex items-center gap-x-4 gap-y-1 border-b border-fc-line py-4 last:border-b-0 max-[760px]:flex-wrap"
            >
              <div className="relative grid size-14 shrink-0 place-items-center overflow-hidden rounded-icon bg-fc-tint-default text-fc-muted">
                {page.image ? (
                  <Image src={page.image.url} alt="" fill sizes="56px" className="object-cover" />
                ) : (
                  <FileTextIcon className="size-5" aria-hidden />
                )}
              </div>
              <div className="min-w-0 flex-1">
                <p className="font-semibold [overflow-wrap:anywhere] text-fc-ink">{page.title}</p>
                <p className="mt-0.5 line-clamp-1 text-fc-body-sm text-fc-muted">{htmlToText(page.body)}</p>
              </div>
              <div className="flex shrink-0 gap-1 max-[760px]:-ml-3 max-[760px]:w-full">
                {enabled && (
                  <>
                    <Button type="button" variant="ghost" size="icon" aria-label={`Naikkan ${page.title}`} disabled={pending || index === 0} onClick={() => move(index, -1)}>
                      <ChevronUpIcon />
                    </Button>
                    <Button type="button" variant="ghost" size="icon" aria-label={`Turunkan ${page.title}`} disabled={pending || index === pages.length - 1} onClick={() => move(index, 1)}>
                      <ChevronDownIcon />
                    </Button>
                    {publicBase && (
                      <Button
                        variant="ghost"
                        size="icon"
                        render={
                          <a href={`${publicBase}/${page.slug}`} target="_blank" rel="noopener noreferrer" aria-label={`Lihat ${page.title}`} />
                        }
                      >
                        <ExternalLinkIcon />
                      </Button>
                    )}
                    <Button type="button" variant="ghost" aria-label={`Ubah ${page.title}`} onClick={() => open(page)} className="text-fc-primary">
                      <PencilIcon />
                      Ubah
                    </Button>
                  </>
                )}
                <Button type="button" variant="ghost" size="icon" aria-label={`Hapus ${page.title}`} onClick={() => setDeleting(page)} className="text-fc-muted hover:text-fc-danger-cta">
                  <Trash2Icon />
                </Button>
              </div>
            </motion.li>
          ))}
        </ul>
      )}

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent className="flex max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-clip p-0 sm:max-w-[720px]">
          <form onSubmit={save} noValidate className="flex min-h-0 flex-1 flex-col">
            <DialogHeader className="px-7 pt-7 pb-5 max-[900px]:px-5 max-[900px]:pt-5">
              <DialogTitle>{editing ? "Ubah halaman" : "Tambah halaman"}</DialogTitle>
              <DialogDescription>Langsung tampil di profil setelah disimpan.</DialogDescription>
            </DialogHeader>

            <div className="relative flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto px-7 pb-7 max-[900px]:px-5">
              <div>
                <Label htmlFor="page-title">Judul</Label>
                <Input
                  id="page-title"
                  value={title}
                  maxLength={60}
                  placeholder="Tentang kami"
                  onChange={(event) => setTitle(event.target.value)}
                  className="mt-2"
                  aria-invalid={Boolean(errors.title?.length)}
                />
                <FieldError messages={errors.title} />
              </div>

              <div>
                <p id="page-body-label" className="text-sm font-medium text-fc-ink">
                  Isi
                </p>
                <RichTextEditor
                  key={editing?.id ?? "new"}
                  initialHtml={body}
                  onChange={setBody}
                  labelledBy="page-body-label"
                  invalid={Boolean(errors.body?.length)}
                  className="mt-2"
                />
                <FieldError messages={errors.body} />
              </div>

              <div>
                <p className="text-sm font-medium text-fc-ink">Gambar (opsional)</p>
                {image && (
                  <Image
                    src={image}
                    alt=""
                    width={editing?.image?.width ?? 1600}
                    height={editing?.image?.height ?? 900}
                    unoptimized={image.startsWith("blob:")}
                    className="mt-3 h-auto max-h-52 w-auto max-w-full self-start rounded-float"
                  />
                )}
                <div className="mt-3 flex flex-wrap items-center gap-3">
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
                <p className="mt-2 text-fc-body-sm text-fc-muted">Tampil di atas isi. Maksimal 10MB.</p>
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
            </div>

            <DialogFooter className="mx-0 mb-0 px-7 py-4 max-[900px]:px-5">
              <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                Batal
              </Button>
              <Button type="submit" disabled={pending}>
                {pending ? "Menyimpan..." : editing ? "Simpan perubahan" : "Tambah halaman"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={deleting !== null} onOpenChange={(next) => !next && setDeleting(null)}>
        <DialogContent className="sm:max-w-sm" showCloseButton={false}>
          <DialogHeader>
            <DialogTitle>Hapus halaman?</DialogTitle>
            <DialogDescription>
              &quot;{deleting?.title}&quot; dan gambarnya dihapus permanen.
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
