<?php

namespace App\Mcp\Tools;

use App\Enums\AssistantActionType;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Ask to mail a copy of an invoice (PDF) to the customer again. It always goes to the address on file; you cannot choose another address. Nothing is sent until a staff member approves it in the panel: give them the link from the answer.')]
class ResendInvoice extends ActionTool
{
    protected string $name = 'resend_invoice';

    protected function type(): AssistantActionType
    {
        return AssistantActionType::ResendInvoice;
    }

    protected function answer(Request $request, User $user): Response
    {
        $input = $request->validate(['invoice_number' => ['required', 'string', 'max:20'], ...self::reasonRule()]);
        $invoice = Invoice::where('number', trim($input['invoice_number']))->first();
        if ($invoice === null) {
            return Response::error("No invoice {$input['invoice_number']}. Use customer_overview to see the customer's invoice numbers.");
        }

        return $this->propose($user, $invoice, [], $input['reason']);
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'invoice_number' => $schema->string()->description('The invoice number, such as 2026-0042 or M26-03-017.')->max(20)->required(),
            ...$this->reasonSchema($schema),
        ];
    }
}
