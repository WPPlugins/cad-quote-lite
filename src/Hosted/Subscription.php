<?php

declare(strict_types=1);

namespace TDPQ\Hosted;

use TDPQ\Settings;

/**
 * A shop's subscription to the hosted slicing service, from the shop's side:
 * start one, connect the site once it is paid for, and reach the billing page.
 */
final class Subscription
{
    /** The token of a checkout that was started and whose key has not been collected yet. */
    private const PENDING_OPTION = 'tdpq_connect_token';
    /** A short-lived secret whose hash the site publishes, to show the service this site is the one asking. */
    private const PROOF_TRANSIENT = 'tdpq_site_proof';
    private const PROOF_LIFETIME_SECONDS = 600;

    public function __construct(
        private readonly HostedService $service,
        private readonly Settings $settings,
    ) {
    }

    /** Connects the site on the free plan. @param string $proofUrl Where the service can read publishedProof(). */
    public function startFree(string $proofUrl): void
    {
        $proof = wp_generate_password(48, false);
        set_transient(self::PROOF_TRANSIENT, $proof, self::PROOF_LIFETIME_SECONDS);
        try {
            $apiKey = $this->service->startFree($proofUrl, $proof);
        } finally {
            delete_transient(self::PROOF_TRANSIENT);
        }
        $this->settings->connectSlicer($this->service->url(), $apiKey);
        delete_option(self::PENDING_OPTION);
    }

    /** The hash the site shows the service while startFree() is under way, or null at any other time. */
    public function publishedProof(): ?string
    {
        $proof = get_transient(self::PROOF_TRANSIENT);
        return is_string($proof) && $proof !== '' ? hash('sha256', $proof) : null;
    }

    /** @return string The checkout page to send the shop owner to. */
    public function start(string $planId, string $returnUrl): string
    {
        // A site already on the hosted service, on the free plan, keeps its account when it subscribes.
        $started = $this->service->startSubscription($planId, $returnUrl, $this->isHosted() ? $this->settings->slicerApiKey() : null);
        update_option(self::PENDING_OPTION, $started['connectToken'], false);
        return $started['checkoutUrl'];
    }

    /**
     * Connects the site if a started subscription has now been paid for.
     * Safe to call on every admin page load: it does nothing unless a checkout is waiting.
     *
     * @return string|null A message for the shop owner when a started subscription can no longer be finished.
     */
    public function finishPending(): ?string
    {
        $token = (string) get_option(self::PENDING_OPTION, '');
        if ($token === '') {
            return null;
        }
        try {
            $apiKey = $this->service->collectKey($token);
        } catch (HostedServiceError $error) {
            delete_option(self::PENDING_OPTION);
            return $error->getMessage();
        }
        if ($apiKey !== null) {
            $this->settings->connectSlicer($this->service->url(), $apiKey);
            delete_option(self::PENDING_OPTION);
        }
        return null;
    }

    public function isPending(): bool
    {
        return (string) get_option(self::PENDING_OPTION, '') !== '';
    }

    /** Stops waiting for a checkout the shop owner walked away from. */
    public function abandon(): void
    {
        delete_option(self::PENDING_OPTION);
    }

    /** Whether the site is connected to the hosted service, as opposed to a slicer the shop runs itself. */
    public function isHosted(): bool
    {
        return $this->settings->slicerApiKey() !== '' && $this->settings->slicerUrl() === untrailingslashit($this->service->url());
    }

    public function billingPortalUrl(string $returnUrl): string
    {
        return $this->service->billingPortalUrl($this->settings->slicerApiKey(), $returnUrl);
    }
}
