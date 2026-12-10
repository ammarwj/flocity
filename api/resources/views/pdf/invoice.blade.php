<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        * { font-family: 'DejaVu Sans', sans-serif; }
        body { font-size: 12px; color: #1a1a1a; }
        .header { margin-bottom: 24px; }
        .header h1 { font-size: 18px; margin: 0 0 4px 0; }
        .header .number { color: #555; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        td { padding: 6px 0; vertical-align: top; }
        td.label { width: 180px; color: #555; }
        td.value { font-weight: bold; }
        .status { display: inline-block; padding: 2px 10px; border-radius: 4px; font-size: 11px; font-weight: bold; }
        .status-paid { background: #d9f2e3; color: #0a6b3b; }
        .status-pending { background: #f2f0d9; color: #8a7400; }
        .status-refunded { background: #e0e0e0; color: #444; }
        .status-expired { background: #f2e0d9; color: #8a3f00; }
        .status-failed { background: #f2d9d9; color: #8a0000; }
        .amount { font-size: 16px; }
        .footer { margin-top: 32px; font-size: 10px; color: #777; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Flo City — Invoice</h1>
        <div class="number">Nomor: {{ $invoice->number }}</div>
        <div>Entitas: {{ $invoice->entity->name }}</div>
    </div>

    <table>
        <tr>
            <td class="label">Status</td>
            <td class="value">
                <span class="status status-{{ $invoice->status }}">{{ $statusLabel }}</span>
            </td>
        </tr>
        <tr>
            <td class="label">Paket</td>
            <td class="value">{{ $invoice->plan_name_snapshot }}</td>
        </tr>
        <tr>
            <td class="label">Periode penagihan</td>
            <td class="value">{{ $invoice->billing_period_snapshot === 'yearly' ? 'Tahunan' : 'Bulanan' }}</td>
        </tr>
        <tr>
            <td class="label">Jumlah</td>
            <td class="value amount">{{ $amountFormatted }}</td>
        </tr>
        <tr>
            <td class="label">Masa berlaku</td>
            <td class="value">{{ $periodStartFormatted }} &ndash; {{ $periodEndFormatted }}</td>
        </tr>
        <tr>
            <td class="label">Diterbitkan</td>
            <td class="value">{{ $issuedAtFormatted }}</td>
        </tr>
        <tr>
            <td class="label">Jatuh tempo</td>
            <td class="value">{{ $dueAtFormatted }}</td>
        </tr>
        @if ($paidAtFormatted)
        <tr>
            <td class="label">Dibayar pada</td>
            <td class="value">{{ $paidAtFormatted }}</td>
        </tr>
        @endif
    </table>

    <div class="footer">
        Dokumen ini dihasilkan otomatis oleh Flo City dan tidak memerlukan tanda tangan.
    </div>
</body>
</html>
