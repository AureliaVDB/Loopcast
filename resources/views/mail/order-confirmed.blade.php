<x-mail::message>
# Thank you{{ $order->customer->name ? ', '.$order->customer->name : '' }}

Your payment for **{{ $order->product->name }}{{ $order->course ? ': '.$order->course->title : '' }}** is confirmed. Your access works right now.

@if ($setPasswordUrl)
First choose a password for your login ({{ $order->customer->email }}):

<x-mail::button :url="$setPasswordUrl">
Choose my password
</x-mail::button>

This link works for 60 minutes. After that, use "Forgot password" on the login page.
@else
<x-mail::button :url="$accountUrl">
Start watching
</x-mail::button>
@endif

@if ($invoice)
Your invoice {{ $invoice->number }} is attached. You can download it again from your account at any time.
@else
Your invoice follows in a separate mail.
@endif

Questions? Just reply to this mail.

The LoopCasts team
</x-mail::message>
