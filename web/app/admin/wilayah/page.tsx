import type { Metadata } from "next";
import { RegionNameForm } from "@/components/admin/region-name-form";

/**
 * `instant = false`: halaman ini membaca data per-permintaan di balik
 * login (cookie sesi → `Authorization: Bearer`), jadi tidak ada yang bisa
 * di-prerender saat build. Next.js 16 `cacheComponents` menuntut akses
 * dinamis dibungkus `<Suspense>` ATAU route-nya dinyatakan blocking —
 * untuk dashboard admin yang kedua yang benar: shell kosong yang
 * di-prerender tidak berguna bagi halaman yang seluruh isinya tergantung
 * siapa yang login dan izin apa yang ia punya.
 *
 * Bedanya dengan halaman publik: di sana shell PPR memang berharga
 * (SEO + muat cepat bagi anonim), jadi `app/direktori` memakai
 * `<Suspense>`, bukan ini.
 */
export const instant = false;

export const metadata: Metadata = { title: "Wilayah" };

/**
 * Ubah nama wilayah (provinsi → desa). Tidak ada hapus — API tidak
 * menyediakan DELETE untuk data wilayah (CLAUDE.md tugas #10,
 * `AdminRegionController` docblock). 403 dari API ditangani lewat toast
 * error di form itu sendiri (lib di komponen client), bukan di sini —
 * halaman ini sendiri tidak memanggil API sebelum submit.
 */
export default function AdminRegionsPage() {
  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        Wilayah
      </h1>
      <p className="mt-2 max-w-[540px] text-fc-body text-fc-muted">
        Ubah nama provinsi, kabupaten/kota, kecamatan, atau desa/kelurahan
        berdasarkan kode wilayah.
      </p>

      <div className="mt-8 max-w-[480px] rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <RegionNameForm />
      </div>
    </div>
  );
}
