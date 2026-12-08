<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use TDPQ\Quote\ModelStore;
use TDPQ\Requests\RequestRepository;
use TDPQ\Rest\QuoteController;
use WC_Order_Item;
use WP_REST_Request;

/**
 * Shows a picture of the customer's own part wherever WooCommerce shows a product picture:
 * in the cart and checkout, in order emails, and on the order screen.
 *
 * The picture is the one the quote form took when the part was added to the cart. It is served from an
 * address that carries the upload's long random token, so only someone who already has that token,
 * which means the customer and the shop, can see it.
 */
final class PartPictures
{
    private const ROUTE = '/pictures/(?P<token>[0-9a-f]{32})';
    private const SIZE = 120;

    /** @param list<string> $cartKeys The cart line keys under which instantly priced work names its upload. */
    public function __construct(
        private readonly ModelStore $models,
        private readonly RequestRepository $requests,
        private readonly array $cartKeys,
    ) {
    }

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoute']);
        add_filter('woocommerce_store_api_cart_item_images', [$this, 'cartBlockImages'], 10, 2);
        add_filter('woocommerce_cart_item_thumbnail', [$this, 'cartThumbnail'], 10, 2);
        add_filter('woocommerce_order_item_thumbnail', [$this, 'orderThumbnail'], 10, 2);
        add_filter('woocommerce_admin_order_item_thumbnail', [$this, 'adminOrderThumbnail'], 10, 3);
    }

    public function registerRoute(): void
    {
        register_rest_route(QuoteController::NAMESPACE, self::ROUTE, [
            'methods' => 'GET',
            'callback' => [$this, 'serve'],
            'permission_callback' => '__return_true',
        ]);
    }

    /** Sends the picture itself, then ends the request so nothing is added after it. */
    public function serve(WP_REST_Request $request): void
    {
        $picture = $this->models->pictureOf((string) $request['token']);
        if (preg_match('#^data:(image/(?:png|jpeg));base64,(.+)$#', $picture, $parts) !== 1) {
            status_header(404);
            exit;
        }
        header('Content-Type: ' . $parts[1]);
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        echo base64_decode($parts[2]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- image bytes, checked when stored.
        exit;
    }

    /**
     * The cart and checkout blocks.
     *
     * @param mixed $images The product's own pictures.
     * @param mixed $line   The cart line.
     * @return mixed The part's picture in their place, when the line is a part that has one.
     */
    public function cartBlockImages($images, $line)
    {
        $url = is_array($line) ? $this->urlForCartLine($line) : null;
        if ($url === null) {
            return $images;
        }
        return [(object) ['id' => 0, 'src' => $url, 'thumbnail' => $url, 'srcset' => '', 'sizes' => '', 'name' => '', 'alt' => __('Your part', 'cad-quote-lite')]];
    }

    /**
     * The older cart page and the mini cart.
     *
     * @param mixed $thumbnail The product picture's HTML.
     * @param mixed $line      The cart line.
     * @return mixed
     */
    public function cartThumbnail($thumbnail, $line)
    {
        $url = is_array($line) ? $this->urlForCartLine($line) : null;
        return $url === null ? $thumbnail : self::image($url);
    }

    /**
     * Order emails.
     *
     * @param mixed $thumbnail The product picture's HTML.
     * @param mixed $item      The order line.
     * @return mixed
     */
    public function orderThumbnail($thumbnail, $item)
    {
        $url = $item instanceof WC_Order_Item ? $this->urlForToken((string) $item->get_meta(OrderFiles::MODEL_META)) : null;
        return $url === null ? $thumbnail : self::image($url);
    }

    /**
     * The order screen in the admin.
     *
     * @param mixed $thumbnail The product picture's HTML.
     * @param mixed $itemId    Unused.
     * @param mixed $item      The order line.
     * @return mixed
     */
    public function adminOrderThumbnail($thumbnail, $itemId, $item)
    {
        return $this->orderThumbnail($thumbnail, $item);
    }

    /** @param array<string, mixed> $line */
    private function urlForCartLine(array $line): ?string
    {
        $token = null;
        foreach ($this->cartKeys as $key) {
            $token ??= $line[$key]['model'] ?? null;
        }
        if ($token === null && isset($line[RequestCart::KEY])) {
            $token = $this->requests->findByToken((string) $line[RequestCart::KEY]['token'])?->modelToken;
        }
        return $this->urlForToken((string) $token);
    }

    /** The picture's address, or nothing when the upload has no picture. */
    private function urlForToken(string $token): ?string
    {
        return $this->models->pictureOf($token) === '' ? null : rest_url(QuoteController::NAMESPACE . '/pictures/' . $token);
    }

    private static function image(string $url): string
    {
        return sprintf('<img src="%s" width="%d" height="%d" alt="%s" style="object-fit:contain;">', esc_url($url), self::SIZE, self::SIZE, esc_attr__('Your part', 'cad-quote-lite'));
    }
}
