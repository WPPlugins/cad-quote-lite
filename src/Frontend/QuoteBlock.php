<?php

declare(strict_types=1);

namespace TDPQ\Frontend;

use TDPQ\Service;

/**
 * The quote form as a block, so it can be placed from the block editor: in a page or post, in a widget
 * area, or in a template of a block theme. It shows the same form as the [cad_quote] shortcode.
 */
final class QuoteBlock
{
    public const NAME = 'tdpq/quote';
    private const EDITOR_HANDLE = 'tdpq-block-editor';

    public function __construct(private readonly QuotePage $page)
    {
    }

    public function register(): void
    {
        add_action('init', [$this, 'registerBlock']);
    }

    public function registerBlock(): void
    {
        wp_register_script(
            self::EDITOR_HANDLE,
            plugins_url('assets/build/block-editor.js', TDPQ_FILE),
            ['wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n'],
            TDPQ_VERSION,
            true,
        );
        // What the block can be set to show: every service, or one of those this copy of the plugin has.
        $choices = [['value' => '', 'label' => __('Every service you offer', 'cad-quote-lite')]];
        foreach (Service::all() as $service) {
            /* translators: %s: the name of a service, such as "3D printing" */
            $choices[] = ['value' => $service, 'label' => sprintf(__('%s only', 'cad-quote-lite'), Service::label($service))];
        }
        wp_add_inline_script(self::EDITOR_HANDLE, 'window.tdpqBlockServices = ' . wp_json_encode($choices) . ';', 'before');
        register_block_type(self::NAME, [
            'api_version' => 3,
            'title' => __('CAD Quote', 'cad-quote-lite'),
            'description' => __('Lets customers upload a file, see its price or ask for a quote, and add it to the cart.', 'cad-quote-lite'),
            'category' => 'widgets',
            'keywords' => ['3d', 'quote', 'stl', ...Service::all()],
            'supports' => ['align' => ['wide', 'full'], 'html' => false],
            // Empty shows every service the shop offers; a service's id shows only that one.
            'attributes' => ['service' => ['type' => 'string', 'default' => '']],
            'editor_script_handles' => [self::EDITOR_HANDLE],
            'render_callback' => fn (array $attributes): string => sprintf(
                '<div %s>%s</div>',
                get_block_wrapper_attributes(),
                $this->page->render((string) ($attributes['service'] ?? '')),
            ),
        ]);
    }
}
