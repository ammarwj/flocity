"use client";

import { useRef, useState, type ChangeEvent, type FormEvent } from "react";
import { toast } from "sonner";
import Image from "next/image";
import { useRouter } from "next/navigation";
import { motion, useReducedMotion } from "motion/react";
import { ExternalLinkIcon, ImageIcon, PencilIcon, PlusIcon, Trash2Icon } from "lucide-react";
import { RichTextEditor } from "@/components/dashboard/lazy-rich-text-editor";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { FieldError } from "@/components/ui/field-error";
import { formatTanggal } from "@/lib/utils";
import { FC_ACTION_TRANSITION } from "@/lib/motion";
import type { PlanOffer } from "@/lib/plan-upgrade";
import { LayoutPicker } from "@/components/dashboard/layout-picker";
import { PlanLimitNote } from "@/components/dashboard/plan-limit-note";
import type { Article, ProfileLayout } from "@/lib/api/types";

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

type FormValues = {
  title: string;
  excerpt: string;
  body: string;
};

function blankForm(): FormValues {
  return { title: "", excerpt: "", body: "" };
}

function formFromArticle(article: Article): FormValues {
  return {
    title: article.title,
    excerpt: article.excerpt ?? "",
    body: article.body,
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
 * Pengelola artikel (Phase 4 Tahap 3, docs/phase4-progress.md). Pola
 * state mengikuti `CatalogManager`: client component yang memanggil
 * Route Handler `app/api/entities/[ulid]/articles/**` lewat `fetch`
 * biasa, bukan Server Action.
 *
 * Gate proaktif sama dengan `CatalogManager`: `canManage` (izin) dan
 * `limit` (batas paket) dari server menentukan apakah tombol "Tulis
 * artikel" ADA; penolakan 403 tetap ditangani reaktif. Untuk artikel yang
 * sudah ada, `can_edit`/`can_publish` PER BARIS dari `EntityArticleResource`
 * menggerbangi tombol "Ubah"/"Hapus"/"Terbitkan"/"Batalkan terbit" —
 * dua baris dengan role identik bisa berbeda kalau ownernya memberi izin
 * berbeda, dan itu sudah dibaca di sini, tidak dihitung ulang.
 *
 * `body` HTML dari text editor, disanitasi API saat disimpan.
 */
export function ArticleManager({
  ulid,
  initialArticles,
  initialLayout,
  canManage,
  limit,
  planName,
  offer,
  categorySlug,
  entitySlug,
}: {
  ulid: string;
  initialArticles: Article[];
  /** `undefined` = API belum mengenal pilihan ini; pemilihnya tidak tampil. */
  initialLayout?: ProfileLayout;
  canManage: boolean;
  /** Batas paket dari server; 0 = paket tidak mencakup modul ini. */
  limit: number;
  planName?: string | null;
  offer: PlanOffer;
  categorySlug: string | null;
  entitySlug: string;
}) {
  const [layout, setLayout] = useState<ProfileLayout>(initialLayout ?? "list");
  const [articles, setArticles] = useState<Article[]>(
    [...initialArticles].sort(
      (a, b) => new Date(b.created_at).getTime() - new Date(a.created_at).getTime()
    )
  );
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editing, setEditing] = useState<Article | null>(null);
  const [form, setForm] = useState<FormValues>(blankForm());
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [pending, setPending] = useState(false);

  const [deleteTarget, setDeleteTarget] = useState<Article | null>(null);
  const [deletePending, setDeletePending] = useState(false);

  const [limitMessage, setLimitMessage] = useState<string | null>(null);
  const [forbidden, setForbidden] = useState(!canManage);
  const [statusPendingId, setStatusPendingId] = useState<string | null>(null);
  const [uploadingId, setUploadingId] = useState<string | null>(null);
  const fileInputs = useRef<Record<string, HTMLInputElement | null>>({});

  const router = useRouter();
  const shouldReduceMotion = useReducedMotion();
  const atLimit = limitMessage !== null || articles.length >= limit;
  const canCreate = !forbidden && !atLimit;

  function openCreate() {
    setEditing(null);
    setForm(blankForm());
    setErrors({});
    setDialogOpen(true);
  }

  function openEdit(article: Article) {
    setEditing(article);
    setForm(formFromArticle(article));
    setErrors({});
    setDialogOpen(true);
  }

  function buildPayload() {
    return {
      title: form.title.trim(),
      excerpt: form.excerpt.trim() || null,
      body: form.body,
    };
  }

  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    setPending(true);
    setErrors({});

    const isEdit = editing !== null;
    const url = isEdit
      ? `/api/entities/${ulid}/articles/${editing!.id}`
      : `/api/entities/${ulid}/articles`;

    const res = await fetch(url, {
      method: isEdit ? "PUT" : "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(buildPayload()),
    });
    const payload = (await res.json()) as { ok: true; data: Article } | ApiErrorPayload;
    setPending(false);

    if (!payload.ok) {
      handleWriteFailure(payload, isEdit);
      return;
    }

    if (isEdit) {
      setArticles((prev) => prev.map((a) => (a.id === payload.data.id ? payload.data : a)));
      toast.success("Artikel diperbarui");
    } else {
      setArticles((prev) => [payload.data, ...prev]);
      // Jatah baru saja habis: minta server menyertakan harga untuk modal paket.
      if (articles.length + 1 >= limit) router.refresh();
      toast.success("Artikel disimpan sebagai draft");
    }
    setDialogOpen(false);
  }

  function handleWriteFailure(payload: ApiErrorPayload, isCreateOrEdit: boolean) {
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
    // punya `entity.articles.manage`. Hanya menyembunyikan tombol TULIS
    // (`forbidden`) kalau ini aksi tambah — artikel yang sudah ada tetap
    // menggerbangi dirinya sendiri lewat `can_edit` per baris.
    if (!isCreateOrEdit || editing === null) setForbidden(true);
    setDialogOpen(false);
    toast.error(payload.message ?? "Anda tidak berhak mengubah artikel entitas ini.");
  }

  async function handleDelete() {
    if (!deleteTarget) return;
    setDeletePending(true);

    const res = await fetch(`/api/entities/${ulid}/articles/${deleteTarget.id}`, {
      method: "DELETE",
    });
    const payload = (await res.json()) as { ok: true } | ApiErrorPayload;
    setDeletePending(false);

    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal menghapus artikel.");
      setDeleteTarget(null);
      return;
    }

    setArticles((prev) => prev.filter((a) => a.id !== deleteTarget.id));
    setLimitMessage(null);
    toast.success("Artikel dihapus");
    setDeleteTarget(null);
  }

  async function handleToggleStatus(article: Article) {
    const action = article.is_published ? "unpublish" : "publish";
    setStatusPendingId(article.id);

    const res = await fetch(`/api/entities/${ulid}/articles/${article.id}/${action}`, {
      method: "POST",
    });
    const payload = (await res.json()) as { ok: true; data: Article } | ApiErrorPayload;
    setStatusPendingId(null);

    if (!payload.ok) {
      toast.error(
        payload.message ??
          (action === "publish" ? "Gagal menerbitkan artikel." : "Gagal membatalkan terbit artikel.")
      );
      return;
    }

    setArticles((prev) => prev.map((a) => (a.id === payload.data.id ? payload.data : a)));
    toast.success(action === "publish" ? "Artikel diterbitkan" : "Artikel dibatalkan dari terbit");
  }

  async function handleImageChange(article: Article, event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;

    if (file.size > MAX_UPLOAD_BYTES) {
      toast.error("Ukuran berkas maksimal 10MB.");
      return;
    }

    setUploadingId(article.id);
    const formData = new FormData();
    formData.append("file", file);

    const res = await fetch(`/api/entities/${ulid}/articles/${article.id}/image`, {
      method: "POST",
      body: formData,
    });
    const payload = (await res.json()) as { ok: true; data: Article } | ApiErrorPayload;
    setUploadingId(null);

    if (!payload.ok) {
      toast.error(payload.message ?? "Gagal mengunggah gambar sampul.");
      return;
    }

    setArticles((prev) => prev.map((a) => (a.id === payload.data.id ? payload.data : a)));
    toast.success("Gambar sampul diperbarui");
  }

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-x-8 gap-y-4 md:flex-row md:items-start md:justify-between">
        <p className="max-w-[70ch] text-fc-body-sm text-fc-muted">
          Artikel yang Anda terbitkan tampil di profil publik dan dapat ditemukan lewat mesin
          pencari. Artikel belum masuk ke kotak pencarian Flocity sendiri. Direktori ini mencari
          entitas, bukan isi artikel.
        </p>
        {canCreate && (
          <Button type="button" variant="outline" onClick={openCreate} className="self-start md:shrink-0">
            <PlusIcon />
            Tulis artikel
          </Button>
        )}
      </div>

      {forbidden && (
        <div className="rounded-float bg-fc-danger-bg px-4 py-3">
          <p className="text-fc-body-sm text-fc-danger-cta">
            Anda tidak berhak menulis artikel untuk entitas ini. Minta pemilik entitas memberi izin
            &quot;Kelola artikel&quot;.
          </p>
        </div>
      )}

      {atLimit && !forbidden && (
        <PlanLimitNote
          entityId={ulid}
          moduleName="Artikel"
          unit="artikel"
          planName={planName}
          limit={limit}
          used={articles.length}
          offer={offer}
          message={limitMessage}
        />
      )}

      {initialLayout && !forbidden && limit > 0 && articles.length > 0 && (
        <LayoutPicker
          ulid={ulid}
          section="articles"
          gridLabel="Kartu"
          value={layout}
          onChange={setLayout}
        />
      )}

      {articles.length === 0 ? (
        limit > 0 && (
          <p className="text-fc-body text-fc-muted">
            Belum ada artikel ditulis.
            {canCreate && " Tulis artikel pertama Anda untuk menampilkannya di profil publik."}
          </p>
        )
      ) : (
        <ul className="flex flex-col gap-3">
          {articles.map((article) => (
            <motion.li
              key={article.id}
              layout={!shouldReduceMotion}
              transition={shouldReduceMotion ? { duration: 0 } : FC_ACTION_TRANSITION}
              className="flex flex-wrap items-start gap-4 rounded-float border border-fc-line p-4"
            >
              <div className="relative size-20 shrink-0 overflow-hidden rounded-float bg-fc-bg-hero">
                {article.cover ? (
                  <Image
                    src={article.cover.url}
                    alt={article.title}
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
                  <Badge variant={article.is_published ? "ok" : "outline"}>
                    {article.is_published ? "Terbit" : "Draf"}
                  </Badge>
                  {article.is_published && article.published_at && (
                    <span className="text-fc-body-sm text-fc-muted">
                      {formatTanggal(article.published_at)}
                    </span>
                  )}
                </div>
                <h3 className="mt-1.5 text-fc-h3-card font-semibold text-fc-ink">
                  {article.title}
                </h3>
                {article.excerpt && (
                  <p className="mt-1 line-clamp-2 text-fc-body-sm text-fc-muted">
                    {article.excerpt}
                  </p>
                )}

                <div className="mt-3 flex flex-wrap items-center gap-2">
                  {article.can_edit && (
                    <>
                      <input
                        ref={(el) => {
                          fileInputs.current[article.id] = el;
                        }}
                        type="file"
                        accept="image/jpeg,image/png,image/webp,image/gif"
                        onChange={(event) => handleImageChange(article, event)}
                        className="sr-only"
                      />
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={uploadingId === article.id}
                        onClick={() => fileInputs.current[article.id]?.click()}
                      >
                        {uploadingId === article.id
                          ? "Mengunggah..."
                          : article.cover
                            ? "Ganti sampul"
                            : "Tambah sampul"}
                      </Button>
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => openEdit(article)}
                      >
                        <PencilIcon />
                        Ubah
                      </Button>
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setDeleteTarget(article)}
                      >
                        <Trash2Icon />
                        Hapus
                      </Button>
                    </>
                  )}
                  {article.can_publish && (
                    <Button
                      type="button"
                      variant={article.is_published ? "outline" : "default"}
                      size="sm"
                      disabled={statusPendingId === article.id}
                      onClick={() => handleToggleStatus(article)}
                    >
                      {statusPendingId === article.id
                        ? "Memproses..."
                        : article.is_published
                          ? "Batalkan terbit"
                          : "Terbitkan"}
                    </Button>
                  )}
                  {article.is_published && categorySlug && (
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      render={
                        <a
                          href={`/${categorySlug}/${entitySlug}/artikel/${article.slug}`}
                          target="_blank"
                          rel="noopener noreferrer"
                        />
                      }
                    >
                      <ExternalLinkIcon />
                      Lihat di profil publik
                    </Button>
                  )}
                </div>
              </div>
            </motion.li>
          ))}
        </ul>
      )}

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent className="flex max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-clip p-0 sm:max-w-[720px]">
          <form onSubmit={handleSubmit} noValidate className="flex min-h-0 flex-1 flex-col">
            <DialogHeader className="px-7 pt-7 pb-5 max-[900px]:px-5 max-[900px]:pt-5">
              <DialogTitle>{editing ? "Ubah artikel" : "Tulis artikel"}</DialogTitle>
            </DialogHeader>

            <div className="relative flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto px-7 pb-7 max-[900px]:px-5">
              <div>
                <Label htmlFor="article-title">Judul</Label>
                <Input
                  id="article-title"
                  value={form.title}
                  maxLength={255}
                  onChange={(e) => setForm((f) => ({ ...f, title: e.target.value }))}
                  aria-invalid={Boolean(errors.title)}
                  className="mt-2"
                />
                <FieldError messages={errors.title} />
                {editing && (
                  <p className="mt-1.5 text-fc-body-sm text-fc-muted">
                    Mengubah judul tidak mengubah alamat tautan artikel yang sudah dibagikan.
                  </p>
                )}
              </div>

              <div>
                <Label htmlFor="article-excerpt">Ringkasan (opsional)</Label>
                <Textarea
                  id="article-excerpt"
                  value={form.excerpt}
                  onChange={(e) => setForm((f) => ({ ...f, excerpt: e.target.value }))}
                  className="mt-2"
                  maxLength={500}
                />
                <FieldError messages={errors.excerpt} />
              </div>

              <div>
                <p id="article-body-label" className="text-sm font-medium text-fc-ink">
                  Isi
                </p>
                <RichTextEditor
                  key={editing?.id ?? "new"}
                  initialHtml={form.body}
                  onChange={(body) => setForm((f) => ({ ...f, body }))}
                  labelledBy="article-body-label"
                  invalid={Boolean(errors.body)}
                  className="mt-2"
                />
                <FieldError messages={errors.body} />
              </div>
            </div>

            <DialogFooter className="mx-0 mb-0 px-7 py-4 max-[900px]:px-5">
              <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                Batal
              </Button>
              <Button type="submit" disabled={pending}>
                {pending ? "Menyimpan..." : editing ? "Simpan perubahan" : "Simpan sebagai draft"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
        <DialogContent className="sm:max-w-sm">
          <DialogHeader>
            <DialogTitle>Hapus artikel ini?</DialogTitle>
          </DialogHeader>
          <p className="text-fc-body text-fc-muted">
            &quot;{deleteTarget?.title}&quot; akan hilang dari profil publik dan tidak bisa
            dikembalikan.
          </p>
          <DialogFooter>
            <Button type="button" variant="danger" disabled={deletePending} onClick={handleDelete}>
              {deletePending ? "Menghapus..." : "Hapus artikel"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
