<x-mail::message>
# New order received

Order **{{ $orderId }}** was placed on {{ $order['created_at'] }}.

## Customer

**Name:** {{ $order['customer_name'] }}  
**Email:** {{ $order['customer_email'] }}  
**Phone:** {{ $order['customer_phone'] }}  
**Delivery address:** {{ $order['delivery_address'] }}

## Items

@foreach ($order['items'] as $item)
- {{ $item['quantity'] }} × {{ $item['name'] }}@if (is_string($item['size'] ?? null)) ({{ $item['size'] }})@endif — ₱{{ number_format($item['line_total_cents'] / 100, 2) }}
@endforeach

Subtotal: ₱{{ number_format($order['subtotal_cents'] / 100, 2) }}  
Shipping: ₱{{ number_format($order['shipping_fee_cents'] / 100, 2) }}  
**Total: ₱{{ number_format($order['total_cents'] / 100, 2) }}**

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
