@extends('auth.layout')

@section('title', 'Seller orders')
@section('heading')Your <em>orders.</em>@endsection
@section('intro', 'Review and respond to customer orders.')

@section('form')
    @if (session('success'))
        <p role="status">{{ session('success') }}</p>
    @endif
    @if (session('error'))
        <p role="alert">{{ session('error') }}</p>
    @endif

    @forelse ($orders as $id => $order)
        <article class="seller-order">
            <div class="seller-order-heading">
                <h2>Order {{ $id }}</h2>
                <strong>{{ ucfirst($order['status']) }}</strong>
            </div>
            <p>Customer: {{ $order['customer_name'] }}</p>
            <ul>
                @foreach ($order['items'] as $item)
                    <li>{{ $item['name'] }} &times; {{ $item['quantity'] }}</li>
                @endforeach
            </ul>
            @if ($order['status'] === 'pending')
                <form method="POST" action="{{ route('seller.orders.update', $id) }}" class="seller-order-actions">
                    @csrf
                    <button class="button button-dark" type="submit" name="status" value="accepted">ACCEPT</button>
                    <button class="button" type="submit" name="status" value="rejected">REJECT</button>
                </form>
            @endif
        </article>
    @empty
        <p>No orders yet. Customer ordering is not available yet.</p>
    @endforelse
@endsection
