<?php

namespace App\Jobs\Integrations;

use App\Models\Order;
use App\Services\Integrations\Shiprocket\ShiprocketService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncShiprocketTrackingJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [30, 120, 300];

    public function __construct(public readonly int $orderId)
    {
    }

    public function handle(ShiprocketService $shiprocket): void
    {
        $order = Order::find($this->orderId);
        if (! $order) {
            return;
        }
        $shiprocket->syncOrderTracking($order);
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('SyncShiprocketTrackingJob failed', [
            'order_id' => $this->orderId,
            'error' => $e?->getMessage(),
        ]);
    }
}
