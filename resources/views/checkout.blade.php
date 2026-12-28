<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Enter your details to place a GENIC order.">
    <title>Checkout — GENIC</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v={{ md5_file(public_path('favicon.png')) }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/storefront.css').'?v='.md5_file(public_path('css/storefront.css')) }}">
</head>
<body>
    <header class="site-header cart-header">
        <a class="wordmark" href="{{ route('home') }}" aria-label="GENIC home">genic<span>®</span></a>
        <a class="cart-header-link" href="{{ route('cart') }}">← BACK TO CART</a>
    </header>

    <main class="checkout-page">
        <div class="eyebrow"><span class="dot"></span> ALMOST YOURS</div>
        <h1>Checkout<span>.</span></h1>
        <p class="checkout-intro">Share your contact and delivery details. You’ll receive your GCash payment instructions as soon as your order is placed.</p>

        <div class="checkout-layout">
            <section class="checkout-form-section" aria-labelledby="checkout-details-title">
                <h2 id="checkout-details-title">Your details<span>.</span></h2>
                @if ($errors->any())
                    <p class="seller-notice seller-notice-error" role="alert">{{ $errors->first() }}</p>
                @endif
                <form method="POST" action="{{ route('checkout.store') }}" class="checkout-form">
                    @csrf
                    <div class="seller-item-field">
                        <label for="customer-name">FULL NAME</label>
                        <input id="customer-name" name="customer_name" type="text" value="{{ old('customer_name') }}" maxlength="120" autocomplete="name" required aria-invalid="{{ $errors->has('customer_name') ? 'true' : 'false' }}">
                        @error('customer_name') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="seller-item-field">
                        <label for="customer-phone">PHONE NUMBER</label>
                        <input id="customer-phone" name="customer_phone" type="tel" value="{{ old('customer_phone') }}" maxlength="20" autocomplete="tel" placeholder="09xx xxx xxxx" required aria-describedby="phone-help" aria-invalid="{{ $errors->has('customer_phone') ? 'true' : 'false' }}">
                        <p class="field-help" id="phone-help">Include a number where the seller can reach you.</p>
                        @error('customer_phone') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="seller-item-field">
                        <label for="delivery-address">DELIVERY ADDRESS</label>
                        <textarea id="delivery-address" name="delivery_address" maxlength="500" autocomplete="street-address" required aria-invalid="{{ $errors->has('delivery_address') ? 'true' : 'false' }}">{{ old('delivery_address') }}</textarea>
                        @error('delivery_address') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <button class="seller-item-submit checkout-submit" type="submit">PLACE ORDER <span aria-hidden="true">↗</span></button>
                </form>
            </section>

            <aside class="checkout-summary">
                <div class="eyebrow"><span class="dot"></span> YOUR ORDER</div>
                @if (session('success'))
                    <p class="seller-notice seller-notice-success" role="status">{{ session('success') }}</p>
                @endif
                @foreach ($items as $item)
                    <div class="checkout-summary-item">
                        <span>{{ $item['name'] }} @if ($item['size'] !== null)<small>— {{ $item['size'] }}</small> @endif <small>× {{ $item['quantity'] }}</small></span>
                        <strong>₱{{ number_format($item['line_total_cents'] / 100, 2) }}</strong>
                        <form method="POST" action="{{ route('cart.items.destroy', $item['cart_key']) }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="return_to" value="checkout">
                            <button class="cart-remove-button" type="submit" aria-label="Remove {{ $item['name'] }} from your order">REMOVE</button>
                        </form>
                    </div>
                @endforeach
                <div class="cart-summary-row"><span>Subtotal</span><strong>₱{{ number_format($subtotal_cents / 100, 2) }}</strong></div>
                <div class="cart-summary-row"><span>Flat shipping</span><strong>₱{{ number_format($shipping_fee_cents / 100, 2) }}</strong></div>
                <div class="cart-summary-row checkout-total"><span>Total</span><strong>₱{{ number_format($total_cents / 100, 2) }}</strong></div>
                <div class="checkout-payment-note">
                    <span class="seller-field-label">PAYMENT METHOD</span>
                    <strong>GCash transfer</strong>
                    <p>Your items will be reserved while you submit your GCash payment proof.</p>
                </div>
                <a class="checkout-back-link" href="{{ route('cart') }}">← EDIT CART</a>
            </aside>
        </div>
    </main>
</body>
</html>
