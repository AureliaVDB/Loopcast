@php
    use App\Enums\InvoiceStatus;
    use App\Enums\InvoiceType;
    use App\Enums\VatScheme;
    use App\Services\Invoicing\InvoicePdf;

    $isCredit = $invoice->type === InvoiceType::CreditNote;
    $rate = rtrim(rtrim($invoice->vat_rate, '0'), '.');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $isCredit ? 'Credit note' : 'Invoice' }} {{ $invoice->number }}</title>
    <style>
        @page { margin: 22mm 18mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #222; }
        h1 { font-size: 18pt; margin: 0 0 4mm; }
        table { width: 100%; border-collapse: collapse; }
        .top td { vertical-align: top; }
        .muted { color: #666; }
        .lines { margin-top: 12mm; }
        .lines th { text-align: left; border-bottom: 1px solid #222; padding: 2mm 0; }
        .lines td { padding: 2mm 0; border-bottom: 1px solid #ddd; }
        .num, .lines th.num { text-align: right; white-space: nowrap; }
        .totals { width: 45%; margin-left: 55%; margin-top: 4mm; }
        .totals td { padding: 1mm 0; }
        .total td { font-weight: bold; border-top: 1px solid #222; padding-top: 2mm; }
        .note { margin-top: 6mm; }
        .pay { margin-top: 10mm; padding: 4mm; border: 1px solid #ccc; }
        .ref { font-family: DejaVu Sans Mono, monospace; font-size: 12pt; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 8pt; color: #666; text-align: center; }
    </style>
</head>
<body>
<table class="top">
    <tr>
        <td>
            <strong>{{ $company['name'] }}</strong><br>
            {{ $company['street'] }}<br>
            {{ $company['city'] }}, {{ $company['country'] }}<br>
            VAT {{ $company['vat_number'] }}
        </td>
        <td style="text-align: right">
            <h1>{{ $isCredit ? 'Credit note' : 'Invoice' }}</h1>
            <strong>{{ $invoice->number }}</strong><br>
            Date: {{ $invoice->issued_on->format('d/m/Y') }}<br>
            @unless ($isCredit)
                Due: {{ $invoice->due_on->format('d/m/Y') }}
            @endunless
        </td>
    </tr>
</table>

<table class="top" style="margin-top: 10mm">
    <tr>
        <td>
            <span class="muted">Bill to</span><br>
            @if ($invoice->billing_company)<strong>{{ $invoice->billing_company }}</strong><br>@endif
            @if ($invoice->billing_name){{ $invoice->billing_name }}<br>@endif
            @if ($invoice->billing_address){{ $invoice->billing_address }}<br>@endif
            @if ($invoice->billing_country){{ $invoice->billing_country }}<br>@endif
            @if ($invoice->billing_vat_number)VAT {{ $invoice->billing_vat_number }}<br>@endif
        </td>
        <td style="text-align: right">
            @if ($invoice->po_number)<span class="muted">Your PO number</span><br>{{ $invoice->po_number }}@endif
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
    <tr><th>Description</th><th class="num">Amount excl. VAT</th></tr>
    </thead>
    <tbody>
    <tr><td>{{ $description }}</td><td class="num">{{ InvoicePdf::money($invoice->amount_excl_cents) }}</td></tr>
    </tbody>
</table>

<table class="totals">
    <tr><td>Total excl. VAT</td><td class="num">{{ InvoicePdf::money($invoice->amount_excl_cents) }}</td></tr>
    <tr><td>VAT {{ $rate }}%</td><td class="num">{{ InvoicePdf::money($invoice->vat_cents) }}</td></tr>
    <tr class="total"><td>Total</td><td class="num">{{ InvoicePdf::money($invoice->total_cents) }}</td></tr>
</table>

@if ($invoice->vat_scheme === VatScheme::ReverseCharge)
    <p class="note"><strong>VAT reverse charged</strong> (Article 196, Council Directive 2006/112/EC). The customer accounts for the VAT.</p>
@elseif ($invoice->vat_scheme === VatScheme::Export)
    <p class="note">No Belgian VAT: the customer is established outside the EU.</p>
@endif

@if ($isCredit)
    <p class="note">This credit note cancels invoice {{ $invoice->creditedInvoice?->number }} in full.</p>
@elseif ($invoice->status === InvoiceStatus::Paid)
    <div class="pay">Paid. Thank you.</div>
@else
    <div class="pay">
        Please pay <strong>{{ InvoicePdf::money($invoice->total_cents) }}</strong> before {{ $invoice->due_on->format('d/m/Y') }}
        to {{ $company['iban'] }} ({{ $company['bank'] }}), with this reference:<br>
        <span class="ref">{{ $invoice->payment_reference }}</span>
    </div>
@endif

<div class="footer">{{ $company['name'] }} · {{ $company['street'] }}, {{ $company['city'] }} · VAT {{ $company['vat_number'] }} · {{ $company['iban'] }}</div>
</body>
</html>
