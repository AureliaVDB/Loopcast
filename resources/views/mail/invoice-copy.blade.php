Hello{{ $name ? ' '.$name : '' }},

As you asked, here is a copy of invoice {{ $invoice->number }} of {{ $invoice->issued_on->format('d/m/Y') }} ({{ $total }}). The PDF is attached.

Your invoices are also in your account: {{ $accountUrl }}

Reply to this mail if something on the invoice is not right.

LoopCasts BV
