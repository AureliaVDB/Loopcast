<?php

namespace App\Filament\Pages;

use App\Http\Middleware\StaffAssistantGuard;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Laravel\Sanctum\PersonalAccessToken;
use UnitEnum;

/**
 * Each staff member makes their own token for the AI assistant (/mcp/staff). The token only opens the
 * assistant (it reads, or asks for actions a person approves), ends after 90 days, and is shown once.
 * Nobody can make a token for someone else.
 */
class AssistantToken extends Page
{
    public const TOKEN_NAME = 'assistant';

    public const VALID_DAYS = 90;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'AI assistant';

    protected static ?string $title = 'AI assistant';

    protected string $view = 'filament.pages.assistant-token';

    /** The new token, kept only until the page is left: it is never stored in plain text. */
    public ?string $newToken = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isStaff() && $user->disabled_at === null;
    }

    /** @return Collection<int, PersonalAccessToken> */
    public function tokens(): Collection
    {
        return $this->user()->tokens()
            ->where('name', self::TOKEN_NAME)
            ->latest()
            ->get()
            ->filter(fn (PersonalAccessToken $token): bool => $token->can(StaffAssistantGuard::ABILITY))
            ->values();
    }

    public function revoke(int $id): void
    {
        $token = $this->user()->tokens()->where('name', self::TOKEN_NAME)->whereKey($id)->first();
        if ($token === null) {
            return;
        }

        $token->delete();
        $this->newToken = null;
        activity('assistant')->causedBy($this->user())->log('AI assistant token revoked');

        Notification::make()->title('Token revoked')->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'tokens' => $this->tokens(),
            'url' => url('/mcp/staff'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')->label('Make a new token')
                ->icon(Heroicon::OutlinedKey)
                ->requiresConfirmation()
                ->modalDescription('The token opens the assistant with your role\'s rights, for '.self::VALID_DAYS.' days. It is shown once: keep it in your AI client only, never in a mail, chat or file.')
                ->modalSubmitActionLabel('Make token')
                ->action(function (): void {
                    $token = $this->user()->createToken(self::TOKEN_NAME, [StaffAssistantGuard::ABILITY], now()->addDays(self::VALID_DAYS));
                    $this->newToken = $token->plainTextToken;
                    activity('assistant')->causedBy($this->user())->log('AI assistant token created');
                }),
        ];
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
