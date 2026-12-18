<?php

namespace App\Http\Controllers;

use App\FirebaseDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class SellerOrderController extends Controller
{
    public function __construct(private FirebaseDatabase $database) {}

    public function index(): View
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

        return view('seller.orders', ['orders' => $orders]);
    }

    public function update(Request $request, string $order): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['accepted', 'rejected'])]]);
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
            $record['status'] = $data['status'];
            if ($this->database->put($path, $record, $etag)) {
                return redirect()->route('seller.orders.index')->with('success', 'Order '.$data['status'].'.');
            }
        }

        throw new RuntimeException('Could not update order after concurrent changes.');
    }
}
