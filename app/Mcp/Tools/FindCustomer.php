<?php

namespace App\Mcp\Tools;

use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Find customers by (part of) their name, company, e-mail address or an invoice number. Returns at most 10 matches with their id, name, company, masked e-mail and current plan. Use customer_overview with the id for invoices and payments.')]
class FindCustomer extends StaffTool
{
    protected string $name = 'find_customer';

    protected function allowed(User $user): bool
    {
        return $user->can('viewAny', Customer::class);
    }

    protected function answer(Request $request, User $user): Response
    {
        $query = trim((string) $request->validate(['query' => ['required', 'string', 'min:2', 'max:100']])['query']);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $query).'%';

        $customers = Customer::query()
            ->with(['subscriptions' => fn ($q) => $q->where('status', SubscriptionStatus::Active)->with('product:id,name')])
            ->where(fn (Builder $q) => $q
                ->where('name', 'ilike', $like)
                ->orWhere('company', 'ilike', $like)
                ->orWhere('email', 'ilike', $like)
                ->orWhereHas('invoices', fn (Builder $i) => $i->where('number', $query)))
            ->orderBy('name')->limit(10)->get();

        return Response::json([
            'matches' => $customers->count(),
            'customers' => $customers->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'company' => $c->company,
                'email' => self::maskEmail($c->email),
                'country' => $c->country_code,
                'active_plans' => $c->subscriptions->map(fn ($s) => ['product' => $s->product->name, 'ends_on' => $s->ends_on?->toDateString()])->all(),
            ])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('A name, company, part of an e-mail address, or an invoice number such as 2026-0042.')->min(2)->max(100)->required(),
        ];
    }
}
