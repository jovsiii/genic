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
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v={{ filemtime(public_path('favicon.png')) }}">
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
                    <button class="seller-stat seller-stat-link" type="button" aria-haspopup="dialog" aria-controls="accepted-history-dialog" data-order-history-dialog="accepted-history-dialog" aria-label="View accepted order history, {{ count($acceptedOrders) }} {{ count($acceptedOrders) === 1 ? 'order' : 'orders' }}">
                        <span>Accepted</span><strong>{{ $statusCounts->get('accepted', 0) }}</strong><small>CONFIRMED</small>
                    </button>
                    <button class="seller-stat seller-stat-link" type="button" aria-haspopup="dialog" aria-controls="rejected-history-dialog" data-order-history-dialog="rejected-history-dialog" aria-label="View rejected order history, {{ count($rejectedOrders) }} {{ count($rejectedOrders) === 1 ? 'order' : 'orders' }}">
                        <span>Rejected</span><strong>{{ $statusCounts->get('rejected', 0) }}</strong><small>NOT ACCEPTED</small>
                    </button>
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
                        @include('seller.partials.order-card', ['orderId' => $id, 'order' => $order, 'showActions' => true])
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

                <dialog class="seller-history-dialog" id="accepted-history-dialog" aria-labelledby="accepted-history-heading">
                    <header class="seller-history-dialog-header">
                        <div><span class="eyebrow">ORDER HISTORY</span><h2 id="accepted-history-heading">Accepted history</h2></div>
                        <form method="dialog"><button class="seller-history-dialog-close" type="submit" aria-label="Close accepted order history">&times;</button></form>
                    </header>
                    <div class="seller-history-list">
                        @forelse ($acceptedOrders as $id => $order)
                            @include('seller.partials.order-card', ['orderId' => $id, 'order' => $order, 'showActions' => false])
                        @empty
                            <p class="seller-history-empty">No accepted orders yet.</p>
                        @endforelse
                    </div>
                </dialog>

                <dialog class="seller-history-dialog" id="rejected-history-dialog" aria-labelledby="rejected-history-heading">
                    <header class="seller-history-dialog-header">
                        <div><span class="eyebrow">ORDER HISTORY</span><h2 id="rejected-history-heading">Rejected history</h2></div>
                        <form method="dialog"><button class="seller-history-dialog-close" type="submit" aria-label="Close rejected order history">&times;</button></form>
                    </header>
                    <div class="seller-history-list">
                        @forelse ($rejectedOrders as $id => $order)
                            @include('seller.partials.order-card', ['orderId' => $id, 'order' => $order, 'showActions' => false])
                        @empty
                            <p class="seller-history-empty">No rejected orders yet.</p>
                        @endforelse
                    </div>
                </dialog>
                <footer class="seller-footer"><span>© {{ date('Y') }} GENIC. ALL GOOD THINGS.</span><span>GOOD CLOTHES. GOOD ENERGY. ✳</span></footer>
            </main>
        </div>
    </div>
</body>
</html>
