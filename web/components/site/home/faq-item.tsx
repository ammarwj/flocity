"use client";

import { useRef, type MouseEvent } from "react";
import { useAnimate, useReducedMotion, type AnimationPlaybackControls } from "motion/react";
import { FC_EASE } from "@/lib/motion";

/**
 * Satu pertanyaan FAQ yang membuka dan menutup dengan animasi.
 *
 * Tetap `<details>`/`<summary>` asli, BUKAN accordion buatan:
 * - jawaban ada di HTML hasil server (komponen client tetap di-SSR), jadi
 *   mesin pencari membacanya walau tertutup;
 * - tanpa JavaScript (sebelum hidrasi, sinyal lemah) ia tetap membuka dan
 *   menutup secara native — hanya tanpa animasi;
 * - Ctrl+F browser tetap bisa menemukan teks di jawaban yang tertutup;
 * - panah bawaan browser dipertahankan (skill design-system §5).
 *
 * Yang diambil alih hanya klik `<summary>`: buka = `open` dipasang dulu
 * lalu tinggi panel dianimasikan 0 → tinggi isi; tutup = tinggi dianimasikan
 * ke 0 dulu, BARU `open` dilepas (kalau dilepas lebih dulu, isinya hilang
 * seketika dan tidak ada yang bisa dianimasikan). Klik di tengah animasi
 * menghentikan animasi berjalan dan berbalik dari tinggi saat itu.
 *
 * Ini motion yang MENJAWAB AKSI pengunjung, bukan animasi muat halaman —
 * aturan "satu momen motion di muat halaman" (skill §6) tidak tersentuh.
 * `prefers-reduced-motion` → buka/tutup instan, lewat `useReducedMotion`
 * Motion, bukan media query manual (CLAUDE.md).
 */
export function FaqItem({ question, answer }: { question: string; answer: string }) {
  const detailsRef = useRef<HTMLDetailsElement>(null);
  const [panelRef, animate] = useAnimate<HTMLDivElement>();
  const reduceMotion = useReducedMotion();
  // Arah yang DIMINTA, bukan `details.open`: saat animasi tutup berjalan,
  // `open` masih true sampai tinggi mencapai 0.
  const wantOpen = useRef(false);
  const running = useRef<AnimationPlaybackControls | null>(null);

  function handleSummaryClick(event: MouseEvent<HTMLElement>) {
    const details = detailsRef.current;
    const panel = panelRef.current;
    if (!details || !panel || reduceMotion) return; // biarkan perilaku native

    event.preventDefault();
    running.current?.stop();
    const opening = !wantOpen.current;
    wantOpen.current = opening;

    if (opening) {
      const from = details.open ? panel.offsetHeight : 0;
      // Tinggi awal dipasang SEBELUM `open`, supaya tidak ada satu frame
      // isi penuh yang berkedip sebelum animasi mulai.
      panel.style.height = `${from}px`;
      details.open = true;
      const controls = animate(
        panel,
        { height: [from, panel.scrollHeight], opacity: [from === 0 ? 0 : 1, 1] },
        { duration: 0.28, ease: FC_EASE }
      );
      running.current = controls;
      controls.then(() => {
        // `auto` sesudah selesai: jawaban tetap benar tingginya kalau
        // layar diputar atau ukuran teks berubah.
        if (wantOpen.current) panel.style.height = "auto";
      });
    } else {
      const controls = animate(
        panel,
        { height: [panel.offsetHeight, 0], opacity: [1, 0] },
        { duration: 0.22, ease: FC_EASE }
      );
      running.current = controls;
      controls.then(() => {
        if (wantOpen.current) return; // dibuka lagi di tengah jalan
        details.open = false;
        panel.style.height = "";
        panel.style.opacity = "";
      });
    }
  }

  return (
    // Padding dibagi: `py-2.5` di `<details>` + `py-2.5` di `<summary>` =
    // 20px visual dari garis (design-system §5 "padding 20px 0"), sementara
    // area klik summary ≥44px. `<summary>` TIDAK diberi `flex` — itu
    // membuang `display: list-item` dan panah bawaan browser.
    <details
      ref={detailsRef}
      // Dibuka dari luar klik (Ctrl+F menemukan teks di jawaban, atau
      // sebelum hidrasi): samakan arah yang diminta dengan keadaan nyata.
      onToggle={(event) => {
        if (!running.current || running.current.state === "finished") {
          wantOpen.current = event.currentTarget.open;
        }
      }}
      className="group border-b border-fc-line py-2.5"
    >
      <summary
        onClick={handleSummaryClick}
        className="min-h-11 cursor-pointer py-2.5 text-fc-h3-card font-semibold text-fc-ink transition-colors duration-200 hover:text-fc-primary group-open:text-fc-primary"
      >
        {question}
      </summary>
      <div ref={panelRef} className="overflow-hidden">
        <p className="pb-2.5 max-w-[70ch] text-fc-body whitespace-pre-line text-fc-muted">
          {answer}
        </p>
      </div>
    </details>
  );
}
