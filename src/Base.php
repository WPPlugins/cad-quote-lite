<?php

declare(strict_types=1);

namespace TDPQ;

use TDPQ\Frontend\MachineOptions;
use TDPQ\Machines\Machine;
use TDPQ\Machines\MachineRepository;
use TDPQ\Pricing\PricingPolicy;
use TDPQ\Quote\ModelStore;
use TDPQ\Quote\UploadedModel;
use TDPQ\Requests\RequestDescriber;
use TDPQ\Saved\Saver;
use TDPQ\Stats\QuoteLog;
use WC_Order_Item;

/**
 * What the base shares with modules, and where they add their own parts to it.
 * Each list is read once, after every module has started, by the part of the base it is described with.
 */
final class Base
{
    /** @var array<string, RequestDescriber> By service: who describes a quote request for it. */
    public array $describers = [];

    /** @var array<string, Saver> By the kind of work: who saves a quote for it and sells it later at the saved price. */
    public array $savers = [];

    /** @var array<string, callable(string): (array<string, mixed>|null)> By service: what builds its quote form's settings. See QuotePage. */
    public array $forms = [];

    /** @var list<callable(): array<string, string>> What gives the strings those forms show, asked when a form is drawn. */
    public array $formText = [];

    /** @var array<string, callable(UploadedModel): array<string, mixed>> By service: what reads a new upload. See QuoteController. */
    public array $uploadReaders = [];

    /** @var list<string> The cart line keys that mark a line as instantly priced work, which names its upload as "model". */
    public array $cartKeys = [];

    /** @var list<callable(array<string, mixed>): (array{string, ?Machine}|null)> What tells the service and machine of a cart line. See OrderFee. */
    public array $lineWork = [];

    /** @var list<string> Order line details that modules keep and show in their own way. */
    public array $hiddenOrderMeta = [];

    /** @var list<callable(WC_Order_Item, string): (array{string, string}|null)> What the shop opens for an order line. See OrderFiles. */
    public array $fileLinks = [];

    /** @var array<string, callable(): string> By service: what gives the name on its admin tab, where that is shorter than the service's own. */
    public array $tabNames = [];

    /** @var array<string, mixed> What modules pass to their own parts of the admin screen. */
    public array $adminConfig = [];

    public function __construct(
        public readonly Settings $settings,
        public readonly ModelStore $models,
        public readonly MachineRepository $machines,
        public readonly MachineOptions $machineOptions,
        public readonly PricingPolicy $policy,
        public readonly QuoteLog $log,
    ) {
    }
}
