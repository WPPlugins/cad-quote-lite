<?php

declare(strict_types=1);

namespace TDPQ\Machines;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use InvalidArgumentException;
use TDPQ\Service;

/**
 * A machine the shop makes things on, such as a 3D printer. It sets how large a job can be,
 * which materials it takes, and what the shop charges for work done on it beyond the material itself.
 */
final class Machine
{
    /**
     * @param array{float, float, float} $sizeMm        The largest job it takes: width, depth and height. Flat work has no
     *                                                  height, and a side of 0 means there is no limit that way.
     * @param list<ExtraCost>            $extraCosts
     * @param list<int>|null             $materialIds   The materials it works with, or null for all of the service's.
     * @param string                     $printerPreset For a 3D printer, the slicer's name for it; empty otherwise.
     * @param float                      $maxThicknessMm The thickest material it cuts, or 0 for no limit.
     * @param int|null                   $orderFeeCents  Its own startup cost per order, or null to use its service's or the shop's.
     * @param array<int, float>|null     $quantityDiscounts Its own quantity discounts, or null to use its service's or the shop's.
     * @param list<string>               $alsoServices  The other services it does, for the few kinds of machine that do more than one.
     * @param float                      $minSideMm     The smallest side a part may have, or 0 for no limit.
     * @param bool                       $round         Whether its bed is a circle: then the first two sizes are both its diameter.
     * @param list<int>|null             $infills       For a 3D printer, the shop's strengths it offers, each as its infill percentage, or null for all of them.
     * @param int|null                   $defaultInfill The strength chosen for a customer to begin with, or null for the shop's first.
     * @param string                     $group         A heading it is listed under, for a shop with many machines, or '' for none.
     * @param array<string, array<string, mixed>> $extras What modules keep on the machine, by name. See MachineExtras.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $service,
        public readonly string $name,
        public readonly string $description = '',
        public readonly bool $enabled = true,
        public readonly array $sizeMm = [0.0, 0.0, 0.0],
        public readonly int $setupFeeCents = 0,
        public readonly int $minimumUnitPriceCents = 0,
        public readonly array $extraCosts = [],
        public readonly ?array $materialIds = null,
        public readonly string $printerPreset = '',
        public readonly float $maxThicknessMm = 0.0,
        public readonly ?int $orderFeeCents = null,
        public readonly ?array $quantityDiscounts = null,
        public readonly array $alsoServices = [],
        public readonly float $minSideMm = 0.0,
        public readonly bool $round = false,
        public readonly ?array $infills = null,
        public readonly ?int $defaultInfill = null,
        public readonly string $group = '',
        public readonly array $extras = [],
    ) {
        if (! Service::isValid($service)) {
            throw new InvalidArgumentException('A machine belongs to one of the services.');
        }
        $services = $this->services();
        if (count($services) > 1 && (count(array_unique($services)) !== count($services) || array_diff($services, Service::sharing($service)) !== [])) {
            throw new InvalidArgumentException('These kinds of work cannot be done on one machine.');
        }
        if (trim($name) === '') {
            throw new InvalidArgumentException('A machine needs a name.');
        }
        if (count($sizeMm) !== 3 || min($sizeMm) < 0 || $setupFeeCents < 0 || $minimumUnitPriceCents < 0 || $maxThicknessMm < 0 || ($orderFeeCents ?? 0) < 0 || $minSideMm < 0) {
            throw new InvalidArgumentException('Sizes and prices cannot be negative.');
        }
        if ($defaultInfill !== null && $infills !== null && ! in_array($defaultInfill, $infills, true)) {
            throw new InvalidArgumentException('The strength a machine starts on must be one it offers.');
        }
        foreach ($extraCosts as $cost) {
            if (! in_array($cost->per, Unit::forServices($services), true)) {
                throw new InvalidArgumentException(sprintf('"%s" is charged per something this kind of machine does not measure.', $cost->label));
            }
        }
    }

    /** @return list<string> Every service it does, the one it was made for first. */
    public function services(): array
    {
        return [$this->service, ...$this->alsoServices];
    }

    public function worksFor(string $service): bool
    {
        return in_array($service, $this->services(), true);
    }

    public function takesMaterial(int $materialId): bool
    {
        return $this->materialIds === null || in_array($materialId, $this->materialIds, true);
    }

    public function takesThickness(float $mm): bool
    {
        return $this->maxThicknessMm <= 0 || $mm <= $this->maxThicknessMm;
    }

    /**
     * Whether a job of this size fits, turned whichever way suits on the bed. Height, where given, must fit upright.
     * On a round bed the job's footprint, corner to corner, must fit across the circle.
     *
     * @param array{float, float, float} $sizeMm Width, depth and height; height 0 for flat work.
     */
    public function fits(array $sizeMm): bool
    {
        [$bedX, $bedY, $bedZ] = array_map(static fn (float $side): float => $side > 0 ? $side : INF, $this->sizeMm);
        [$x, $y, $z] = $sizeMm;
        if ($this->round) {
            return $z <= $bedZ && hypot($x, $y) <= $bedX;
        }
        return $z <= $bedZ && (($x <= $bedX && $y <= $bedY) || ($x <= $bedY && $y <= $bedX));
    }

    /**
     * Whether a part is smaller than the machine can make: any of its sides under the smallest it takes.
     *
     * @param array{float, float, float} $sizeMm
     */
    public function isTooSmall(array $sizeMm): bool
    {
        return $this->minSideMm > 0 && min($sizeMm) < $this->minSideMm;
    }

    /** Whether a customer may choose this strength, given as its infill percentage, on this machine. */
    public function offersInfill(int $percent): bool
    {
        return $this->infills === null || in_array($percent, $this->infills, true);
    }

    /**
     * What the machine's extra costs come to for one part, in cents.
     *
     * @param array<string, float> $measures Unit => how much of it one part takes.
     */
    public function extraCentsFor(array $measures): float
    {
        return array_sum(array_map(static fn (ExtraCost $cost): float => $cost->centsFor($measures), $this->extraCosts));
    }
}
