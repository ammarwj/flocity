"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { createContext, useContext, useEffect, useRef, useState, type ReactNode } from "react";
import { EntitySwitcher } from "@/components/shell/entity-switcher";
import {
  ENTITY_COOKIE,
  SIDEBAR_COOKIE,
  type SidebarEntity,
} from "@/components/shell/sidebar-pref";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import {
  BadgeCheckIcon,
  Building2Icon,
  ChartColumnIcon,
  CircleHelpIcon,
  ClipboardListIcon,
  CreditCardIcon,
  FileTextIcon,
  FilesIcon,
  FlagIcon,
  GaugeIcon,
  IdCardIcon,
  ImageIcon,
  ImagesIcon,
  LayersIcon,
  LayoutGridIcon,
  LifeBuoyIcon,
  Link2Icon,
  MapIcon,
  MapPinIcon,
  MegaphoneIcon,
  MenuIcon,
  NewspaperIcon,
  PanelLeftCloseIcon,
  PanelLeftOpenIcon,
  PackageIcon,
  PhoneIcon,
  QrCodeIcon,
  ReceiptIcon,
  TicketPercentIcon,
  ScrollTextIcon,
  TagsIcon,
  UsersIcon,
  XIcon,
  type LucideIcon,
} from "lucide-react";
import { cn } from "@/lib/cn";

type NavItem = { href: string; label: string; icon: LucideIcon; exact?: boolean };
type NavGroup = { label: string | null; items: NavItem[] };

/**
 * Menu admin dikelompokkan menurut pekerjaan, bukan urutan modul dibangun.
 * Semua tautan tampil ke setiap staf yang lolos `AdminLayout`. Menyembunyikan
 * per permission di sini akan menduplikasi aturan server (CLAUDE.md "klien
 * tidak menyusun ulang aturan server"); halaman tujuan yang menolak sendiri.
 */
const adminGroups: NavGroup[] = [
  {
    label: "Direktori",
    items: [
      { href: "/admin/entitas", label: "Entitas", icon: Building2Icon },
      { href: "/admin/verifikasi", label: "Verifikasi", icon: BadgeCheckIcon },
      { href: "/admin/kategori", label: "Kategori", icon: TagsIcon },
      { href: "/admin/wilayah", label: "Wilayah", icon: MapIcon },
    ],
  },
  {
    label: "Layanan publik",
    items: [
      { href: "/admin/layanan", label: "Layanan", icon: LifeBuoyIcon },
      { href: "/admin/laporan-layanan", label: "Laporan warga", icon: FlagIcon },
      { href: "/admin/faq", label: "FAQ", icon: CircleHelpIcon },
      { href: "/admin/tautan-footer", label: "Tautan footer", icon: Link2Icon },
      { href: "/admin/logo", label: "Logo & favicon", icon: ImageIcon },
    ],
  },
  {
    label: "Pendapatan",
    items: [
      { href: "/admin/paket", label: "Paket", icon: LayersIcon },
      { href: "/admin/iklan", label: "Iklan", icon: MegaphoneIcon },
      { href: "/admin/transaksi", label: "Transaksi", icon: ReceiptIcon },
      { href: "/admin/diskon", label: "Kode diskon", icon: TicketPercentIcon },
      { href: "/admin/pengaturan", label: "Setelan pembayaran", icon: CreditCardIcon },
    ],
  },
  {
    label: "Akses",
    items: [
      { href: "/admin/pengguna", label: "Pengguna", icon: UsersIcon },
      { href: "/admin/audit-log", label: "Audit log", icon: ScrollTextIcon },
    ],
  },
];

function entityGroups(ulid: string): NavGroup[] {
  const base = `/dashboard/entitas/${ulid}`;
  return [
    {
      label: "Profil publik",
      items: [
        { href: base, label: "Ringkasan", icon: GaugeIcon, exact: true },
        { href: `${base}/profil`, label: "Profil", icon: FileTextIcon },
        { href: `${base}/lokasi`, label: "Lokasi", icon: MapPinIcon },
        { href: `${base}/kontak`, label: "Kontak & jam buka", icon: PhoneIcon },
        { href: `${base}/galeri`, label: "Galeri", icon: ImagesIcon },
      ],
    },
    {
      label: "Konten",
      items: [
        { href: `${base}/katalog`, label: "Katalog", icon: PackageIcon },
        { href: `${base}/artikel`, label: "Artikel", icon: NewspaperIcon },
        { href: `${base}/halaman`, label: "Halaman", icon: FilesIcon },
        { href: `${base}/formulir`, label: "Formulir", icon: ClipboardListIcon },
        { href: `${base}/iklan`, label: "Iklan", icon: MegaphoneIcon },
      ],
    },
    {
      label: "Kinerja",
      items: [
        { href: `${base}/statistik`, label: "Statistik", icon: ChartColumnIcon },
        { href: `${base}/qr`, label: "QR Code", icon: QrCodeIcon },
        { href: `${base}/kartu-nama`, label: "Kartu nama", icon: IdCardIcon },
      ],
    },
    {
      label: "Tim & tagihan",
      items: [
        { href: `${base}/anggota`, label: "Anggota", icon: UsersIcon },
        { href: `${base}/langganan`, label: "Langganan", icon: CreditCardIcon },
        { href: `${base}/tagihan`, label: "Tagihan", icon: ReceiptIcon },
      ],
    },
  ];
}

const dashboardHomeGroup: NavGroup = {
  label: null,
  items: [{ href: "/dashboard", label: "Entitas saya", icon: LayoutGridIcon, exact: true }],
};

/** Id entitas di URL (`/dashboard/entitas/<ulid>/…`), kecuali halaman "baru". */
function entityIdFromPath(pathname: string): string | null {
  const match = pathname.match(/^\/dashboard\/entitas\/([^/]+)/);
  return match && match[1] !== "baru" ? match[1] : null;
}

function isActive(pathname: string, item: NavItem) {
  if (item.exact) return pathname === item.href;
  return pathname === item.href || pathname.startsWith(`${item.href}/`);
}

const SidebarCollapsedContext = createContext(false);

/**
 * Tooltip berisi nama item, hanya saat sidebar diciutkan (≥1024px).
 * Saat terbentang labelnya sudah terlihat, jadi tooltip mati. Dipakai juga
 * oleh blok akun yang dirender server — pembungkus client kecil ini yang
 * membaca status ciut, bukan blok akunnya.
 */
export function SidebarTip({
  label,
  children,
  className,
}: {
  label: string;
  children: ReactNode;
  /** Kelas untuk pembungkusnya — pembungkus ini ikut jadi anak flex induknya. */
  className?: string;
}) {
  const collapsed = useContext(SidebarCollapsedContext);
  return (
    <Tooltip disabled={!collapsed}>
      <TooltipTrigger render={<div className={cn("block", className)} />}>{children}</TooltipTrigger>
      <TooltipContent>{label}</TooltipContent>
    </Tooltip>
  );
}

/**
 * Kelas teks yang hilang saat sidebar diciutkan di desktop, tetapi tetap
 * terbaca pembaca layar (`sr-only`), jadi tautan ikon tidak kehilangan
 * nama aksesibelnya. Bergantung pada `group/sidebar` + `data-collapsed`
 * di `<aside>`, sehingga elemen server di blok akun ikut menyesuaikan.
 */
const labelClass = "truncate lg:group-data-[collapsed=true]/sidebar:sr-only";

/**
 * Bingkai aplikasi di balik login (skill design-system §1 "Bingkai aplikasi").
 * Satu DOM untuk dua tata letak: ≥1024px sidebar tetap setinggi layar dan
 * bisa diciutkan jadi kolom ikon; di bawahnya bilah atas dengan tombol Menu
 * yang membuka daftar yang sama (ciut tidak berlaku di ponsel).
 * `account` dirender server (nama, tautan silang, keluar) dan dititipkan ke sini.
 * `initialCollapsed` dibaca server dari cookie supaya tidak berkedip saat muat.
 */
export function AppSidebar({
  variant,
  account,
  initialCollapsed = false,
  entities = [],
  rememberedEntityId = null,
}: {
  variant: "admin" | "dashboard";
  account: ReactNode;
  initialCollapsed?: boolean;
  /** Dashboard saja: entitas akun ini, untuk pemilih entitas. */
  entities?: SidebarEntity[];
  /** Dashboard saja: entitas terakhir dibuka (cookie), dibaca server. */
  rememberedEntityId?: string | null;
}) {
  const pathname = usePathname();
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [collapsed, setCollapsed] = useState(initialCollapsed);

  function toggleCollapsed() {
    const next = !collapsed;
    setCollapsed(next);
    document.cookie = `${SIDEBAR_COOKIE}=${next ? "collapsed" : "expanded"}; path=/; max-age=31536000; samesite=lax`;
  }

  // Entitas yang menunya ditampilkan: yang ada di URL; kalau tidak ada
  // (mis. di "Entitas saya"), yang terakhir dibuka; kalau belum pernah,
  // yang pertama. Menu entitas tidak lagi hilang hanya karena URL tidak
  // berisi id entitas. Layout tidak di-render ulang saat pindah halaman,
  // jadi "terakhir dibuka" dilacak di state, bukan hanya dari prop server.
  const pathEntityId = variant === "dashboard" ? entityIdFromPath(pathname) : null;
  const [lastEntityId, setLastEntityId] = useState(rememberedEntityId);
  if (pathEntityId && pathEntityId !== lastEntityId) {
    // Penyesuaian state saat render (pola resmi React), bukan di effect.
    setLastEntityId(pathEntityId);
  }
  const candidateId = pathEntityId ?? lastEntityId;
  const currentEntity =
    entities.find((entity) => entity.id === candidateId) ??
    (pathEntityId ? null : (entities[0] ?? null));
  const currentEntityId = pathEntityId ?? currentEntity?.id ?? null;

  useEffect(() => {
    if (!pathEntityId) return;
    document.cookie = `${ENTITY_COOKIE}=${pathEntityId}; path=/; max-age=31536000; samesite=lax`;
  }, [pathEntityId]);

  // Entitas di URL yang belum ada di daftar (baru saja dibuat): daftar di
  // layout basi, segarkan sekali. Dicatat supaya entitas yang memang bukan
  // milik akun ini (halamannya menolak) tidak memicu refresh berulang.
  const refreshedFor = useRef<Set<string>>(new Set());
  useEffect(() => {
    if (!pathEntityId || entities.some((entity) => entity.id === pathEntityId)) return;
    if (refreshedFor.current.has(pathEntityId)) return;
    refreshedFor.current.add(pathEntityId);
    router.refresh();
  }, [pathEntityId, entities, router]);

  const entityMenu = currentEntityId ? entityGroups(currentEntityId) : [];
  const groups =
    variant === "admin" ? adminGroups : [dashboardHomeGroup, ...entityMenu];
  const home = variant === "admin" ? "/admin" : "/dashboard";
  const context = variant === "admin" ? "Admin platform" : "Dashboard pengelola";
  const activeLabel = groups
    .flatMap((group) => group.items)
    .find((item) => isActive(pathname, item))?.label;

  return (
    <SidebarCollapsedContext.Provider value={collapsed}>
    <TooltipProvider>
    <aside
      data-collapsed={collapsed}
      className={cn(
        "group/sidebar z-30 flex shrink-0 flex-col bg-fc-deep text-white max-lg:sticky max-lg:top-(--fc-top-bar) lg:sticky lg:top-(--fc-top-bar) lg:h-[calc(100dvh-var(--fc-top-bar))] [&_:focus-visible]:outline-white",
        // Satu transisi respons aksi: lebar kolom saat diciutkan/dibentang.
        "lg:transition-[width] lg:duration-200 lg:ease-[cubic-bezier(.22,.7,.2,1)] motion-reduce:transition-none",
        collapsed ? "lg:w-[76px]" : "lg:w-[264px]"
      )}
      onKeyDown={(event) => {
        if (event.key === "Escape") setOpen(false);
      }}
    >
      <div
        className={cn(
          "flex min-h-[72px] items-center justify-between gap-3 px-6 lg:pt-3",
          collapsed ? "lg:justify-center lg:px-3" : "lg:px-5"
        )}
      >
        <Link
          href={home}
          className={cn(
            "flex min-h-11 flex-col justify-center rounded-dot px-1.5 whitespace-nowrap",
            collapsed && "lg:hidden"
          )}
        >
          <span className="text-[22px] leading-none font-extrabold tracking-[-0.5px]">Flocity</span>
          {/* Di ponsel menu tertutup, jadi baris ini menyebut bagian yang
              sedang dibuka ("Galeri") — tanpa itu, nama bagian tidak
              terlihat di mana pun. Di desktop item aktif sidebar sudah
              menjawabnya. */}
          <span className="mt-1 text-fc-body-sm leading-none text-fc-deep-ink lg:hidden">
            {(pathEntityId && currentEntity?.name) || activeLabel || context}
          </span>
          <span className="mt-1 text-fc-body-sm leading-none text-fc-deep-ink max-lg:hidden">
            {context}
          </span>
        </Link>
        <button
          type="button"
          className="inline-flex min-h-11 items-center gap-2 rounded-pill px-4 text-fc-btn font-semibold text-white hover:bg-fc-deep-hover lg:hidden"
          aria-expanded={open}
          aria-controls="app-sidebar-menu"
          onClick={() => setOpen((value) => !value)}
        >
          {open ? <XIcon className="size-[18px]" /> : <MenuIcon className="size-[18px]" />}
          Menu
        </button>
        {/* Pembungkus tooltip ikut disembunyikan di ponsel: kalau hanya
            tombolnya yang `hidden`, `<div>` kosong ini tetap jadi anak
            flex ketiga dan `justify-between` mendorong tombol Menu ke tengah. */}
        <SidebarTip label="Tampilkan menu" className="max-lg:hidden">
          <button
            type="button"
            className="hidden size-11 items-center justify-center rounded-pill text-white/85 transition-colors duration-200 hover:bg-fc-deep-hover hover:text-white lg:inline-flex"
            aria-expanded={!collapsed}
            aria-controls="app-sidebar-menu"
            aria-label={collapsed ? "Tampilkan menu" : "Sembunyikan menu"}
            onClick={toggleCollapsed}
          >
            {collapsed ? (
              <PanelLeftOpenIcon className="size-5" aria-hidden />
            ) : (
              <PanelLeftCloseIcon className="size-5" aria-hidden />
            )}
          </button>
        </SidebarTip>
      </div>

      <div
        id="app-sidebar-menu"
        className={cn(
          // `min-h-0`: tanpa ini anak flex tidak pernah menyusut di bawah
          // tinggi isinya, jadi menu tidak bisa di-scroll dan blok akun
          // (tombol Keluar) terdorong ke luar layar pada tinggi 900px.
          "min-h-0 flex-1 flex-col lg:flex",
          open ? "flex max-lg:max-h-[calc(100dvh-72px-var(--fc-top-bar))]" : "hidden"
        )}
      >
        <nav
          aria-label={variant === "admin" ? "Menu admin" : "Menu dashboard"}
          className="scrollbar-deep min-h-0 flex-1 overflow-x-hidden overflow-y-auto px-3 pb-2"
        >
          {variant === "admin" ? (
            groups.map(renderGroup)
          ) : (
            <>
              {renderGroup(dashboardHomeGroup, 0)}
              <div className="mt-5">
                <SidebarTip label={currentEntity?.name ?? "Pilih entitas"}>
                  <EntitySwitcher
                    entities={entities}
                    current={currentEntity}
                    pathname={pathname}
                    collapsed={collapsed}
                    onNavigate={() => setOpen(false)}
                  />
                </SidebarTip>
              </div>
              {/* Menu entitas langsung di bawah kartu pemilih, sejajar dengan
                  "Entitas saya". Kedekatan dengan kartu itu sudah cukup
                  menyatakan menu ini milik entitas yang namanya tertulis di
                  atasnya. Garis vertikal + indentasi pernah dicoba
                  (2026-12-20) dan dibuang atas masukan user: memakan 36px
                  lebar dan membuat item aktif tidak sejajar. */}
              {entityMenu.map((group, index) => renderGroup(group, index + 1))}
            </>
          )}
        </nav>

        <div className="mx-3 mb-3 border-t border-fc-deep-line pt-3">{account}</div>
      </div>
    </aside>
    </TooltipProvider>
    </SidebarCollapsedContext.Provider>
  );

  function renderGroup(group: NavGroup, index: number) {
    return (
      <div
        key={group.label ?? index}
        className={index === 0 || (variant === "dashboard" && index === 1) ? "mt-3" : "mt-5"}
      >
        {group.label && (
          <>
            <p
              className={cn(
                "mb-1 px-3.5 text-fc-tag font-semibold whitespace-nowrap text-fc-deep-ink",
                collapsed && "lg:sr-only"
              )}
            >
              {group.label}
            </p>
            {/* Saat ciut, label grup diganti garis pendek supaya
                pengelompokan tetap terbaca tanpa teks. */}
            <div
              aria-hidden
              className={cn("mx-3 mb-2 hidden border-t border-fc-deep-line", collapsed && "lg:block")}
            />
          </>
        )}
        <ul className="flex flex-col gap-0.5">
          {group.items.map((item) => {
            const active = isActive(pathname, item);
            const Icon = item.icon;
            return (
              <li key={item.href}>
                <SidebarTip label={item.label}>
                  <Link
                    href={item.href}
                    aria-current={active ? "page" : undefined}
                    onClick={() => setOpen(false)}
                    className={cn(
                      "flex min-h-11 items-center gap-3 rounded-pill px-3.5 text-fc-nav whitespace-nowrap transition-colors duration-200",
                      collapsed && "lg:justify-center lg:px-0",
                      active
                        ? "bg-fc-surface font-semibold text-fc-primary"
                        : "font-medium text-white/85 hover:bg-fc-deep-hover hover:text-white"
                    )}
                  >
                    <Icon className="size-[18px] shrink-0" aria-hidden />
                    <span className={labelClass}>{item.label}</span>
                  </Link>
                </SidebarTip>
              </li>
            );
          })}
        </ul>
      </div>
    );
  }
}
