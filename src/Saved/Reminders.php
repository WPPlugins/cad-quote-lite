<?php

declare(strict_types=1);

namespace TDPQ\Saved;

use Closure;
use TDPQ\Settings;

/**
 * Emails each customer one reminder of a saved quote, a few days before its price lapses, unless they have
 * ordered it, asked not to be reminded, or the shop sends none. Run by WordPress's scheduler every hour.
 */
final class Reminders
{
    public const HOOK = 'tdpq_quote_reminders';

    public function __construct(
        private readonly SavedQuoteRepository $quotes,
        private readonly SavedQuoteMailer $mailer,
        private readonly Settings $settings,
        /** What gives the savers by the kind of work each saves, asked for when reminders run since modules add theirs later. */
        private readonly Closure $savers,
    ) {
    }

    public function register(): void
    {
        add_action(self::HOOK, [$this, 'send']);
        if (! wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::HOOK);
        }
    }

    /** @return array<string, Saver> */
    private function savers(): array
    {
        return ($this->savers)();
    }

    /** @return int How many reminders went out. */
    public function send(): int
    {
        $daysBefore = $this->settings->quoteReminderDays();
        if ($daysBefore === null) {
            return 0;
        }
        $sent = 0;
        foreach ($this->quotes->lapsingWithin($daysBefore) as $quote) {
            // Claimed before it is sent: a reminder that might go out twice is worse than one that does not go out.
            // Nobody is reminded of a quote that can no longer be made, such as one in a material the shop has withdrawn.
            if (! ($this->savers()[$quote->kind] ?? null)?->stillOffers($quote)) {
                continue;
            }
            if ($quote->isReminderDue(time(), $daysBefore) && $this->quotes->claimReminder($quote)) {
                $this->mailer->sendReminder($quote);
                $sent++;
            }
        }
        return $sent;
    }
}
