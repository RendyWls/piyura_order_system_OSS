<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Keuangan</title>
    <style>
        @page { margin: 28px; }
        body { font-family: DejaVu Sans, sans-serif; color: #111827; font-size: 11px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 22px 0 8px; }
        .muted { color: #6b7280; }
        .summary { width: 100%; border-collapse: collapse; margin-top: 18px; }
        .summary td { padding: 9px; border: 1px solid #d1d5db; }
        table.list { width: 100%; border-collapse: collapse; }
        .list th, .list td { border-bottom: 1px solid #e5e7eb; padding: 7px 5px; text-align: left; }
        .right { text-align: right !important; }
    </style>
</head>
<body>
    <h1>Laporan Keuangan — {{ $tenant?->name ?? config('app.name') }}</h1>
    <div class="muted">Periode {{ $report['period']['from'] }} sampai {{ $report['period']['to'] }} · dicetak {{ $printedAt->format('d-m-Y H:i') }}</div>
    <table class="summary">
        <tr><td>Total uang masuk tunai + transfer/QRIS, DP + pelunasan ({{ $report['paid_order_count'] }} order)</td><td class="right">Rp {{ number_format($report['paid_sales'], 0, ',', '.') }}</td></tr>
        <tr><td>Sisa setelah belanja tunai</td><td class="right">Rp {{ number_format($report['sales_balance_after_cash_spending'], 0, ',', '.') }}</td></tr>
        <tr><td>Total biaya usaha dari penjualan (tunai + bank)</td><td class="right">Rp {{ number_format($report['cash_expenses'], 0, ',', '.') }}</td></tr>
        <tr><td>Pengembalian belanja bermodal</td><td class="right">Rp {{ number_format($report['capital_return'], 0, ',', '.') }}</td></tr>
        <tr><td><strong>Sisa untuk dibagi sebagai laba</strong></td><td class="right"><strong>Rp {{ number_format($report['profit'], 0, ',', '.') }}</strong></td></tr>
    </table>

    <h2>Rincian Pengeluaran</h2>
    <table class="list"><thead><tr><th>Tanggal</th><th>Catatan</th><th>Sumber</th><th>Jenis</th><th class="right">Jumlah</th></tr></thead><tbody>
    @forelse ($report['expenses'] as $expense)
        <tr><td>{{ $expense['date'] }}</td><td>{{ $expense['note'] ?: $expense['category'] }}</td><td>{{ $expense['source'] }}</td><td>{{ $expense['capital_return'] ? 'Modal dikembalikan' : 'Biaya usaha' }}</td><td class="right">Rp {{ number_format($expense['amount'], 0, ',', '.') }}</td></tr>
    @empty
        <tr><td colspan="5" class="muted">Tidak ada pengeluaran pada periode ini.</td></tr>
    @endforelse
    </tbody></table>

    <h2>Pengembalian Modal dan Bagi Hasil</h2>
    <table class="list"><thead><tr><th>Sumber modal</th><th class="right">Belanja modal</th><th class="right">Modal dikembalikan</th><th class="right">Porsi laba manual</th><th class="right">Bagian laba</th></tr></thead><tbody>
    @forelse ($report['capital_sources'] as $source)
        <tr><td>{{ $source['name'] }}</td><td class="right">Rp {{ number_format($source['capital_expenses'], 0, ',', '.') }}</td><td class="right">Rp {{ number_format($source['capital_return'], 0, ',', '.') }}</td><td class="right">{{ number_format($source['profit_percentage'], 2, ',', '.') }}%</td><td class="right">Rp {{ number_format($source['profit_share'], 0, ',', '.') }}</td></tr>
    @empty
        <tr><td colspan="5" class="muted">Belum ada belanja bermodal di periode ini.</td></tr>
    @endforelse
    </tbody></table>
</body>
</html>
