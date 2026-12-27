import { forwardRef, useCallback, useEffect, useImperativeHandle, useMemo, useState } from 'react';
import { RotateCcw, Search } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Empty, EmptyDescription, EmptyTitle } from '@/components/ui/empty';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { PaymentBadge } from '@/components/ios/PaymentBadge';
import { StatusBadge } from '@/components/ios/StatusBadge';
import { useApi } from '@/lib/ApiProvider';
import { formatCurrency } from '@/lib/format';
import { listAll } from '@/lib/listAll';
import { ORDER_PIPELINE, STATUS_LABELS } from '@/lib/orderStatus';
import type { Order, OrderDetailReportSummary, Product } from '@/lib/types';

type Filters = {
    search: string;
    from: string;
    to: string;
    status: string;
    product_id: string;
};

const EMPTY_FILTERS: Filters = {
    search: '',
    from: '',
    to: '',
    status: 'all',
    product_id: 'all',
};

const PER_PAGE = 15;
const TH_CLASS = 'px-3 py-2.5 text-left text-xs font-medium tracking-wide uppercase text-muted-foreground';
const TD_CLASS = 'px-3 py-3 align-top';

const statusOptions = [
    { value: 'all', label: 'Semua Status' },
    ...[...ORDER_PIPELINE, 'cancelled'].map((value) => ({
        value,
        label: STATUS_LABELS[value] ?? value,
    })),
];

function buildQueryParams(filters: Filters, extra: Record<string, string> = {}): URLSearchParams {
    const params = new URLSearchParams();
    if (filters.search.trim()) params.set('search', filters.search.trim());
    if (filters.from) params.set('from', filters.from);
    if (filters.to) params.set('to', filters.to);
    if (filters.status && filters.status !== 'all') params.set('status', filters.status);
    if (filters.product_id && filters.product_id !== 'all') params.set('product_id', filters.product_id);
    Object.entries(extra).forEach(([k, v]) => params.set(k, v));
    return params;
}

export interface OrderDetailReportHandle {
    print: (download: boolean) => Promise<void>;
}

const OrderDetailReport = forwardRef<OrderDetailReportHandle>(function OrderDetailReport(_props, ref) {
    const { api } = useApi();
    const [products, setProducts] = useState<Product[]>([]);
    const [draftFilters, setDraftFilters] = useState<Filters>(EMPTY_FILTERS);
    const [activeFilters, setActiveFilters] = useState<Filters>(EMPTY_FILTERS);
    const [page, setPage] = useState(1);
    const [orders, setOrders] = useState<Order[]>([]);
    const [summary, setSummary] = useState<OrderDetailReportSummary>({
        total_orders: 0,
        total_items: 0,
        total_revenue: 0,
        total_paid: 0,
    });
    const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, total: 0, per_page: PER_PAGE });
    const [loading, setLoading] = useState(true);

    const productOptions = useMemo(
        () => [
            { value: 'all', label: 'Semua Produk / Varian' },
            ...products.map((p) => ({ value: String(p.id), label: p.nama })),
        ],
        [products],
    );

    useEffect(() => {
        listAll<Product>(api, 'products')
            .then(setProducts)
            .catch(() => setProducts([]));
    }, [api]);

    const loadOrders = useCallback(async (filters: Filters, targetPage: number) => {
        setLoading(true);
        try {
            const params = buildQueryParams(filters, {
                page: String(targetPage),
                per_page: String(PER_PAGE),
            });
            const res = await api.request<{
                summary: OrderDetailReportSummary;
                data: Order[];
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            }>(`/reports/orders?${params.toString()}`);

            setOrders(res.data);
            setSummary(res.summary);
            setPagination({
                current_page: res.current_page,
                last_page: res.last_page,
                total: res.total,
                per_page: res.per_page,
            });
        } catch (err) {
            toast.error(err instanceof Error ? err.message : 'Gagal memuat laporan detail pesanan');
        } finally {
            setLoading(false);
        }
    }, [api]);

    useEffect(() => {
        void loadOrders(activeFilters, page);
    }, [activeFilters, page, loadOrders]);

    function handleApply(e: React.FormEvent) {
        e.preventDefault();
        if (draftFilters.from && draftFilters.to && draftFilters.to < draftFilters.from) {
            toast.error('Tanggal selesai tidak boleh lebih awal dari tanggal mulai');
            return;
        }
        setPage(1);
        setActiveFilters({ ...draftFilters });
    }

    function handleReset() {
        setDraftFilters(EMPTY_FILTERS);
        setPage(1);
        setActiveFilters(EMPTY_FILTERS);
    }

    async function handlePrintPdf(download: boolean) {
        const preview = download ? null : window.open('about:blank', '_blank');
        try {
            const extra: Record<string, string> = { type: 'orders' };
            if (download) extra.download = '1';
            const params = buildQueryParams(activeFilters, extra);
            const blob = await api.requestBlob(`/reports/print?${params.toString()}`);
            const url = URL.createObjectURL(blob);
            if (download) {
                const a = document.createElement('a');
                const suffix = activeFilters.from && activeFilters.to
                    ? `${activeFilters.from}_${activeFilters.to}`
                    : 'semua';
                a.href = url;
                a.download = `laporan-detail-pesanan-${suffix}.pdf`;
                a.click();
            } else {
                if (preview) preview.location.href = url;
            }
            setTimeout(() => URL.revokeObjectURL(url), 10000);
        } catch (err) {
            preview?.close();
            toast.error(err instanceof Error ? err.message : 'Gagal mencetak laporan PDF');
        }
    }

    useImperativeHandle(ref, () => ({ print: handlePrintPdf }));

    const rangeStart = pagination.total === 0 ? 0 : (pagination.current_page - 1) * pagination.per_page + 1;
    const rangeEnd = Math.min(pagination.current_page * pagination.per_page, pagination.total);

    return (
        <div className="flex flex-col gap-4">
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Card>
                    <CardContent className="flex flex-col gap-1">
                        <p className="text-xs text-muted-foreground">Total Pesanan</p>
                        <p className="text-2xl font-bold tabular-nums">{summary.total_orders.toLocaleString('id-ID')}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="flex flex-col gap-1">
                        <p className="text-xs text-muted-foreground">Total Item Terjual</p>
                        <p className="text-2xl font-bold tabular-nums">{summary.total_items.toLocaleString('id-ID')}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="flex flex-col gap-1">
                        <p className="text-xs text-muted-foreground">Total Omzet</p>
                        <p className="text-2xl font-bold tabular-nums">{formatCurrency(summary.total_revenue)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="flex flex-col gap-1">
                        <p className="text-xs text-muted-foreground">Sudah Dibayar</p>
                        <p className="text-2xl font-bold tabular-nums">{formatCurrency(summary.total_paid)}</p>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardContent>
                    <form onSubmit={handleApply} className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-6">
                        <Field className="xl:col-span-2">
                            <FieldLabel htmlFor="report-orders-search">Cari Invoice / Pemesan</FieldLabel>
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    id="report-orders-search"
                                    value={draftFilters.search}
                                    onChange={(e) => setDraftFilters((prev) => ({ ...prev, search: e.target.value }))}
                                    placeholder="INV-... atau nama pemesan"
                                    className="pl-8"
                                />
                            </div>
                        </Field>

                        <Field>
                            <FieldLabel htmlFor="report-orders-from">Tanggal Mulai</FieldLabel>
                            <Input
                                id="report-orders-from"
                                type="date"
                                value={draftFilters.from}
                                onChange={(e) => setDraftFilters((prev) => ({ ...prev, from: e.target.value }))}
                            />
                        </Field>

                        <Field>
                            <FieldLabel htmlFor="report-orders-to">Tanggal Selesai</FieldLabel>
                            <Input
                                id="report-orders-to"
                                type="date"
                                value={draftFilters.to}
                                onChange={(e) => setDraftFilters((prev) => ({ ...prev, to: e.target.value }))}
                            />
                        </Field>

                        <Field>
                            <FieldLabel>Status Pesanan</FieldLabel>
                            <Select
                                value={draftFilters.status}
                                onValueChange={(val) => setDraftFilters((prev) => ({ ...prev, status: val ?? 'all' }))}
                                items={statusOptions}
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder="Semua Status" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectGroup>
                                        {statusOptions.map((opt) => (
                                            <SelectItem key={opt.value} value={opt.value}>
                                                {opt.label}
                                            </SelectItem>
                                        ))}
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </Field>

                        <Field>
                            <FieldLabel>Produk / Varian</FieldLabel>
                            <Select
                                value={draftFilters.product_id}
                                onValueChange={(val) => setDraftFilters((prev) => ({ ...prev, product_id: val ?? 'all' }))}
                                items={productOptions}
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder="Semua Produk / Varian" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectGroup>
                                        {productOptions.map((opt) => (
                                            <SelectItem key={opt.value} value={opt.value}>
                                                {opt.label}
                                            </SelectItem>
                                        ))}
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </Field>

                        <div className="flex items-end gap-2 md:col-span-2 xl:col-span-6">
                            <Button type="submit" size="sm" disabled={loading}>
                                Terapkan Filter
                            </Button>
                            <Button type="button" size="sm" variant="outline" onClick={handleReset} disabled={loading}>
                                <RotateCcw data-icon="inline-start" />
                                Reset
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            {loading ? (
                <div className="flex flex-col gap-2">
                    <Skeleton className="h-12 w-full" />
                    <Skeleton className="h-16 w-full" />
                    <Skeleton className="h-16 w-full" />
                    <Skeleton className="h-16 w-full" />
                </div>
            ) : orders.length === 0 ? (
                <div className="rounded-xl border bg-card">
                    <Empty className="p-8">
                        <EmptyTitle>Tidak ada pesanan ditemukan</EmptyTitle>
                        <EmptyDescription>Coba ubah rentang tanggal, kata kunci, atau filter lainnya.</EmptyDescription>
                    </Empty>
                </div>
            ) : (
                <>
                    {/* Desktop table */}
                    <div className="hidden overflow-x-auto rounded-xl border bg-card text-sm lg:block">
                        <table className="w-full border-collapse">
                            <thead className="bg-muted/40">
                                <tr className="border-b">
                                    <th scope="col" className={TH_CLASS}>No. Invoice</th>
                                    <th scope="col" className={TH_CLASS}>Tanggal Pesan</th>
                                    <th scope="col" className={TH_CLASS}>Nama Pemesan</th>
                                    <th scope="col" className={TH_CLASS}>Detail Item yang Dipesan</th>
                                    <th scope="col" className={`${TH_CLASS} text-right`}>Total Tagihan</th>
                                    <th scope="col" className={TH_CLASS}>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {orders.map((order) => {
                                    const items = order.items ?? [];
                                    const hasDiscount = Number(order.discount_total ?? 0) > 0;
                                    const hasRemaining = Number(order.grand_total) > Number(order.total_paid);
                                    return (
                                        <tr key={order.id} className="border-t hover:bg-accent/40">
                                            <td className={`${TD_CLASS} font-mono font-semibold whitespace-nowrap`}>
                                                {order.invoice_no}
                                            </td>
                                            <td className={`${TD_CLASS} whitespace-nowrap text-muted-foreground`}>
                                                {order.order_date?.slice(0, 10) || '—'}
                                            </td>
                                            <td className={`${TD_CLASS} max-w-52`}>
                                                <p className="font-medium text-foreground">{order.customer_name || '—'}</p>
                                                {order.customer_phone && (
                                                    <p className="text-xs text-muted-foreground">{order.customer_phone}</p>
                                                )}
                                                {order.notes && (
                                                    <p className="mt-1 text-xs italic text-muted-foreground">{order.notes}</p>
                                                )}
                                            </td>
                                            <td className={`${TD_CLASS} min-w-72`}>
                                                {items.length === 0 ? (
                                                    <span className="text-muted-foreground">—</span>
                                                ) : (
                                                    <ul className="flex flex-col gap-1.5">
                                                        {items.map((item, idx) => {
                                                            const variant = item.satuan || item.product_unit?.satuan;
                                                            const lineDiscount = Number(item.discount_value ?? 0);
                                                            return (
                                                                <li
                                                                    key={item.id ?? idx}
                                                                    className="flex items-start justify-between gap-3 rounded-lg bg-muted/40 px-2.5 py-1.5 text-xs"
                                                                >
                                                                    <div className="min-w-0">
                                                                        <span className="font-medium text-foreground">
                                                                            {item.product_name || item.product?.nama || '—'}
                                                                        </span>
                                                                        <span className="ml-1.5 text-muted-foreground tabular-nums">
                                                                            {item.quantity} {variant ? variant : 'x'}
                                                                        </span>
                                                                        {item.price_snapshot !== undefined && (
                                                                            <span className="ml-1 text-muted-foreground tabular-nums">
                                                                                @ {formatCurrency(item.price_snapshot)}
                                                                            </span>
                                                                        )}
                                                                        {lineDiscount > 0 && (
                                                                            <span className="ml-1.5 text-destructive">
                                                                                (diskon {item.discount_type === 'percent' ? `${lineDiscount}%` : formatCurrency(lineDiscount)})
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                    <span className="shrink-0 font-semibold tabular-nums text-foreground">
                                                                        {formatCurrency(item.subtotal ?? 0)}
                                                                    </span>
                                                                </li>
                                                            );
                                                        })}
                                                    </ul>
                                                )}
                                            </td>
                                            <td className={`${TD_CLASS} text-right whitespace-nowrap`}>
                                                <p className="font-semibold tabular-nums">{formatCurrency(order.grand_total)}</p>
                                                {hasDiscount && (
                                                    <p className="text-xs text-muted-foreground tabular-nums">
                                                        Diskon {formatCurrency(order.discount_total)}
                                                    </p>
                                                )}
                                                {Number(order.total_paid) > 0 ? (
                                                    <p className="mt-1 font-bold text-emerald-800 dark:text-emerald-400 tabular-nums">
                                                        {hasRemaining ? 'Dibayar' : 'Lunas'} {formatCurrency(order.total_paid)}
                                                    </p>
                                                ) : (
                                                    <p className="mt-1 font-bold text-red-700 dark:text-red-400">Belum bayar</p>
                                                )}
                                                {Number(order.total_paid) > 0 && hasRemaining && (
                                                    <p className="font-bold text-red-700 dark:text-red-400 tabular-nums">
                                                        Sisa {formatCurrency(Number(order.grand_total) - Number(order.total_paid))}
                                                    </p>
                                                )}
                                            </td>
                                            <td className={`${TD_CLASS} whitespace-nowrap`}>
                                                <div className="flex flex-col items-start gap-1.5">
                                                    <StatusBadge status={order.status} compact />
                                                    {order.payment_status && (
                                                        <PaymentBadge status={order.payment_status} compact />
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    {/* Mobile cards */}
                    <div className="flex flex-col gap-3 lg:hidden">
                        {orders.map((order) => {
                            const items = order.items ?? [];
                            return (
                                <Card key={order.id}>
                                    <CardContent className="flex flex-col gap-2.5">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="font-mono text-sm font-semibold">{order.invoice_no}</p>
                                                <p className="text-xs text-muted-foreground">
                                                    {order.order_date?.slice(0, 10)} · {order.customer_name || '—'}
                                                </p>
                                                {order.customer_phone && (
                                                    <p className="text-xs text-muted-foreground">{order.customer_phone}</p>
                                                )}
                                            </div>
                                            <div className="flex shrink-0 flex-col items-end gap-1">
                                                <StatusBadge status={order.status} compact />
                                                {order.payment_status && (
                                                    <PaymentBadge status={order.payment_status} compact />
                                                )}
                                            </div>
                                        </div>

                                        {order.notes && (
                                            <p className="text-xs italic text-muted-foreground">{order.notes}</p>
                                        )}

                                        <ul className="flex flex-col gap-1 border-t pt-2">
                                            {items.map((item, idx) => {
                                                const variant = item.satuan || item.product_unit?.satuan;
                                                return (
                                                    <li key={item.id ?? idx} className="flex items-start justify-between gap-2 text-xs">
                                                        <span className="text-foreground">
                                                            {item.product_name || item.product?.nama || '—'}{' '}
                                                            <span className="text-muted-foreground">
                                                                ({item.quantity}{variant ? ` ${variant}` : ''})
                                                            </span>
                                                        </span>
                                                        <span className="shrink-0 font-medium tabular-nums">
                                                            {formatCurrency(item.subtotal ?? 0)}
                                                        </span>
                                                    </li>
                                                );
                                            })}
                                        </ul>

                                        <div className="flex items-center justify-between border-t pt-2 text-sm">
                                            <span className="text-muted-foreground">Total Tagihan</span>
                                            <span className="font-bold tabular-nums">{formatCurrency(order.grand_total)}</span>
                                        </div>
                                        {Number(order.total_paid) > 0 ? (
                                            <div className="flex items-center justify-between text-sm">
                                                <span className="font-semibold text-emerald-800 dark:text-emerald-400">{Number(order.grand_total) > Number(order.total_paid) ? 'Sudah dibayar' : 'Lunas'}</span>
                                                <span className="font-bold text-emerald-800 dark:text-emerald-400 tabular-nums">{formatCurrency(order.total_paid)}</span>
                                            </div>
                                        ) : (
                                            <p className="text-sm font-bold text-red-700 dark:text-red-400">Belum bayar</p>
                                        )}
                                        {Number(order.total_paid) > 0 && Number(order.grand_total) > Number(order.total_paid) && (
                                            <div className="flex items-center justify-between text-sm">
                                                <span className="font-semibold text-red-700 dark:text-red-400">Sisa tagihan</span>
                                                <span className="font-bold text-red-700 dark:text-red-400 tabular-nums">{formatCurrency(Number(order.grand_total) - Number(order.total_paid))}</span>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>

                    {/* Pagination */}
                    <div className="flex flex-col items-center justify-between gap-2 text-xs text-muted-foreground sm:flex-row">
                        <p>
                            Menampilkan <span className="font-medium text-foreground">{rangeStart}–{rangeEnd}</span> dari{' '}
                            <span className="font-medium text-foreground">{pagination.total}</span> pesanan
                        </p>
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={pagination.current_page <= 1}
                                onClick={() => setPage((p) => Math.max(1, p - 1))}
                            >
                                Sebelumnya
                            </Button>
                            <span className="tabular-nums">
                                Hal. {pagination.current_page} / {pagination.last_page}
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={pagination.current_page >= pagination.last_page}
                                onClick={() => setPage((p) => Math.min(pagination.last_page, p + 1))}
                            >
                                Berikutnya
                            </Button>
                        </div>
                    </div>
                </>
            )}
        </div>
    );
});

export default OrderDetailReport;
