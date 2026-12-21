<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ReportService;
use App\Support\AppTime;
use App\Support\EfacturCsv;
use App\Support\TenantSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private ReportService $reportService) {}

    public function daily(Request $request): JsonResponse
    {
        $request->validate([
            'date' => 'nullable|date',
        ]);

        return response()->json($this->reportService->daily($request->query('date')));
    }

    public function dailyTrend(Request $request): JsonResponse
    {
        $request->validate([
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
        ]);
        $this->validateRangeCap($request);

        return response()->json($this->reportService->dailyTrend($request->from, $request->to));
    }

    public function staff(Request $request): JsonResponse
    {
        $request->validate([
            'staff_id' => 'required',
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
        ]);
        $this->validateRangeCap($request);

        if ($request->staff_id === 'all') {
            return response()->json($this->reportService->allStaff($request->from, $request->to));
        }

        $request->validate([
            'staff_id' => [
                'integer',
                Rule::exists('users', 'id')->where('tenant_id', $request->user()->tenant_id),
            ],
        ]);

        return response()->json($this->reportService->byStaff(
            (int) $request->staff_id,
            $request->from,
            $request->to
        ));
    }

    public function product(Request $request): JsonResponse
    {
        $request->validate([
            'product_id' => 'required',
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
        ]);
        $this->validateRangeCap($request);

        if ($request->product_id === 'all') {
            return response()->json($this->reportService->allProducts($request->from, $request->to));
        }

        $request->validate([
            'product_id' => [
                'integer',
                Rule::exists('products', 'id')->where(fn ($q) => $q->where('tenant_id', $request->user()->tenant_id)),
            ],
        ]);

        return response()->json($this->reportService->byProduct(
            (int) $request->product_id,
            $request->from,
            $request->to
        ));
    }

    public function status(Request $request): JsonResponse
    {
        $request->validate([
            'from' => 'nullable|required_with:to|date',
            'to' => 'nullable|required_with:from|date|after_or_equal:from',
        ]);
        $this->validateRangeCap($request);

        return response()->json($this->reportService->byStatus($request->from, $request->to));
    }

    public function orders(Request $request): JsonResponse
    {
        $validated = $this->validateOrderDetailFilters($request);
        $this->validateRangeCap($request);

        $baseQuery = $this->buildOrderDetailQuery($request, $validated);

        $summaryOrdersQuery = (clone $baseQuery);
        $totalOrders = (clone $summaryOrdersQuery)->count();
        $totalRevenue = (float) (clone $summaryOrdersQuery)->sum('grand_total');
        $totalPaid = (float) (clone $summaryOrdersQuery)->sum('total_paid');

        $orderIdsSubquery = (clone $summaryOrdersQuery)->select('orders.id');
        $itemsQuery = OrderItem::query()->whereIn('order_id', $orderIdsSubquery);
        if (! empty($validated['product_id'])) {
            $itemsQuery->where('product_id', (int) $validated['product_id']);
        }
        $totalItems = (int) $itemsQuery->sum('quantity');

        $perPage = (int) ($validated['per_page'] ?? 15);
        $orders = $baseQuery
            ->with([
                'items' => fn ($q) => $q->orderBy('id'),
                'items.product:id,nama,sku',
                'items.productUnit:id,product_id,satuan',
                'user:id,name',
            ])
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'summary' => [
                'total_orders' => $totalOrders,
                'total_items' => $totalItems,
                'total_revenue' => round($totalRevenue, 2),
                'total_paid' => round($totalPaid, 2),
            ],
            'data' => $orders->items(),
            'current_page' => $orders->currentPage(),
            'last_page' => $orders->lastPage(),
            'per_page' => $orders->perPage(),
            'total' => $orders->total(),
        ]);
    }

    public function exportOrders(Request $request): Response
    {
        return $this->renderOrdersPdf($request, true);
    }

    private function renderOrdersPdf(Request $request, bool $download): Response
    {
        $validated = $this->validateOrderDetailFilters($request);
        $this->validateRangeCap($request);

        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;
        $tenant = Tenant::find((int) app('currentTenantId'));

        $baseQuery = $this->buildOrderDetailQuery($request, $validated);
        $totalOrders = (clone $baseQuery)->count();
        $totalRevenue = (float) (clone $baseQuery)->sum('grand_total');
        $totalPaid = (float) (clone $baseQuery)->sum('total_paid');

        $orderIdsSubquery = (clone $baseQuery)->select('orders.id');
        $itemsQuery = OrderItem::query()->whereIn('order_id', $orderIdsSubquery);
        if (! empty($validated['product_id'])) {
            $itemsQuery->where('product_id', (int) $validated['product_id']);
        }
        $totalItems = (int) $itemsQuery->sum('quantity');

        $orders = (clone $baseQuery)
            ->with([
                'items' => fn ($q) => $q->orderBy('id'),
                'items.product:id,nama,sku',
                'items.productUnit:id,product_id,satuan',
                'user:id,name',
            ])
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->get();

        $statusLabels = [
            'draft' => 'Draft',
            'pending' => 'Menunggu',
            'diproses' => 'Diproses',
            'dikirim' => 'Dikirim',
            'selesai' => 'Selesai',
            'cancelled' => 'Batal',
        ];

        $data = [
            'type' => 'orders',
            'title' => 'Laporan Detail Pesanan',
            'from' => $from,
            'to' => $to,
            'searchTerm' => ! empty($validated['search']) ? trim((string) $validated['search']) : null,
            'statusFilterLabel' => ! empty($validated['status']) ? ($statusLabels[$validated['status']] ?? $validated['status']) : null,
            'productName' => ! empty($validated['product_id']) ? (Product::find((int) $validated['product_id'])?->nama ?? 'Unknown') : null,
            'orders' => $orders,
            'ordersSummary' => [
                'total_orders' => $totalOrders,
                'total_items' => $totalItems,
                'total_revenue' => round($totalRevenue, 2),
                'total_paid' => round($totalPaid, 2),
            ],
            'printedAt' => AppTime::now(),
            'tenant' => $tenant,
            'logoDataUri' => $this->logoDataUri($tenant?->logo_path),
            'showPlatformCredit' => config('branding.show_platform_credit_on_invoice'),
            'platformName' => config('branding.platform_name'),
            'appName' => config('branding.app_name'),
        ];

        $suffix = ($from && $to)
            ? "{$from}_{$to}"
            : ($from ? "from-{$from}" : ($to ? "until-{$to}" : AppTime::today()->toDateString()));
        $filename = "laporan-detail-pesanan-{$suffix}.pdf";

        $pdf = Pdf::loadView('pdf.report', $data)->setPaper('a4', 'landscape');

        if ($download) {
            return $pdf->download($filename);
        }

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    private function validateOrderDetailFilters(Request $request): array
    {
        return $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date'.($request->filled('from') ? '|after_or_equal:from' : ''),
            'search' => 'nullable|string|max:100',
            'status' => ['nullable', 'string', Rule::in(array_column(OrderStatus::cases(), 'value'))],
            'payment_status' => 'nullable|string|in:unpaid,partial,paid,overpaid',
            'product_id' => [
                'nullable',
                'integer',
                Rule::exists('products', 'id')->where(fn ($q) => $q->where('tenant_id', $request->user()->tenant_id)),
            ],
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);
    }

    private function buildOrderDetailQuery(Request $request, array $validated): Builder
    {
        $query = Order::query();

        if (! empty($validated['from'])) {
            $query->whereDate('order_date', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->whereDate('order_date', '<=', $validated['to']);
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['payment_status'])) {
            match ($validated['payment_status']) {
                'unpaid' => $query->where('total_paid', '<=', 0),
                'partial' => $query->where('total_paid', '>', 0)->whereColumn('total_paid', '<', 'grand_total'),
                'paid' => $query->where('grand_total', '>', 0)->whereColumn('total_paid', '=', 'grand_total'),
                'overpaid' => $query->whereColumn('total_paid', '>', 'grand_total'),
                default => null,
            };
        }

        if (! empty($validated['search'])) {
            $search = addcslashes(mb_substr(trim((string) $validated['search']), 0, 100), '%_\\');
            $query->where(function (Builder $q) use ($search): void {
                $q->where('invoice_no', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        if (! empty($validated['product_id'])) {
            $productId = (int) $validated['product_id'];
            $query->whereHas('items', fn (Builder $q) => $q->where('product_id', $productId));
        }

        return $query;
    }

    public function tax(Request $request): JsonResponse
    {
        $request->validate([
            'year' => 'nullable|integer|min:2000|max:2100',
        ]);

        $year = (int) $request->query('year', now()->year);

        return response()->json($this->reportService->taxReport($year));
    }

    public function efaktur(Request $request): StreamedResponse
    {
        $request->validate([
            'year' => 'required|integer|min:2000|max:2100',
            'month' => 'nullable|integer|min:1|max:12',
        ]);

        $year = (int) $request->query('year');
        $month = $request->query('month') !== null ? (int) $request->query('month') : null;
        $tenant = Tenant::find((int) app('currentTenantId'));

        $orders = Order::query()
            ->where('ppn_amount', '>', 0)
            ->whereIn('status', ['pending', 'diproses', 'dikirim', 'selesai'])
            ->whereYear('order_date', $year)
            ->when($month !== null, fn ($query) => $query->whereMonth('order_date', $month))
            ->with('items.product')
            ->orderBy('order_date')
            ->orderBy('id')
            ->lazy();

        $filename = sprintf(
            'efaktur-%s-%04d%s.csv',
            $tenant?->slug ?? 'tenant',
            $year,
            $month !== null ? sprintf('-%02d', $month) : ''
        );

        return response()->streamDownload(
            function () use ($orders): void {
                $out = fopen('php://output', 'wb');

                foreach ($orders as $order) {
                    fwrite($out, EfacturCsv::forOrder($order));
                }

                fclose($out);
            },
            $filename,
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    public function print(Request $request): Response
    {
        $request->validate([
            'type' => 'required|in:daily,staff,product,status,tax,orders',
            'from' => 'required_unless:type,tax,status,orders|required_with:to|date',
            'to' => 'required_unless:type,tax,status,orders|required_with:from|date|after_or_equal:from',
            'download' => 'boolean',
        ]);
        $this->validateRangeCap($request);

        $type = $request->type;
        if ($type === 'orders') {
            return $this->renderOrdersPdf($request, $request->boolean('download'));
        }
        $from = $request->from;
        $to = $request->to;
        $tenant = Tenant::find((int) app('currentTenantId'));

        $data = [
            'type' => $type,
            'title' => match ($type) {
                'daily' => 'Laporan Harian',
                'staff' => 'Laporan Staff',
                'product' => 'Laporan Produk',
                'status' => 'Order per Status',
                'tax' => 'Laporan Pajak',
            },
            'from' => $from,
            'to' => $to,
            'printedAt' => AppTime::now(),
            'tenant' => $tenant,
            'logoDataUri' => $this->logoDataUri($tenant?->logo_path),
            'showPlatformCredit' => config('branding.show_platform_credit_on_invoice'),
            'platformName' => config('branding.platform_name'),
            'appName' => config('branding.app_name'),
        ];

        switch ($type) {
            case 'daily':
                $data['daily'] = $this->reportService->daily();
                $data['trend'] = $this->reportService->dailyTrend($from, $to);
                $data['tax'] = $this->reportService->taxReport(AppTime::now()->year);
                break;

            case 'staff':
                $request->validate(['staff_id' => 'required']);

                if ($request->staff_id === 'all') {
                    $data['staff'] = $this->reportService->allStaff($from, $to);
                } else {
                    $request->validate([
                        'staff_id' => [
                            'integer',
                            Rule::exists('users', 'id')->where('tenant_id', $request->user()->tenant_id),
                        ],
                    ]);
                    $staffId = (int) $request->staff_id;
                    $data['staff'] = $this->reportService->byStaff($staffId, $from, $to);
                    $data['staffName'] = User::query()
                        ->where('tenant_id', $request->user()->tenant_id)
                        ->find($staffId)?->name ?? 'Unknown';
                }
                break;

            case 'product':
                $request->validate(['product_id' => 'required']);

                if ($request->product_id === 'all') {
                    $data['productData'] = $this->reportService->allProducts($from, $to);
                } else {
                    $request->validate([
                        'product_id' => [
                            'integer',
                            Rule::exists('products', 'id')->where(fn ($q) => $q->where('tenant_id', $request->user()->tenant_id)),
                        ],
                    ]);
                    $productId = (int) $request->product_id;
                    $data['productData'] = $this->reportService->byProduct($productId, $from, $to);
                    $data['productName'] = Product::find($productId)?->nama ?? 'Unknown';
                }
                break;

            case 'status':
                $data['statusData'] = $this->reportService->byStatus($from, $to);
                break;

            case 'tax':
                $request->validate(['year' => 'required|integer|min:2000|max:2100']);

                $year = (int) $request->year;
                $data['from'] = $from = sprintf('%04d-01-01', $year);
                $data['to'] = $to = sprintf('%04d-12-31', $year);
                $data['year'] = $year;
                $data['taxReport'] = $this->reportService->taxReport($year);
                $data['npwp'] = TenantSettings::for()->pajakNpwp();
                break;
        }

        $filename = $type === 'tax'
            ? sprintf('laporan-pajak-%04d.pdf', (int) $request->year)
            : "laporan-{$type}-{$from}_{$to}.pdf";
        $pdf = Pdf::loadView('pdf.report', $data);

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    private function validateRangeCap(Request $request): void
    {
        if (! $request->from || ! $request->to) {
            return;
        }

        $days = (int) Carbon::parse($request->from)->diffInDays(Carbon::parse($request->to));

        if ($days > 730) {
            throw ValidationException::withMessages([
                'to' => ['Rentang maksimal 730 hari.'],
            ]);
        }
    }

    private function logoDataUri(?string $logoPath): ?string
    {
        if (! $logoPath || ! Storage::disk('public')->exists($logoPath)) {
            return null;
        }

        $contents = Storage::disk('public')->get($logoPath);
        $mime = Storage::disk('public')->mimeType($logoPath) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }
}
