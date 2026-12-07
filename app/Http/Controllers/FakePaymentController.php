<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Orders\FulfilOrder;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * PAYMENT_DRIVER=fake: the demo stand-in for Mollie's payment page. All routes are signed
 * links, so nobody can pay or look at an order by guessing its number. With another
 * payment driver these routes do not exist (404).
 */
class FakePaymentController extends Controller
{
    public function show(Order $order): View|RedirectResponse
    {
        $this->onlyWithFakeDriver();

        if ($order->status === OrderStatus::Paid) {
            return redirect($this->doneUrl($order));
        }

        $order->load(['product', 'course', 'customer']);

        return view('checkout.pay', ['order' => $order]);
    }

    public function pay(Order $order, FulfilOrder $fulfil): RedirectResponse
    {
        $this->onlyWithFakeDriver();

        try {
            $fulfil->markPaid($order, 'fake_'.Str::lower(Str::random(16)));
        } catch (DomainException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect($this->doneUrl($order));
    }

    public function done(Order $order): View
    {
        $order->load(['product', 'course', 'customer', 'invoices']);

        return view('checkout.done', ['order' => $order]);
    }

    private function doneUrl(Order $order): string
    {
        return URL::temporarySignedRoute('checkout.done', now()->addDay(), ['order' => $order]);
    }

    private function onlyWithFakeDriver(): void
    {
        abort_unless(config('loopcast.payment_driver') === 'fake', 404);
    }
}
