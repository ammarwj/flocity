"use client";

import { useEffect, useRef } from "react";

/**
 * Impresi sudah dihitung per iklan per muat halaman. Modul-level, bukan
 * state komponen: navigasi klien di dalam Next.js tidak memuat ulang
 * modul, jadi iklan yang sama tidak terhitung dua kali hanya karena
 * pengunjung bolak-balik antar halaman tanpa memuat ulang.
 */
const counted = new Set<string>();

/**
 * Pencatat impresi (Phase 4 Tahap 7). Daun `"use client"` tanpa anak
 * dan tanpa teks: ia hanya kotak kosong yang menutupi kartu iklan di
 * dekatnya, dipantau `IntersectionObserver`. Begitu separuh kartu terlihat
 * ia memanggil `POST impression_url` SEKALI, tanpa body, lalu berhenti
 * mengamati.
 *
 * Sengaja dari klien — halaman publik di-cache, jadi kode server hanya
 * jalan saat regenerasi, bukan per pengunjung (alasan yang sama dengan
 * `ProfileEventTracker`). Kegagalan pencatatan tidak boleh terlihat
 * pengunjung. Tanpa cookie, tanpa penyimpanan di browser.
 *
 * Label "Sponsor" TIDAK ada di sini dan tidak boleh: label hidup di
 * markup server `SponsoredSlot`, supaya ada di HTML mentah sebelum JS
 * berjalan.
 */
export function ImpressionBeacon({ adId, url }: { adId: string; url: string }) {
  const ref = useRef<HTMLSpanElement>(null);

  useEffect(() => {
    const node = ref.current;
    if (!node || counted.has(adId)) return;

    const observer = new IntersectionObserver(
      (entries) => {
        if (!entries.some((entry) => entry.isIntersecting)) return;
        observer.disconnect();
        if (counted.has(adId)) return;
        counted.add(adId);

        fetch(url, { method: "POST", keepalive: true }).catch(() => {});
      },
      { threshold: 0.5 }
    );

    observer.observe(node);
    return () => observer.disconnect();
  }, [adId, url]);

  return <span ref={ref} aria-hidden="true" className="pointer-events-none absolute inset-0" />;
}
