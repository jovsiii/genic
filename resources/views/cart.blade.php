<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Review your GENIC shopping cart.">
    <title>Your cart — GENIC</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v={{ filemtime(public_path('favicon.png')) }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/storefront.css').'?v='.filemtime(public_path('css/storefront.css')) }}">
</head>
<body>
    <header class="site-header cart-header">
        <a class="wordmark" href="{{ route('home') }}" aria-label="GENIC home">genic<span>®</span></a>
        <a class="cart-header-link" href="{{ route('home') }}#collection">CONTINUE SHOPPING <span aria-hidden="true">↗</span></a>
    </header>

    <main class="cart-page">
        <div class="eyebrow"><span class="dot"></span> YOUR PICKS</div>
        <h1>Your <em>cart.</em></h1>

        @if (session('success'))
            <p class="seller-notice seller-notice-success" role="status">{{ session('success') }}</p>
        @endif
        @if (session('error'))
            <p class="seller-notice seller-notice-error" role="alert">{{ session('error') }}</p>
        @endif
        @if ($errors->any())
            <p class="seller-notice seller-notice-error" role="alert">{{ $errors->first() }}</p>
        @endif

        @if ($items !== [])
            <div class="cart-layout">
                <section class="cart-items" aria-label="Cart items">
                    @foreach ($items as $item)
                        <article class="cart-item">
                            <div class="cart-item-image">
                                @if ($item['image_url'])
                                    <img src="{{ $item['image_url'] }}" alt="{{ $item['name'] }}" loading="lazy" referrerpolicy="no-referrer">
                                @else
                                    <span>IMAGE COMING SOON</span>
                                @endif
                            </div>
                            <div class="cart-item-content">
                                <span class="seller-field-label">{{ strtoupper(str_replace('-', ' ', $item['category'])) }}</span>
                                <h2>{{ $item['name'] }}</h2>
                                @if ($item['size'] !== null)
                                    <p class="cart-item-size">Size: {{ $item['size'] }}</p>
                                @endif
                                <p class="cart-item-unit">₱{{ number_format($item['unit_price_cents'] / 100, 2) }} each</p>
                                @if ($item['stock_issue'])
                                    <p class="cart-stock-warning" role="alert">Only {{ $item['stock_quantity'] }} available for this size. Reduce the quantity or remove this item.</p>
                                @endif
                                <div class="cart-item-actions">
                                    <form method="POST" action="{{ route('cart.items.update', $item['cart_key']) }}" class="cart-quantity-form">
                                        @csrf
                                        @method('PATCH')
                                        <label for="quantity-{{ $loop->index }}">QTY</label>
                                        <input id="quantity-{{ $loop->index }}" name="quantity" type="number" min="1" max="99" value="{{ $item['quantity'] }}" required>
                                        <button type="submit">UPDATE</button>
                                    </form>
                                    <form method="POST" action="{{ route('cart.items.destroy', $item['cart_key']) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="cart-remove-button" type="submit">REMOVE</button>
                                    </form>
                                </div>
                            </div>
                            <strong class="cart-line-total">₱{{ number_format($item['line_total_cents'] / 100, 2) }}</strong>
                        </article>
                    @endforeach
                </section>

                <aside class="cart-summary">
                    <div class="eyebrow"><span class="dot"></span> ORDER SUMMARY</div>
                    <div class="cart-summary-row"><span>Subtotal</span><strong>₱{{ number_format($subtotal_cents / 100, 2) }}</strong></div>
                    <div class="cart-summary-row"><span>Flat shipping</span><strong>₱{{ number_format($shipping_fee_cents / 100, 2) }}</strong></div>
                    <p class="cart-summary-note">Pay securely by GCash after placing your order. Your items are reserved while you submit payment proof.</p>
                    @if (collect($items)->contains(fn ($item) => $item['stock_issue']))
                        <span class="button button-dark cart-checkout-button cart-checkout-disabled" aria-disabled="true">UPDATE STOCK QUANTITIES TO CONTINUE</span>
                    @else
                        <a class="button button-dark cart-checkout-button" href="{{ route('checkout') }}">CONTINUE TO CHECKOUT <span aria-hidden="true">↗</span></a>
                    @endif
                </aside>
            </div>
        @else
            <div class="cart-empty">
                <span aria-hidden="true">✳</span>
                <h2>Your cart is waiting.</h2>
                <p>Find something that feels like you and add it here.</p>
                <a class="button button-dark" href="{{ route('home') }}#collection">EXPLORE THE COLLECTION <span aria-hidden="true">↗</span></a>
            </div>
        @endif
    </main>
</body>
</html>
