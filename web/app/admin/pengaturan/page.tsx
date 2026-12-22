import type { Metadata } from "next";
import { AccessDenied } from "@/components/admin/access-denied";
import { PaymentSettingsForm } from "@/components/admin/payment-settings-form";
import { getAdminPaymentSettings, type AdminPaymentSettings } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";

/** Di balik login, tidak ada yang bisa di-prerender (lihat `app/admin/kategori/page.tsx`). */
export const instant = false;

export const metadata: Metadata = { title: "Pengaturan pembayaran" };

async function loadSettings(): Promise<AdminPaymentSettings | "forbidden"> {
  try {
    return await getAdminPaymentSettings();
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * Setelan pembayaran yang berubah tanpa deploy. Super admin saja: API
 * menolak admin biasa dengan 403, dan halaman ini meneruskannya jadi
 * `AccessDenied` dengan nol data (pola seluruh `app/admin/**`).
 */
export default async function AdminPaymentSettingsPage() {
  const result = await loadSettings();

  return (
    <div className="fc-page">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        Pengaturan pembayaran
      </h1>
      <p className="mt-2 max-w-[70ch] text-fc-body text-fc-muted">
        Ke mana pembeli diarahkan sesudah menyelesaikan pembayaran di Midtrans.
      </p>

      <div className="mt-8 max-w-[760px]">
        {result === "forbidden" ? (
          <AccessDenied message="Hanya super admin yang dapat mengubah pengaturan pembayaran." />
        ) : (
          <PaymentSettingsForm settings={result} />
        )}
      </div>
    </div>
  );
}
