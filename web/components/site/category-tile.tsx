"use client";

import type { CSSProperties, ReactNode } from "react";
import Link from "next/link";
import { motion, useReducedMotion, type Transition, type Variants } from "motion/react";

const MotionLink = motion.create(Link);

/**
 * Tile kategori beranda, versi bergerak. Hanya bagian ini yang client:
 * grid, nama, dan ikonnya tetap dirender server (`category-grid.tsx`), jadi
 * HTML hasil server tetap memuat seluruh kategori untuk mesin pencari.
 *
 * Gerak di sini hanya MENJAWAB aksi (hover, fokus, tekan), bukan reveal saat
 * scroll: skill design-system §6 menyimpan satu-satunya momen gerak saat muat
 * halaman untuk hero.
 *
 * Spring, bukan transisi berdurasi tetap. Transisi CSS bergerak lurus dari A
 * ke B dan tile serta ikonnya berhenti di saat yang sama, jadi terasa seperti
 * satu blok kaku. Di sini tile naik dengan pegas yang teredam (tegas, tanpa
 * memantul), sedangkan ikon menyusul dengan pegas yang lebih lentur dan
 * sedikit melewati titik akhirnya: dua lapis yang bergerak dengan karakter
 * berbeda, itulah yang membuatnya terasa hidup.
 */
const TILE_SPRING: Transition = { type: "spring", stiffness: 420, damping: 30, mass: 0.8 };
const ICON_SPRING: Transition = { type: "spring", stiffness: 170, damping: 11, mass: 0.9 };

const tileVariants: Variants = {
  rest: { y: 0, scale: 1 },
  hover: { y: -6, scale: 1 },
  press: { y: -2, scale: 0.98 },
};

const iconVariants: Variants = {
  rest: { x: 0, y: 0, rotate: 0, scale: 1, opacity: 0.4 },
  hover: { x: -12, y: 10, rotate: -9, scale: 1.08, opacity: 0.72 },
  press: { x: -8, y: 6, rotate: -5, scale: 1.02, opacity: 0.72 },
};

export function CategoryTile({
  href,
  className,
  style,
  icon,
  iconClassName,
  children,
}: {
  href: string;
  className: string;
  style: CSSProperties;
  /** Elemen ikon yang sudah dirender server, atau null bila kategori tanpa ikon. */
  icon: ReactNode;
  iconClassName: string;
  children: ReactNode;
}) {
  const reduceMotion = useReducedMotion();

  return (
    <MotionLink
      href={href}
      className={className}
      style={style}
      initial="rest"
      animate="rest"
      whileHover={reduceMotion ? undefined : "hover"}
      whileFocus={reduceMotion ? undefined : "hover"}
      whileTap={reduceMotion ? undefined : "press"}
      variants={tileVariants}
      transition={TILE_SPRING}
    >
      {icon && (
        <motion.span
          aria-hidden
          variants={iconVariants}
          transition={ICON_SPRING}
          className={iconClassName}
        >
          {icon}
        </motion.span>
      )}
      {children}
    </MotionLink>
  );
}
