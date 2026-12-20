<?php

namespace App\Http\Controllers;

use App\FirebaseDatabase;
use App\ProductCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class ConsumerOrderController extends Controller
{
    public function __construct(
        private ProductCatalog $catalog,
        private FirebaseDatabase $database,
    ) {}

    public function cart(): View
    {
        return view('cart', $this->cartContents());
    }

    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]+$/'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);
        $product = $this->catalog->all()[$data['product_id']] ?? null;
        if ($product === null || $product['price_cents'] === null) {
            throw ValidationException::withMessages([
                'product_id' => 'This item is not available to order.',
            ]);
        }

        $cart = $this->sessionCart();
        $quantity = ($cart[$data['product_id']] ?? 0) + (int) $data['quantity'];
        if ($quantity > 99) {
            throw ValidationException::withMessages([
                'quantity' => 'You can order up to 99 of each item.',
            ]);
        }

        $cart[$data['product_id']] = $quantity;
        session(['cart' => $cart]);

        return redirect()->route('cart')->with('success', $product['name'].' added to your cart.');
    }

    public function update(Request $request, string $item): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);
        $cart = $this->sessionCart();
        abort_unless(array_key_exists($item, $cart), 404);
        abort_unless(array_key_exists($item, $this->catalog->all()), 404);

        $cart[$item] = (int) $data['quantity'];
        session(['cart' => $cart]);

        return redirect()->route('cart')->with('success', 'Cart updated.');
    }

    public function remove(string $item): RedirectResponse
    {
        $cart = $this->sessionCart();
        abort_unless(array_key_exists($item, $cart), 404);
        unset($cart[$item]);
        session(['cart' => $cart]);

        return redirect()->route('cart')->with('success', 'Item removed from your cart.');
    }

    public function checkout(): View|RedirectResponse
    {
        $cart = $this->cartContents();
        if ($cart['items'] === []) {
            return redirect()->route('cart')->with('error', 'Add an item to your cart before checking out.');
        }

        return view('checkout', $cart);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'regex:/^[0-9+()\-\s]{8,20}$/'],
            'delivery_address' => ['required', 'string', 'max:500'],
        ]);
        $cart = $this->cartContents();
        if ($cart['items'] === []) {
            return redirect()->route('cart')->with('error', 'Add an item to your cart before checking out.');
        }

        $orderId = (string) Str::uuid();
        $order = [
            'customer_name' => $customer['customer_name'],
            'customer_email' => $customer['customer_email'],
            'customer_phone' => $customer['customer_phone'],
            'delivery_address' => $customer['delivery_address'],
            'items' => $cart['items'],
            'total_cents' => $cart['total_cents'],
            'currency' => 'PHP',
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'created_at' => now()->toIso8601String(),
        ];
        if (! $this->database->put('orders/'.$orderId, $order)) {
            throw new RuntimeException('Could not save the order to Firebase.');
        }

        session()->forget('cart');
        session(['last_order_id' => $orderId]);

        return redirect()->route('checkout.complete');
    }

    public function complete(): View
    {
        $orderId = session('last_order_id');
        abort_unless(is_string($orderId) && Str::isUuid($orderId), 404);
        [$order] = $this->database->getWithEtag('orders/'.$orderId);
        abort_unless(is_array($order) && is_array($order['items'] ?? null), 404);

        return view('checkout-complete', [
            'orderId' => $orderId,
            'order' => $order,
        ]);
    }

    /**
     * @return array{items: list<array{id: string, name: string, category: string, image_url: ?string, quantity: int, unit_price_cents: int, line_total_cents: int}>, total_cents: int}
     */
    private function cartContents(): array
    {
        $products = $this->catalog->all();
        $items = [];
        $totalCents = 0;
        foreach ($this->sessionCart() as $id => $quantity) {
            $id = (string) $id;
            $product = $products[$id] ?? null;
            if ($product === null || $product['price_cents'] === null) {
                continue;
            }

            $lineTotal = $product['price_cents'] * $quantity;
            $items[] = [
                'id' => $id,
                'name' => $product['name'],
                'category' => $product['category'],
                'image_url' => $product['image_url'],
                'quantity' => $quantity,
                'unit_price_cents' => $product['price_cents'],
                'line_total_cents' => $lineTotal,
            ];
            $totalCents += $lineTotal;
        }

        return ['items' => $items, 'total_cents' => $totalCents];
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
