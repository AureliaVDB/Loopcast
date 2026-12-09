<?php

namespace App\Mcp\Tools;

use App\Models\Invoice;
use App\Models\User;
use App\Services\Reports\RevenueReport;
use App\Support\Quarter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Revenue for one quarter, the same figures as Finance > Revenue: per month (invoiced, credit notes, revenue excl. VAT, VAT, received), per VAT rule, what is outstanding today, the recurring revenue per month, and invoice numbers used twice or missing. Amounts are in cents.')]
class RevenueOverview extends StaffTool
{
    protected string $name = 'revenue_report';

    protected function allowed(User $user): bool
    {
        return $user->can('export', Invoice::class);   // finance and admin, like the Revenue page
    }

    protected function answer(Request $request, User $user): Response
    {
        try {
            $value = $request->get('quarter');
            $quarter = is_string($value) && $value !== '' ? Quarter::parse($value) : Quarter::current();
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }

        $report = new RevenueReport($quarter);

        return Response::json([
            'amounts_in' => 'euro cents: divide by 100 for euros',
            'quarter' => $quarter->label(),
            'finished' => ! $quarter->end()->isFuture(),
            'per_month' => $report->months(),
            'per_vat_rule' => $report->byVatRule(),
            'outstanding_today' => RevenueReport::outstanding(),
            'recurring_per_month' => RevenueReport::recurring(),
            'number_checks' => $report->numberChecks(),
        ]);
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'quarter' => $schema->string()->description('A quarter such as 2026-Q4. Default: the current quarter.')->pattern('^\d{4}-[Qq][1-4]$'),
        ];
    }
}
