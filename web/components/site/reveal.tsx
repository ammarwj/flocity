"use client";

import type { ReactNode } from "react";
import { motion, useReducedMotion } from "motion/react";
import { heroUpTransition, heroUpVariants } from "@/lib/motion";

/**
 * Pembungkus animasi "up" (naik 16px + fade) untuk satu momen orkestrasi
 * hero (skill design-system §6). Hanya membungkus animasinya — konten di
 * `children` tetap dirender di server lewat RSC (client component boleh
 * menerima children dari server tanpa menjadikan kontennya CSR).
 *
 * `prefers-reduced-motion` ditangani lewat `useReducedMotion`: elemen
 * langsung tampil penuh tanpa transform, sesuai aturan "elemen yang mulai
 * opacity:0 wajib dikembalikan ke opacity:1".
 */
export function HeroReveal({
  delay,
  children,
  className,
}: {
  delay: number;
  children: ReactNode;
  className?: string;
}) {
  const shouldReduceMotion = useReducedMotion();

  return (
    <motion.div
      className={className}
      initial={shouldReduceMotion ? "visible" : "hidden"}
      animate="visible"
      variants={heroUpVariants}
      transition={heroUpTransition(delay)}
    >
      {children}
    </motion.div>
  );
}
