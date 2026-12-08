<?php

declare(strict_types=1);

namespace TDPQ\Catalog;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use InvalidArgumentException;

/**
 * A printable material, such as PLA or PETG, set up once and offered in any number of colours.
 */
final class Material
{
    public readonly string $name;

    /** @var list<Colour> */
    public readonly array $colours;

    /**
     * @param string       $filamentPreset The slicer preset used to estimate prints in this material.
     * @param list<Colour> $colours
     */
    public function __construct(
        string $name,
        public readonly int $priceCentsPerKg,
        public readonly string $filamentPreset,
        array $colours = [],
        public readonly string $description = '',
        public readonly bool $enabled = true,
    ) {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('A material needs a name.');
        }
        if ($priceCentsPerKg < 0) {
            throw new InvalidArgumentException('A material price cannot be negative.');
        }
        if (trim($filamentPreset) === '') {
            throw new InvalidArgumentException('A material needs a slicer filament preset.');
        }

        $seen = [];
        foreach ($colours as $colour) {
            $key = strtolower($colour->name);
            if (isset($seen[$key])) {
                throw new InvalidArgumentException(sprintf('The colour "%s" is listed twice.', $colour->name));
            }
            $seen[$key] = true;
        }

        $this->name = $name;
        $this->colours = array_values($colours);
    }

    /** A material can be ordered when it is enabled and at least one colour is in stock. */
    public function isOrderable(): bool
    {
        return $this->enabled && $this->coloursInStock() !== [];
    }

    /** @return list<Colour> */
    public function coloursInStock(): array
    {
        return array_values(array_filter($this->colours, static fn (Colour $colour): bool => $colour->inStock));
    }

    public function findColour(string $name): ?Colour
    {
        foreach ($this->colours as $colour) {
            if (strcasecmp($colour->name, trim($name)) === 0) {
                return $colour;
            }
        }
        return null;
    }
}
