import type { NextConfig } from "next";

// Domain R2 dibaca dari env, tidak pernah hardcode (CLAUDE.md "Alamat & lingkungan").
// NEXT_PUBLIC_R2_HOSTNAME belum di-set di repo ini karena bucket belum ada —
// isi di web/.env saat bucket dev/production tersedia (Phase 0 checklist).
const r2Hostname = process.env.NEXT_PUBLIC_R2_HOSTNAME;

const nextConfig: NextConfig = {
  cacheComponents: true,
  partialPrefetching: true,
  images: {
    remotePatterns: r2Hostname
      ? [{ protocol: "https", hostname: r2Hostname }]
      : [],
  },
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default nextConfig;
