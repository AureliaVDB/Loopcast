<?php

namespace App\Mcp\Tools;

use App\Enums\AssistantActionType;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Ask to mail a customer a link to choose a new password (valid 60 minutes), to the address of their login. Nothing is sent until a staff member approves it in the panel: give them the link from the answer. Get the customer id from find_customer.')]
class SendPasswordLink extends ActionTool
{
    protected string $name = 'send_password_link';

    protected function type(): AssistantActionType
    {
        return AssistantActionType::SendPasswordLink;
    }

    protected function answer(Request $request, User $user): Response
    {
        $input = $request->validate(['customer_id' => ['required', 'integer', 'min:1'], ...self::reasonRule()]);
        $customer = Customer::with('user')->find((int) $input['customer_id']);
        if ($customer === null) {
            return Response::error("No customer with id {$input['customer_id']}. Use find_customer to look up the id.");
        }
        if ($customer->user === null) {
            return Response::error('This customer has no login yet: they get one when an order is paid.');
        }

        return $this->propose($user, $customer->user, [], $input['reason']);
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()->description('The customer id from find_customer.')->min(1)->required(),
            ...$this->reasonSchema($schema),
        ];
    }
}
