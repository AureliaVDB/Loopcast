<?php

namespace App\Mcp\Tools;

use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * A tool of the staff AI assistant: it reads data, or (ActionTool) asks for an action a person approves. Each tool says which staff role may use it: a tool the
 * person may not use is not even listed, so the AI never sees it. The same check runs again on every call.
 */
abstract class StaffTool extends Tool
{
    abstract protected function allowed(User $user): bool;

    abstract protected function answer(Request $request, User $user): Response;

    public function shouldRegister(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $this->allowed($user);
    }

    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $this->allowed($user)) {
            return Response::error('Your role does not give access to this information.');
        }

        return $this->answer($request, $user);
    }

    /** "jos.peeters@example.org" becomes "j***@example.org": enough to tell two people apart, not enough to mail them. */
    protected static function maskEmail(?string $email): ?string
    {
        if ($email === null || ! str_contains($email, '@')) {
            return null;
        }
        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
