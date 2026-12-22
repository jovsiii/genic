<?php

namespace App\Http\Controllers;

use App\FirebaseDatabase;
use App\FirebaseStorage;
use App\ProductCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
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
            foreach (['created_at', 'processed_at', 'payment_proof_submitted_at'] as $timestampField) {
                if (isset($order[$timestampField])
                    && (! is_string($order[$timestampField]) || strtotime($order[$timestampField]) === false)) {
                    throw new RuntimeException('Firebase order timestamp data is invalid.');
                }
            }
            if (isset($order['payment_reference']) && ! is_string($order['payment_reference'])) {
                throw new RuntimeException('Firebase payment reference data is invalid.');
            }
            if (isset($order['proof_storage_id'])
                && (! is_string($order['proof_storage_id'])
                    || ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $order['proof_storage_id']))) {
                throw new RuntimeException('Firebase payment proof data is invalid.');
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
        $acceptedOrders = $this->historyOrders($orders, 'accepted');
        $rejectedOrders = $this->historyOrders($orders, 'rejected');

        return response()->view('seller.orders', [
            'orders' => $orders,
            'pendingOrders' => $pendingOrders,
            'acceptedOrders' => $acceptedOrders,
            'rejectedOrders' => $rejectedOrders,
            'ordersRevision' => $this->ordersRevision($orders),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function paymentProof(string $order, FirebaseStorage $storage): Response
    {
        [$record] = $this->database->getWithEtag('orders/'.$order);
        abort_if(! is_array($record), 404);
        $proofId = $record['proof_storage_id'] ?? null;
        abort_unless(is_string($proofId), 404);

        $proof = $storage->getPaymentProof($proofId);
        abort_if($proof === null, 404);
        $extension = match ($proof['mime']) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new RuntimeException('Firebase payment proof content type is invalid.'),
        };

        return response($proof['body'], 200, [
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline; filename="payment-proof-'.$order.'.'.$extension.'"',
            'Content-Type' => $proof['mime'],
            'X-Content-Type-Options' => 'nosniff',
        ]);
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

            if (($record['stock_reserved'] ?? false) === true) {
                $items = $record['items'] ?? null;
                $products = $root['products'] ?? null;
                if (! is_array($items) || ! array_is_list($items) || $items === [] || ! is_array($products)) {
                    throw new RuntimeException('Firebase order inventory data is invalid.');
                }

                $restoredProducts = $catalog->restoreStockForOrder($products, $items);
                if (is_string($restoredProducts)) {
                    return redirect()->route('seller.orders.index')->with(
                        'error',
                        'Cannot reject this order. '.$restoredProducts.' Review the catalog and try again.',
                    );
                }

                $root['products'] = $restoredProducts;
                $record['stock_reserved'] = false;
            }

            $record['status'] = 'rejected';
            $record['processed_at'] = now()->toIso8601String();
            if (($record['payment_flow'] ?? null) === 'gcash_proof') {
                $record['payment_status'] = isset($record['proof_storage_id']) ? 'rejected' : 'cancelled';
            }
            $root['orders'][$order] = $record;

            if ($this->database->putRoot($root, $etag)) {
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
            $usesPaymentProof = ($record['payment_flow'] ?? null) === 'gcash_proof';
            if ($usesPaymentProof && ($record['payment_status'] ?? null) !== 'submitted') {
                return redirect()->route('seller.orders.index')->with(
                    'error',
                    'Cannot accept this order until the customer submits payment proof.',
                );
            }

            $items = $record['items'] ?? null;
            if (! is_array($items) || ! array_is_list($items) || $items === []) {
                throw new RuntimeException('Firebase order item data is invalid.');
            }

            $products = $root['products'] ?? [];
            if (! is_array($products)) {
                throw new RuntimeException('Firebase products data is invalid.');
            }

            if (($record['stock_reserved'] ?? false) === true) {
                $updatedProducts = $products;
            } else {
                $updatedProducts = $catalog->deductStockForOrder($products, $items);
                if (is_string($updatedProducts)) {
                    return redirect()->route('seller.orders.index')->with(
                        'error',
                        'Cannot accept this order. '.$updatedProducts.' Update stock or reject the order.',
                    );
                }
            }

            $record['status'] = 'accepted';
            $record['processed_at'] = now()->toIso8601String();
            if ($usesPaymentProof) {
                $record['payment_status'] = 'paid';
                $record['stock_reserved'] = false;
            }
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
     * @return array<string|int, array<string, mixed>>
     */
    private function historyOrders(array $orders, string $status): array
    {
        $historyOrders = array_filter(
            $orders,
            static fn (array $order): bool => $order['status'] === $status,
        );
        uasort($historyOrders, static function (array $first, array $second): int {
            $firstTimestamp = $first['processed_at'] ?? $first['created_at'] ?? '';
            $secondTimestamp = $second['processed_at'] ?? $second['created_at'] ?? '';

            return strcmp($secondTimestamp, $firstTimestamp);
        });

        foreach ($historyOrders as &$order) {
            $timestamp = $order['processed_at'] ?? $order['created_at'] ?? null;
            $order['history_date'] = is_string($timestamp)
                ? Carbon::parse($timestamp)->format('M j, Y g:i A')
                : null;
        }
        unset($order);

        return $historyOrders;
    }

    /**
     * @param  array<string|int, mixed>  $orders
     */
    private function ordersRevision(array $orders): string
    {
        ksort($orders, SORT_STRING);

        return hash('sha256', json_encode($orders, JSON_THROW_ON_ERROR));
    }
}
