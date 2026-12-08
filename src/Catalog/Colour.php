<?php

declare(strict_types=1);

namespace TDPQ\Catalog;

use InvalidArgumentException;

/**
 * One colour a material is offered in. Colours carry no pricing or slicer settings of their own:
 * those belong to the material, so adding a colour never means setting a material up again.
 */
final class Colour
{
    public readonly string $name;
    public readonly string $hex;

    public function __construct(string $name, string $hex, public readonly bool $inStock = true)
    {
        $name = trim($name);
        $hex = strtolower(trim($hex));

        if ($name === '') {
            throw new InvalidArgumentException('A colour needs a name.');
        }
        if (preg_match('/^#[0-9a-f]{6}$/', $hex) !== 1) {
            throw new InvalidArgumentException('A colour needs a hex value such as #ff9000.');
        }

        $this->name = $name;
        $this->hex = $hex;
    }
}
