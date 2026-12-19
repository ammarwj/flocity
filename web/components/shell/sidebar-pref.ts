/**
 * Nama cookie preferensi ciut/bentang sidebar. Modul biasa (bukan
 * `"use client"`) karena dibaca dua sisi: server (`AppShell`, supaya render
 * pertama sudah benar tanpa kedip) dan client (`AppSidebar`, saat ditulis).
 * Konstanta yang diekspor dari berkas `"use client"` sampai ke server
 * sebagai referensi client, bukan string.
 *
 * Hanya preferensi tampilan: tidak httpOnly, tidak berisi apa pun soal sesi.
 */
export const SIDEBAR_COOKIE = "fc_sidebar";
