/**
 * Konstanta & tipe bersama sidebar. Modul biasa (bukan `"use client"`)
 * karena dibaca dua sisi: server (`AppShell`, supaya render pertama sudah
 * benar tanpa kedip) dan client (`AppSidebar`, saat ditulis). Konstanta
 * yang diekspor dari berkas `"use client"` sampai ke server sebagai
 * referensi client, bukan string.
 *
 * Kedua cookie hanya preferensi tampilan: tidak httpOnly, tidak berisi apa
 * pun soal sesi, dan tidak memberi akses apa pun — `fc_entity` hanya
 * menebak entitas mana yang menunya ditampilkan; halaman entitas tetap
 * digerbangi API.
 */
export const SIDEBAR_COOKIE = "fc_sidebar";
export const ENTITY_COOKIE = "fc_entity";

/** Bentuk minimum entitas untuk pemilih di sidebar — bukan seluruh `EntityDashboard`. */
export type SidebarEntity = {
  id: string;
  name: string;
  categoryName: string | null;
  tint: string | null;
  isPublished: boolean;
};
