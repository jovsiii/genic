@php
    $statusCounts = collect($orders)->countBy('status');
    $pendingCount = $statusCounts->get('pending', 0);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Seller dashboard — GENIC</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/storefront.css').'?v='.filemtime(public_path('css/storefront.css')) }}">
    <script src="{{ asset('js/seller-orders.js').'?v='.filemtime(public_path('js/seller-orders.js')) }}" defer></script>
</head>
<body class="seller-dashboard" data-orders-revision="{{ $ordersRevision }}" data-orders-revision-url="{{ route('seller.orders.revision') }}">
    <div class="seller-shell">
        <aside class="seller-sidebar">
            <a class="wordmark" href="{{ route('home') }}" aria-label="GENIC home">genic<span>®</span></a>
            <div class="seller-sidebar-label">SELLER SPACE <span>✳</span></div>
            <nav aria-label="Seller navigation" class="seller-nav">
                <a class="seller-nav-current" href="{{ route('seller.orders.index') }}" aria-current="page"><span aria-hidden="true">▦</span> Orders <span>↗</span></a>
                <a href="{{ route('seller.items.index') }}"><span aria-hidden="true">＋</span> Items</a>
                <a href="{{ route('home') }}#collection"><span aria-hidden="true">↗</span> View storefront</a>
            </nav>
            <div class="seller-sidebar-footer">
                <span>THE GENIC WAY</span>
                <p>Good clothes.<br><em>Good energy.</em></p>
            </div>
        </aside>

        <div class="seller-main">
            <header class="seller-topbar">
                <div><span class="seller-topbar-label">SELLER SPACE</span><span class="seller-topbar-divider">/</span> ORDERS</div>
                <div class="seller-topbar-account">
                    <span>{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit">LOG OUT <span aria-hidden="true">↗</span></button>
                    </form>
                </div>
            </header>

            <main class="seller-content">
                <div class="seller-page-heading">
                    <div>
                        <div class="eyebrow"><span class="dot"></span> YOUR STORE AT A GLANCE</div>
                        <h1>Order <em>dashboard.</em></h1>
                        <p>Keep track of your orders and respond to new requests.</p>
                    </div>
                    <a class="seller-store-link" href="{{ route('home') }}">VIEW STOREFRONT <span aria-hidden="true">↗</span></a>
                </div>

                @if (session('success'))
                    <p class="seller-notice seller-notice-success" role="status">{{ session('success') }}</p>
                @endif
                @if (session('error'))
                    <p class="seller-notice seller-notice-error" role="alert">{{ session('error') }}</p>
                @endif

                @if ($pendingCount > 0)
                    <div class="seller-pending-orders-notice" role="status" aria-live="polite">
                        <span class="seller-pending-orders-icon" aria-hidden="true">!</span>
                        <p>You have {{ $pendingCount }} {{ $pendingCount === 1 ? 'order' : 'orders' }} waiting for your response.</p>
                        <a href="#seller-orders-heading">REVIEW ORDERS <span aria-hidden="true">↗</span></a>
                    </div>
                @endif

                <section class="seller-stats" aria-label="Order summary">
                    <div class="seller-stat seller-stat-featured"><span>Total orders</span><strong>{{ count($orders) }}</strong><small>ALL ORDERS</small></div>
                    <div class="seller-stat"><span>Pending</span><strong>{{ $statusCounts->get('pending', 0) }}</strong><small>AWAITING RESPONSE</small></div>
                    <div class="seller-stat"><span>Accepted</span><strong>{{ $statusCounts->get('accepted', 0) }}</strong><small>CONFIRMED</small></div>
                    <div class="seller-stat"><span>Rejected</span><strong>{{ $statusCounts->get('rejected', 0) }}</strong><small>NOT ACCEPTED</small></div>
                </section>

                <section class="seller-orders" aria-labelledby="seller-orders-heading">
                    <div class="seller-section-heading">
                        <div><div class="eyebrow"><span class="dot"></span> THE ORDER DESK</div><h2 id="seller-orders-heading">Your orders<span>.</span></h2></div>
                        <div class="seller-order-live-meta">
                            <span class="seller-order-count">{{ count($pendingOrders) }} {{ count($pendingOrders) === 1 ? 'ORDER' : 'ORDERS' }}</span>
                            <span id="orders-live-update-status" role="status" aria-live="polite">Live updates active</span>
                        </div>
                    </div>

                    @forelse ($pendingOrders as $id => $order)
                        <article class="seller-order">
                            <div class="seller-order-heading">
                                <div><span class="seller-field-label">ORDER</span><h3>{{ $id }}</h3></div>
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
                                </div>
                            </div>
                            @if ($order['status'] === 'pending')
                                <form method="POST" action="{{ route('seller.orders.update', $id) }}" class="seller-order-actions">
                                    @csrf
                                    <button class="seller-action-accept" type="submit" name="status" value="accepted">ACCEPT <span aria-hidden="true">↗</span></button>
                                    <button class="seller-action-reject" type="submit" name="status" value="rejected">REJECT</button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <div class="seller-empty">
                            <div class="seller-empty-icon" aria-hidden="true">✳</div>
                            @if ($orders === [])
                                <h3>No orders yet.</h3>
                                <p>Orders will appear here when customers place them.</p>
                            @else
                                <h3>No pending orders.</h3>
                                <p>All current requests have been processed. New orders will appear here when customers place them.</p>
                            @endif
                        </div>
                    @endforelse
                </section>
                <footer class="seller-footer"><span>© {{ date('Y') }} GENIC. ALL GOOD THINGS.</span><span>GOOD CLOTHES. GOOD ENERGY. ✳</span></footer>
            </main>
        </div>
    </div>
</body>
</html>
