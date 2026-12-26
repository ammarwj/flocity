import type { Metadata } from "next";
import { AreaPage, areaMetadata } from "@/components/directory/area-page";

/** Alasan sama dengan `app/[kategori]/[slug]/page.tsx`: kota yang berisi berubah tanpa build. */
export const instant = false;

export async function generateMetadata(props: PageProps<"/direktori/[kategori]/[wilayah]">): Promise<Metadata> {
  const { kategori, wilayah } = await props.params;
  return areaMetadata(kategori, wilayah);
}

export default async function CityDirectoryPage(props: PageProps<"/direktori/[kategori]/[wilayah]">) {
  const [{ kategori, wilayah }, { page }] = await Promise.all([props.params, props.searchParams]);
  return <AreaPage categorySlug={kategori} regencySlug={wilayah} page={page} />;
}
