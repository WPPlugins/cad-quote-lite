<?php

declare(strict_types=1);

namespace TDPQ\Frontend;

use TDPQ\Machines\Machine;
use TDPQ\Machines\MachineRepository;
use TDPQ\Pricing\PricingPolicy;
use TDPQ\Rest\PricePresenter;

/**
 * A service's machines as its quote form needs them.
 */
final class MachineOptions
{
    public function __construct(
        private readonly MachineRepository $machines,
        private readonly PricingPolicy $policy,
    ) {
    }

    /**
     * What to call each machine, how large and how small a job it takes, which materials and thicknesses it works
     * with, which strengths it prints in, and the heading it is listed under.
     * With one machine the form never mentions it; with more, the customer chooses.
     *
     * @return list<array<string, mixed>>
     */
    public function for(string $service): array
    {
        return array_map(fn (Machine $machine): array => [
            // The discounts and startup cost that apply on this machine: its own, its service's or the shop's.
            'discounts' => $this->policy->discountsFor($service, $machine),
            'orderFee' => $this->startupCost($service, $machine),
            'id' => $machine->id,
            'name' => $machine->name,
            'description' => $machine->description,
            'sizeMm' => $machine->sizeMm,
            'materialIds' => $machine->materialIds,
            'maxThicknessMm' => $machine->maxThicknessMm,
            'minSideMm' => $machine->minSideMm,
            'round' => $machine->round,
            'infills' => $machine->infills,
            'defaultInfill' => $machine->defaultInfill,
            'group' => $machine->group,
        ], $this->machines->available($service));
    }

    /** The once-per-order charge for work on a machine, written out so customers see it before the cart does the sum, or null when there is none. */
    public function startupCost(string $service, ?Machine $machine): ?string
    {
        $cents = $this->policy->startupCostFor($service, $machine)->cents;
        return $cents > 0 ? PricePresenter::money($cents) : null;
    }
}
