/**
 * Helper motion.dev untuk Flo City — menerjemahkan tabel §6 skill design-system
 * (easing, durasi, delay) ke varian Motion yang dipakai komponen client.
 *
 * Satu momen orkestrasi di muat halaman, bukan efek di tiap section. Jangan
 * tambah varian baru di sini untuk pola "muncul saat di-scroll" — itu pola
 * default yang sengaja tidak dipakai (skill §6).
 *
 * `prefers-reduced-motion` dihormati lewat hook `useReducedMotion` dari
 * `motion/react`, dipanggil di komponen pemakai — bukan lewat media query
 * manual di sini.
 */
import type { Transition, Variants } from "motion/react";

/** Easing tunggal Flo City, dipakai di seluruh animasi muat halaman. */
export const FC_EASE = [0.22, 0.7, 0.2, 1] as const;

/**
 * "up" — naik 16px + fade. Dipakai berurutan: judul hero (0s) → lead (0.1s)
 * → bar pencarian (0.22s) → baris kepercayaan (0.34s).
 */
export const heroUpVariants: Variants = {
  hidden: { opacity: 0, y: 16 },
  visible: { opacity: 1, y: 0 },
};

export function heroUpTransition(delay: number): Transition {
  return { duration: 0.8, delay, ease: FC_EASE };
}

/** Delay baku untuk empat elemen hero yang dianimasikan berurutan. */
export const HERO_UP_DELAYS = [0, 0.1, 0.22, 0.34] as const;

/** "pop" — scale .97 + fade, dipakai sekali untuk peta, delay 0.45s. */
export const mapPopVariants: Variants = {
  hidden: { opacity: 0, scale: 0.97 },
  visible: { opacity: 1, scale: 1 },
};

export const mapPopTransition: Transition = {
  duration: 1.1,
  delay: 0.45,
  ease: FC_EASE,
};

/**
 * "up" kartu mengapung — delay dasar 0.85s + 0.14s per kartu. Dipakai untuk
 * empat kartu lokasi yang melayang di atas peta hero.
 */
export const floatingCardVariants: Variants = {
  hidden: { opacity: 0, y: 16 },
  visible: { opacity: 1, y: 0 },
};

export function floatingCardTransition(index: number): Transition {
  return { duration: 0.7, delay: 0.85 + index * 0.14, ease: FC_EASE };
}

/**
 * "ping" — halo pin peta, satu-satunya animasi yang terus berjalan.
 * scale .5 → 1.55, fade keluar, berulang setiap 3.4s, delay 0.42s per pin.
 */
export const pinPingVariants: Variants = {
  animate: {
    scale: [0.5, 1.55, 1.55],
    opacity: [0.6, 0, 0],
  },
};

export function pinPingTransition(index: number): Transition {
  return {
    duration: 3.4,
    delay: index * 0.42,
    repeat: Infinity,
    ease: [0.2, 0.6, 0.3, 1],
  };
}

/** Transisi respons aksi — tombol, tile kategori, dsb. 0.2s, easing baku. */
export const FC_ACTION_TRANSITION: Transition = { duration: 0.2, ease: FC_EASE };
