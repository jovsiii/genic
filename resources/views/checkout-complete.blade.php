<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Pay for your GENIC order by GCash and submit payment proof.">
    <title>GCash payment — GENIC</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/storefront.css').'?v='.filemtime(public_path('css/storefront.css')) }}">
    <script src="{{ asset('js/checkout-payment.js').'?v='.filemtime(public_path('js/checkout-payment.js')) }}" defer></script>
</head>
<body>
    <header class="site-header cart-header">
        <a class="wordmark" href="{{ route('home') }}" aria-label="GENIC home">genic<span>®</span></a>
        <a class="cart-header-link" href="{{ route('home') }}#collection">SHOP THE COLLECTION <span aria-hidden="true">↗</span></a>
    </header>

    <main class="payment-page">
        <div class="eyebrow"><span class="dot"></span> ORDER {{ $orderId }}</div>
        <h1>Complete your <em>payment.</em></h1>
        <p class="payment-intro">Your order is reserved. Pay the exact amount with GCash, then submit your reference number and screenshot below.</p>

        @if (session('success'))
            <p class="seller-notice seller-notice-success" role="status">{{ session('success') }}</p>
        @endif
        @if (session('error'))
            <p class="seller-notice seller-notice-error" role="alert">{{ session('error') }}</p>
        @endif
        @if ($errors->any())
            <p class="seller-notice seller-notice-error" role="alert">{{ $errors->first() }}</p>
        @endif

        <section class="payment-summary" aria-label="Order total">
            <div>
                <span class="seller-field-label">AMOUNT TO PAY (PHP)</span>
                <strong>₱{{ number_format($order['total_cents'] / 100, 2) }}</strong>
            </div>
            <button type="button" class="payment-copy-button" data-copy-payment-amount="{{ number_format($order['total_cents'] / 100, 2, '.', '') }}">COPY AMOUNT</button>
            <span class="payment-copy-status" id="payment-copy-status" role="status" aria-live="polite"></span>
        </section>

        @if (($order['payment_status'] ?? null) === 'submitted')
            <section class="payment-state" role="status">
                <h2>Payment proof received.</h2>
                <p>The seller will verify your GCash transfer. Reference number: <strong>{{ $order['payment_reference'] }}</strong></p>
            </section>
        @elseif (($order['payment_status'] ?? null) === 'paid')
            <section class="payment-state" role="status">
                <h2>Payment confirmed.</h2>
                <p>Your payment has been verified. The seller will arrange delivery with you.</p>
            </section>
        @elseif (($order['payment_status'] ?? null) === 'rejected' || ($order['status'] ?? null) === 'rejected')
            <section class="payment-state" role="alert">
                <h2>Order not accepted.</h2>
                <p>Please contact the seller about this order and any payment already sent.</p>
            </section>
        @else
            <section class="payment-instructions" aria-labelledby="payment-instructions-heading">
                <div class="payment-qr-panel">
                    <h2 id="payment-instructions-heading">Scan or upload this QR.</h2>
                    <img src="{{ asset('images/gcash-qr.jpg') }}" alt="GCash payment QR code" class="payment-qr-image">
                    <a class="button button-dark payment-download-button" href="{{ asset('images/gcash-qr.jpg') }}" download="genic-gcash-qr.jpg">DOWNLOAD QR <span aria-hidden="true">↓</span></a>
                    <p class="payment-mobile-help">On mobile, download the QR, then in GCash choose QR → Upload QR and select it from your gallery.</p>
                </div>

                <div class="payment-account-details">
                    <div class="eyebrow"><span class="dot"></span> GCASH TRANSFER</div>
                    <div class="payment-account-line"><span class="seller-field-label">GCASH NUMBER</span><strong>{{ $gcashNumber }}</strong></div>
                    <div class="payment-account-line"><span class="seller-field-label">ACCOUNT NAME</span><strong>{{ $gcashAccountName }}</strong></div>
                    <div class="payment-order-message">
                        <span class="seller-field-label">GCASH MESSAGE</span>
                        <p>Paste <strong>{{ $orderId }}</strong> in the GCash message field so we can match your payment.</p>
                    </div>
                    <div class="payment-order-breakdown">
                        <div><span>Subtotal</span><strong>₱{{ number_format(($order['subtotal_cents'] ?? 0) / 100, 2) }}</strong></div>
                        <div><span>Flat shipping</span><strong>₱{{ number_format(($order['shipping_fee_cents'] ?? 0) / 100, 2) }}</strong></div>
                    </div>
                </div>
            </section>

            <section class="payment-proof-section" aria-labelledby="payment-proof-heading">
                <div class="eyebrow"><span class="dot"></span> AFTER YOU PAY</div>
                <h2 id="payment-proof-heading">Submit payment proof<span>.</span></h2>
                <form method="POST" action="{{ route('checkout.payment-proof.store') }}" class="payment-proof-form" enctype="multipart/form-data">
                    @csrf
                    <div class="seller-item-field">
                        <label for="reference-number">GCASH REFERENCE NUMBER</label>
                        <input id="reference-number" name="reference_number" type="text" value="{{ old('reference_number') }}" maxlength="80" required>
                        @error('reference_number') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="seller-item-field">
                        <label for="payment-screenshot">PAYMENT SCREENSHOT</label>
                        <input id="payment-screenshot" name="screenshot" type="file" accept="image/jpeg,image/png,image/webp" required>
                        <p class="field-help">JPG, PNG, or WebP, up to 5 MB.</p>
                        @error('screenshot') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="seller-item-field">
                        <label for="sender-name">SENDER NAME <span>(OPTIONAL)</span></label>
                        <input id="sender-name" name="sender_name" type="text" value="{{ old('sender_name') }}" maxlength="120">
                        @error('sender_name') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="seller-item-field">
                        <label for="sender-last-four">SENDER'S LAST 4 DIGITS <span>(OPTIONAL)</span></label>
                        <input id="sender-last-four" name="sender_last_four" type="text" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" value="{{ old('sender_last_four') }}">
                        @error('sender_last_four') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <button class="seller-item-submit payment-proof-submit" type="submit">SUBMIT PAYMENT PROOF <span aria-hidden="true">↗</span></button>
                </form>
            </section>
        @endif

        <div class="order-complete-summary">
            <div><span class="seller-field-label">ORDER STATUS</span><strong>{{ ($order['payment_status'] ?? null) === 'pending' ? 'Pending Payment' : (($order['payment_status'] ?? null) === 'submitted' ? 'Payment proof submitted' : ucfirst($order['status'] ?? 'pending')) }}</strong></div>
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
