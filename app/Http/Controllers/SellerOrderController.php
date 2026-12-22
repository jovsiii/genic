<?php

namespace App\Http\Controllers;

use App\FirebaseDatabase;
use App\ProductCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use RuntimeException;

class SellerOrderController extends Controller
{
    public function __construct(private FirebaseDatabase $database) {}

    public function index(): Response
    {
        $orders = $this->database->get('orders') ?? [];
        if (! is_array($orders)) {
            throw new RuntimeException('Firebase orders data is invalid.');
        }

        foreach ($orders as $id => $order) {
            if (! preg_match('/^[A-Za-z0-9_-]+$/', (string) $id)
                || ! is_array($order) || ! is_string($order['customer_name'] ?? null)
                || ! is_array($order['items'] ?? null)
                || ! in_array($order['status'] ?? null, ['pending', 'accepted', 'rejected'], true)) {
                throw new RuntimeException('Firebase order data is invalid.');
            }
            foreach ($order['items'] as $item) {
                if (! is_array($item) || ! is_string($item['name'] ?? null)
                    || ! is_int($item['quantity'] ?? null) || $item['quantity'] < 1) {
                    throw new RuntimeException('Firebase order item data is invalid.');
                }
            }
        }

        $pendingOrders = array_filter(
            $orders,
            static fn (array $order): bool => $order['status'] === 'pending',
        );

        return response()->view('seller.orders', [
            'orders' => $orders,
            'pendingOrders' => $pendingOrders,
            'ordersRevision' => $this->ordersRevision($orders),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function revision(): JsonResponse
    {
        $orders = $this->database->get('orders') ?? [];
        if (! is_array($orders)) {
            throw new RuntimeException('Firebase orders data is invalid.');
        }

        return response()->json(['revision' => $this->ordersRevision($orders)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $order, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['accepted', 'rejected'])]]);
        if ($data['status'] === 'accepted') {
            return $this->accept($order, $catalog);
        }

        $path = 'orders/'.$order;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            [$record, $etag] = $this->database->getWithEtag($path);
            abort_if($record === null, 404);
            if (! is_array($record) || ! in_array($record['status'] ?? null, ['pending', 'accepted', 'rejected'], true)) {
                throw new RuntimeException('Firebase order data is invalid.');
            }
            if ($record['status'] !== 'pending') {
                return redirect()->route('seller.orders.index')->with('error', 'This order has already been processed.');
            }
            $record['status'] = 'rejected';
            if ($this->database->put($path, $record, $etag)) {
                return redirect()->route('seller.orders.index')->with('success', 'Order rejected.');
            }
        }

        throw new RuntimeException('Could not update order after concurrent changes.');
    }

    private function accept(string $order, ProductCatalog $catalog): RedirectResponse
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            [$root, $etag] = $this->database->getRootWithEtag();
            if (! is_array($root) || ! is_array($root['orders'] ?? null)) {
                throw new RuntimeException('Firebase order data is invalid.');
            }

            $record = $root['orders'][$order] ?? null;
            abort_if($record === null, 404);
            if (! is_array($record) || ! in_array($record['status'] ?? null, ['pending', 'accepted', 'rejected'], true)) {
                throw new RuntimeException('Firebase order data is invalid.');
            }
            if ($record['status'] !== 'pending') {
                return redirect()->route('seller.orders.index')->with('error', 'This order has already been processed.');
            }

            $items = $record['items'] ?? null;
            if (! is_array($items) || ! array_is_list($items) || $items === []) {
                throw new RuntimeException('Firebase order item data is invalid.');
            }

            $products = $root['products'] ?? [];
            if (! is_array($products)) {
                throw new RuntimeException('Firebase products data is invalid.');
            }

            $updatedProducts = $catalog->deductStockForOrder($products, $items);
            if (is_string($updatedProducts)) {
                return redirect()->route('seller.orders.index')->with(
                    'error',
                    'Cannot accept this order. '.$updatedProducts.' Update stock or reject the order.',
                );
            }

            $record['status'] = 'accepted';
            $root['orders'][$order] = $record;
            $root['products'] = $updatedProducts;

            if ($this->database->putRoot($root, $etag)) {
                return redirect()->route('seller.orders.index')->with('success', 'Order accepted.');
            }
        }

        throw new RuntimeException('Could not accept order after concurrent changes. Reload and try again.');
    }

    /**
     * @param  array<string|int, mixed>  $orders
     */
    private function ordersRevision(array $orders): string
    {
        $orderIds = array_map('strval', array_keys($orders));
        sort($orderIds, SORT_STRING);

        return hash('sha256', json_encode($orderIds, JSON_THROW_ON_ERROR));
    }
}
