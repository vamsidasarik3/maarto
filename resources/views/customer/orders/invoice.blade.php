<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $order->order_number }} &mdash; {{ config('app.name', 'Maarto') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/images/brand/maarto-favicon.png') }}">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('assets/plugins/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/maarto-tokens.css') }}">
    <style>
        body { background: #F7F8FA; color: #242424; font-family: 'Nunito Sans', -apple-system, BlinkMacSystemFont, sans-serif; }
        .invoice-box { max-width: 820px; margin: 2rem auto; background: #fff; padding: 2.5rem; border-radius: 14px; border: 1px solid #E8E8E8; }
        @media print {
            body { background: #fff; }
            .invoice-box { border: 0; margin: 0; padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="invoice-box">
        <div class="d-flex justify-content-between align-items-start mb-4 pb-3 border-bottom">
            <div>
                <x-maarto-logo variant="tagline" size="md" />
                <div class="small text-muted mt-2">Customer Tax Invoice</div>
            </div>
            <div class="text-end">
                <div class="fw-bold">{{ $order->order_number }}</div>
                <div class="small text-muted">Date: {{ $order->created_at?->format('d M Y') }}</div>
                <div class="small text-muted text-capitalize">Payment: {{ str_replace('_', ' ', $order->payment_status) }}</div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-6">
                <div class="small text-muted text-uppercase fw-semibold">Billed To</div>
                <div class="fw-semibold">{{ $customer->name }}</div>
                <div class="small text-muted">{{ $customer->email }}</div>
                @if($customer->phone)<div class="small text-muted">{{ $customer->phone }}</div>@endif
            </div>
            @if(!empty($order->address_snapshot) || $order->address)
                <div class="col-6 text-end">
                    <div class="small text-muted text-uppercase fw-semibold">Delivery Address</div>
                    <div class="fw-semibold">{{ $order->address_snapshot['recipient_name'] ?? $order->address?->recipient_name }}</div>
                    <div class="small text-muted">{{ $order->address_snapshot['formatted_address'] ?? $order->address?->formatted_address }}</div>
                </div>
            @endif
        </div>

        <table class="table table-bordered mb-4">
            <thead class="table-light">
                <tr>
                    <th>Item</th>
                    <th class="text-center">Qty</th>
                    <th class="text-end">Unit Price</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($order->items as $item)
                    <tr>
                        <td>
                            {{ $item->product_title }}
                            @if($item->variant)<div class="small text-muted">{{ $item->variant }}</div>@endif
                        </td>
                        <td class="text-center">{{ $item->quantity }}</td>
                        <td class="text-end">&#8377;{{ number_format((float) $item->unit_price, 2) }}</td>
                        <td class="text-end">&#8377;{{ number_format((float) $item->line_total, 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3">Maarto Product Order ({{ $order->order_number }})</td>
                        <td class="text-end">&#8377;{{ number_format((float) $order->subtotal, 2) }}</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="3" class="text-end">Subtotal</th>
                    <td class="text-end">&#8377;{{ number_format((float) $order->subtotal, 2) }}</td>
                </tr>
                @if((float) $order->discount_amount > 0)
                    <tr>
                        <th colspan="3" class="text-end">Discount {{ $order->coupon_code ? '(' . $order->coupon_code . ')' : '' }}</th>
                        <td class="text-end">-&#8377;{{ number_format((float) $order->discount_amount, 2) }}</td>
                    </tr>
                @endif
                <tr>
                    <th colspan="3" class="text-end">Tax</th>
                    <td class="text-end">&#8377;{{ number_format((float) $order->tax_amount, 2) }}</td>
                </tr>
                <tr>
                    <th colspan="3" class="text-end">Delivery Charge</th>
                    <td class="text-end">{{ (float) $order->delivery_charge > 0 ? '₹' . number_format((float) $order->delivery_charge, 2) : 'FREE' }}</td>
                </tr>
                <tr class="table-light">
                    <th colspan="3" class="text-end">Grand Total</th>
                    <th class="text-end">&#8377;{{ number_format((float) $order->total_amount, 2) }}</th>
                </tr>
            </tfoot>
        </table>

        <div class="d-flex justify-content-between align-items-center no-print">
            <a href="{{ route('orders.show', $order) }}" class="btn btn-light border btn-sm">Back to Order</a>
            <button type="button" onclick="window.print()" class="btn btn-sm btn-maarto-primary">Print / Save PDF</button>
        </div>
    </div>
</body>
</html>
