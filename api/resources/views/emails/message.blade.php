{{--
    Kerangka email Flocity. Dirakit HANYA lewat App\Support\FlocityMail.
    Tabel + inline style dengan sengaja: Gmail membuang <style> di sebagian
    klien, Outlook desktop merender pakai Word. Nilai warna & radius diambil
    dari skill design-system (#004AAD primary, #1B2A47 ink, #5B6B85 muted,
    #F4F8FC bg, #E9F1FB bg-hero, #DBE5F2 line; radius 22 kartu, 16 panel,
    99 tombol). Bayangan tidak dipakai — banyak klien mengabaikannya, jadi
    kartu dibatasi garis tipis.

    Semua isi lewat {{ }} (di-escape). Jangan ganti ke {!! !!}: nama entitas
    diketik pemilik mana pun yang mendaftar sendiri.
--}}
<!DOCTYPE html>
<html lang="id" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>{{ $heading }}</title>
<style>
    @media only screen and (max-width: 600px) {
        .fc-card { padding: 28px 22px !important; border-radius: 16px !important; }
        .fc-h1 { font-size: 22px !important; }
        .fc-shell { padding: 20px 12px 32px !important; }
        .fc-btn a { display: block !important; text-align: center !important; }
    }
    a { color: #004AAD; }
</style>
</head>
<body style="margin:0; padding:0; background-color:#F4F8FC; -webkit-text-size-adjust:100%;">
{{-- Pratinjau di daftar kotak masuk; disembunyikan di badan email. --}}
<div style="display:none; max-height:0; overflow:hidden; mso-hide:all; font-size:1px; line-height:1px; color:#F4F8FC;">
    {{ $preheader }}&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;
</div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F4F8FC;">
<tr>
<td class="fc-shell" align="center" style="padding:36px 16px 44px;">

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">
        {{-- Wordmark, rata kiri dengan kartu — bukan logo terpusat di atas pita warna. --}}
        <tr>
            <td style="padding:0 4px 18px; font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
                <a href="{{ $siteUrl }}" style="font-size:22px; font-weight:800; letter-spacing:-0.5px; color:#004AAD; text-decoration:none;">Flocity</a>
            </td>
        </tr>

        <tr>
            <td class="fc-card" style="background-color:#FFFFFF; border:1px solid #DBE5F2; border-radius:22px; padding:40px 40px 36px; font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">

                <h1 class="fc-h1" style="margin:0 0 18px; font-size:24px; line-height:1.25; font-weight:700; letter-spacing:-0.4px; color:#1B2A47;">{{ $heading }}</h1>

                @foreach ($paragraphs as $paragraph)
                    <p style="margin:0 0 14px; font-size:15px; line-height:1.6; color:#3D4F70;">{{ $paragraph }}</p>
                @endforeach

                @if (! empty($facts))
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0 6px; background-color:#E9F1FB; border-radius:16px;">
                        <tr><td style="padding:18px 20px 6px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                @foreach ($facts as $label => $value)
                                    <tr>
                                        <td style="padding:0 0 12px; font-size:13px; line-height:1.5; color:#5B6B85;">
                                            {{ $label }}<br>
                                            <span style="font-size:16px; font-weight:600; color:#1B2A47;">{{ $value }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </table>
                        </td></tr>
                    </table>
                @endif

                @if ($action)
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:26px 0 0;">
                        <tr>
                            <td class="fc-btn" style="border-radius:99px; background-color:#004AAD;">
                                <a href="{{ $action['url'] }}" target="_blank" style="display:inline-block; padding:14px 30px; font-size:15px; font-weight:600; line-height:1.2; color:#FFFFFF; text-decoration:none; border-radius:99px;">{{ $action['label'] }}</a>
                            </td>
                        </tr>
                    </table>
                    <p style="margin:18px 0 0; font-size:13px; line-height:1.6; color:#5B6B85;">
                        Tombol tidak bisa ditekan? Salin alamat ini ke browser:<br>
                        <a href="{{ $action['url'] }}" target="_blank" style="color:#004AAD; word-break:break-all;">{{ $action['url'] }}</a>
                    </p>
                @endif

                @if ($note)
                    <p style="margin:26px 0 0; padding-top:20px; border-top:1px solid #DBE5F2; font-size:13px; line-height:1.6; color:#5B6B85;">{{ $note }}</p>
                @endif
            </td>
        </tr>

        <tr>
            <td style="padding:22px 4px 0; font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif; font-size:12px; line-height:1.7; color:#5B6B85;">
                {{ $reason }}<br>
                Flocity, direktori dan pusat informasi publik oleh Flobamora Technology.
                <a href="{{ $siteUrl }}" style="color:#5B6B85;">{{ $siteHost }}</a>
            </td>
        </tr>
    </table>

</td>
</tr>
</table>
</body>
</html>
