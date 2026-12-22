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
        <div class="payment-page-header">
            <div class="eyebrow"><span class="dot"></span> GCASH PAYMENT</div>
            <div class="payment-page-meta">
                <span class="payment-order-state payment-order-state-{{ $order['payment_status'] ?? 'pending' }}">
                    {{ ($order['payment_status'] ?? null) === 'submitted' ? 'PROOF SUBMITTED' : (($order['payment_status'] ?? null) === 'paid' ? 'PAID' : ((($order['payment_status'] ?? null) === 'rejected' || ($order['status'] ?? null) === 'rejected') ? 'ORDER REJECTED' : 'PAYMENT DUE')) }}
                </span>
                <div class="payment-order-chip"><span class="seller-field-label">ORDER</span><strong>{{ $orderId }}</strong></div>
            </div>
        </div>
        @if (($order['payment_status'] ?? null) === 'submitted')
            <h1>Proof <em>received.</em></h1>
            <p class="payment-intro">Thanks for sending your GCash receipt. We’ll review it and update your order status here.</p>
        @elseif (($order['payment_status'] ?? null) === 'paid')
            <h1>Payment <em>confirmed.</em></h1>
            <p class="payment-intro">Your payment has been verified. The seller will arrange delivery with you.</p>
        @elseif (($order['payment_status'] ?? null) === 'rejected' || ($order['status'] ?? null) === 'rejected')
            <h1>Order <em>update.</em></h1>
            <p class="payment-intro">This order was not accepted. Please contact the seller about this order and any payment already sent.</p>
        @else
            <h1>Complete your <em>payment.</em></h1>
            <p class="payment-intro">Your items are reserved. Pay the exact total with GCash, then share your receipt so we can verify your order.</p>
        @endif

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
                <span class="seller-field-label">{{ ($order['payment_status'] ?? null) === 'paid' ? 'PAYMENT CONFIRMED' : (($order['payment_status'] ?? null) === 'submitted' ? 'AMOUNT SUBMITTED' : ((($order['payment_status'] ?? null) === 'rejected' || ($order['status'] ?? null) === 'rejected') ? 'ORDER TOTAL' : 'AMOUNT TO PAY (PHP)')) }}</span>
                <strong>₱{{ number_format($order['total_cents'] / 100, 2) }}</strong>
                <small class="payment-summary-hint">Includes ₱{{ number_format(($order['shipping_fee_cents'] ?? 0) / 100, 2) }} flat shipping</small>
            </div>
            @if (($order['payment_status'] ?? null) === 'pending')
                <button type="button" class="payment-copy-button" data-copy-payment-amount="{{ number_format($order['total_cents'] / 100, 2, '.', '') }}">COPY AMOUNT</button>
                <span class="payment-copy-status" id="payment-copy-status" role="status" aria-live="polite"></span>
            @endif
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
            <ol class="payment-stepper" aria-label="Payment steps">
                <li class="payment-step-active">
                    <span class="payment-step-number">01</span>
                    <span><strong>Pay with GCash</strong><small>Send the exact total</small></span>
                </li>
                <li>
                    <span class="payment-step-number">02</span>
                    <span><strong>Submit your proof</strong><small>Reference number + screenshot</small></span>
                </li>
                <li>
                    <span class="payment-step-number">03</span>
                    <span><strong>Get verified</strong><small>We’ll review your payment</small></span>
                </li>
            </ol>

            <section class="payment-instructions" aria-labelledby="payment-instructions-heading">
                <div class="payment-qr-panel">
                    <div class="payment-section-heading">
                        <span class="payment-section-number">01</span>
                        <h2 id="payment-instructions-heading">Pay with GCash</h2>
                    </div>
                    <p class="payment-section-intro">Scan on desktop, or save the QR and upload it in the GCash app.</p>
                    <div class="payment-qr-frame">
                        <img src="{{ asset('images/gcash-qr.jpg') }}" alt="GCash payment QR code" class="payment-qr-image">
                    </div>
                    <a class="button button-dark payment-download-button" href="{{ asset('images/gcash-qr.jpg') }}" download="genic-gcash-qr.jpg">DOWNLOAD QR <span aria-hidden="true">↓</span></a>
                    <p class="payment-mobile-help">On mobile, download the QR, then in GCash choose QR → Upload QR and select it from your gallery.</p>
                </div>

                <div class="payment-account-details">
                    <div class="payment-section-heading">
                        <span class="payment-section-number">DETAILS</span>
                        <h2>Transfer details</h2>
                    </div>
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
                <h2 id="payment-proof-heading"><span class="payment-section-number">02</span> Confirm your transfer<span>.</span></h2>
                <p class="payment-proof-intro">Add the reference number from GCash and upload a screenshot of the successful transfer.</p>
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

        <section class="order-complete-summary payment-order-details" aria-label="Order details">
            <div class="payment-order-status">
                <span class="seller-field-label">ORDER STATUS</span>
                <strong>{{ ($order['payment_status'] ?? null) === 'pending' ? 'Pending Payment' : (($order['payment_status'] ?? null) === 'submitted' ? 'Payment proof submitted' : ucfirst($order['status'] ?? 'pending')) }}</strong>
                <span class="seller-field-label">ORDER NUMBER</span>
                <strong>{{ $orderId }}</strong>
            </div>
            <div class="payment-order-items">
                <span class="seller-field-label">IN THIS ORDER</span>
                <ul>
                    @foreach ($order['items'] as $item)
                        <li>
                            <span>{{ $item['name'] }}@if (is_string($item['size'] ?? null)) — {{ $item['size'] }}@endif × {{ $item['quantity'] }}</span>
                            @if (is_int($item['line_total_cents'] ?? null))
                                <strong>₱{{ number_format($item['line_total_cents'] / 100, 2) }}</strong>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
        <a class="button button-dark" href="{{ route('home') }}#collection">BACK TO THE COLLECTION <span aria-hidden="true">↗</span></a>
    </main>
</body>
</html>
