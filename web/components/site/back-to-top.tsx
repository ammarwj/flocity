"use client";

import { useEffect, useState } from "react";
import { AnimatePresence, motion, useReducedMotion } from "motion/react";
import { ArrowUpIcon } from "lucide-react";

/**
 * Tombol "kembali ke atas" di kanan bawah, untuk halaman panjang.
 *
 * Komponen client sekecil mungkin (CLAUDE.md "halaman publik di-render di
 * server"): halaman pemanggilnya tetap server component, hanya tombol ini
 * yang butuh `window`.
 *
 * Muncul sesudah pengunjung menggulir lebih dari satu tinggi layar —
 * di atas itu, bagian atas halaman masih terlihat dan tombolnya hanya
 * menutupi konten. Muncul/hilangnya adalah respons terhadap aksi
 * (menggulir), bukan animasi muat halaman.
 */
export function BackToTop() {
  const [visible, setVisible] = useState(false);
  const reduceMotion = useReducedMotion();

  useEffect(() => {
    const update = () => setVisible(window.scrollY > window.innerHeight);
    update();
    window.addEventListener("scroll", update, { passive: true });
    return () => window.removeEventListener("scroll", update);
  }, []);

  return (
    <AnimatePresence>
      {visible && (
        <motion.button
          type="button"
          aria-label="Kembali ke atas"
          onClick={() =>
            window.scrollTo({ top: 0, behavior: reduceMotion ? "auto" : "smooth" })
          }
          initial={reduceMotion ? false : { opacity: 0, y: 12 }}
          animate={{ opacity: 1, y: 0 }}
          exit={reduceMotion ? { opacity: 0, transition: { duration: 0 } } : { opacity: 0, y: 12 }}
          whileHover={reduceMotion ? undefined : { y: -2 }}
          transition={{ duration: 0.25, ease: [0.22, 0.7, 0.2, 1] }}
          className="fixed bottom-6 right-6 z-40 inline-flex size-12 items-center justify-center rounded-pill bg-fc-surface text-fc-primary shadow-fc-float focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-fc-primary max-[900px]:bottom-4 max-[900px]:right-4 max-[900px]:[body:has([data-contact-dock])_&]:bottom-24"
        >
          <ArrowUpIcon className="size-5" aria-hidden="true" />
        </motion.button>
      )}
    </AnimatePresence>
  );
}
