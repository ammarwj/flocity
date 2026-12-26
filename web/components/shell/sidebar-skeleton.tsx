import { cn } from "@/lib/cn";

/**
 * Kerangka sidebar selama daftar entitas dan akun masih diambil. Lebar,
 * tinggi baris, dan posisi lengketnya sama dengan `AppSidebar`, jadi konten
 * di sebelahnya tidak bergeser saat menu aslinya datang.
 */
export function SidebarSkeleton({
  variant,
  collapsed = false,
}: {
  variant: "admin" | "dashboard";
  collapsed?: boolean;
}) {
  // Jumlah item per kelompok menu, mengikuti `adminGroups` dan `entityGroups`.
  const groups = variant === "admin" ? [4, 5, 5, 2] : [5, 5, 3];

  return (
    <div
      role="status"
      data-collapsed={collapsed}
      className={cn(
        "group/sidebar z-30 flex shrink-0 flex-col bg-fc-deep text-white max-lg:sticky max-lg:top-(--fc-top-bar) lg:sticky lg:top-(--fc-top-bar) lg:h-[calc(100dvh-var(--fc-top-bar))]",
        collapsed ? "lg:w-[76px]" : "lg:w-[264px]"
      )}
    >
      <span className="sr-only">Memuat menu</span>
      <div
        aria-hidden
        className={cn("flex min-h-[72px] items-center px-6 lg:pt-3", collapsed ? "lg:justify-center lg:px-3" : "lg:px-5")}
      >
        <span
          className={cn(
            "px-1.5 text-[22px] leading-none font-extrabold tracking-[-0.5px]",
            collapsed && "lg:hidden"
          )}
        >
          Flocity
        </span>
        {collapsed && <div className="size-5 rounded-dot bg-fc-deep-hover max-lg:hidden" />}
      </div>

      <div aria-hidden className="hidden min-h-0 flex-1 animate-pulse flex-col lg:flex">
        <div className="min-h-0 flex-1 overflow-hidden px-3">
          {variant === "dashboard" && (
            <>
              <NavRow className="mt-3" />
              <div className="mt-5 h-15 rounded-float bg-fc-deep-hover" />
            </>
          )}
          {groups.map((count, group) => (
            <div key={group} className="mt-5 flex flex-col gap-0.5">
              {Array.from({ length: count }, (_, i) => (
                <NavRow key={i} />
              ))}
            </div>
          ))}
        </div>
        <div className="mx-3 mb-3 border-t border-fc-deep-line pt-3">
          <AccountRows />
        </div>
      </div>
    </div>
  );
}

/** Blok akun saja: dipakai saat menu sudah tampil tetapi data akun belum. */
export function AccountSkeleton() {
  return (
    <div role="status">
      <span className="sr-only">Memuat akun</span>
      <div aria-hidden className="animate-pulse">
        <AccountRows />
      </div>
    </div>
  );
}

function AccountRows() {
  return (
    <div className="flex h-[104px] flex-col gap-0.5">
      <div className="flex h-14 flex-col justify-center gap-2.5 px-3.5 lg:group-data-[collapsed=true]/sidebar:items-center lg:group-data-[collapsed=true]/sidebar:px-0">
        <div className="h-3 w-28 rounded-pill bg-fc-deep-hover lg:group-data-[collapsed=true]/sidebar:size-9" />
        <div className="h-2.5 w-40 rounded-pill bg-fc-deep-hover lg:group-data-[collapsed=true]/sidebar:hidden" />
      </div>
      <NavRow />
    </div>
  );
}

function NavRow({ className }: { className?: string }) {
  return (
    <div
      className={cn(
        "flex h-11 shrink-0 items-center gap-3 px-3.5 lg:group-data-[collapsed=true]/sidebar:justify-center lg:group-data-[collapsed=true]/sidebar:px-0",
        className
      )}
    >
      <div className="size-[18px] shrink-0 rounded-[5px] bg-fc-deep-hover" />
      <div className="h-3 w-28 rounded-pill bg-fc-deep-hover lg:group-data-[collapsed=true]/sidebar:hidden" />
    </div>
  );
}
