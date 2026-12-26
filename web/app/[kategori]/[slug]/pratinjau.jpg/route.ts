import { getPublicEntity } from "@/lib/api/directory";
import { isNotFound } from "@/lib/api/client";
import { entityPreview } from "@/lib/og/entity-preview";
import { renderEntityPreview } from "@/lib/og/render-entity-preview";

/**
 * Gambar pratinjau tautan profil, dibuka oleh WhatsApp dan Facebook tanpa
 * login. Entitas yang belum terbit 404 dari API, sama dengan profilnya.
 */
export async function GET(_request: Request, ctx: RouteContext<"/[kategori]/[slug]/pratinjau.jpg">) {
  const { kategori, slug } = await ctx.params;

  let entity;
  try {
    entity = await getPublicEntity(slug);
  } catch (error) {
    if (isNotFound(error)) return new Response(null, { status: 404 });
    throw error;
  }
  if (entity.category.slug !== kategori) return new Response(null, { status: 404 });

  const { jpeg, complete } = await renderEntityPreview(entityPreview(entity));
  return new Response(jpeg, {
    headers: {
      "Content-Type": "image/jpeg",
      "Cache-Control": `public, max-age=${complete ? 86400 : 60}`,
    },
  });
}
