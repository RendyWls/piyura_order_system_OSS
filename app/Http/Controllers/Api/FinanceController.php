<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\FinanceExpense;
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
        ]);
        if ($data['funding_type'] === 'cash') {
            $data['source_name'] = null;
        }
        $expense = FinanceExpense::create($data + ['tenant_id' => $request->user()->tenant_id, 'user_id' => $request->user()->id]);
        return response()->json($expense, 201);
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
        ]);
        $fundingType = $data['funding_type'] ?? $financeExpense->funding_type;
        $sourceName = $data['source_name'] ?? $financeExpense->source_name;
        if ($fundingType === 'capital' && ! trim((string) $sourceName)) {
            return response()->json(['message' => 'Isi nama sumber modal.'], 422);
        }
        $data['source_name'] = $fundingType === 'capital' ? trim((string) $sourceName) : null;
        $data['funding_type'] = $fundingType;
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
            ->whereNotIn('status', [OrderStatus::Draft, OrderStatus::Cancelled])
            ->where('grand_total', '>', 0)
            ->whereColumn('total_paid', '>=', 'grand_total')
            ->get();

        $sales = collect();
        foreach ($orders as $order) {
            $paid = 0.0;
            foreach ($order->payments as $payment) {
                $paid += (float) $payment->amount;
                if ($paid + 0.0001 >= (float) $order->grand_total) {
                    $paidAt = Carbon::parse($payment->paid_at)->toDateString();
                    if ($paidAt >= $from && $paidAt <= $to) {
                        $sales->push(['invoice_no' => $order->invoice_no, 'paid_at' => $paidAt, 'amount' => (float) $order->grand_total]);
                    }
                    break;
                }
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
        $cashExpenses = (float) $legacyExpenses->sum('amount') + (float) $expenses->filter(fn ($expense) => $expense->funding_type !== 'capital')->sum('amount');
        $capitalBySource = $expenses->where('funding_type', 'capital')->groupBy(fn ($expense) => trim((string) $expense->source_name))
            ->map(fn ($rows) => (float) $rows->sum('amount'));
        $capitalReturned = (float) $capitalBySource->sum();
        $revenue = (float) $sales->sum('amount');
        $profit = $revenue - $cashExpenses - $capitalReturned;
        $capitalSources = $capitalBySource->map(fn ($amount, $name) => [
            'name' => $name ?: 'Nama modal belum diisi',
            'capital_expenses' => $amount,
            'share_percent' => $capitalReturned > 0 ? $amount / $capitalReturned * 100 : 0,
            'capital_return' => $amount,
            'profit_share' => $capitalReturned > 0 ? $profit * $amount / $capitalReturned : 0,
        ])->values();

        $expenseRows = $legacyExpenses->map(fn ($expense) => [
            'id' => $expense->id,
            'editable' => true,
            'kind' => 'legacy',
            'funding_type' => 'cash',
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
            'source_name' => $expense->source_name,
            'date' => $expense->expense_date->toDateString(),
            'category' => $expense->category->label(),
            'note' => $expense->note,
            'amount' => (float) $expense->amount,
            'source' => $expense->funding_type === 'capital' ? ('Modal · '.($expense->source_name ?: 'nama belum diisi')) : 'Kas penjualan / DP',
            'capital_return' => $expense->funding_type === 'capital',
        ]))->sortBy('date')->values();

        return [
            'period' => ['from' => $from, 'to' => $to],
            'paid_sales' => $revenue,
            'paid_order_count' => $sales->count(),
            'cash_expenses' => $cashExpenses,
            'capital_return' => $capitalReturned,
            'profit' => $profit,
            'expenses' => $expenseRows,
            'capital_sources' => $capitalSources,
        ];
    }
}
