import type { Metadata } from "next";
import { AccessDenied } from "@/components/admin/access-denied";
import { SiteBrandingManager } from "@/components/admin/site-branding-manager";
import { PageHeader } from "@/components/shell/page-header";
import { getAdminSiteBranding } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { SiteBranding } from "@/lib/api/types";

/** Di balik login, tidak ada yang bisa di-prerender (lihat `app/admin/kategori/page.tsx`). */
export const instant = false;

export const metadata: Metadata = { title: "Logo & favicon" };

async function loadBranding(): Promise<SiteBranding | "forbidden"> {
  try {
    return await getAdminSiteBranding();
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * Logo & favicon situs. Super admin saja: API menolak admin biasa dengan
 * 403, dan halaman ini meneruskannya jadi `AccessDenied` dengan nol data
 * (pola seluruh `app/admin/**`).
 */
export default async function AdminSiteBrandingPage() {
  const result = await loadBranding();

  return (
    <div className="fc-page">
      <PageHeader
        title="Logo & favicon"
        description="Identitas Flocity di setiap halaman publik dan di tab browser. Gambar diubah ke WebP di server, maksimal 10MB per berkas."
      />

      <div className="mt-8">
        {result === "forbidden" ? (
          <AccessDenied message="Hanya super admin yang dapat mengubah logo dan favicon." />
        ) : (
          <SiteBrandingManager branding={result} />
        )}
      </div>
    </div>
  );
}
