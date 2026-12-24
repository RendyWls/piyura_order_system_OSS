<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\FinanceExpense;
use App\Models\FinanceSourceRate;
use App\Models\Order;
use App\Models\Tenant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class FinanceController extends Controller
{
    public function storeExpense(Request $request): JsonResponse
    {
        $data = $request->validate([
            'expense_date' => 'required|date|before_or_equal:today',
            'amount' => 'required|numeric|gt:0',
            'category' => ['required', 'string', 'in:bahan_baku,kemasan,transport,operasional,gaji,lain_lain'],
            'note' => 'nullable|string|max:255',
            'funding_type' => 'required|in:cash,capital',
            'source_name' => 'required_if:funding_type,capital|nullable|string|max:120',
            'payment_channel' => 'required_if:funding_type,cash|nullable|in:cash,bank',
        ]);
        if ($data['funding_type'] === 'cash') {
            $data['source_name'] = null;
        } else {
            $data['payment_channel'] = null;
        }
        $expense = FinanceExpense::create($data + ['tenant_id' => $request->user()->tenant_id, 'user_id' => $request->user()->id]);
        if ($expense->funding_type === 'capital') {
            FinanceSourceRate::firstOrCreate([
                'tenant_id' => $expense->tenant_id,
                'name' => $expense->source_name,
            ], ['profit_percentage' => 0]);
        }
        return response()->json($expense, 201);
    }

    public function updateSourceRate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'profit_percentage' => 'required|numeric|min:0|max:100',
        ]);
        $name = trim($data['name']);
        $otherRates = FinanceSourceRate::query()
            ->where('tenant_id', $request->user()->tenant_id)
            ->where('name', '!=', $name)
            ->sum('profit_percentage');
        if ((float) $otherRates + (float) $data['profit_percentage'] > 100.0001) {
            return response()->json(['message' => 'Jumlah seluruh persentase laba maksimal 100%.'], 422);
        }

        $rate = FinanceSourceRate::updateOrCreate(
            ['tenant_id' => $request->user()->tenant_id, 'name' => $name],
            ['profit_percentage' => $data['profit_percentage']],
        );
        return response()->json($rate);
    }

    public function updateExpense(Request $request, FinanceExpense $financeExpense): JsonResponse
    {
        $data = $request->validate([
            'expense_date' => 'sometimes|required|date|before_or_equal:today',
            'amount' => 'sometimes|required|numeric|gt:0',
            'category' => ['sometimes', 'required', 'string', 'in:bahan_baku,kemasan,transport,operasional,gaji,lain_lain'],
            'note' => 'nullable|string|max:255',
            'funding_type' => 'sometimes|required|in:cash,capital',
            'source_name' => 'nullable|string|max:120',
            'payment_channel' => 'nullable|in:cash,bank',
        ]);
        $fundingType = $data['funding_type'] ?? $financeExpense->funding_type;
        $sourceName = $data['source_name'] ?? $financeExpense->source_name;
        if ($fundingType === 'capital' && ! trim((string) $sourceName)) {
            return response()->json(['message' => 'Isi nama sumber modal.'], 422);
        }
        $data['source_name'] = $fundingType === 'capital' ? trim((string) $sourceName) : null;
        $data['funding_type'] = $fundingType;
        $data['payment_channel'] = $fundingType === 'cash'
            ? ($data['payment_channel'] ?? $financeExpense->payment_channel ?? 'cash')
            : null;
        $financeExpense->update($data);
        return response()->json($financeExpense->fresh());
    }

    public function destroyExpense(FinanceExpense $financeExpense): JsonResponse
    {
        $financeExpense->delete();
        return response()->json(['message' => 'Pengeluaran keuangan berhasil dihapus.']);
    }

    public function report(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
        ]);
        return response()->json($this->buildReport($data['from'], $data['to']));
    }

    public function print(Request $request)
    {
        $data = $request->validate([
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
            'download' => 'sometimes|boolean',
        ]);
        $report = $this->buildReport($data['from'], $data['to']);
        $tenant = Tenant::find((int) app('currentTenantId'));
        $pdf = Pdf::loadView('pdf.finance', [
            'report' => $report,
            'tenant' => $tenant,
            'printedAt' => now(),
        ]);
        $filename = "laporan-keuangan-{$data['from']}_{$data['to']}.pdf";
        return $request->boolean('download')
            ? $pdf->download($filename)
            : response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$filename.'"']);
    }

    private function buildReport(string $from, string $to): array
    {
        $orders = Order::query()
            ->with(['payments' => fn ($query) => $query->orderBy('paid_at')->orderBy('id')])
            ->whereHas('payments', fn ($query) => $query
                ->whereDate('paid_at', '>=', $from)
                ->whereDate('paid_at', '<=', $to))
            ->whereNotIn('status', [OrderStatus::Draft, OrderStatus::Cancelled])
            ->where('grand_total', '>', 0)
            ->get();

        $sales = collect();
        foreach ($orders as $order) {
            $cumulativePaid = 0.0;
            foreach ($order->payments as $payment) {
                $cumulativePaid += (float) $payment->amount;
                $paidAt = Carbon::parse($payment->paid_at)->toDateString();
                if ($paidAt < $from || $paidAt > $to) {
                    continue;
                }
                $sales->push([
                    'invoice_no' => $order->invoice_no,
                    'paid_at' => $paidAt,
                    'amount' => (float) $payment->amount,
                    'method' => $payment->metode->value,
                    'is_deposit' => $cumulativePaid + 0.0001 < (float) $order->grand_total,
                ]);
            }
        }

        $expenses = FinanceExpense::query()
            ->whereDate('expense_date', '>=', $from)
            ->whereDate('expense_date', '<=', $to)
            ->orderBy('expense_date')->orderBy('id')->get();
        $legacyExpenses = Expense::query()
            ->whereDate('expense_date', '>=', $from)
            ->whereDate('expense_date', '<=', $to)
            ->orderBy('expense_date')->orderBy('id')->get();
        $businessExpenses = (float) $legacyExpenses->sum('amount') + (float) $expenses->filter(fn ($expense) => $expense->funding_type !== 'capital')->sum('amount');
        $cashAccountExpenses = (float) $legacyExpenses->sum('amount') + (float) $expenses
            ->filter(fn ($expense) => $expense->funding_type !== 'capital' && ($expense->payment_channel ?? 'cash') === 'cash')->sum('amount');
        $bankExpenses = (float) $expenses
            ->filter(fn ($expense) => $expense->funding_type !== 'capital' && $expense->payment_channel === 'bank')->sum('amount');
        $capitalBySource = $expenses->where('funding_type', 'capital')->groupBy(fn ($expense) => trim((string) $expense->source_name))
            ->map(fn ($rows) => (float) $rows->sum('amount'));
        $capitalReturned = (float) $capitalBySource->sum();
        $revenue = (float) $sales->sum('amount');
        $profit = $revenue - $businessExpenses - $capitalReturned;
        $cashReceived = (float) $sales->where('method', 'cash')->sum('amount');
        $bankReceived = (float) $sales->whereIn('method', ['transfer', 'qris'])->sum('amount');
        $depositsReceived = (float) $sales->where('is_deposit', true)->sum('amount');
        $tenantId = app()->bound('currentTenantId') ? (int) app('currentTenantId') : null;
        $rates = FinanceSourceRate::query()->when($tenantId, fn ($query) => $query->where('tenant_id', $tenantId))->get()->keyBy('name');
        $allCapitalNames = FinanceExpense::query()
            ->when($tenantId, fn ($query) => $query->where('tenant_id', $tenantId))
            ->where('funding_type', 'capital')
            ->whereNotNull('source_name')
            ->distinct()
            ->pluck('source_name');
        $sourceNames = $rates->keys()->concat($allCapitalNames)->unique()->values();
        $capitalSources = $sourceNames->map(function ($name) use ($capitalBySource, $rates, $profit) {
            $amount = (float) ($capitalBySource->get($name) ?? 0);
            $percentage = (float) ($rates->get($name)?->profit_percentage ?? 0);
            return [
                'name' => $name,
                'capital_expenses' => $amount,
                'profit_percentage' => $percentage,
                'capital_return' => $amount,
                'profit_share' => $profit * $percentage / 100,
            ];
        });

        $expenseRows = $legacyExpenses->map(fn ($expense) => [
            'id' => $expense->id,
            'editable' => true,
            'kind' => 'legacy',
            'funding_type' => 'cash',
            'payment_channel' => 'cash',
            'source_name' => null,
            'date' => $expense->expense_date->toDateString(),
            'category' => $expense->category->label(),
            'note' => $expense->note,
            'amount' => (float) $expense->amount,
            'source' => 'Pengeluaran lama · kas',
            'capital_return' => false,
        ])->concat($expenses->map(fn ($expense) => [
            'id' => $expense->id,
            'editable' => true,
            'kind' => 'finance',
            'funding_type' => $expense->funding_type,
            'payment_channel' => $expense->payment_channel ?? 'cash',
            'source_name' => $expense->source_name,
            'date' => $expense->expense_date->toDateString(),
            'category' => $expense->category->label(),
            'note' => $expense->note,
            'amount' => (float) $expense->amount,
            'source' => $expense->funding_type === 'capital'
                ? ('Modal · '.($expense->source_name ?: 'nama belum diisi'))
                : 'Kas penjualan / DP · '.(($expense->payment_channel ?? 'cash') === 'bank' ? 'Bank' : 'Tunai'),
            'capital_return' => $expense->funding_type === 'capital',
        ]))->sortBy('date')->values();

        return [
            'period' => ['from' => $from, 'to' => $to],
            'paid_sales' => $revenue,
            'paid_order_count' => $sales->pluck('invoice_no')->unique()->count(),
            'cash_expenses' => $businessExpenses,
            'cash_received' => $cashReceived,
            'bank_received' => $bankReceived,
            'dp_received' => $depositsReceived,
            'cash_account_expenses' => $cashAccountExpenses,
            'sales_balance_after_cash_spending' => $revenue - $cashAccountExpenses,
            'bank_expenses' => $bankExpenses,
            'cash_balance' => $cashReceived - $cashAccountExpenses,
            'bank_balance' => $bankReceived - $bankExpenses,
            'capital_return' => $capitalReturned,
            'profit' => $profit,
            'expenses' => $expenseRows,
            'capital_sources' => $capitalSources,
        ];
    }
}
