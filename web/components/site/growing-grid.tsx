"use client";

import { Children, useState, type ReactNode } from "react";
import { motion, useReducedMotion } from "motion/react";
import { FC_EASE } from "@/lib/motion";

/** Sama dengan tambahan per klik di `lib/load-more.ts`. */
const BATCH = 20;

/**
 * Grid daftar publik. Kartu yang ditambahkan "Lihat lebih" naik perlahan
 * berurutan, supaya terlihat mana yang baru. Yang datang bersama halaman
 * tidak pernah mulai dari `opacity: 0`: HTML server tetap terbaca tanpa
 * JavaScript, dan kembali dari profil tidak memutar ulang animasinya.
 */
export function GrowingGrid({ children }: { children: ReactNode }) {
  const items = Children.toArray(children);
  const [initialCount] = useState(items.length);
  const reduceMotion = useReducedMotion();

  return (
    <div className="grid grid-cols-[repeat(auto-fill,minmax(250px,1fr))] gap-4.5">
      {items.map((item, index) => {
        const added = index >= initialCount && !reduceMotion;
        return (
          <motion.div
            key={(item as { key?: string }).key ?? index}
            initial={added ? { opacity: 0, y: 16 } : false}
            animate={{ opacity: 1, y: 0 }}
            transition={{
              duration: 0.45,
              ease: FC_EASE,
              delay: added ? Math.min((index - initialCount) % BATCH, 8) * 0.05 : 0,
            }}
            className="grid grid-cols-1"
          >
            {item}
          </motion.div>
        );
      })}
    </div>
  );
}
