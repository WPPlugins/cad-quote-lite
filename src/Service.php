<?php

declare(strict_types=1);

namespace TDPQ;

use TDPQ\Machines\Unit;

/**
 * The kinds of work a shop can quote for. Each has its own files, options and way of arriving at a price.
 *
 * 3D printing, priced from a slicer's estimate, is always here. A module adds the services it brings.
 */
final class Service
{
    public const PRINT = 'print';

    /** Not a service customers choose: marks a quote the shop wrote itself, for work agreed some other way. */
    public const BY_HAND = 'manual';

    /**
     * The services modules added, by id, in the order they were added.
     *
     * @var array<string, array{label: callable(): string, extensions: list<string>, units: array<string, callable(): string>, priced: bool}>
     */
    private static array $added = [];

    /** @var list<list<string>> Each list is services that one machine can do together. */
    private static array $together = [];

    /** @var list<callable(string): bool> Each must agree before a service is offered to anyone. */
    private static array $conditions = [];

    /**
     * @param callable(): string $label      The service's name as customers and shop staff read it.
     * @param list<string>       $extensions The file types a customer can upload for it.
     * @param array<string, callable(): string> $units What a machine's extra cost can be charged per: each unit's id, and what
     *                                                 gives its name as a shop owner reads it after "per".
     * @param bool               $priced     Whether it is priced on the spot, and so can have pricing rules of its own.
     */
    public static function add(string $id, callable $label, array $extensions, array $units, bool $priced): void
    {
        self::$added[$id] = ['label' => $label, 'extensions' => $extensions, 'units' => $units, 'priced' => $priced];
    }

    /** Says that one machine can do all of these services. */
    public static function together(string ...$services): void
    {
        self::$together[] = array_values($services);
    }

    /**
     * Adds a condition on offering services: given a service, it says whether the shop may offer it right now.
     * It is asked on customers' page loads, so it must answer from what the site already knows.
     *
     * @param callable(string): bool $allows
     */
    public static function restrict(callable $allows): void
    {
        self::$conditions[] = $allows;
    }

    /** Whether nothing stands in the way of offering a service, apart from the shop's own choice to. */
    public static function mayBeOffered(string $service): bool
    {
        foreach (self::$conditions as $allows) {
            if (! $allows($service)) {
                return false;
            }
        }
        return true;
    }

    /** @return list<string> Every service, in the order customers and shop staff see them. */
    public static function all(): array
    {
        return [self::PRINT, ...array_keys(self::$added)];
    }

    public static function isValid(string $service): bool
    {
        return in_array($service, self::all(), true);
    }

    /** @return list<string> The services priced on the spot. */
    public static function priced(): array
    {
        return array_values(array_filter(self::all(), static fn (string $service): bool => $service === self::PRINT || self::$added[$service]['priced']));
    }

    /** @return list<string> The services a machine made for this one can do, this one included. */
    public static function sharing(string $service): array
    {
        foreach (self::$together as $services) {
            if (in_array($service, $services, true)) {
                return $services;
            }
        }
        return [$service];
    }

    /** @return list<string> */
    public static function extensions(string $service): array
    {
        return $service === self::PRINT ? ['stl', 'obj', '3mf'] : self::$added[$service]['extensions'];
    }

    /** @return list<string> What a machine's extra cost can be charged per. */
    public static function units(string $service): array
    {
        return $service === self::PRINT ? Unit::OF_PRINTING : array_keys(self::$added[$service]['units']);
    }

    /** A unit a module's service charges per, as a shop owner reads it after "per", or null for one no service here has. */
    public static function unitLabel(string $unit): ?string
    {
        foreach (self::$added as $service) {
            if (isset($service['units'][$unit])) {
                return ($service['units'][$unit])();
            }
        }
        return null;
    }

    /**
     * The service's name as customers and shop staff read it. A service this copy of the plugin does not
     * have, named on something stored earlier, is shown by its id.
     */
    public static function label(string $service): string
    {
        return match (true) {
            $service === self::PRINT => __('3D printing', 'cad-quote-lite'),
            $service === self::BY_HAND => __('Created by you', 'cad-quote-lite'),
            isset(self::$added[$service]) => (self::$added[$service]['label'])(),
            default => $service,
        };
    }
}
