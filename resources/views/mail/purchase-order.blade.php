<x-mail::message>
Hello{{ $order->supplier->contact_name ? ' '.strtok($order->supplier->contact_name, ' ') : '' }},

Please find attached purchase order **{{ $order->number }}** from {{ $order->company->name }}.

@if ($note)
{{ $note }}

@endif
- Total: {{ \App\Support\Money::format($order->total, $order->currency) }}
@if ($order->expected_date)
- Required by: {{ $order->expected_date->format('j F Y') }}
@endif
- Deliver to: {{ $order->location->name }}{{ $order->location->address ? ', '.$order->location->address : '' }}

Please quote **{{ $order->number }}** on your delivery note and invoice, and reply to confirm the order.

Thank you,<br>
{{ $order->creator?->name ?? $order->company->name }}<br>
{{ $order->company->name }}
</x-mail::message>
