import type { MetadataRoute } from "next";

function getWebBaseUrl(): string {
  const baseUrl = process.env.NEXT_PUBLIC_WEB_BASE_URL;
  if (!baseUrl) {
    throw new Error(
      "NEXT_PUBLIC_WEB_BASE_URL belum di-set — lihat web/.env.example."
    );
  }
  return baseUrl;
}

export default function robots(): MetadataRoute.Robots {
  const baseUrl = getWebBaseUrl();

  return {
    rules: {
      userAgent: "*",
      allow: "/",
    },
    sitemap: `${baseUrl}/sitemap.xml`,
  };
}
