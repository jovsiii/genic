<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Your GENIC order has been submitted.">
    <title>Order received — GENIC</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/storefront.css').'?v='.filemtime(public_path('css/storefront.css')) }}">
</head>
<body>
    <header class="site-header cart-header">
        <a class="wordmark" href="{{ route('home') }}" aria-label="GENIC home">genic<span>®</span></a>
        <a class="cart-header-link" href="{{ route('home') }}#collection">SHOP THE COLLECTION <span aria-hidden="true">↗</span></a>
    </header>

    <main class="order-complete-page">
        <div class="order-complete-mark" aria-hidden="true">✳</div>
        <div class="eyebrow"><span class="dot"></span> ORDER RECEIVED</div>
        <h1>Thanks, {{ $order['customer_name'] }}<span>.</span></h1>
        <p>Your order request has been sent to GENIC. The seller will confirm availability and contact you privately with GCash payment details and delivery arrangements. Please wait for their confirmation before paying.</p>
        <div class="order-complete-summary">
            <div><span class="seller-field-label">ORDER REFERENCE</span><strong>{{ $orderId }}</strong></div>
            <div><span class="seller-field-label">ORDER TOTAL</span><strong>₱{{ number_format(($order['total_cents'] ?? 0) / 100, 2) }}</strong></div>
            <div><span class="seller-field-label">PAYMENT METHOD</span><strong>GCash transfer (manual)</strong></div>
            <div><span class="seller-field-label">ITEMS</span>
                <ul>
                    @foreach ($order['items'] as $item)
                    <li>{{ $item['name'] }}@if (is_string($item['size'] ?? null)) — {{ $item['size'] }}@endif × {{ $item['quantity'] }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
        <a class="button button-dark" href="{{ route('home') }}#collection">BACK TO THE COLLECTION <span aria-hidden="true">↗</span></a>
    </main>
</body>
</html>
