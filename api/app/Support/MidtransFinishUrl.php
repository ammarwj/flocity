<?php

namespace App\Support;

use App\Models\Invoice;

/**
 * Satu-satunya penjawab "pembeli dikirim ke mana sesudah membayar"
 * (`callbacks.finish` Snap).
 *
 * Wajib selalu terisi: akun merchant Midtrans dipakai bersama flo-event,
 * dan Finish Redirect URL di dashboard milik flo-event. Tanpa nilai di
 * sini pembeli Flocity yang membayar lewat alur redirect (deeplink GoPay
 * di ponsel, 3DS) mendarat di floevent.id.
 *
 * Templatnya bisa ditimpa super admin di `/admin/pengaturan` tanpa deploy
 * (`platform_settings.midtrans_finish_url`); kosong = default di bawah.
 * Placeholder diganti per invoice, karena tujuannya halaman status
 * tagihan tertentu.
 */
final class MidtransFinishUrl
{
    public const SETTING_KEY = 'midtrans_finish_url';

    /** @var list<string> */
    public const PLACEHOLDERS = ['{entity}', '{invoice}'];

    public static function defaultTemplate(): string
    {
        return rtrim((string) config('app.frontend_url'), '/')
            .'/dashboard/entitas/{entity}/langganan/selesai?invoice={invoice}';
    }

    public static function override(): ?string
    {
        return PlatformSettings::get(self::SETTING_KEY);
    }

    public static function template(): string
    {
        return self::override() ?? self::defaultTemplate();
    }

    public static function for(Invoice $invoice): string
    {
        $invoice->loadMissing('entity');

        return self::render(self::template(), $invoice->entity->ulid, $invoice->ulid);
    }

    public static function render(string $template, string $entityUlid, string $invoiceUlid): string
    {
        return strtr($template, [
            '{entity}' => rawurlencode($entityUlid),
            '{invoice}' => rawurlencode($invoiceUlid),
        ]);
    }

    /**
     * Host yang boleh dituju: domain web Flocity sendiri (persis atau
     * subdomain). Pembeli baru saja membayar dan percaya pada halaman
     * berikutnya, jadi URL ini tidak boleh bisa diarahkan ke situs lain,
     * entah karena salah ketik atau akun super admin yang dibobol.
     * Pindah domain = ganti FRONTEND_URL, bukan setelan ini.
     *
     * @return list<string>
     */
    public static function allowedHosts(): array
    {
        $host = parse_url((string) config('app.frontend_url'), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? [strtolower(rtrim($host, '.'))] : [];
    }
}
