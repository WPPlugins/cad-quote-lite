<?php

declare(strict_types=1);

namespace TDPQ\Rest;

/**
 * Caps how often one visitor can do something expensive, counted per IP address in a fixed window.
 */
final class RateLimiter
{
    public function __construct(
        private readonly string $action,
        private readonly int $limit,
        private readonly int $windowSeconds,
    ) {
    }

    /** Records one attempt and reports whether it is within the limit. */
    public function allow(): bool
    {
        $address = sanitize_text_field(wp_unslash((string) ($_SERVER['REMOTE_ADDR'] ?? '')));
        $key = 'tdpq_rate_' . $this->action . '_' . hash_hmac('sha256', $address, wp_salt());

        $count = (int) get_transient($key);
        if ($count >= $this->limit) {
            return false;
        }
        set_transient($key, $count + 1, $this->windowSeconds);
        return true;
    }
}
