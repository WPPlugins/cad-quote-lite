<?php

declare(strict_types=1);

namespace TDPQ\Requests;

use TDPQ\Quote\UploadedModel;

/**
 * Checks what a customer chose for one service and describes it for the shop.
 */
interface RequestDescriber
{
    /**
     * @param array<string, mixed> $input What the quote form sent.
     * @throws InvalidRequest When the choices are not something the shop offers.
     */
    public function describe(UploadedModel $model, array $input, int $quantity): RequestDescription;
}
