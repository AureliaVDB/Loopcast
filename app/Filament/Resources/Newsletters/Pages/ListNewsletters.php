<?php

namespace App\Filament\Resources\Newsletters\Pages;

use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Models\Newsletter;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\Newsletter\NewsletterFlow;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListNewsletters extends ListRecords
{
    protected static string $resource = NewsletterResource::class;

    public function getSubheading(): string
    {
        $count = fn (string $status) => Subscriber::where('status', $status)->whereNotNull('email')->count();

        return "On the list: {$count(Subscriber::SUBSCRIBED)} subscribed, {$count(Subscriber::PENDING)} waiting for a confirm click.";
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New newsletter'),
            Action::make('reconfirm')->label('Confirm mail to the old list')
                ->icon(Heroicon::OutlinedEnvelopeOpen)->color('gray')
                ->visible(fn () => Subscriber::where('status', Subscriber::PENDING)->where('source', Subscriber::FROM_IMPORT_RECONFIRM)
                    ->whereNull('confirm_sent_at')->whereNotNull('email')->exists())
                ->authorize(fn () => auth()->user()?->can('send', Newsletter::class) ?? false)
                ->requiresConfirmation()
                ->modalDescription('The old list has addresses without a record of consent. They get one mail with a confirm link; without a click within 30 days the address is deleted. This makes a draft with a ready text: read it, send yourself a test, then approve it.')
                ->modalSubmitActionLabel('Make the draft')
                ->action(function () {
                    $user = auth()->user();
                    abort_unless($user instanceof User, 403);
                    $newsletter = app(NewsletterFlow::class)->prepareReconfirm($user);
                    $this->redirect(NewsletterResource::getUrl('view', ['record' => $newsletter]));
                }),
        ];
    }
}
