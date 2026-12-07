<?php

namespace App\Services\Support;

use App\Models\Ticket;

final readonly class TriageResult
{
    private function __construct(
        public string $outcome,   // created | threaded | duplicate | ignored
        public ?Ticket $ticket = null,
        public ?string $reason = null,
    ) {}

    public static function created(Ticket $ticket): self
    {
        return new self('created', $ticket);
    }

    public static function threaded(Ticket $ticket): self
    {
        return new self('threaded', $ticket);
    }

    public static function duplicate(Ticket $ticket): self
    {
        return new self('duplicate', $ticket);
    }

    public static function ignored(string $reason): self
    {
        return new self('ignored', reason: $reason);
    }

    /**
     * What n8n gets back: enough to log and branch on, no customer data.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'outcome' => $this->outcome,
            'ticket' => $this->ticket?->reference,
            'category' => $this->ticket?->category->value,
            'team' => $this->ticket?->team->value,
            'suspicious' => $this->ticket?->isSuspicious() ?? false,
            'risk_flags' => $this->ticket->risk_flags ?? [],
            'has_draft' => $this->ticket?->draft !== null,
            'reason' => $this->reason,
        ];
    }
}
