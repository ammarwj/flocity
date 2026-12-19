import { getFaqs } from "@/lib/api/faqs";
import { safeJsonLd } from "@/lib/json-ld";

/**
 * FAQ beranda — dibaca dari `GET /api/faqs`, dikelola di `/admin/faq`
 * (PRD §8.7). Satu-satunya tempat pertanyaan seperti "apakah status
 * Terverifikasi bisa dibeli?" dijawab resmi ke publik, jadi teksnya milik
 * admin, bukan milik komponen ini.
 *
 * `<details>`/`<summary>` bawaan browser (skill design-system §5 "FAQ"):
 * nol JavaScript, bisa dibuka tanpa hidrasi, dan isinya ada di HTML hasil
 * server — mesin pencari membaca jawabannya walau tertutup.
 *
 * Structured data `FAQPage` lewat `safeJsonLd`, BUKAN `JSON.stringify`
 * polos: jawaban ditulis admin, dan `</script>` di dalamnya akan menutup
 * tag lebih awal (temuan `security` Phase 3 — XSS di origin ini
 * mematikan `isSameOrigin`, satu-satunya lapis CSRF web).
 *
 * `id="faq"` adalah target tautan "Bantuan" di `SiteNav` dan "FAQ" di
 * footer. Kosong → section tidak dirender, dan tautan itu jatuh ke
 * puncak beranda — lebih baik daripada judul tanpa pertanyaan.
 */
export async function FaqSection() {
  const faqs = await getFaqs();
  if (faqs.length === 0) return null;

  const structuredData = {
    "@context": "https://schema.org",
    "@type": "FAQPage",
    mainEntity: faqs.map((faq) => ({
      "@type": "Question",
      name: faq.question,
      acceptedAnswer: { "@type": "Answer", text: faq.answer },
    })),
  };

  return (
    <section
      id="faq"
      aria-labelledby="faq-heading"
      className="mx-auto max-w-[900px] scroll-mt-6 px-16 pb-18 max-[900px]:px-6 max-[900px]:pb-12"
    >
      <h2
        id="faq-heading"
        className="mb-5 text-fc-h2 font-bold text-fc-ink max-[900px]:text-[28px]"
      >
        Pertanyaan yang sering diajukan
      </h2>

      <div>
        {faqs.map((faq) => (
          // Padding dibagi: `py-2.5` di `<details>` + `py-2.5` di `<summary>`
          // = 20px visual dari garis (design-system §5 "padding 20px 0"),
          // sementara area klik summary sendiri ≥44px. `<summary>` TIDAK
          // diberi `flex` — itu membuang `display: list-item` dan panah
          // bawaan browser yang skill minta dipertahankan.
          <details key={faq.ulid} className="group border-b border-fc-line py-2.5">
            <summary className="min-h-11 cursor-pointer py-2.5 text-fc-h3-card font-semibold text-fc-ink transition-colors duration-200 hover:text-fc-primary group-open:text-fc-primary">
              {faq.question}
            </summary>
            <p className="mb-2.5 max-w-[70ch] text-fc-body whitespace-pre-line text-fc-muted">
              {faq.answer}
            </p>
          </details>
        ))}
      </div>

      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{ __html: safeJsonLd(structuredData) }}
      />
    </section>
  );
}
