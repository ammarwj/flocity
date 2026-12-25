import type { Metadata } from "next";
import Link from "next/link";
import { ArrowLeftIcon } from "lucide-react";
import { NewEntityForm } from "@/components/dashboard/new-entity-form";
import { getCategories } from "@/lib/api/categories";
import { PageHeader } from "@/components/shell/page-header";

export const metadata: Metadata = {
  title: "Tambah entitas",
};

export default async function NewEntityPage() {
  const categories = await getCategories();

  return (
    <div className="fc-page">
      <Link
        href="/dashboard"
        className="-ml-1 inline-flex min-h-11 items-center gap-1.5 px-1 text-fc-body-sm font-medium text-fc-muted hover:text-fc-primary"
      >
        <ArrowLeftIcon className="size-4" />
        Entitas saya
      </Link>

      <div className="mt-3">
        <PageHeader
          title="Tambah entitas"
          description="Usaha, sekolah, puskesmas, komunitas, atau kantor layanan. Tiga isian, lalu Anda bisa melengkapinya kapan saja."
        />
      </div>

      <div className="mt-7">
        <NewEntityForm categories={categories} />
      </div>
    </div>
  );
}
