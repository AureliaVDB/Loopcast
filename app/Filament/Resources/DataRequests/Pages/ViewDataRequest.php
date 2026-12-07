<?php

namespace App\Filament\Resources\DataRequests\Pages;

use App\Enums\DataRequestStatus;
use App\Enums\InvoiceStatus;
use App\Filament\Resources\DataRequests\DataRequestResource;
use App\Mail\DataRequestHandled;
use App\Models\DataRequest;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Privacy\Anonymiser;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class ViewDataRequest extends ViewRecord
{
    protected static string $resource = DataRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('erase')->label('Anonymise now')
                ->icon(Heroicon::OutlinedTrash)->color('danger')
                ->authorize(fn (DataRequest $record) => self::staff()?->can('erase', $record) ?? false)
                ->requiresConfirmation()
                ->modalHeading('Erase this customer\'s personal data?')
                ->modalDescription(fn (DataRequest $record) => $this->eraseWarning($record))
                ->schema([Textarea::make('note')->label('Note for the register (optional)')->maxLength(500)])
                ->action(function (DataRequest $record, array $data, Action $action) {
                    try {
                        app(Anonymiser::class)->erase($record, self::staff() ?? abort(403), $data['note'] ?? null);
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title('Nothing erased')->body($e->getMessage())->send();
                        $action->halt();

                        return;
                    }
                    Notification::make()->success()->title('Personal data erased')->send();
                }),

            Action::make('reject')->label('Reject')
                ->icon(Heroicon::OutlinedXMark)->color('gray')
                ->authorize(fn (DataRequest $record) => self::staff()?->can('reject', $record) ?? false)
                ->schema([Textarea::make('outcome')->label('Why (the customer is told this)')->required()->maxLength(1000)])
                ->action(function (DataRequest $record, array $data) {
                    $record->update([
                        'status' => DataRequestStatus::Rejected, 'handled_by' => self::staff()?->id,
                        'handled_at' => now(), 'outcome' => $data['outcome'],
                    ]);
                    if ($record->user !== null) {
                        Mail::to($record->user->email)->send(new DataRequestHandled($record));
                    }
                    Notification::make()->success()->title('Request rejected')->send();
                }),
        ];
    }

    private function eraseWarning(DataRequest $record): string
    {
        $customer = $record->user?->customer;
        $open = $customer ? Invoice::where('customer_id', $customer->id)->where('status', InvoiceStatus::Open)->count() : 0;

        return 'The login, name, e-mail, address, VAT number, team seats and viewing history are erased, '
            .'active plans stop, and old values are scrubbed from the audit log. This cannot be undone. '
            .'Invoices and payments are kept for 7 years.'
            .($open > 0 ? " Warning: this customer has {$open} unpaid invoice(s); settle or credit them first." : '');
    }

    private static function staff(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
