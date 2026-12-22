<article class="seller-order">
    <div class="seller-order-heading">
        <div><span class="seller-field-label">ORDER</span><h3>{{ $orderId }}</h3></div>
        <span class="seller-status seller-status-{{ $order['status'] }}"><span aria-hidden="true">●</span> {{ ucfirst($order['status']) }}</span>
    </div>
    <div class="seller-order-details">
        <div>
            <span class="seller-field-label">CUSTOMER</span>
            <p>{{ $order['customer_name'] }}</p>
            @if (is_string($order['customer_email'] ?? null))
                <p><a href="mailto:{{ $order['customer_email'] }}">{{ $order['customer_email'] }}</a></p>
            @endif
            @if (is_string($order['customer_phone'] ?? null))
                <p><a href="tel:{{ $order['customer_phone'] }}">{{ $order['customer_phone'] }}</a></p>
            @endif
            @if (is_string($order['delivery_address'] ?? null))
                <p>{{ $order['delivery_address'] }}</p>
            @endif
        </div>
        <div><span class="seller-field-label">ITEMS</span>
            <ul>
                @foreach ($order['items'] as $item)
                    <li>
                        {{ $item['name'] }}@if (is_string($item['size'] ?? null)) — {{ $item['size'] }}@endif &times; {{ $item['quantity'] }}
                        @if (is_int($item['unit_price_cents'] ?? null))
                            <span>&mdash; ₱{{ number_format($item['unit_price_cents'] / 100, 2) }} each</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if (is_int($order['total_cents'] ?? null))
                <p><strong>Total: ₱{{ number_format($order['total_cents'] / 100, 2) }}</strong></p>
            @endif
            @if (is_string($order['payment_method'] ?? null))
                <p>Payment method: {{ $order['payment_method'] === 'gcash' ? 'GCash' : ucfirst($order['payment_method']) }}</p>
            @endif
            @if (is_string($order['payment_status'] ?? null))
                <p>Payment: {{ ucfirst($order['payment_status']) }}</p>
            @endif
            @if (! $showActions && is_string($order['history_date'] ?? null))
                <p class="seller-history-date">Processed {{ $order['history_date'] }}</p>
            @endif
        </div>
    </div>
    @if ($showActions && $order['status'] === 'pending')
        <form method="POST" action="{{ route('seller.orders.update', $orderId) }}" class="seller-order-actions">
            @csrf
            <button class="seller-action-accept" type="submit" name="status" value="accepted">ACCEPT <span aria-hidden="true">↗</span></button>
            <button class="seller-action-reject" type="submit" name="status" value="rejected">REJECT</button>
        </form>
    @endif
</article>
