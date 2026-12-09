<?php

namespace App\Mcp\Tools;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Reports\RevenueReport;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Unpaid invoices: the total still to come in, and a list (oldest due date first) with invoice number, customer name, amount and days overdue. By default only overdue ones.')]
class OpenInvoices extends StaffTool
{
    protected string $name = 'open_invoices';

    protected function allowed(User $user): bool
    {
        return $user->can('viewAny', Invoice::class);
    }

    protected function answer(Request $request, User $user): Response
    {
        $input = $request->validate(['overdue_only' => ['sometimes', 'boolean'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:50']]);
        $overdueOnly = (bool) ($input['overdue_only'] ?? true);

        $invoices = Invoice::query()
            ->whereIn('status', [InvoiceStatus::Open, InvoiceStatus::PartiallyPaid])
            ->when($overdueOnly, fn ($q) => $q->where('due_on', '<', today()))
            ->orderBy('due_on')->limit((int) ($input['limit'] ?? 20))->get();

        $totals = RevenueReport::outstanding();

        return Response::json([
            // In euros, with the unit in the key: a bare 2494796 (cents) is easy for a model to misread.
            'totals' => [
                'open_invoices' => $totals['invoices'],
                'open_eur' => $totals['amount'] / 100,
                'overdue_invoices' => $totals['overdue_invoices'],
                'overdue_eur' => $totals['overdue_amount'] / 100,
            ],
            'listed' => $invoices->count(),
            'invoices' => $invoices->map(fn (Invoice $i) => [
                'number' => $i->number,
                'customer' => $i->billing_name,
                'company' => $i->billing_company,
                'customer_id' => $i->customer_id,
                'total_eur' => $i->total_cents / 100,
                'status' => $i->status->getLabel(),
                'due_on' => $i->due_on->toDateString(),
                'days_overdue' => $i->due_on->isPast() ? (int) $i->due_on->diffInDays(today()) : 0,
            ])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'overdue_only' => $schema->boolean()->description('true (default): only invoices past their due date.'),
            'limit' => $schema->integer()->description('How many to list, 1 to 50 (default 20).')->min(1)->max(50),
        ];
    }
}
