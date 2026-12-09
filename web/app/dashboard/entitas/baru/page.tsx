import type { Metadata } from "next";
import Link from "next/link";
import { ArrowLeftIcon } from "lucide-react";
import { NewEntityForm } from "@/components/dashboard/new-entity-form";
import { getCategories } from "@/lib/api/categories";

export const metadata: Metadata = {
  title: "Tambah Entitas",
};

export default async function NewEntityPage() {
  const categories = await getCategories();

  return (
    <div className="mx-auto max-w-[560px] px-16 py-10 max-[900px]:px-6">
      <Link
        href="/dashboard"
        className="inline-flex min-h-11 items-center gap-1.5 text-fc-body-sm text-fc-muted hover:text-fc-primary"
      >
        <ArrowLeftIcon className="size-4" />
        Entitas Saya
      </Link>

      <h1 className="mt-4 text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        Tambah Entitas
      </h1>
      <p className="mt-2 text-fc-body text-fc-muted">
        Daftarkan bisnis, sekolah, atau layanan Anda ke Flo City. Gratis selamanya.
      </p>

      <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
        <NewEntityForm categories={categories} />
      </div>
    </div>
  );
}
