<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Services\Integrations\Shiprocket\ShiprocketService as CoreShiprocketService;

/**
 * Backwards-compatible wrapper delegating to the centralized Integration ShiprocketService.
 */
class ShiprocketService
{
    public function __construct(private readonly CoreShiprocketService $core)
    {
    }

    public function isConfigured(): bool
    {
        return $this->core->isConfigured();
    }

    public function syncOrderTracking(Order $order): array
    {
        return $this->core->syncOrderTracking($order);
    }

    public function createShipmentForOrder(Order $order, array $package = []): array
    {
        return $this->core->createShipmentForOrder($order, $package);
    }
}
