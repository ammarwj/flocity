import { EntityCard } from "@/components/directory/entity-card";
import { getFeaturedInCategory } from "@/lib/api/directory";

/**
 * Baris bersponsor di atas hasil saat satu kategori dibuka. Terpisah dari
 * daftarnya, dan tidak tampil saat orang mencari dengan kata kunci: hasil
 * pencarian murni relevansi (keputusan user 2026-12-17).
 */
export async function FeaturedInCategory({
  searchParams,
}: Pick<PageProps<"/direktori">, "searchParams">) {
  const params = await searchParams;
  const text = (value: string | string[] | undefined) => (typeof value === "string" ? value : undefined);
  const category = text(params.category);
  if (!category || text(params.q)?.trim()) return null;

  const entities = await getFeaturedInCategory(category, text(params.province), text(params.regency));
  if (entities.length === 0) return null;

  return (
    <section
      aria-labelledby="pilihan-heading"
      className="mx-auto max-w-[1280px] px-16 pb-10 max-[900px]:px-6"
    >
      <h2 id="pilihan-heading" className="mb-5 text-fc-h3-card font-semibold text-fc-ink">
        Pilihan di kategori ini
      </h2>
      <div className="grid grid-cols-[repeat(auto-fill,minmax(250px,1fr))] gap-4.5">
        {entities.map((entity) => (
          <EntityCard
            key={entity.id}
            entity={entity}
            activeCategory={category}
            sponsorLabel={entity.sponsor_label}
          />
        ))}
      </div>
    </section>
  );
}
