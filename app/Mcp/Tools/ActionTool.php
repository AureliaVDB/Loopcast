<?php

namespace App\Mcp\Tools;

use App\Enums\AssistantActionType;
use App\Filament\Resources\AssistantActions\AssistantActionResource;
use App\Models\User;
use App\Services\Assistant\AssistantActions;
use DomainException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Laravel\Mcp\Response;

/**
 * A tool that asks for an action instead of reading data. It never does the action: it writes a request
 * that a staff member approves in the panel, and gives back the link to it.
 */
abstract class ActionTool extends StaffTool
{
    abstract protected function type(): AssistantActionType;

    protected function allowed(User $user): bool
    {
        return $this->type()->allows($user);
    }

    /** @param array<string, mixed> $params */
    protected function propose(User $user, Model $target, array $params, string $reason): Response
    {
        $actions = app(AssistantActions::class);

        try {
            $action = $actions->propose($user, $this->type(), $target, $params, $reason);
        } catch (DomainException $e) {
            return Response::error($e->getMessage());
        }

        return Response::json([
            'request_id' => $action->id,
            'status' => 'waiting for approval: nothing has happened yet',
            'what' => $actions->summary($action),
            'approve_here' => AssistantActionResource::getUrl('view', ['record' => $action], panel: 'admin'),
            'valid_until' => $action->expires_at->format('d/m/Y H:i'),
        ]);
    }

    /** @return array<string, mixed> */
    protected function reasonSchema(JsonSchema $schema): array
    {
        return [
            'reason' => $schema->string()->description('One sentence for the person who approves: why this is needed (e.g. "customer asked for a copy for their accountant").')->min(5)->max(300)->required(),
        ];
    }

    /** @return array<string, list<string>> */
    protected static function reasonRule(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:300']];
    }
}
