<?php

declare(strict_types=1);

namespace TDPQ\Pricing;

use TDPQ\Machines\Machine;
use TDPQ\Service;
use TDPQ\Settings;

/**
 * Decides which quantity discounts and which startup cost apply to a piece of work.
 *
 * Both are set shop-wide, and a service or a machine can have its own. The most specific one that is set
 * wins: the machine's, else its service's, else the shop's.
 */
final class PricingPolicy
{
    public function __construct(private readonly Settings $settings)
    {
    }

    /** @return array<int, float> Minimum quantity => percent off. */
    public function discountsFor(string $service, ?Machine $machine): array
    {
        return $machine?->quantityDiscounts ?? $this->settings->serviceDiscounts($service) ?? $this->settings->quantityDiscounts();
    }

    public function startupCostFor(string $service, ?Machine $machine): StartupCost
    {
        if ($machine?->orderFeeCents !== null) {
            /* translators: %s: the name of a machine */
            return new StartupCost('machine:' . $machine->id, sprintf(__('Startup cost: %s', 'cad-quote-lite'), $machine->name), $machine->orderFeeCents);
        }
        $ofService = $this->settings->serviceOrderFeeCents($service);
        if ($ofService !== null) {
            /* translators: %s: the name of a service, such as "3D printing" */
            return new StartupCost('service:' . $service, sprintf(__('Startup cost: %s', 'cad-quote-lite'), Service::label($service)), $ofService);
        }
        return new StartupCost('shop', __('Startup cost', 'cad-quote-lite'), $this->settings->orderFeeCents());
    }
}
