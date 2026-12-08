<?php

declare(strict_types=1);

namespace TDPQ\Rest;

use TDPQ\Requests\InvalidRequest;
use TDPQ\Requests\RequestIntake;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Takes requests for a hand-made quote from the quote form. Open to guests.
 *
 *   POST /tdpq/v1/requests   a file already uploaded, what is wanted, and who to send the quote to
 */
final class RequestController
{
    public function __construct(
        private readonly RequestIntake $intake,
        private readonly RateLimiter $limiter,
    ) {
    }

    public function register(): void
    {
        register_rest_route(QuoteController::NAMESPACE, '/requests', [
            'methods' => 'POST',
            'callback' => [$this, 'create'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function create(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        // A field people never see or fill in. Programs that fill in every field give themselves away.
        if ((string) ($request['website'] ?? '') !== '') {
            return new WP_REST_Response(['sent' => true], 201);
        }
        if (! $this->limiter->allow()) {
            return new WP_Error('tdpq_too_many_requests', __("You've sent a lot of requests. Try again in a little while.", 'cad-quote-lite'), ['status' => 429]);
        }
        try {
            $this->intake->accept($request->get_params());
        } catch (InvalidRequest $invalid) {
            return new WP_Error('tdpq_invalid_request', $invalid->getMessage(), ['status' => 400]);
        }
        return new WP_REST_Response(['sent' => true], 201);
    }
}
