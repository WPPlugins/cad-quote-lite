<?php

declare(strict_types=1);

namespace TDPQ\Turnaround;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use TDPQ\Admin\Entered;

/**
 * The turnarounds a shop offers, in the order customers see them. The first is the one a customer starts on.
 * A shop that offers none has no turnaround at all: nothing is asked, and no price or order changes.
 */
final class Turnarounds
{
    /** What a shop has until it saves its own: no options, and a working week of Monday to Friday. */
    public const DEFAULTS = ['options' => [], 'weekdays' => [1, 2, 3, 4, 5]];

    private const MOST_OPTIONS = 4;
    private const LONGEST_NAME = 40;
    private const MOST_DAYS = 365;
    private const LOWEST_PERCENT = -90;
    private const HIGHEST_PERCENT = 500;
    private const ID_LENGTH = 8;

    /** @param list<Turnaround> $options */
    private function __construct(private readonly array $options)
    {
    }

    /**
     * @param array<string, mixed> $stored   What clean() made of the shop's choices.
     * @param DateTimeImmutable    $now      Any moment of today, which each option's ready-by date is counted from.
     * @param DateTimeZone         $timezone The shop's.
     */
    public static function from(array $stored, DateTimeImmutable $now, DateTimeZone $timezone): self
    {
        $readyBy = new ReadyBy(array_map('intval', (array) ($stored['weekdays'] ?? self::DEFAULTS['weekdays'])), $timezone);
        return new self(array_map(
            static fn (array $option): Turnaround => new Turnaround(
                (string) $option['id'],
                (string) $option['name'],
                (int) $option['days'],
                (int) $option['percent'],
                $readyBy->date($now, (int) $option['days']),
            ),
            array_values((array) ($stored['options'] ?? [])),
        ));
    }

    /**
     * Makes what the admin screen sent safe to store. An option without a name is dropped, and one that
     * is new is given the id it keeps from then on.
     *
     * @return array{options: list<array{id: string, name: string, days: int, percent: int}>, weekdays: list<int>}
     */
    public static function clean(mixed $input): array
    {
        $input = is_array($input) ? $input : [];
        $options = [];
        foreach ((array) ($input['options'] ?? []) as $option) {
            $option = (array) $option;
            $name = mb_substr(sanitize_text_field((string) ($option['name'] ?? '')), 0, self::LONGEST_NAME);
            // Said, not dropped: a row left without a name would otherwise vanish on Save with nothing to show why.
            if ($name === '') {
                throw new InvalidArgumentException('Each turnaround option needs a name. Give it one, or remove the row.');
            }
            if (count($options) === self::MOST_OPTIONS) {
                throw new InvalidArgumentException(sprintf('You can offer up to %d turnaround options.', self::MOST_OPTIONS));
            }
            $id = (string) ($option['id'] ?? '');
            $isItsOwn = preg_match('/^[a-z0-9]{' . self::ID_LENGTH . '}$/', $id) === 1 && ! isset($options[$id]);
            $id = $isItsOwn ? $id : strtolower(wp_generate_password(self::ID_LENGTH, false));
            $options[$id] = [
                'id' => $id,
                'name' => $name,
                'days' => Entered::whole($option['days'] ?? 0, sprintf('The working days of "%s"', $name), 0, self::MOST_DAYS),
                'percent' => Entered::whole($option['percent'] ?? 0, sprintf('The price change of "%s"', $name), self::LOWEST_PERCENT, self::HIGHEST_PERCENT),
            ];
        }
        $weekdays = array_values(array_intersect(range(1, 7), array_map('intval', (array) ($input['weekdays'] ?? []))));
        // A shop that works no day at all would never have anything ready, so it keeps the usual week.
        return ['options' => array_values($options), 'weekdays' => $weekdays !== [] ? $weekdays : self::DEFAULTS['weekdays']];
    }

    /** @return list<Turnaround> */
    public function all(): array
    {
        return $this->options;
    }

    /** Whether a choice can be made as asked: none named, or one the shop still offers. */
    public function offers(string $id): bool
    {
        return $id === '' || $this->choose($id) !== null;
    }

    /** The option named, or the shop's first when none is. Null when the shop has no such option, or none at all. */
    public function choose(string $id): ?Turnaround
    {
        foreach ($this->options as $option) {
            if ($id === '' || $option->id === $id) {
                return $option;
            }
        }
        return null;
    }
}
