<?php

declare(strict_types=1);

namespace TDPQ\Saved;

/**
 * A price a customer asked to be emailed, kept so they can come back and order at it.
 *
 * The price is held until a date: until then the shop sells the work at this price whatever it has since
 * done to its rates. It copies names instead of pointing at catalogue rows, so it still reads correctly
 * after the catalogue changes.
 */
final class SavedQuote
{
    /** The price is held and the work has not been ordered. */
    public const OPEN = 'open';
    /** The customer ordered it; see the order. */
    public const ORDERED = 'ordered';
    /** The hold ended before it was ordered. */
    public const LAPSED = 'lapsed';

    private const DAY_IN_SECONDS = 86400;

    /**
     * @param array<string, mixed>              $choice  What the customer chose, as a cart line carries it.
     * @param list<array{0: string, 1: string}> $details Label and value pairs, as the quote form names the choices.
     * @param list<string>                      $files   The tokens of every upload the work is made from.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $token,
        /** Which saver made it and can put it in the cart; see Saver. */
        public readonly string $kind,
        public readonly string $service,
        /** The upload it was priced from, or an empty string for work that has none, such as a plate. */
        public readonly string $modelToken,
        public readonly string $fileName,
        public readonly array $choice,
        public readonly array $details,
        public readonly int $quantity,
        public readonly int $unitCents,
        public readonly int $totalCents,
        /** A small picture of the part as a data address, or an empty string. */
        public readonly string $thumbnail,
        public readonly string $customerEmail,
        public readonly string $customerName,
        /** The page the quote form was on, which is where the customer's link opens. */
        public readonly string $pageUrl,
        public readonly string $createdAt,
        /** When the price stops being held, in UTC like every time stored here. */
        public readonly string $expiresAt,
        public readonly int $orderId,
        public readonly ?string $remindedAt,
        /** Whether the customer still wants the reminder. */
        public readonly bool $wantsReminder,
        public readonly array $files,
    ) {
    }

    /** The moment a price saved at `$now` stops being held, as it is stored. */
    public static function heldUntil(int $now, int $validDays): string
    {
        return gmdate('Y-m-d H:i:s', $now + $validDays * self::DAY_IN_SECONDS);
    }

    /** One of OPEN, ORDERED and LAPSED. */
    public function state(int $now): string
    {
        if ($this->orderId > 0) {
            return self::ORDERED;
        }
        return self::timestamp($this->expiresAt) > $now ? self::OPEN : self::LAPSED;
    }

    /** Whether the work is still sold at this price. */
    public function isHeld(int $now): bool
    {
        return $this->state($now) === self::OPEN;
    }

    /**
     * When the one reminder goes out: a number of days before the price lapses. Null when the price was
     * never held for longer than that, since a reminder would arrive with the quote itself.
     */
    public function reminderAt(int $daysBefore): ?int
    {
        $at = self::timestamp($this->expiresAt) - $daysBefore * self::DAY_IN_SECONDS;
        return $at > self::timestamp($this->createdAt) ? $at : null;
    }

    /** Whether the reminder should go out now: once, to a customer who wants it, about a price still held. */
    public function isReminderDue(int $now, int $daysBefore): bool
    {
        $at = $this->reminderAt($daysBefore);
        return $this->isHeld($now) && $this->wantsReminder && $this->remindedAt === null && $at !== null && $at <= $now;
    }

    private static function timestamp(string $utc): int
    {
        return (int) strtotime($utc . ' UTC');
    }
}
