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
    <div className="mx-auto max-w-[1080px] px-16 py-10 max-[900px]:px-6 max-[900px]:py-8">
      <Link
        href="/dashboard"
        className="-ml-1 inline-flex min-h-11 items-center gap-1.5 px-1 text-fc-body-sm font-medium text-fc-muted hover:text-fc-primary"
      >
        <ArrowLeftIcon className="size-4" />
        Entitas saya
      </Link>

      <h1 className="mt-3 text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        Tambah entitas
      </h1>
      <p className="mt-2 max-w-[540px] text-fc-body text-fc-muted">
        Usaha, sekolah, puskesmas, komunitas, atau kantor layanan. Tiga isian, lalu Anda bisa
        melengkapinya kapan saja.
      </p>

      <div className="mt-8">
        <NewEntityForm categories={categories} />
      </div>
    </div>
  );
}
