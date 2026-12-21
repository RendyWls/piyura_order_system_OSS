import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Field, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Page } from '@/components/Page';
import { IosPageHeader } from '@/components/ios/IosPageHeader';
import { useApi } from '@/lib/ApiProvider';
import { formatCurrency, todayISO } from '@/lib/format';
import type { ExpenseCategory } from '@/lib/types';

type FinanceReport = {
    period: { from: string; to: string };
    paid_sales: number;
    paid_order_count: number;
    cash_expenses: number;
    capital_return: number;
    profit: number;
    expenses: { date: string; category: string; note?: string | null; amount: number; source: string; capital_return: boolean }[];
    capital_sources: { name: string; capital_expenses: number; share_percent: number; capital_return: number; profit_share: number }[];
};

const categories: [ExpenseCategory, string][] = [
    ['bahan_baku', 'Bahan / barang'], ['kemasan', 'Kemasan'], ['transport', 'Transport'],
    ['operasional', 'Operasional'], ['gaji', 'Gaji'], ['lain_lain', 'Biaya lain'],
];

export default function Finance() {
    const { api } = useApi();
    const [from, setFrom] = useState(() => `${new Date().getFullYear()}-01-01`);
    const [to, setTo] = useState(todayISO());
    const [report, setReport] = useState<FinanceReport | null>(null);
    const [expenseDate, setExpenseDate] = useState(todayISO());
    const [expenseAmount, setExpenseAmount] = useState('');
    const [expenseCategory, setExpenseCategory] = useState<ExpenseCategory>('bahan_baku');
    const [expenseNote, setExpenseNote] = useState('');
    const [sourceType, setSourceType] = useState<'cash' | 'capital'>('cash');
    const [sourceName, setSourceName] = useState('');
    const [loading, setLoading] = useState(false);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            setReport(await api.request<FinanceReport>(`/finance/report?from=${from}&to=${to}`));
        } catch (err) {
            toast.error(err instanceof Error ? err.message : 'Gagal memuat laporan keuangan');
        } finally {
            setLoading(false);
        }
    }, [api, from, to]);

    useEffect(() => { void load(); }, [load]);

    async function addExpense() {
        if (Number(expenseAmount) <= 0 || (sourceType === 'capital' && !sourceName.trim())) return;
        try {
            await api.create('finance/expenses', {
                expense_date: expenseDate,
                amount: Number(expenseAmount),
                category: expenseCategory,
                note: expenseNote.trim() || undefined,
                funding_type: sourceType,
                source_name: sourceType === 'capital' ? sourceName.trim() : null,
            });
            setExpenseAmount('');
            setExpenseNote('');
            if (sourceType === 'capital') setSourceName('');
            toast.success('Pengeluaran dicatat');
            await load();
        } catch (err) {
            toast.error(err instanceof Error ? err.message : 'Gagal mencatat pengeluaran');
        }
    }

    async function printReport(download: boolean) {
        const preview = download ? null : window.open('about:blank', '_blank');
        try {
            const blob = await api.requestBlob(`/finance/print?from=${from}&to=${to}${download ? '&download=1' : ''}`);
            const url = URL.createObjectURL(blob);
            if (download) {
                const link = document.createElement('a');
                link.href = url;
                link.download = `laporan-keuangan-${from}_${to}.pdf`;
                link.click();
                window.setTimeout(() => URL.revokeObjectURL(url), 1000);
            } else {
                if (preview) preview.location.href = url;
                window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
            }
        } catch (err) {
            preview?.close();
            toast.error(err instanceof Error ? err.message : 'Gagal membuat PDF');
        }
    }

    return (
        <Page className="flex flex-col gap-4">
            <IosPageHeader
                title="Keuangan"
                description="Penjualan lunas, pengeluaran, pengembalian modal, dan bagi hasil"
                action={<div className="flex gap-2"><Button variant="secondary" onClick={() => void printReport(false)}>Cetak</Button><Button onClick={() => void printReport(true)}>Unduh PDF</Button></div>}
            />
            <Card><CardContent className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                <Field><FieldLabel>Dari tanggal</FieldLabel><Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} /></Field>
                <Field><FieldLabel>Sampai tanggal</FieldLabel><Input type="date" value={to} onChange={(e) => setTo(e.target.value)} /></Field>
                <Button variant="outline" onClick={() => void load()} disabled={loading}>Perbarui laporan</Button>
            </CardContent></Card>

            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {[['Penjualan lunas', report?.paid_sales ?? 0], ['Biaya kas / DP', report?.cash_expenses ?? 0], ['Pengembalian modal', report?.capital_return ?? 0], ['Sisa laba', report?.profit ?? 0]].map(([label, value]) => (
                    <Card key={String(label)}><CardContent><p className="text-sm text-muted-foreground">{label}</p><p className="mt-1 text-xl font-semibold tabular-nums">{formatCurrency(Number(value))}</p></CardContent></Card>
                ))}
            </div>
            <p className="text-sm text-muted-foreground">Penjualan dihitung saat order lunas berdasarkan tanggal pelunasan. Belanja bermodal dikembalikan terpisah; porsi laba mengikuti jumlah belanja modal yang tercatat per nama.</p>

            <Card><CardHeader><CardTitle>Catat pembelian / pengeluaran</CardTitle><CardDescription>Pilih kas uang masuk, atau modal lalu isi nama sumber modal.</CardDescription></CardHeader><CardContent><FieldGroup>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Field><FieldLabel>Tanggal</FieldLabel><Input type="date" value={expenseDate} max={todayISO()} onChange={(e) => setExpenseDate(e.target.value)} /></Field>
                    <Field><FieldLabel>Jenis</FieldLabel><select className="h-10 rounded-md border bg-background px-3" value={expenseCategory} onChange={(e) => setExpenseCategory(e.target.value as ExpenseCategory)}>{categories.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></Field>
                    <Field><FieldLabel>Jumlah (Rp)</FieldLabel><Input type="number" min="1" value={expenseAmount} onChange={(e) => setExpenseAmount(e.target.value)} /></Field>
                    <Field><FieldLabel>Catatan barang / biaya</FieldLabel><Input value={expenseNote} onChange={(e) => setExpenseNote(e.target.value)} placeholder="Contoh: mangkok" /></Field>
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field><FieldLabel>Sumber uang</FieldLabel><select className="h-10 rounded-md border bg-background px-3" value={sourceType} onChange={(e) => setSourceType(e.target.value as 'cash' | 'capital')}><option value="cash">Kas penjualan / uang DP</option><option value="capital">Modal</option></select></Field>
                    {sourceType === 'capital' ? <Field><FieldLabel>Nama sumber modal</FieldLabel><Input value={sourceName} onChange={(e) => setSourceName(e.target.value)} placeholder="Contoh: Rendy" /></Field> : null}
                </div>
                <Button onClick={addExpense} disabled={sourceType === 'capital' && !sourceName.trim()}>Simpan pengeluaran</Button>
            </FieldGroup></CardContent></Card>

            <Card><CardHeader><CardTitle>Pengembalian modal dan bagi hasil</CardTitle></CardHeader><CardContent className="overflow-x-auto"><table className="w-full min-w-[600px] text-sm"><thead><tr className="border-b text-left text-muted-foreground"><th className="p-2">Sumber modal</th><th className="p-2 text-right">Belanja modal</th><th className="p-2 text-right">Porsi laba</th><th className="p-2 text-right">Modal kembali</th><th className="p-2 text-right">Bagian laba</th></tr></thead><tbody>{report?.capital_sources.map((row) => <tr className="border-b last:border-0" key={row.name}><td className="p-2">{row.name}</td><td className="p-2 text-right">{formatCurrency(row.capital_expenses)}</td><td className="p-2 text-right">{row.share_percent.toFixed(2)}%</td><td className="p-2 text-right">{formatCurrency(row.capital_return)}</td><td className="p-2 text-right">{formatCurrency(row.profit_share)}</td></tr>)}</tbody></table>{!report?.capital_sources.length && <p className="py-4 text-center text-sm text-muted-foreground">Belum ada belanja bermodal di periode ini.</p>}</CardContent></Card>

            <Card><CardHeader><CardTitle>Pengeluaran periode</CardTitle></CardHeader><CardContent className="overflow-x-auto"><table className="w-full min-w-[600px] text-sm"><thead><tr className="border-b text-left text-muted-foreground"><th className="p-2">Tanggal</th><th className="p-2">Catatan / jenis</th><th className="p-2">Sumber</th><th className="p-2">Perlakuan</th><th className="p-2 text-right">Jumlah</th></tr></thead><tbody>{report?.expenses.map((expense, index) => <tr className="border-b last:border-0" key={`${expense.date}-${index}`}><td className="p-2">{expense.date}</td><td className="p-2">{expense.note || expense.category}</td><td className="p-2">{expense.source}</td><td className="p-2">{expense.capital_return ? 'Pengembalian modal' : 'Biaya usaha'}</td><td className="p-2 text-right">{formatCurrency(expense.amount)}</td></tr>)}</tbody></table>{!report?.expenses.length && <p className="py-4 text-center text-sm text-muted-foreground">Belum ada pengeluaran di periode ini.</p>}</CardContent></Card>
        </Page>
    );
}
