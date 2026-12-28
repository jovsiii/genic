<?php

namespace App\Http\Controllers;

use App\FirebaseDatabase;
use App\FirebaseStorage;
use App\Mail\OrderReceived;
use App\ProductCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ConsumerOrderController extends Controller
{
    public function __construct(
        private ProductCatalog $catalog,
        private FirebaseDatabase $database,
    ) {
        abort_if(Gate::allows('manage-seller-orders'), 403);
    }

    public function cart(): View
    {
        return view('cart', $this->cartContents());
    }

    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]+$/'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'size' => ['sometimes', 'string', Rule::in(ProductCatalog::SIZES)],
            'destination' => ['sometimes', Rule::in(['cart', 'checkout', 'storefront'])],
        ]);
        $product = $this->catalog->all()[$data['product_id']] ?? null;
        if ($product === null || $product['price_cents'] === null) {
            throw ValidationException::withMessages([
                'product_id' => 'This item is not available to order.',
            ]);
        }
        $size = $data['size'] ?? null;
        $availableSizes = $product['sizes'] ?? [];
        if (($availableSizes === [] && $size !== null)
            || ($availableSizes !== [] && (! is_string($size) || ! in_array($size, $availableSizes, true)))) {
            throw ValidationException::withMessages([
                'size' => 'Choose an available size for this item.',
            ]);
        }

        $stockQuantity = $this->stockForSize($product, $size);
        if ($stockQuantity < 1) {
            throw ValidationException::withMessages([
                ($size === null ? 'product_id' : 'quantity') => $size === null
                    ? 'This item is sold out.'
                    : 'This item is sold out in size '.$size.'.',
            ]);
        }

        $cart = $this->sessionCart();
        $lineId = $size === null ? $data['product_id'] : $data['product_id'].'--'.Str::slug($size);
        $quantity = ($cart[$lineId] ?? 0) + (int) $data['quantity'];
        if ($quantity > 99) {
            throw ValidationException::withMessages([
                'quantity' => 'You can order up to 99 of each item.',
            ]);
        }
        if ($quantity > $stockQuantity) {
            throw ValidationException::withMessages([
                'quantity' => 'The requested quantity exceeds the available stock for size '.($size ?? 'one size').'.',
            ]);
        }

        $cart[$lineId] = $quantity;
        session(['cart' => $cart]);

        if (($data['destination'] ?? 'cart') === 'checkout') {
            return redirect()->route('checkout');
        }

        if (($data['destination'] ?? 'cart') === 'storefront') {
            return redirect()->route('home')->with('success', $product['name'].' added to your cart.');
        }

        return redirect()->route('cart')->with('success', $product['name'].' added to your cart.');
    }

    public function update(Request $request, string $item): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);
        $cart = $this->sessionCart();
        abort_unless(array_key_exists($item, $cart), 404);
        $cartLine = $this->resolveCartLine($item, $this->catalog->all());
        abort_unless($cartLine !== null, 404);

        $stockQuantity = $this->stockForSize($cartLine['product'], $cartLine['size']);
        if ((int) $data['quantity'] > $stockQuantity) {
            throw ValidationException::withMessages([
                'quantity' => 'The requested quantity exceeds the available stock for size '.($cartLine['size'] ?? 'one size').'.',
            ]);
        }

        $cart[$item] = (int) $data['quantity'];
        session(['cart' => $cart]);

        return redirect()->route('cart')->with('success', 'Cart updated.');
    }

    public function remove(Request $request, string $item): RedirectResponse
    {
        $data = $request->validate([
            'return_to' => ['sometimes', Rule::in(['cart', 'checkout'])],
        ]);
        $cart = $this->sessionCart();
        abort_unless(array_key_exists($item, $cart), 404);
        unset($cart[$item]);
        session(['cart' => $cart]);

        if (($data['return_to'] ?? 'cart') === 'checkout') {
            return redirect()->route('checkout')->with('success', 'Item removed from your order.');
        }

        return redirect()->route('cart')->with('success', 'Item removed from your cart.');
    }

    public function checkout(): View|RedirectResponse
    {
        $cart = $this->cartContents();
        if ($cart['items'] === []) {
            return redirect()->route('cart')->with('error', 'Add an item to your cart before checking out.');
        }
        if ($this->hasStockIssues($cart['items'])) {
            return redirect()->route('cart')->with('error', 'One or more items no longer have enough stock. Update your cart before checking out.');
        }

        $this->gcashDetails();

        return view('checkout', $cart);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['required', 'string', 'regex:/^[0-9+()\-\s]{8,20}$/'],
            'delivery_address' => ['required', 'string', 'max:500'],
        ]);
        $cart = $this->cartContents();
        if ($cart['items'] === []) {
            return redirect()->route('cart')->with('error', 'Add an item to your cart before checking out.');
        }
        if ($this->hasStockIssues($cart['items'])) {
            return redirect()->route('cart')->with('error', 'One or more items no longer have enough stock. Update your cart before checking out.');
        }

        $this->gcashDetails();
        $items = array_map(
            static fn (array $item): array => array_diff_key($item, [
                'cart_key' => true,
                'stock_quantity' => true,
                'stock_issue' => true,
            ]),
            $cart['items'],
        );
        $order = [
            'customer_name' => $customer['customer_name'],
            'customer_phone' => $customer['customer_phone'],
            'delivery_address' => $customer['delivery_address'],
            'items' => $items,
            'subtotal_cents' => $cart['subtotal_cents'],
            'shipping_fee_cents' => $cart['shipping_fee_cents'],
            'total_cents' => $cart['total_cents'],
            'currency' => 'PHP',
            'status' => 'pending',
            'payment_method' => 'gcash',
            'payment_status' => 'pending',
            'payment_flow' => 'gcash_proof',
            'stock_reserved' => true,
            'created_at' => now()->toIso8601String(),
        ];
        $orderId = null;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            [$root, $etag] = $this->database->getRootWithEtag();
            if (! is_array($root) || ! is_array($root['products'] ?? null)) {
                throw new RuntimeException('Firebase product data is invalid.');
            }

            $orders = $root['orders'] ?? [];
            if (! is_array($orders)) {
                throw new RuntimeException('Firebase order data is invalid.');
            }

            $reservedProducts = $this->catalog->deductStockForOrder($root['products'], $items);
            if (is_string($reservedProducts)) {
                return redirect()->route('cart')->with(
                    'error',
                    'One or more items no longer have enough stock. Update your cart before checking out.',
                );
            }

            $nextOrderNumber = $this->nextOrderNumber($root, $orders);
            $orderId = 'GNC-'.$nextOrderNumber;
            $root['order_sequence'] = $nextOrderNumber;
            $root['orders'][$orderId] = $order;
            $root['products'] = $reservedProducts;

            if ($this->database->putRoot($root, $etag)) {
                break;
            }

            $orderId = null;
        }

        if (! is_string($orderId)) {
            throw new RuntimeException('Could not reserve stock for the order after concurrent changes. Try again.');
        }

        $notificationEmail = config('mail.from.address');
        if (! is_string($notificationEmail) || trim($notificationEmail) === '') {
            Log::error('Order notification email recipient is not configured.', [
                'order_id' => $orderId,
            ]);
            session()->flash('error', 'Your order was placed, but the store could not be notified by email.');
        } else {
            try {
                Mail::to($notificationEmail)->send(new OrderReceived($orderId, $order));
            } catch (TransportExceptionInterface $exception) {
                Log::error('Order notification email could not be sent.', [
                    'order_id' => $orderId,
                    'exception' => $exception::class,
                ]);
                session()->flash('error', 'Your order was placed, but the store could not be notified by email.');
            }
        }

        session()->forget('cart');
        session(['last_order_id' => $orderId]);

        return redirect()->route('checkout.complete');
    }

    public function complete(): View
    {
        $orderId = session('last_order_id');
        abort_unless(is_string($orderId) && preg_match('/^GNC-\d{4,}$/D', $orderId) === 1, 404);
        [$order] = $this->database->getWithEtag('orders/'.$orderId);
        abort_unless(is_array($order) && is_array($order['items'] ?? null), 404);

        return view('checkout-complete', [
            'orderId' => $orderId,
            'order' => $order,
            ...$this->gcashDetails(),
        ]);
    }

    public function submitPaymentProof(Request $request, FirebaseStorage $storage): RedirectResponse
    {
        $data = $request->validate([
            'reference_number' => ['required', 'string', 'max:80'],
            'screenshot' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'sender_name' => ['nullable', 'string', 'max:120'],
            'sender_last_four' => ['nullable', 'regex:/^\d{4}$/'],
        ]);
        $orderId = session('last_order_id');
        abort_unless(is_string($orderId) && preg_match('/^GNC-\d{4,}$/D', $orderId) === 1, 404);
        [$order, $etag] = $this->database->getWithEtag('orders/'.$orderId);
        abort_if($order === null, 404);
        if (! is_array($order) || ! is_array($order['items'] ?? null)) {
            throw new RuntimeException('Firebase order data is invalid.');
        }
        if (($order['payment_flow'] ?? null) !== 'gcash_proof'
            || ($order['status'] ?? null) !== 'pending'
            || ($order['payment_status'] ?? null) !== 'pending') {
            return redirect()->route('checkout.complete')
                ->with('error', 'This order is no longer waiting for payment proof.');
        }

        $screenshot = $data['screenshot'] ?? null;
        $proofId = null;
        if ($screenshot instanceof UploadedFile) {
            $proofId = (string) Str::uuid();
            $storage->uploadPaymentProof($proofId, $screenshot);
        }

        $order['payment_reference'] = $data['reference_number'];
        $order['sender_name'] = $data['sender_name'] ?? null;
        $order['sender_last_four'] = $data['sender_last_four'] ?? null;
        if ($proofId !== null) {
            $order['proof_storage_id'] = $proofId;
        }
        $order['payment_status'] = 'submitted';
        $order['payment_proof_submitted_at'] = now()->toIso8601String();

        if (! $this->database->put('orders/'.$orderId, $order, $etag)) {
            if ($proofId !== null) {
                $storage->deletePaymentProof($proofId);
            }

            return redirect()->route('checkout.complete')
                ->with('error', 'The order changed while you submitted proof. Reload and try again.');
        }

        return redirect()->route('checkout.complete')
            ->with('success', 'Payment details submitted. The seller will verify your payment.');
    }

    /**
     * @return array{items: list<array{id: string, cart_key: string, name: string, category: string, image_url: ?string, size: ?string, quantity: int, unit_price_cents: int, line_total_cents: int, stock_quantity: int, stock_issue: bool}>, subtotal_cents: int, shipping_fee_cents: int, total_cents: int}
     */
    private function cartContents(): array
    {
        $products = $this->catalog->all();
        $items = [];
        $totalCents = 0;
        foreach ($this->sessionCart() as $id => $quantity) {
            $cartLine = $this->resolveCartLine((string) $id, $products);
            if ($cartLine === null) {
                continue;
            }

            $product = $cartLine['product'];
            $lineTotal = $product['price_cents'] * $quantity;
            $items[] = [
                'id' => $cartLine['product_id'],
                'cart_key' => (string) $id,
                'name' => $product['name'],
                'category' => $product['category'],
                'image_url' => $product['image_url'],
                'size' => $cartLine['size'],
                'quantity' => $quantity,
                'unit_price_cents' => $product['price_cents'],
                'line_total_cents' => $lineTotal,
                'stock_quantity' => $this->stockForSize($product, $cartLine['size']),
            ];
            $totalCents += $lineTotal;
        }

        foreach ($items as $index => $item) {
            $items[$index]['stock_issue'] = $item['quantity'] > $item['stock_quantity'];
        }

        $shippingFeeCents = config('checkout.shipping_fee_cents');
        if (! is_int($shippingFeeCents) || $shippingFeeCents < 0) {
            throw new RuntimeException('Checkout shipping fee configuration is invalid.');
        }

        return [
            'items' => $items,
            'subtotal_cents' => $totalCents,
            'shipping_fee_cents' => $shippingFeeCents,
            'total_cents' => $totalCents + $shippingFeeCents,
        ];
    }

    /**
     * @return array{gcashNumber: string, gcashAccountName: string}
     */
    private function gcashDetails(): array
    {
        $number = config('services.gcash.number');
        $accountName = config('services.gcash.account_name');
        if (! is_string($number) || trim($number) === ''
            || ! is_string($accountName) || trim($accountName) === '') {
            throw new RuntimeException('GCash payment details are not configured.');
        }

        return ['gcashNumber' => $number, 'gcashAccountName' => $accountName];
    }

    /**
     * @param  array<string, mixed>  $root
     * @param  array<string, mixed>  $orders
     */
    private function nextOrderNumber(array $root, array $orders): int
    {
        $lastOrderNumber = $root['order_sequence'] ?? 1000;
        if (! is_int($lastOrderNumber) || $lastOrderNumber < 1000) {
            throw new RuntimeException('Firebase order sequence data is invalid.');
        }

        foreach (array_keys($orders) as $existingOrderId) {
            if (is_string($existingOrderId)
                && preg_match('/^GNC-(\d+)$/D', $existingOrderId, $matches) === 1) {
                $lastOrderNumber = max($lastOrderNumber, (int) $matches[1]);
            }
        }

        return $lastOrderNumber + 1;
    }

    /**
     * @param  list<array{stock_issue: bool}>  $items
     */
    private function hasStockIssues(array $items): bool
    {
        foreach ($items as $item) {
            if ($item['stock_issue']) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, array{name: string, category: string, description: string, price_cents: ?int, image_url: ?string, image_urls: list<string>, sizes: list<string>, stock_quantity: int, stock_by_size: array<string, int>}>  $products
     * @return array{product_id: string, product: array{name: string, category: string, description: string, price_cents: ?int, image_url: ?string, image_urls: list<string>, sizes: list<string>, stock_quantity: int, stock_by_size: array<string, int>}, size: ?string}|null
     */
    private function resolveCartLine(string $lineId, array $products): ?array
    {
        $productId = $lineId;
        $size = null;
        $product = $products[$productId] ?? null;
        if ($product === null) {
            foreach ($products as $candidateId => $candidate) {
                $prefix = $candidateId.'--';
                if (! str_starts_with($lineId, $prefix)) {
                    continue;
                }

                $candidateSize = substr($lineId, strlen($prefix));
                foreach ($candidate['sizes'] ?? [] as $availableSize) {
                    if (Str::slug($availableSize) === $candidateSize) {
                        $productId = (string) $candidateId;
                        $product = $candidate;
                        $size = $availableSize;
                        break 2;
                    }
                }
            }
        }

        $availableSizes = $product['sizes'] ?? [];
        if ($product === null || $product['price_cents'] === null
            || ($availableSizes !== [] && ($size === null || ! in_array($size, $availableSizes, true)))) {
            return null;
        }

        return [
            'product_id' => $productId,
            'product' => $product,
            'size' => $size,
        ];
    }

    /**
     * @param  array{sizes: list<string>, stock_quantity: int, stock_by_size: array<string, int>}  $product
     */
    private function stockForSize(array $product, ?string $size): int
    {
        if ($size === null) {
            return $product['stock_quantity'];
        }

        return $product['stock_by_size'][$size] ?? 0;
    }

    /**
     * @return array<string, int>
     */
    private function sessionCart(): array
    {
        $cart = session('cart', []);
        if (! is_array($cart)) {
            return [];
        }

        $validCart = [];
        foreach ($cart as $id => $quantity) {
            if ((is_string($id) || is_int($id))
                && preg_match('/^[A-Za-z0-9_-]+$/', (string) $id)
                && is_int($quantity) && $quantity >= 1 && $quantity <= 99) {
                $validCart[(string) $id] = $quantity;
            }
        }

        return $validCart;
    }
}
