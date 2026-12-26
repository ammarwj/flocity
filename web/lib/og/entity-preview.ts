import { createHash } from "node:crypto";
import type { PublicEntity } from "@/lib/api/types";

/** Yang tampil di kartu pratinjau. Tidak ada kolom lain yang ikut ke gambarnya. */
export type EntityPreview = {
  name: string;
  caption: string;
  tint: string | null;
  logoUrl: string | null;
  coverUrl: string | null;
};

export const PREVIEW_SIZE = { width: 1200, height: 630 };

type PreviewSource = Pick<PublicEntity, "name" | "slug" | "category" | "logo" | "cover" | "location">;

export function entityPreview(entity: PreviewSource): EntityPreview {
  const region = entity.location?.regency ?? entity.location?.province;
  return {
    name: entity.name,
    caption: region ? `${entity.category.name} di ${region}` : entity.category.name,
    tint: entity.category.tint,
    logoUrl: entity.logo?.url ?? null,
    coverUrl: entity.cover?.url ?? null,
  };
}

/**
 * `openGraph.images` untuk profil dan halaman turunannya. Turunan wajib
 * memanggilnya sendiri: `openGraph` di sebuah halaman mengganti seluruh
 * `openGraph` induknya, termasuk gambarnya.
 *
 * `v` berubah saat isi kartunya berubah. WhatsApp dan Facebook menyimpan
 * gambar per URL, jadi tanpa itu logo baru tidak pernah terlihat di sana.
 */
export function entityPreviewImages(entity: PreviewSource) {
  const version = createHash("sha256")
    .update(JSON.stringify(entityPreview(entity)))
    .digest("hex")
    .slice(0, 10);
  return [
    {
      url: `/${entity.category.slug}/${entity.slug}/pratinjau.jpg?v=${version}`,
      ...PREVIEW_SIZE,
      type: "image/jpeg",
      alt: `${entity.name} di Flocity`,
    },
  ];
}
