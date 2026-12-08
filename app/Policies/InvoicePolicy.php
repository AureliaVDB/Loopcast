<?php

namespace App\Policies;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Invoices are never typed in or edited: an issued invoice never changes.
 * The platform issues them (App\Services\Invoicing\InvoiceIssuer); a person with
 * invoices.manage may ask it to issue one for an order, or to cancel one with a credit note.
 */
class InvoicePolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'invoices';
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $record): bool
    {
        return false;
    }

    /** Issue the invoice of an order made on the platform (old-sheet orders were invoiced back then). */
    public function issueFor(User $user, Order $order): bool
    {
        return $this->canManage($user) && $order->legacy_ref === null && ! $order->invoices()->exists();
    }

    /** The revenue page and the accountant export: totals and every invoice of a quarter, so finance and admin only. */
    public function export(User $user): bool
    {
        return $this->canManage($user);
    }

    public function credit(User $user, Invoice $invoice): bool
    {
        return $this->canManage($user) && $invoice->type === InvoiceType::Invoice && $invoice->status !== InvoiceStatus::Credited;
    }
}
