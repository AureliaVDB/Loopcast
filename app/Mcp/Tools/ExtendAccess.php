<?php

namespace App\Mcp\Tools;

use App\Enums\AssistantActionType;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Assistant\AssistantActions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Ask to give a customer a few extra days of access as a goodwill gesture (1 to 14 days, at most once a month per plan; not for cancelled, unpaid or monthly plans). Nothing changes until a staff member approves it in the panel: give them the link from the answer. Get the plan id from customer_overview.')]
class ExtendAccess extends ActionTool
{
    protected string $name = 'extend_access';

    protected function type(): AssistantActionType
    {
        return AssistantActionType::ExtendAccess;
    }

    protected function answer(Request $request, User $user): Response
    {
        $input = $request->validate([
            'plan_id' => ['required', 'integer', 'min:1'],
            'days' => ['required', 'integer', 'min:1', 'max:'.AssistantActions::MAX_EXTRA_DAYS],
            ...self::reasonRule(),
        ]);
        $plan = Subscription::with('product:id,name')->find((int) $input['plan_id']);
        if ($plan === null) {
            return Response::error("No plan with id {$input['plan_id']}. Use customer_overview to see the plan ids.");
        }

        return $this->propose($user, $plan, ['days' => (int) $input['days']], $input['reason']);
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'plan_id' => $schema->integer()->description('The plan id from customer_overview.')->min(1)->required(),
            'days' => $schema->integer()->description('Extra days, 1 to '.AssistantActions::MAX_EXTRA_DAYS.'.')->min(1)->max(AssistantActions::MAX_EXTRA_DAYS)->required(),
            ...$this->reasonSchema($schema),
        ];
    }
}
