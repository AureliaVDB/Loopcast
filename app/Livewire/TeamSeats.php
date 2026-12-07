<?php

namespace App\Livewire;

use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use App\Models\User;
use App\Services\Subscriptions\SeatManager;
use DomainException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The team owner manages the seats of their licence themselves (was: mail the names to Lotte,
 * who kept them in Excel cell comments). Same rules as the staff panel: SeatManager.
 */
class TeamSeats extends Component
{
    #[Locked]
    public int $subscriptionId;

    public string $email = '';

    public string $name = '';

    public string $message = '';

    public function mount(Subscription $licence): void
    {
        $this->subscriptionId = $licence->id;
        $this->licence();   // refuses a licence that is not the user's own
    }

    public function add(SeatManager $seats): void
    {
        $this->validate(['email' => ['required', 'email:rfc', 'max:255'], 'name' => ['nullable', 'string', 'max:255']]);

        try {
            $seats->add($this->licence(), $this->email, trim($this->name) === '' ? null : $this->name);
            $this->message = "Seat added for {$this->email}. They can log in with \"Forgot password\" to choose a password.";
            $this->reset('email', 'name');
        } catch (DomainException $e) {
            $this->message = $e->getMessage();
        }
    }

    public function remove(int $seatId, SeatManager $seats): void
    {
        $seat = SubscriptionSeat::where('subscription_id', $this->licence()->id)->whereNull('removed_on')->findOrFail($seatId);
        $seats->remove($seat);
        $this->message = "Seat of {$seat->email} removed.";
    }

    public function render(): View
    {
        $licence = $this->licence();

        return view('livewire.team-seats', [
            'licence' => $licence,
            'seats' => $licence->seatAssignments()->whereNull('removed_on')->orderBy('added_on')->get(),
        ]);
    }

    private function licence(): Subscription
    {
        $user = auth()->user();

        $licence = Subscription::with('customer')->findOrFail($this->subscriptionId);
        abort_unless($user instanceof User && $licence->customer->user_id === $user->id, 403);

        return $licence;
    }
}
