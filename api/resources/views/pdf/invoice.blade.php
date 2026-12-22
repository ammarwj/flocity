@php
    /*
     * Token dari skill `design-system` (warna §1, tipografi §2, radius §3).
     * dompdf tidak mengenal flex/grid, jadi tata letak memakai tabel, dan
     * dompdf hanya membedakan bobot normal/bold per family, jadi tiap
     * bobot Inter didaftarkan sebagai family sendiri.
     *
     * Cap status mengikuti nota toko: tagihan yang sudah selesai
     * (lunas, gagal, kedaluwarsa, dikembalikan) dicap. Tagihan yang masih
     * menunggu TIDAK dicap, karena belum ada yang final; ia diberi
     * keterangan "bayar sebelum" sebagai gantinya.
     */
    $fonts = resource_path('fonts');
    $stampTone = [
        'paid' => '#14612C',
        'failed' => '#B3261E',
        'expired' => '#B3261E',
        'refunded' => '#5B6B85',
    ][$invoice->status] ?? null;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        @font-face { font-family: 'Inter'; font-weight: normal; src: url('{{ $fonts }}/Inter-Regular.ttf') format('truetype'); }
        @font-face { font-family: 'Inter'; font-weight: bold; src: url('{{ $fonts }}/Inter-Bold.ttf') format('truetype'); }
        @font-face { font-family: 'Inter SemiBold'; font-weight: normal; src: url('{{ $fonts }}/Inter-SemiBold.ttf') format('truetype'); }
        @font-face { font-family: 'Inter ExtraBold'; font-weight: normal; src: url('{{ $fonts }}/Inter-ExtraBold.ttf') format('truetype'); }

        @page { margin: 0; }
        * { margin: 0; padding: 0; }
        body {
            font-family: 'Inter', 'DejaVu Sans', sans-serif;
            font-size: 11px;
            line-height: 1.6;
            color: #1B2A47;
            background: #FFFFFF;
        }
        .semi { font-family: 'Inter SemiBold', 'DejaVu Sans', sans-serif; }
        .heavy { font-family: 'Inter ExtraBold', 'DejaVu Sans', sans-serif; }
        .muted { color: #5B6B85; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; }

        .page { padding: 52px 56px 0; }

        /* Kepala: wordmark di kiri, identitas dokumen di kanan. */
        .wordmark { font-size: 24px; letter-spacing: -0.8px; color: #004AAD; line-height: 1; }
        .doc-kind { font-size: 11px; color: #5B6B85; text-align: right; }
        .doc-number { font-size: 13px; text-align: right; letter-spacing: 0.2px; }

        /* Panel utama: satu-satunya blok berlatar. Radius 22px (kartu). */
        .summary {
            position: relative;
            margin-top: 36px;
            background: #E9F1FB;
            border-radius: 22px;
            padding: 30px 32px 28px;
        }
        .summary-label { font-size: 11px; color: #3d4f70; }
        .amount { font-size: 40px; letter-spacing: -1.4px; line-height: 1.1; margin-top: 4px; }
        .summary-plan { font-size: 12px; color: #3d4f70; margin-top: 8px; }
        .due-note {
            display: inline-block;
            margin-top: 16px;
            padding: 5px 12px;
            border-radius: 99px;
            background: #FFFFFF;
            color: #1d4f9c;
            font-size: 10.5px;
        }

        /* Cap: dua cincin, dimiringkan seperti cap tangan di nota. */
        .stamp {
            position: absolute;
            top: 30px;
            right: 34px;
            transform: rotate(-8deg);
            border: 2.5px solid;
            border-radius: 14px;
            padding: 3px;
        }
        .stamp-inner {
            border: 1px solid;
            border-radius: 10px;
            padding: 8px 18px 7px;
            text-align: center;
        }
        .stamp-word { font-size: 22px; letter-spacing: -0.4px; line-height: 1.05; }
        .stamp-date { font-size: 9.5px; margin-top: 2px; }

        /* Baris fakta: empat kolom sejajar di bawah panel. */
        .facts { margin-top: 30px; }
        .facts td { width: 25%; padding-right: 12px; }
        .fact-label { font-size: 10px; color: #5B6B85; }
        .fact-value { font-size: 12px; margin-top: 2px; }

        /* Rincian: tabel tagihan dengan satu garis di bawah kepala. */
        .lines { margin-top: 36px; }
        .lines th {
            font-family: 'Inter SemiBold', 'DejaVu Sans', sans-serif;
            font-weight: normal;
            font-size: 10px;
            color: #5B6B85;
            text-align: left;
            padding: 0 0 10px;
            border-bottom: 1px solid #dbe5f2;
        }
        .lines td { padding: 14px 0; border-bottom: 1px solid #dbe5f2; font-size: 12px; }
        .lines .num { text-align: right; }
        .line-sub { font-size: 10.5px; color: #5B6B85; margin-top: 1px; }
        .total td { border-bottom: 0; padding-top: 16px; }
        .total-label { font-size: 12px; text-align: right; padding-right: 24px; }
        .total-value { font-size: 18px; letter-spacing: -0.4px; text-align: right; }

        .payment { margin-top: 28px; font-size: 11px; color: #3d4f70; }

        /* Kaki: menempel di bawah halaman. */
        .foot {
            position: absolute;
            left: 56px;
            right: 56px;
            bottom: 44px;
            padding-top: 14px;
            border-top: 1px solid #dbe5f2;
            font-size: 9.5px;
            color: #5B6B85;
        }
    </style>
</head>
<body>
<div class="page">

    <table>
        <tr>
            <td><div class="wordmark heavy">Flocity</div></td>
            <td>
                <div class="doc-kind">Invoice</div>
                <div class="doc-number semi">{{ $invoice->number }}</div>
            </td>
        </tr>
    </table>

    <div class="summary">
        <div class="summary-label">
            {{ $invoice->status === 'paid' ? 'Total dibayar' : 'Total tagihan' }}
        </div>
        <div class="amount heavy">{{ $amountFormatted }}</div>
        <div class="summary-plan">
            Paket {{ $invoice->plan_name_snapshot }}, {{ $billingPeriodLabel }}, untuk {{ $invoice->entity->name }}
        </div>

        @if ($invoice->status === 'pending')
            <div class="due-note semi">{{ $statusLabel }}. Bayar sebelum {{ $dueAtFormatted }}.</div>
        @endif

        @if ($stampTone)
            <div class="stamp" style="border-color: {{ $stampTone }}; color: {{ $stampTone }};">
                <div class="stamp-inner" style="border-color: {{ $stampTone }};">
                    <div class="stamp-word heavy">{{ $statusLabel }}</div>
                    @if ($paidAtShort && $invoice->status === 'paid')
                        <div class="stamp-date semi">{{ $paidAtShort }}</div>
                    @endif
                </div>
            </div>
        @endif
    </div>

    <table class="facts">
        <tr>
            <td>
                <div class="fact-label">Ditagihkan kepada</div>
                <div class="fact-value semi">{{ $invoice->entity->name }}</div>
            </td>
            <td>
                <div class="fact-label">Diterbitkan</div>
                <div class="fact-value semi">{{ $issuedAtFormatted }}</div>
            </td>
            <td>
                <div class="fact-label">Jatuh tempo</div>
                <div class="fact-value semi">{{ $dueAtFormatted }}</div>
            </td>
            {{-- Tagihan belum lunas tidak menyisakan "Dibayar pada: -". --}}
            <td>
                @if ($paidAtFormatted)
                    <div class="fact-label">Dibayar pada</div>
                    <div class="fact-value semi">{{ $paidAtFormatted }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th style="width: 44%;">Rincian</th>
                <th>Masa berlaku</th>
                <th class="num" style="text-align: right;">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <div class="semi">Paket {{ $invoice->plan_name_snapshot }}</div>
                    <div class="line-sub">Langganan {{ $billingPeriodLabel }}</div>
                </td>
                <td style="white-space: nowrap;">{{ $periodStartShort }} &ndash; {{ $periodEndShort }}</td>
                <td class="num semi">{{ $listPriceFormatted ?? $amountFormatted }}</td>
            </tr>
            @if ($discountFormatted)
                {{-- Kode diskon: dihitung dari harga normal, sebelum kredit. --}}
                <tr>
                    <td>
                        <div class="semi">Diskon</div>
                        <div class="line-sub">Kode {{ $invoice->discount_code_snapshot }}</div>
                    </td>
                    <td></td>
                    <td class="num semi" style="color: #14612C;">{{ $discountFormatted }}</td>
                </tr>
            @endif
            @if ($creditFormatted)
                {{-- Upgrade prorata: sisa nilai paket lama memotong harga. --}}
                <tr>
                    <td>
                        <div class="semi">Kredit sisa paket</div>
                        <div class="line-sub">{{ $invoice->credit_description_snapshot }}</div>
                    </td>
                    <td></td>
                    <td class="num semi" style="color: #14612C;">{{ $creditFormatted }}</td>
                </tr>
            @endif
            <tr class="total">
                <td></td>
                <td class="total-label semi">Total</td>
                <td class="total-value heavy">{{ $amountFormatted }}</td>
            </tr>
        </tbody>
    </table>

    @if ($paymentMethodLabel)
        <div class="payment">
            Dibayar lewat {{ $paymentMethodLabel }} pada {{ $paidAtFormatted }}.
        </div>
    @elseif ($settledByDiscount)
        <div class="payment">
            Lunas dengan kode diskon {{ $invoice->discount_code_snapshot }} pada {{ $paidAtFormatted }}, tanpa pembayaran.
        </div>
    @endif

</div>

<div class="foot">
    <table>
        <tr>
            <td>Dokumen ini dibuat otomatis oleh Flocity dan sah tanpa tanda tangan.</td>
            <td style="text-align: right;" class="semi">flocity.id</td>
        </tr>
    </table>
</div>
</body>
</html>
