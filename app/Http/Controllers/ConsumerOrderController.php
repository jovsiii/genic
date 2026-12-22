<?php

namespace App\Http\Controllers;

use App\FirebaseDatabase;
use App\ProductCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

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
        ]);
        $product = $this->catalog->all()[$data['product_id']] ?? null;
        if ($product === null || $product['price_cents'] === null) {
            throw ValidationException::withMessages([
                'product_id' => 'This item is not available to order.',
            ]);
        }
        $stockQuantity = $product['stock_quantity'] ?? 0;
        if ($stockQuantity < 1) {
            throw ValidationException::withMessages([
                'product_id' => 'This item is sold out.',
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

        $cart = $this->sessionCart();
        $lineId = $size === null ? $data['product_id'] : $data['product_id'].'--'.Str::slug($size);
        $quantity = ($cart[$lineId] ?? 0) + (int) $data['quantity'];
        if ($quantity > 99) {
            throw ValidationException::withMessages([
                'quantity' => 'You can order up to 99 of each item.',
            ]);
        }
        $productQuantityInCart = 0;
        foreach ($cart as $cartKey => $cartQuantity) {
            if ($cartKey === $data['product_id'] || str_starts_with($cartKey, $data['product_id'].'--')) {
                $productQuantityInCart += $cartQuantity;
            }
        }
        if ($productQuantityInCart + (int) $data['quantity'] > $stockQuantity) {
            throw ValidationException::withMessages([
                'quantity' => 'The requested quantity exceeds the available stock.',
            ]);
        }

        $cart[$lineId] = $quantity;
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
        $cartLine = $this->resolveCartLine($item, $this->catalog->all());
        abort_unless($cartLine !== null, 404);

        $productQuantityInCart = 0;
        foreach ($cart as $cartKey => $cartQuantity) {
            if (($cartKey === $cartLine['product_id'] || str_starts_with($cartKey, $cartLine['product_id'].'--'))
                && $cartKey !== $item) {
                $productQuantityInCart += $cartQuantity;
            }
        }
        if ($productQuantityInCart + (int) $data['quantity'] > ($cartLine['product']['stock_quantity'] ?? 0)) {
            throw ValidationException::withMessages([
                'quantity' => 'The requested quantity exceeds the available stock.',
            ]);
        }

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
        if ($this->hasStockIssues($cart['items'])) {
            return redirect()->route('cart')->with('error', 'One or more items no longer have enough stock. Update your cart before checking out.');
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
        if ($this->hasStockIssues($cart['items'])) {
            return redirect()->route('cart')->with('error', 'One or more items no longer have enough stock. Update your cart before checking out.');
        }

        $orderId = (string) Str::uuid();
        $order = [
            'customer_name' => $customer['customer_name'],
            'customer_email' => $customer['customer_email'],
            'customer_phone' => $customer['customer_phone'],
            'delivery_address' => $customer['delivery_address'],
            'items' => array_map(
                static fn (array $item): array => array_diff_key($item, [
                    'cart_key' => true,
                    'stock_quantity' => true,
                    'stock_issue' => true,
                ]),
                $cart['items'],
            ),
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
     * @return array{items: list<array{id: string, cart_key: string, name: string, category: string, image_url: ?string, size: ?string, quantity: int, unit_price_cents: int, line_total_cents: int, stock_quantity: int, stock_issue: bool}>, total_cents: int}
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
                'stock_quantity' => $product['stock_quantity'] ?? 0,
            ];
            $totalCents += $lineTotal;
        }

        $productQuantities = [];
        foreach ($items as $item) {
            $productQuantities[$item['id']] = ($productQuantities[$item['id']] ?? 0) + $item['quantity'];
        }
        foreach ($items as $index => $item) {
            $items[$index]['stock_issue'] = $productQuantities[$item['id']] > $item['stock_quantity'];
        }

        return ['items' => $items, 'total_cents' => $totalCents];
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
     * @param  array<string, array{name: string, category: string, description: string, price_cents: ?int, image_url: ?string, image_urls: list<string>, sizes: list<string>, stock_quantity?: int}>  $products
     * @return array{product_id: string, product: array{name: string, category: string, description: string, price_cents: ?int, image_url: ?string, image_urls: list<string>, sizes: list<string>, stock_quantity?: int}, size: ?string}|null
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
