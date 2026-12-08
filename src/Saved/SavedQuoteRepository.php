<?php

declare(strict_types=1);

namespace TDPQ\Saved;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- These are the plugin's own tables, which WordPress has no functions for. They are read fresh each time because a price, a stock level or a machine must never be served stale.

use TDPQ\Infrastructure\Schema;

/**
 * Stores saved quotes.
 */
final class SavedQuoteRepository
{
    private const LIST_LIMIT = 200;
    private const TABLE = 'saved_quotes';

    public function create(string $kind, Offer $offer, string $thumbnail, string $email, string $name, string $pageUrl, int $validDays): SavedQuote
    {
        global $wpdb;
        $token = bin2hex(random_bytes(16));
        $wpdb->insert(Schema::table(self::TABLE), [
            'token' => $token,
            'kind' => $kind,
            'service' => $offer->service,
            'model_token' => $offer->modelToken,
            'file_name' => $offer->fileName,
            'choice' => wp_json_encode($offer->choice),
            'details' => wp_json_encode($offer->details),
            'files' => wp_json_encode($offer->files),
            'quantity' => $offer->quantity,
            'unit_cents' => $offer->unitCents,
            'total_cents' => $offer->unitCents * $offer->quantity,
            'thumbnail' => $thumbnail,
            'customer_email' => $email,
            'customer_name' => $name,
            'page_url' => $pageUrl,
            'created_at' => current_time('mysql', true),
            'expires_at' => SavedQuote::heldUntil(time(), $validDays),
        ]);
        return $this->findByToken($token);
    }

    public function findByToken(string $token): ?SavedQuote
    {
        if (preg_match('/^[0-9a-f]{32}$/', $token) !== 1) {
            return null;
        }
        global $wpdb;
        return self::toQuote($wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE token = %s', Schema::table(self::TABLE), $token), ARRAY_A));
    }

    /** @return list<SavedQuote> The most recent saved quotes, newest first. */
    public function recent(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT %d', Schema::table(self::TABLE), self::LIST_LIMIT), ARRAY_A);
        return array_map([self::class, 'toQuote'], $rows);
    }

    /** @return list<SavedQuote> Every saved quote sent to one email address, newest first. */
    public function ofCustomer(string $email): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE customer_email = %s ORDER BY id DESC', Schema::table(self::TABLE), $email), ARRAY_A);
        return array_map([self::class, 'toQuote'], $rows);
    }

    /** How many are neither ordered nor lapsed. */
    public function countOpen(): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE order_id = 0 AND expires_at > %s', Schema::table(self::TABLE), current_time('mysql', true)));
    }

    /**
     * The open quotes whose price lapses within the given number of days and that have had no reminder.
     * SavedQuote::isReminderDue() has the last word on each.
     *
     * @return list<SavedQuote>
     */
    public function lapsingWithin(int $days): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE order_id = 0 AND reminded_at IS NULL AND remind = 1 AND expires_at > %s AND expires_at <= %s ORDER BY id',
            Schema::table(self::TABLE),
            current_time('mysql', true),
            gmdate('Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS),
        ), ARRAY_A);
        return array_map([self::class, 'toQuote'], $rows);
    }

    /**
     * Records that the reminder is going out now. Only the first to ask is told yes, so two runs of the
     * scheduler at once cannot both send it.
     */
    public function claimReminder(SavedQuote $quote): bool
    {
        global $wpdb;
        return $wpdb->query($wpdb->prepare(
            'UPDATE %i SET reminded_at = %s WHERE id = %d AND reminded_at IS NULL',
            Schema::table(self::TABLE),
            current_time('mysql', true),
            $quote->id,
        )) === 1;
    }

    /** The customer asked not to be reminded about this quote. */
    public function stopReminder(SavedQuote $quote): void
    {
        global $wpdb;
        $wpdb->update(Schema::table(self::TABLE), ['remind' => 0], ['id' => $quote->id]);
    }

    public function markOrdered(string $token, int $orderId): void
    {
        global $wpdb;
        $wpdb->update(Schema::table(self::TABLE), ['order_id' => $orderId], ['token' => $token, 'order_id' => 0]);
    }

    /** @return list<string> The tokens of the uploads that quotes still open are made from, which must not be cleaned up. */
    public function filesInUse(): array
    {
        global $wpdb;
        $lists = $wpdb->get_col($wpdb->prepare('SELECT files FROM %i WHERE order_id = 0 AND expires_at > %s', Schema::table(self::TABLE), current_time('mysql', true)));
        return array_values(array_unique(array_merge([], ...array_map(static fn (string $files): array => array_map('strval', (array) json_decode($files, true)), $lists))));
    }

    /**
     * Deletes quotes that lapsed more than the given number of days ago without being ordered.
     *
     * @return int How many were removed.
     */
    public function purgeLapsed(int $olderThanDays): int
    {
        global $wpdb;
        return (int) $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE order_id = 0 AND expires_at < %s',
            Schema::table(self::TABLE),
            gmdate('Y-m-d H:i:s', time() - $olderThanDays * DAY_IN_SECONDS),
        ));
    }

    /** Deletes every saved quote sent to one email address, and says how many there were. */
    public function eraseCustomer(string $email): int
    {
        global $wpdb;
        return (int) $wpdb->delete(Schema::table(self::TABLE), ['customer_email' => $email]);
    }

    /** @param array<string, string|null>|null $row */
    private static function toQuote(?array $row): ?SavedQuote
    {
        if ($row === null) {
            return null;
        }
        return new SavedQuote(
            (int) $row['id'],
            $row['token'],
            $row['kind'],
            $row['service'],
            $row['model_token'],
            $row['file_name'],
            (array) json_decode($row['choice'], true),
            array_values((array) json_decode($row['details'], true)),
            (int) $row['quantity'],
            (int) $row['unit_cents'],
            (int) $row['total_cents'],
            $row['thumbnail'],
            $row['customer_email'],
            $row['customer_name'],
            $row['page_url'],
            $row['created_at'],
            $row['expires_at'],
            (int) $row['order_id'],
            $row['reminded_at'],
            (bool) $row['remind'],
            array_map('strval', (array) json_decode($row['files'], true)),
        );
    }
}
