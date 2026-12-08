<?php

declare(strict_types=1);

namespace TDPQ\Frontend;

/**
 * How a shop has chosen to style its quote page.
 *
 * Every option has a fixed set of allowed values or is plain text, so nothing a shop enters here can
 * inject markup; anything unrecognised falls back to the default.
 */
final class Appearance
{
    /** Option => allowed values, with the default first. */
    private const CHOICES = [
        'scheme' => ['auto', 'light', 'dark'],
        'corners' => ['soft', 'sharp', 'round'],
        'layout' => ['preview-left', 'preview-right'],
        'density' => ['comfortable', 'compact'],
        'button' => ['filled', 'outline'],
    ];

    /**
     * The figures a 3D printing customer can be shown about their model, in the order they are shown.
     * Size and volume are measured from the file in the customer's own browser; weight and print time come from the slicer.
     */
    public const FIGURES = ['size', 'volume', 'weight', 'printTime'];

    private const TOGGLES = [
        'showBreakdown' => true,
        'showBed' => true,
        'autoRotate' => false,
    ];

    private const TEXTS = ['heading', 'intro', 'note'];

    private const DEFAULT_ACCENT = '#2563eb';

    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    /** Builds from stored or submitted values, keeping only what is valid. */
    public static function from(mixed $input): self
    {
        $input = is_array($input) ? $input : [];
        $values = ['accent' => sanitize_hex_color((string) ($input['accent'] ?? '')) ?: self::DEFAULT_ACCENT];

        foreach (self::CHOICES as $option => $allowed) {
            $values[$option] = in_array($input[$option] ?? null, $allowed, true) ? $input[$option] : $allowed[0];
        }
        foreach (self::TOGGLES as $option => $default) {
            $values[$option] = array_key_exists($option, $input) ? (bool) $input[$option] : $default;
        }
        $values['figures'] = self::figuresFrom($input);
        foreach (self::TEXTS as $option) {
            $values[$option] = sanitize_text_field((string) ($input[$option] ?? ''));
        }
        // Custom CSS is printed inside a <style> element, so it must not be able to close that element.
        $values['customCss'] = trim(str_ireplace('</style', '', wp_strip_all_tags((string) ($input['customCss'] ?? ''))));

        return new self($values);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->values;
    }

    /** @return list<string> The figures the shop shows customers, from FIGURES, in their order. None when it shows none. */
    public function figures(): array
    {
        return $this->values['figures'];
    }

    public function shows(string $figure): bool
    {
        return in_array($figure, $this->values['figures'], true);
    }

    /**
     * The figures chosen. A shop saved before they could be chosen one by one had a single switch for all
     * four, which is read as all of them or none.
     *
     * @param array<string, mixed> $input
     * @return list<string>
     */
    private static function figuresFrom(array $input): array
    {
        if (is_array($input['figures'] ?? null)) {
            return array_values(array_intersect(self::FIGURES, $input['figures']));
        }
        return array_key_exists('showStats', $input) && ! $input['showStats'] ? [] : self::FIGURES;
    }

    public function accent(): string
    {
        return $this->values['accent'];
    }

    /** Black or white, whichever reads better on the accent colour. */
    public function onAccent(): string
    {
        [$red, $green, $blue] = sscanf($this->accent(), '#%02x%02x%02x');
        return (299 * $red + 587 * $green + 114 * $blue) / 1000 > 150 ? '#000000' : '#ffffff';
    }

    /** CSS classes for the page's root element, one per styling choice. */
    public function classes(): string
    {
        $classes = ['tdpq'];
        foreach (array_keys(self::CHOICES) as $option) {
            $classes[] = 'tdpq-' . $option . '-' . $this->values[$option];
        }
        return implode(' ', $classes);
    }

    public function toggle(string $option): bool
    {
        return (bool) $this->values[$option];
    }

    public function text(string $option): string
    {
        return (string) $this->values[$option];
    }

    public function customCss(): string
    {
        return $this->values['customCss'];
    }
}
