<?php

declare(strict_types=1);

namespace TDPQ\Admin;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- These are the plugin's own tables, which WordPress has no functions for. They are read fresh each time because a price, a stock level or a machine must never be served stale.

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use InvalidArgumentException;
use TDPQ\Catalog\CatalogRepository;
use TDPQ\Infrastructure\Schema;
use TDPQ\Machines\ExtraCost;
use TDPQ\Machines\Machine;
use TDPQ\Machines\MachineExtras;
use TDPQ\Machines\MachineRepository;
use TDPQ\Machines\Unit;
use TDPQ\Pricing\QuantityDiscounts;
use TDPQ\Rest\QuoteController;
use TDPQ\Service;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The admin screen's routes for the shop's machines, of every service. Shop managers only.
 * Each change returns the fresh list.
 */
final class MachineAdminController
{
    private const MAX_EXTRA_COSTS = 20;
    /** No machine is a hundred metres long, and no sheet or smallest part a metre thick. */
    private const MOST_SIDE_MM = 100000.0;
    private const MOST_THICKNESS_MM = 1000.0;

    public function __construct(
        private readonly MachineRepository $machines,
        private readonly CatalogRepository $catalog,
    ) {
    }

    public function register(): void
    {
        $route = function (string $path, string $methods, string $handler): void {
            register_rest_route(QuoteController::NAMESPACE, '/admin/machines' . $path, [
                'methods' => $methods,
                'callback' => [$this, $handler],
                'permission_callback' => static fn (): bool => current_user_can(AdminController::CAPABILITY),
            ]);
        };
        $route('', 'GET', 'index');
        $route('', 'POST', 'save');
        $route('/order', 'POST', 'reorder');
        $route('/(?P<id>\d+)', 'DELETE', 'delete');
    }

    public function index(): WP_REST_Response
    {
        $units = [];
        foreach (Service::all() as $service) {
            $units[$service] = array_map(static fn (string $unit): array => ['id' => $unit, 'label' => Unit::label($unit)], Service::units($service));
        }
        return new WP_REST_Response([
            'machines' => array_map([self::class, 'present'], $this->machines->all()),
            'units' => $units,
        ]);
    }

    public function save(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $input = (array) $request->get_json_params();
        $id = (int) ($input['id'] ?? 0);
        $before = $id > 0 ? $this->machines->find($id) : null;
        try {
            $costs = array_map(
                static function (array $cost): ExtraCost {
                    $label = sanitize_text_field((string) ($cost['label'] ?? ''));
                    /* translators: %s: the name the shop gave an extra cost, such as "Power" */
                    return new ExtraCost($label, Entered::cents($cost['cents'] ?? 0, sprintf(__('The extra cost "%s"', 'cad-quote-lite'), $label)), (string) ($cost['per'] ?? ''));
                },
                array_slice(array_values((array) ($input['extraCosts'] ?? [])), 0, self::MAX_EXTRA_COSTS),
            );
            $services = self::servicesOf($before?->service ?? (string) ($input['service'] ?? ''), $input['services'] ?? null);
            $priced = in_array($services[0], Service::priced(), true);
            $round = ! empty($input['round']);
            $machine = new Machine(
                $before?->id ?? 0,
                $services[0],
                sanitize_text_field((string) ($input['name'] ?? '')),
                sanitize_text_field((string) ($input['description'] ?? '')),
                ! empty($input['enabled']),
                self::sizeFrom($input['sizeMm'] ?? [], $round),
                Entered::cents($input['setupFeeCents'] ?? 0, __('Setup fee per order line', 'cad-quote-lite')),
                Entered::cents($input['minimumUnitPriceCents'] ?? 0, __('Minimum price per part', 'cad-quote-lite')),
                $costs,
                isset($input['materialIds']) ? array_values(array_unique(array_map('intval', (array) $input['materialIds']))) : null,
                sanitize_text_field((string) ($input['printerPreset'] ?? '')),
                Entered::decimal($input['maxThicknessMm'] ?? 0, __('Thickest material (mm)', 'cad-quote-lite'), 0, self::MOST_THICKNESS_MM),
                // A service priced by hand has no pricing rules, so neither do its machines.
                $priced && isset($input['orderFeeCents']) ? Entered::cents($input['orderFeeCents'], __('Startup cost per order', 'cad-quote-lite')) : null,
                $priced && isset($input['quantityDiscounts']) ? QuantityDiscounts::fromInput($input['quantityDiscounts'], __('Quantity discounts', 'cad-quote-lite')) : null,
                array_slice($services, 1),
                Entered::decimal($input['minSideMm'] ?? 0, __('Smallest part (mm)', 'cad-quote-lite'), 0, self::MOST_THICKNESS_MM),
                $round,
                isset($input['infills']) ? array_values(array_unique(array_map('intval', (array) $input['infills']))) : null,
                isset($input['defaultInfill']) ? (int) $input['defaultInfill'] : null,
                sanitize_text_field((string) ($input['group'] ?? '')),
                MachineExtras::clean($input['extras'] ?? null, $before?->extras ?? []),
            );
        } catch (InvalidArgumentException $invalid) {
            return new WP_Error('tdpq_invalid_machine', $invalid->getMessage(), ['status' => 400]);
        }
        $this->machines->save($machine);

        if ($before !== null && $before->printerPreset !== $machine->printerPreset) {
            $this->forgetEstimatesOf($machine->id);
        }
        return $this->index();
    }

    public function reorder(WP_REST_Request $request): WP_REST_Response
    {
        $this->machines->reorder(array_map('intval', (array) ($request->get_json_params()['ids'] ?? [])));
        return $this->index();
    }

    public function delete(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request['id'];
        if ($this->catalog->profileIdsFor($id) !== []) {
            return new WP_Error(
                'tdpq_machine_in_use',
                __('This printer still has quality levels. Move them to another machine or delete them first.', 'cad-quote-lite'),
                ['status' => 409],
            );
        }
        $this->machines->delete($id);
        return $this->index();
    }

    /**
     * The largest job a machine takes, as the admin screen sent it: width, depth and height, or for a round bed its diameter twice and its height.
     *
     * @return array{float, float, float}
     */
    private static function sizeFrom(mixed $sent, bool $round): array
    {
        $names = $round
            ? [__('Diameter (mm)', 'cad-quote-lite'), __('Diameter (mm)', 'cad-quote-lite'), __('Height (mm)', 'cad-quote-lite')]
            : [__('Width (mm)', 'cad-quote-lite'), __('Depth (mm)', 'cad-quote-lite'), __('Height (mm)', 'cad-quote-lite')];
        $sides = array_slice(array_pad(array_values((array) $sent), 3, 0), 0, 3);
        return array_map(static fn (mixed $side, string $name): float => Entered::decimal($side, $name, 0, self::MOST_SIDE_MM, 1), $sides, $names);
    }

    /**
     * The services a machine being saved does, the one it belongs to first.
     * A machine stays with the service it was made for, except where a module says one machine can do several
     * of its services. Such a machine does any of them, but at least one.
     *
     * @return non-empty-list<string>
     */
    private static function servicesOf(string $madeFor, mixed $chosen): array
    {
        $possible = Service::sharing($madeFor);
        if (count($possible) < 2 || ! is_array($chosen)) {
            return [$madeFor];
        }
        $services = array_values(array_intersect($possible, $chosen));
        if ($services === []) {
            throw new InvalidArgumentException(__('A machine has to do at least one kind of work.', 'cad-quote-lite'));
        }
        return $services;
    }

    /** Estimates were sliced for the printer the machine used to be, so they no longer describe what will be printed. */
    private function forgetEstimatesOf(int $machineId): void
    {
        global $wpdb;
        foreach ($this->catalog->profileIdsFor($machineId) as $profileId) {
            $wpdb->delete(Schema::table('estimates'), ['profile_id' => $profileId]);
        }
    }

    /** @return array<string, mixed> */
    private static function present(Machine $machine): array
    {
        return [
            'id' => $machine->id,
            'service' => $machine->service,
            'services' => $machine->services(),
            'name' => $machine->name,
            'description' => $machine->description,
            'enabled' => $machine->enabled,
            'sizeMm' => $machine->sizeMm,
            'setupFeeCents' => $machine->setupFeeCents,
            'minimumUnitPriceCents' => $machine->minimumUnitPriceCents,
            'extraCosts' => array_map(static fn (ExtraCost $cost): array => $cost->toArray(), $machine->extraCosts),
            'materialIds' => $machine->materialIds,
            'printerPreset' => $machine->printerPreset,
            'maxThicknessMm' => $machine->maxThicknessMm,
            'orderFeeCents' => $machine->orderFeeCents,
            'quantityDiscounts' => $machine->quantityDiscounts === null ? null : QuantityDiscounts::toRows($machine->quantityDiscounts),
            'minSideMm' => $machine->minSideMm,
            'round' => $machine->round,
            'infills' => $machine->infills,
            'defaultInfill' => $machine->defaultInfill,
            'group' => $machine->group,
            // An object even when empty, so the admin screen can add to it.
            'extras' => (object) $machine->extras,
        ];
    }
}
