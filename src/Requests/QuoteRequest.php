<?php

declare(strict_types=1);

namespace TDPQ\Requests;

/**
 * Work a customer asked the shop to price by hand, and how far it has got.
 */
final class QuoteRequest
{
    /** Waiting for the shop to answer. */
    public const NEW = 'new';
    /** The shop sent a price; waiting for the customer to pay. */
    public const QUOTED = 'quoted';
    /** The shop said it cannot do the work. */
    public const DECLINED = 'declined';
    /** The customer paid; see the order. */
    public const ORDERED = 'ordered';

    /**
     * @param list<array{0: string, 1: string}> $details Label and value pairs describing what was asked for.
     * @param int $totalCents The shop's price for the whole quantity, before tax and shipping.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $token,
        public readonly string $service,
        public readonly string $modelToken,
        public readonly string $fileName,
        public readonly array $details,
        public readonly int $quantity,
        public readonly string $notes,
        public readonly string $customerName,
        public readonly string $customerEmail,
        public readonly string $status,
        public readonly int $totalCents,
        public readonly string $shopMessage,
        public readonly string $createdAt,
        public readonly ?string $expiresAt,
        public readonly int $orderId,
        /** The plugin's own price for the whole quantity, or 0 when it had none. */
        public readonly int $estimateCents = 0,
        /** A small picture of the part as a data address, or an empty string. */
        public readonly string $thumbnail = '',
    ) {
    }

    /** Whether there is an uploaded file behind the request. A quote the shop wrote itself has none. */
    public function hasFile(): bool
    {
        return $this->modelToken !== '';
    }

    /** Whether the customer can still pay the price the shop sent. */
    public function canBePaid(int $now): bool
    {
        return $this->status === self::QUOTED && ! $this->hasExpired($now);
    }

    public function hasExpired(int $now): bool
    {
        return $this->status === self::QUOTED && $this->expiresAt !== null && strtotime($this->expiresAt . ' UTC') < $now;
    }
}
