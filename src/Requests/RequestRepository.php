<?php

declare(strict_types=1);

namespace TDPQ\Requests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- These are the plugin's own tables, which WordPress has no functions for. They are read fresh each time because a price, a stock level or a machine must never be served stale.

use TDPQ\Infrastructure\Schema;
use TDPQ\Quote\UploadedModel;
use TDPQ\Service;

/**
 * Stores quote requests.
 */
final class RequestRepository
{
    private const LIST_LIMIT = 200;

    public function create(UploadedModel $model, RequestDescription $description, int $quantity, string $notes, string $name, string $email, string $thumbnail): QuoteRequest
    {
        return $this->insert([
            'service' => $model->service,
            'model_id' => $model->id,
            'model_token' => $model->token,
            'file_name' => $model->originalName,
            'details' => wp_json_encode($description->details),
            'estimate_cents' => $description->estimateCents,
            'quantity' => $quantity,
            'notes' => $notes,
            'customer_name' => $name,
            'customer_email' => $email,
            'thumbnail' => $thumbnail,
        ]);
    }

    /** Stores a quote the shop wrote itself, for work agreed by phone or email. There is no uploaded file behind it. */
    public function createByHand(string $title, string $description, int $quantity, string $name, string $email): QuoteRequest
    {
        return $this->insert([
            'service' => Service::BY_HAND,
            'model_id' => 0,
            'model_token' => '',
            'file_name' => $title,
            'details' => '[]',
            'quantity' => $quantity,
            'notes' => $description,
            'customer_name' => $name,
            'customer_email' => $email,
            'thumbnail' => '',
        ]);
    }

    /** @param array<string, mixed> $values */
    private function insert(array $values): QuoteRequest
    {
        global $wpdb;
        $token = bin2hex(random_bytes(16));
        $wpdb->insert(Schema::table('requests'), [...$values, 'token' => $token, 'shop_message' => '', 'created_at' => current_time('mysql', true)]);
        return $this->findByToken($token);
    }

    public function find(int $id): ?QuoteRequest
    {
        global $wpdb;
        return self::toRequest($wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Schema::table('requests'), $id), ARRAY_A));
    }

    public function findByToken(string $token): ?QuoteRequest
    {
        if (preg_match('/^[0-9a-f]{32}$/', $token) !== 1) {
            return null;
        }
        global $wpdb;
        return self::toRequest($wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE token = %s', Schema::table('requests'), $token), ARRAY_A));
    }

    /** @return list<QuoteRequest> The most recent requests, newest first. */
    public function recent(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT %d', Schema::table('requests'), self::LIST_LIMIT), ARRAY_A);
        return array_map([self::class, 'toRequest'], $rows);
    }

    public function countWaiting(): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE status = %s', Schema::table('requests'), QuoteRequest::NEW));
    }

    public function quote(int $id, int $totalCents, string $message, int $validDays): void
    {
        $this->answer($id, [
            'status' => QuoteRequest::QUOTED,
            'total_cents' => $totalCents,
            'shop_message' => $message,
            'expires_at' => gmdate('Y-m-d H:i:s', time() + $validDays * DAY_IN_SECONDS),
        ]);
    }

    public function decline(int $id, string $message): void
    {
        $this->answer($id, ['status' => QuoteRequest::DECLINED, 'shop_message' => $message]);
    }

    public function markOrdered(string $token, int $orderId): void
    {
        global $wpdb;
        $wpdb->update(Schema::table('requests'), ['status' => QuoteRequest::ORDERED, 'order_id' => $orderId], ['token' => $token]);
    }

    /** @param array<string, mixed> $values */
    private function answer(int $id, array $values): void
    {
        global $wpdb;
        $wpdb->update(Schema::table('requests'), [...$values, 'answered_at' => current_time('mysql', true)], ['id' => $id]);
    }

    /** @param array<string, string>|null $row */
    private static function toRequest(?array $row): ?QuoteRequest
    {
        if ($row === null) {
            return null;
        }
        return new QuoteRequest(
            (int) $row['id'],
            $row['token'],
            $row['service'],
            $row['model_token'],
            $row['file_name'],
            array_values((array) json_decode($row['details'], true)),
            (int) $row['quantity'],
            $row['notes'],
            $row['customer_name'],
            $row['customer_email'],
            $row['status'],
            (int) $row['total_cents'],
            $row['shop_message'],
            $row['created_at'],
            $row['expires_at'],
            (int) $row['order_id'],
            (int) $row['estimate_cents'],
            $row['thumbnail'],
        );
    }
}
