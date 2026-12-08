<?php

declare(strict_types=1);

namespace TDPQ\Hosted;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

/**
 * Talks to the hosted slicing service about subscribing: which plans exist, starting a checkout,
 * collecting the API key once it is paid for, and opening the billing page.
 * Slicing itself goes through SlicerClient, whichever slicing service the site is connected to.
 */
final class HostedService
{
    /**
     * Where the hosted service lives. Change it with the tdpq_hosted_service_url filter.
     * It must only ever name a domain the plugin's authors control.
     */
    public const DEFAULT_URL = 'https://quote-api.bxprecision.com.au';

    private const TIMEOUT_SECONDS = 15;

    public function __construct(private readonly string $baseUrl)
    {
    }

    /** Where the hosted service lives for this site: the usual address, or the one the tdpq_hosted_service_url filter gives. */
    public static function address(): string
    {
        return untrailingslashit((string) apply_filters('tdpq_hosted_service_url', self::DEFAULT_URL));
    }

    public function url(): string
    {
        return $this->baseUrl;
    }

    /** @return list<array{id: string, name: string, monthlySlices: int|null, price: string, free: bool}> */
    public function plans(): array
    {
        [$status, $payload] = $this->request('GET', '/v1/plans');
        if ($status !== 200 || ! is_array($payload['plans'] ?? null)) {
            throw new HostedServiceError(self::explain($status, $payload));
        }
        return array_values($payload['plans']);
    }

    /**
     * Collects the API key for the site's free allowance.
     * The service confirms the site is real by fetching $proofUrl from it and looking for the hash of $proof.
     */
    public function startFree(string $proofUrl, string $proof): string
    {
        [$status, $payload] = $this->request('POST', '/v1/connect/free', ['proofUrl' => $proofUrl, 'proof' => $proof]);
        if ($status !== 201 || empty($payload['apiKey'])) {
            throw new HostedServiceError(self::explain($status, $payload));
        }
        return (string) $payload['apiKey'];
    }

    /**
     * Starts a subscription checkout.
     *
     * @param string|null $currentApiKey The site's key if it is already connected, so that its account is
     *                                   the one moved onto the subscription.
     * @return array{checkoutUrl: string, connectToken: string} The page to send the shop owner to, and the
     *                                                           token that later collects the key.
     */
    public function startSubscription(string $planId, string $returnUrl, ?string $currentApiKey = null): array
    {
        [$status, $payload] = $this->request('POST', '/v1/connect', ['plan' => $planId, 'returnUrl' => $returnUrl], $currentApiKey);
        if ($status !== 201 || empty($payload['checkoutUrl']) || empty($payload['connectToken'])) {
            throw new HostedServiceError(self::explain($status, $payload));
        }
        return ['checkoutUrl' => (string) $payload['checkoutUrl'], 'connectToken' => (string) $payload['connectToken']];
    }

    /**
     * Collects the API key for a subscription that has been paid for.
     *
     * @return string|null The key, or null while payment has not been confirmed yet.
     * @throws HostedServiceError When the request has expired or its key was already collected.
     */
    public function collectKey(string $connectToken): ?string
    {
        [$status, $payload] = $this->request('POST', '/v1/connect/claim', ['connectToken' => $connectToken]);
        if ($status === 202) {
            return null;
        }
        if ($status !== 200 || empty($payload['apiKey'])) {
            throw new HostedServiceError(self::explain($status, $payload));
        }
        return (string) $payload['apiKey'];
    }

    /** The page where the shop manages its card, plan and cancellation. */
    public function billingPortalUrl(string $apiKey, string $returnUrl): string
    {
        [$status, $payload] = $this->request('POST', '/v1/billing-portal', ['returnUrl' => $returnUrl], $apiKey);
        if ($status !== 200 || empty($payload['url'])) {
            throw new HostedServiceError(self::explain($status, $payload));
        }
        return (string) $payload['url'];
    }

    /** @param array<string, mixed> $payload */
    private static function explain(int $status, array $payload): string
    {
        // The service words its refusals for a shop owner, so they are passed on as they are.
        if ($status >= 400 && $status < 500 && is_string($payload['error'] ?? null) && $payload['error'] !== '') {
            return $payload['error'];
        }
        return 'The hosted slicing service could not be reached. Please try again shortly.';
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{int, array<string, mixed>}
     */
    private function request(string $method, string $path, ?array $body = null, ?string $apiKey = null): array
    {
        $response = wp_remote_request($this->baseUrl . $path, [
            'method' => $method,
            'timeout' => self::TIMEOUT_SECONDS,
            'headers' => array_filter([
                'Content-Type' => $body === null ? null : 'application/json',
                'Authorization' => $apiKey === null ? null : 'Bearer ' . $apiKey,
            ]),
            'body' => $body === null ? null : wp_json_encode($body),
        ]);
        if (is_wp_error($response)) {
            return [0, []];
        }
        $payload = json_decode(wp_remote_retrieve_body($response), true);
        return [(int) wp_remote_retrieve_response_code($response), is_array($payload) ? $payload : []];
    }
}
