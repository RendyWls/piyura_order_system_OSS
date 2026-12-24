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
    cash_received: number;
    bank_received: number;
    dp_received: number;
    cash_account_expenses: number;
    sales_balance_after_cash_spending: number;
    cash_balance: number;
    bank_balance: number;
    capital_return: number;
    profit: number;
    expenses: { id: number; editable: boolean; kind?: 'legacy' | 'finance'; date: string; category: string; note?: string | null; amount: number; source: string; funding_type?: 'cash' | 'capital'; payment_channel?: 'cash' | 'bank' | null; source_name?: string | null; capital_return: boolean }[];
    capital_sources: { name: string; capital_expenses: number; profit_percentage: number; capital_return: number; profit_share: number }[];
};

const categories: [ExpenseCategory, string][] = [
    ['bahan_baku', 'Bahan Baku'], ['kemasan', 'Kemasan'], ['transport', 'Transport'],
    ['operasional', 'Operasional'], ['gaji', 'Gaji'], ['lain_lain', 'Biaya lain'],
];

function formatRupiahInput(value: string): string {
    const digits = value.replace(/\D/g, '');
    return digits ? Number(digits).toLocaleString('id-ID') : '';
}

export default function Finance() {
    const { api } = useApi();
    const [from, setFrom] = useState(() => `${new Date().getFullYear()}-01-01`);
    const [to, setTo] = useState(todayISO());
    const [report, setReport] = useState<FinanceReport | null>(null);
    const [profitPercentages, setProfitPercentages] = useState<Record<string, string>>({});
    const [expenseDate, setExpenseDate] = useState(todayISO());
    const [expenseAmount, setExpenseAmount] = useState('');
    const [expenseCategory, setExpenseCategory] = useState<ExpenseCategory>('bahan_baku');
    const [expenseNote, setExpenseNote] = useState('');
    const [sourceType, setSourceType] = useState<'cash' | 'capital'>('cash');
    const [paymentChannel, setPaymentChannel] = useState<'cash' | 'bank'>('cash');
    const [sourceName, setSourceName] = useState('');
    const [editingId, setEditingId] = useState<number | null>(null);
    const [editingKind, setEditingKind] = useState<'legacy' | 'finance' | null>(null);
    const [loading, setLoading] = useState(false);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const data = await api.request<FinanceReport>(`/finance/report?from=${from}&to=${to}`);
            setReport(data);
            setProfitPercentages(Object.fromEntries(data.capital_sources.map((source) => [source.name, String(source.profit_percentage)])));
        } catch (err) {
            toast.error(err instanceof Error ? err.message : 'Gagal memuat laporan keuangan');
        } finally {
            setLoading(false);
        }
    }, [api, from, to]);

    useEffect(() => { void load(); }, [load]);

    async function saveExpense() {
        if (Number(expenseAmount) <= 0 || (sourceType === 'capital' && !sourceName.trim())) return;
        const payload = {
            expense_date: expenseDate,
            amount: Number(expenseAmount),
            category: expenseCategory,
            note: expenseNote.trim() || null,
            funding_type: sourceType,
            source_name: sourceType === 'capital' ? sourceName.trim() : null,
            payment_channel: sourceType === 'cash' ? paymentChannel : null,
        };
        try {
            if (editingId && editingKind === 'legacy') await api.update('expenses', editingId, payload);
            else if (editingId) await api.update('finance/expenses', editingId, payload);
            else await api.create('finance/expenses', payload);
            const wasEditing = editingId !== null;
            setEditingId(null);
            setEditingKind(null);
            setExpenseAmount('');
            setExpenseNote('');
            setSourceName('');
            toast.success(wasEditing ? 'Pengeluaran diperbarui' : 'Pengeluaran dicatat');
            await load();
        } catch (err) {
            toast.error(err instanceof Error ? err.message : 'Gagal mencatat pengeluaran');
        }
    }

    function editExpense(expense: FinanceReport['expenses'][number]) {
        setEditingId(expense.id);
        setEditingKind(expense.kind ?? 'finance');
        setExpenseDate(expense.date);
        setExpenseAmount(String(expense.amount));
        setExpenseCategory((categories.find(([key, label]) => key === expense.category || label === expense.category)?.[0] ?? 'lain_lain') as ExpenseCategory);
        setExpenseNote(expense.note ?? '');
        setSourceType(expense.kind === 'legacy' ? 'cash' : (expense.funding_type ?? (expense.capital_return ? 'capital' : 'cash')));
        setPaymentChannel(expense.payment_channel === 'bank' ? 'bank' : 'cash');
        setSourceName(expense.source_name ?? '');
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    async function deleteExpense(id: number) {
        if (!window.confirm('Hapus catatan pengeluaran ini?')) return;
        const expense = report?.expenses.find((row) => row.id === id);
        const resource = expense?.kind === 'legacy' ? 'expenses' : 'finance/expenses';
        try {
            await api.destroy(resource, id);
            if (editingId === id) { setEditingId(null); setEditingKind(null); }
            toast.success('Pengeluaran dihapus');
            await load();
        } catch (err) {
            toast.error(err instanceof Error ? err.message : 'Gagal menghapus pengeluaran');
        }
    }

    async function saveProfitPercentage(name: string) {
        try {
            await api.request('/finance/source-rate', {
                method: 'PATCH',
                body: { name, profit_percentage: Number(profitPercentages[name] ?? 0) },
            });
            toast.success(`Persentase laba ${name} disimpan`);
            await load();
        } catch (err) {
            toast.error(err instanceof Error ? err.message : 'Gagal menyimpan persentase laba');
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
                description="Uang masuk dari DP dan pelunasan, pengeluaran, pengembalian modal, dan bagi hasil"
                action={<div className="flex gap-2"><Button variant="secondary" onClick={() => void printReport(false)}>Cetak</Button><Button onClick={() => void printReport(true)}>Unduh PDF</Button></div>}
            />
            <Card><CardContent className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                <Field><FieldLabel>Dari tanggal</FieldLabel><Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} /></Field>
                <Field><FieldLabel>Sampai tanggal</FieldLabel><Input type="date" value={to} onChange={(e) => setTo(e.target.value)} /></Field>
                <Button variant="outline" onClick={() => void load()} disabled={loading}>Perbarui laporan</Button>
            </CardContent></Card>

            <Card>
                <CardHeader><CardTitle>Total uang masuk periode ini</CardTitle><CardDescription>Gabungan DP dan pelunasan melalui tunai, transfer, dan QRIS. Angka ini tidak dikurangi pengeluaran.</CardDescription></CardHeader>
                <CardContent><p className="text-2xl font-semibold tabular-nums">{formatCurrency(report?.paid_sales ?? 0)}</p></CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>Sisa setelah belanja tunai</CardTitle><CardDescription>Total uang masuk dikurangi pengeluaran yang sumbernya kas penjualan dan dibayar tunai. Pengeluaran modal dan pembayaran bank tidak mengurangi angka ini.</CardDescription></CardHeader>
                <CardContent><p className="text-2xl font-semibold tabular-nums">{formatCurrency(report?.sales_balance_after_cash_spending ?? 0)}</p></CardContent>
            </Card>

            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {[['Total biaya usaha', report?.cash_expenses ?? 0], ['Pengembalian modal', report?.capital_return ?? 0], ['Sisa laba', report?.profit ?? 0]].map(([label, value]) => (
                    <Card key={String(label)}><CardContent><p className="text-sm text-muted-foreground">{label}</p><p className="mt-1 text-xl font-semibold tabular-nums">{formatCurrency(Number(value))}</p></CardContent></Card>
                ))}
            </div>
            <p className="text-sm text-muted-foreground">Uang masuk dihitung dari setiap pembayaran DP dan pelunasan berdasarkan tanggal uang diterima. Modal kembali mengikuti jumlah belanja per nama. Persentase laba Anda atur sendiri; total seluruh persentase maksimal 100%.</p>

            <Card><CardHeader><CardTitle>{editingId ? 'Ubah pembelian / pengeluaran' : 'Catat pembelian / pengeluaran'}</CardTitle><CardDescription>Pilih kas uang masuk, atau modal lalu isi nama sumber modal.</CardDescription></CardHeader><CardContent><FieldGroup>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Field><FieldLabel>Tanggal</FieldLabel><Input type="date" value={expenseDate} max={todayISO()} onChange={(e) => setExpenseDate(e.target.value)} /></Field>
                    <Field><FieldLabel>Jenis</FieldLabel><select className="h-10 rounded-md border bg-background px-3" value={expenseCategory} onChange={(e) => setExpenseCategory(e.target.value as ExpenseCategory)}>{categories.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></Field>
                    <Field><FieldLabel>Jumlah (Rp)</FieldLabel><div className="relative"><span className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted-foreground">Rp</span><Input type="text" inputMode="numeric" min="1" value={formatRupiahInput(expenseAmount)} onChange={(e) => setExpenseAmount(e.target.value.replace(/\D/g, ''))} className="pl-10 tabular-nums" placeholder="250.000" /></div></Field>
                    <Field><FieldLabel>Catatan barang / biaya</FieldLabel><Input value={expenseNote} onChange={(e) => setExpenseNote(e.target.value)} placeholder="Contoh: mangkok" /></Field>
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field><FieldLabel>Sumber uang</FieldLabel><select className="h-10 rounded-md border bg-background px-3" value={sourceType} disabled={editingKind === 'legacy'} onChange={(e) => setSourceType(e.target.value as 'cash' | 'capital')}><option value="cash">Kas penjualan / uang DP</option><option value="capital">Modal</option></select></Field>
                    {sourceType === 'cash' && editingKind !== 'legacy' ? <Field><FieldLabel>Dibayar dari</FieldLabel><select className="h-10 rounded-md border bg-background px-3" value={paymentChannel} onChange={(e) => setPaymentChannel(e.target.value as 'cash' | 'bank')}><option value="cash">Tunai</option><option value="bank">Bank (transfer / QRIS)</option></select></Field> : null}
                    {sourceType === 'capital' ? <Field><FieldLabel>Nama sumber modal</FieldLabel><Input value={sourceName} onChange={(e) => setSourceName(e.target.value)} placeholder="Contoh: Rendy" /></Field> : null}
                </div>
                {editingKind === 'legacy' ? <p className="text-xs text-muted-foreground">Sumber pengeluaran lama tetap tercatat sebagai kas. Untuk mengganti sumbernya, hapus lalu catat ulang di sini.</p> : null}
                <div className="flex flex-wrap gap-2"><Button onClick={saveExpense} disabled={sourceType === 'capital' && !sourceName.trim()}>{editingId ? 'Simpan perubahan' : 'Simpan pengeluaran'}</Button>{editingId ? <Button variant="outline" onClick={() => { setEditingId(null); setEditingKind(null); setExpenseAmount(''); setExpenseNote(''); setSourceName(''); }}>Batal ubah</Button> : null}</div>
            </FieldGroup></CardContent></Card>

            <Card><CardHeader><CardTitle>Pengembalian modal dan pembagian laba</CardTitle><CardDescription>Jumlah modal kembali dicatat dari belanja. Atur sendiri persentase bagian laba untuk tiap nama.</CardDescription></CardHeader><CardContent className="overflow-x-auto"><table className="w-full min-w-[760px] text-sm"><thead><tr className="border-b text-left text-muted-foreground"><th className="p-2">Sumber modal</th><th className="p-2 text-right">Belanja modal</th><th className="p-2 text-right">Modal kembali</th><th className="p-2 text-right">Bagian laba (%)</th><th className="p-2 text-right">Jumlah laba</th><th className="p-2">Aksi</th></tr></thead><tbody>{report?.capital_sources.map((row) => <tr className="border-b last:border-0" key={row.name}><td className="p-2">{row.name}</td><td className="p-2 text-right">{formatCurrency(row.capital_expenses)}</td><td className="p-2 text-right">{formatCurrency(row.capital_return)}</td><td className="p-2"><Input aria-label={`Persentase laba ${row.name}`} type="number" min="0" max="100" step="0.01" className="ml-auto w-28 text-right tabular-nums" value={profitPercentages[row.name] ?? '0'} onChange={(e) => setProfitPercentages((current) => ({ ...current, [row.name]: e.target.value }))} /></td><td className="p-2 text-right">{formatCurrency(row.profit_share)}</td><td className="p-2"><Button size="sm" variant="outline" onClick={() => void saveProfitPercentage(row.name)}>Simpan %</Button></td></tr>)}</tbody></table>{!report?.capital_sources.length && <p className="py-4 text-center text-sm text-muted-foreground">Belum ada sumber modal yang dicatat.</p>}</CardContent></Card>

            <Card><CardHeader><CardTitle>Pengeluaran periode</CardTitle></CardHeader><CardContent className="overflow-x-auto"><table className="w-full min-w-[760px] text-sm"><thead><tr className="border-b text-left text-muted-foreground"><th className="p-2">Tanggal</th><th className="p-2">Catatan / jenis</th><th className="p-2">Sumber</th><th className="p-2">Perlakuan</th><th className="p-2 text-right">Jumlah</th><th className="p-2">Aksi</th></tr></thead><tbody>{report?.expenses.map((expense) => <tr className="border-b last:border-0" key={`${expense.editable ? 'finance' : 'legacy'}-${expense.id}`}><td className="p-2">{expense.date}</td><td className="p-2">{expense.note || expense.category}</td><td className="p-2">{expense.source}</td><td className="p-2">{expense.capital_return ? 'Pengembalian modal' : 'Biaya usaha'}</td><td className="p-2 text-right">{formatCurrency(expense.amount)}</td><td className="p-2">{expense.editable ? <div className="flex gap-1"><Button size="sm" variant="outline" onClick={() => editExpense(expense)}>Ubah</Button><Button size="sm" variant="destructive" onClick={() => void deleteExpense(expense.id)}>Hapus</Button></div> : <span className="text-xs text-muted-foreground">Menu Pengeluaran</span>}</td></tr>)}</tbody></table>{!report?.expenses.length && <p className="py-4 text-center text-sm text-muted-foreground">Belum ada pengeluaran di periode ini.</p>}</CardContent></Card>
        </Page>
    );
}
