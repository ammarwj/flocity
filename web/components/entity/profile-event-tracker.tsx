"use client";

import { useEffect } from "react";

type TrackType = "view" | "whatsapp" | "phone" | "location" | "catalog" | "article";

function send(slug: string, type: TrackType) {
  // Hanya origin referrer — path dan query string-nya bisa memuat
  // identitas dan tidak pernah dibutuhkan angka kunjungan.
  let referrer: string | null = null;
  if (type === "view" && document.referrer) {
    try {
      referrer = new URL(document.referrer).origin;
    } catch {
      referrer = null;
    }
  }

  // `keepalive`: klik pada tautan keluar tidak membatalkan permintaan.
  // Kegagalan pencatatan tidak boleh terlihat pengunjung.
  fetch("/api/events", {
    method: "POST",
    keepalive: true,
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ slug, type, referrer }),
  }).catch(() => {});
}

/**
 * Pencatat kunjungan dan klik profil publik (Phase 4 Tahap 6). Daun
 * `"use client"` tanpa anak dan tanpa markup: halaman profil tetap
 * server component penuh. Sengaja dari klien — halaman ini ISR, sehingga
 * penghitung di server hanya jalan saat regenerasi, bukan per kunjungan.
 *
 * Satu `view` per pemuatan halaman. Klik dibaca dengan SATU pendengar di
 * `document` yang mencari ancestor ber-`data-track` (nilai: `whatsapp`,
 * `phone`, `location`, `catalog`, `article`) — markup server cukup
 * menambah atribut, tidak membungkus tautan dengan komponen client.
 *
 * Tidak menampilkan apa pun, tidak menyimpan apa pun di browser (tanpa
 * cookie, tanpa localStorage), dan tidak mengirim identitas; server
 * membuat `visitor_hash` harian dari IP + user agent.
 */
export function ProfileEventTracker({
  slug,
  countView = true,
}: {
  slug: string;
  /** `false` di sub halaman: kliknya dicatat, tetapi bukan kunjungan profil baru. */
  countView?: boolean;
}) {
  useEffect(() => {
    if (countView) send(slug, "view");

    function onClick(event: MouseEvent) {
      const target = event.target;
      if (!(target instanceof Element)) return;
      const tracked = target.closest<HTMLElement>("[data-track]");
      const type = tracked?.dataset.track;
      if (
        type === "whatsapp" ||
        type === "phone" ||
        type === "location" ||
        type === "catalog" ||
        type === "article"
      ) {
        send(slug, type);
      }
    }

    document.addEventListener("click", onClick);
    return () => document.removeEventListener("click", onClick);
  }, [slug, countView]);

  return null;
}
