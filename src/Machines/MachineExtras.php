<?php

declare(strict_types=1);

namespace TDPQ\Machines;

/**
 * Settings that modules keep on a machine, beside the ones every machine has. A module names each one and
 * says how to make what the admin screen sends safe to store; the machine carries them without reading them.
 */
final class MachineExtras
{
    /** @var array<string, callable(mixed): array<string, mixed>> */
    private static array $cleaners = [];

    /** @param callable(mixed): array<string, mixed> $clean Makes what was sent safe to store, or refuses it with an InvalidArgumentException written for the shop owner. */
    public static function add(string $name, callable $clean): void
    {
        self::$cleaners[$name] = $clean;
    }

    /**
     * @param mixed                               $sent    What the admin screen sent for the machine's extras, by name.
     * @param array<string, array<string, mixed>> $earlier What the machine holds now.
     * @return array<string, array<string, mixed>> What to store: each known extra cleaned, and any other left as it was.
     */
    public static function clean(mixed $sent, array $earlier): array
    {
        $extras = $earlier;
        foreach (self::$cleaners as $name => $clean) {
            if (is_array($sent) && array_key_exists($name, $sent)) {
                $extras[$name] = $clean($sent[$name]);
            }
        }
        return $extras;
    }
}
