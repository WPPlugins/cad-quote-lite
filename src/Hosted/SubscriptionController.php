<?php

declare(strict_types=1);

namespace TDPQ\Hosted;

use TDPQ\Admin\AdminController;
use TDPQ\Admin\AdminPage;
use TDPQ\Rest\QuoteController;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** The admin screen's routes for subscribing to the hosted slicing service. Shop managers only. */
final class SubscriptionController
{
    private const PROOF_ROUTE = '/hosted/proof';

    public function __construct(
        private readonly HostedService $service,
        private readonly Subscription $subscription,
    ) {
    }

    public function register(): void
    {
        $route = function (string $path, string $methods, string $handler): void {
            register_rest_route(QuoteController::NAMESPACE, '/admin/subscription' . $path, [
                'methods' => $methods,
                'callback' => [$this, $handler],
                'permission_callback' => static fn (): bool => current_user_can(AdminController::CAPABILITY),
            ]);
        };
        $route('/plans', 'GET', 'plans');
        $route('/free', 'POST', 'startFree');
        // The hosted service reads this, with no sign-in, to confirm the site is real. It shows only a hash.
        register_rest_route(QuoteController::NAMESPACE, self::PROOF_ROUTE, [
            'methods' => 'GET',
            'callback' => [$this, 'proof'],
            'permission_callback' => '__return_true',
        ]);
        $route('', 'POST', 'subscribe');
        $route('', 'DELETE', 'abandon');
        $route('/billing', 'POST', 'billing');
    }

    public function plans(): WP_REST_Response|WP_Error
    {
        return $this->answer(fn (): array => ['plans' => $this->service->plans()]);
    }

    public function subscribe(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $plan = sanitize_key((string) ($request->get_json_params()['plan'] ?? ''));
        return $this->answer(fn (): array => ['checkoutUrl' => $this->subscription->start($plan, AdminPage::url())]);
    }

    public function startFree(): WP_REST_Response|WP_Error
    {
        return $this->answer(function (): array {
            $this->subscription->startFree(rest_url(QuoteController::NAMESPACE . self::PROOF_ROUTE));
            return ['connected' => true];
        });
    }

    public function proof(): WP_REST_Response
    {
        $response = new WP_REST_Response(['proof' => $this->subscription->publishedProof()]);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    public function abandon(): WP_REST_Response
    {
        $this->subscription->abandon();
        return new WP_REST_Response(['abandoned' => true]);
    }

    public function billing(): WP_REST_Response|WP_Error
    {
        return $this->answer(fn (): array => ['url' => $this->subscription->billingPortalUrl(AdminPage::url())]);
    }

    /** @param callable(): array<string, mixed> $action */
    private function answer(callable $action): WP_REST_Response|WP_Error
    {
        try {
            return new WP_REST_Response($action());
        } catch (HostedServiceError $error) {
            return new WP_Error('tdpq_hosted_service', $error->getMessage(), ['status' => 502]);
        }
    }
}
