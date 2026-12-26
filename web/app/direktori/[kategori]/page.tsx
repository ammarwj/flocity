import type { Metadata } from "next";
import { AreaPage, areaMetadata } from "@/components/directory/area-page";

/** Alasan sama dengan `app/[kategori]/[slug]/page.tsx`: kategori dikelola admin, tidak diketahui saat build. */
export const instant = false;

export async function generateMetadata(props: PageProps<"/direktori/[kategori]">): Promise<Metadata> {
  const { kategori } = await props.params;
  return areaMetadata(kategori, null);
}

export default async function CategoryDirectoryPage(props: PageProps<"/direktori/[kategori]">) {
  const [{ kategori }, { page }] = await Promise.all([props.params, props.searchParams]);
  return <AreaPage categorySlug={kategori} regencySlug={null} page={page} />;
}
