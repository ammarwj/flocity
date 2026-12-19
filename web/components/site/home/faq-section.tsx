import { getFaqs } from "@/lib/api/faqs";
import { safeJsonLd } from "@/lib/json-ld";
import { FaqItem } from "@/components/site/home/faq-item";

/**
 * FAQ beranda — dibaca dari `GET /api/faqs`, dikelola di `/admin/faq`
 * (PRD §8.7). Satu-satunya tempat pertanyaan seperti "apakah status
 * Terverifikasi bisa dibeli?" dijawab resmi ke publik, jadi teksnya milik
 * admin, bukan milik komponen ini.
 *
 * `<details>`/`<summary>` bawaan browser (skill design-system §5 "FAQ"):
 * bisa dibuka tanpa hidrasi, dan isinya ada di HTML hasil server — mesin
 * pencari membaca jawabannya walau tertutup. Animasi buka/tutup ditambahkan
 * `FaqItem` (komponen client kecil) di atas elemen asli itu; section ini
 * tetap server component.
 *
 * Structured data `FAQPage` lewat `safeJsonLd`, BUKAN `JSON.stringify`
 * polos: jawaban ditulis admin, dan `</script>` di dalamnya akan menutup
 * tag lebih awal (temuan `security` Phase 3 — XSS di origin ini
 * mematikan `isSameOrigin`, satu-satunya lapis CSRF web).
 *
 * Lebar baca 900px (skill design-system §4) tetapi RATA KIRI di grid
 * 1280px, bukan dipusatkan: kolom 900px di tengah membuat judul FAQ
 * mulai ±95px lebih ke dalam dari semua judul section lain di beranda,
 * dan sumbu kiri yang bergeser itu terbaca sebagai salah tata letak.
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
      className="mx-auto max-w-[1280px] scroll-mt-6 px-16 pb-18 max-[900px]:px-6 max-[900px]:pb-12"
    >
      <h2
        id="faq-heading"
        className="mb-5 text-fc-h2 font-bold text-fc-ink max-[900px]:text-[28px]"
      >
        Pertanyaan yang sering diajukan
      </h2>

      <div className="max-w-[900px]">
        {faqs.map((faq) => (
          <FaqItem key={faq.ulid} question={faq.question} answer={faq.answer} />
        ))}
      </div>

      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{ __html: safeJsonLd(structuredData) }}
      />
    </section>
  );
}
