import type { Metadata } from "next";
import { Badge } from "@/components/ui/badge";
import { AccessDenied } from "@/components/admin/access-denied";
import { FaqFormDialog } from "@/components/admin/faq-form-dialog";
import { DeleteFaqButton } from "@/components/admin/delete-faq-button";
import { listAdminFaqs } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { AdminFaq } from "@/lib/api/admin-types";

/** Di balik login — tidak ada yang bisa di-prerender (lihat `app/admin/kategori/page.tsx`). */
export const instant = false;

export const metadata: Metadata = { title: "FAQ" };

async function loadFaqs(): Promise<AdminFaq[] | "forbidden"> {
  try {
    return await listAdminFaqs();
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * Kelola FAQ beranda (PRD §8.7). Gate `faqs.manage` diputuskan API —
 * halaman ini hanya meneruskan 403 jadi `AccessDenied` dengan NOL data,
 * pola yang sama dengan seluruh `app/admin/**`.
 *
 * `faqs.manage` sengaja tidak ada di lantai role `admin`, jadi admin yang
 * melihat pesan penolakan di sini perlu diberi izinnya oleh super admin —
 * pesannya menyebut itu, supaya "halaman menolak" tidak terbaca sebagai
 * kerusakan.
 *
 * Daftar, bukan tabel: jawaban FAQ adalah paragraf, dan tabel memotongnya
 * jadi satu baris yang tidak terbaca di ponsel. Urutan dari server
 * (`sort_order`, lalu umur baris) — halaman ini tidak mengurutkan ulang.
 */
export default async function AdminFaqPage() {
  const result = await loadFaqs();

  if (result === "forbidden") {
    return (
      <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          FAQ
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda belum diberi izin mengelola FAQ. Minta super admin memberikan izin “Mengelola FAQ beranda” ke akun Anda." />
        </div>
      </div>
    );
  }

  const publishedCount = result.filter((faq) => faq.is_published).length;

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
            FAQ
          </h1>
          <p className="mt-2 max-w-[70ch] text-fc-body text-fc-muted">
            Pertanyaan yang tampil di bagian bawah beranda. {publishedCount} dari {result.length}{" "}
            sedang tampil.
          </p>
        </div>
        <FaqFormDialog mode="create" />
      </div>

      {result.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            Belum ada pertanyaan. Selama kosong, bagian FAQ tidak tampil di beranda.
          </p>
        </div>
      ) : (
        <ol className="mt-8 overflow-hidden rounded-card bg-fc-surface shadow-fc-card">
          {result.map((faq) => (
            <li
              key={faq.ulid}
              className="flex flex-wrap items-start justify-between gap-4 border-b border-fc-line p-6 last:border-b-0 max-[900px]:p-5"
            >
              <div className="min-w-0 flex-[1_1_320px]">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="text-fc-body-sm text-fc-muted tabular-nums">
                    Urutan {faq.sort_order}
                  </span>
                  <Badge variant={faq.is_published ? "ok" : "outline"}>
                    {faq.is_published ? "Tampil" : "Disembunyikan"}
                  </Badge>
                </div>
                <h2 className="mt-2 text-fc-h3-card font-semibold text-fc-ink">{faq.question}</h2>
                <p className="mt-1 max-w-[70ch] text-fc-body whitespace-pre-line text-fc-muted line-clamp-3">
                  {faq.answer}
                </p>
              </div>
              <div className="flex shrink-0 gap-2">
                <FaqFormDialog mode="edit" faq={faq} />
                <DeleteFaqButton ulid={faq.ulid} question={faq.question} />
              </div>
            </li>
          ))}
        </ol>
      )}
    </div>
  );
}
