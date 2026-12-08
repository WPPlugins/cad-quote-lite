<?php

declare(strict_types=1);

namespace TDPQ\Quote;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- These are the plugin's own tables, which WordPress has no functions for. They are read fresh each time because a price, a stock level or a machine must never be served stale.

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use TDPQ\Infrastructure\Schema;
use TDPQ\Service;
use TDPQ\Settings;
use TDPQ\WooCommerce\OrderFiles;

/**
 * Keeps uploaded model files.
 *
 * Files are stored under a random name that is never derived from what the browser sent,
 * in a folder that web servers honouring .htaccess will not serve.
 */
final class ModelStore
{
    private const FOLDER = 'tdpq-models';

    /** @var list<string> The order line details that name an upload, which keeps its file for as long as the order exists. */
    private array $orderMeta = [OrderFiles::MODEL_META];

    /** @var list<callable(): list<string>> Each gives the tokens of uploads still needed. See keepWhile(). */
    private array $keepers = [];

    /** @var list<callable(int): void> Each removes what one module worked out from an upload, given the upload's id. */
    private array $forgetters = [];

    public function __construct(private readonly Settings $settings)
    {
    }

    /** Keeps the files that orders name under another line detail, as well as the usual one. */
    public function keepOrderedUnder(string $metaKey): void
    {
        $this->orderMeta[] = $metaKey;
    }

    /** @param callable(): list<string> $tokens Gives the tokens of uploads that something besides an order or a request still needs, which are then kept. */
    public function keepWhile(callable $tokens): void
    {
        $this->keepers[] = $tokens;
    }

    /** @param callable(int): void $forget Removes what a module worked out from an upload, when the upload is deleted. */
    public function onRemove(callable $forget): void
    {
        $this->forgetters[] = $forget;
    }

    /**
     * @param array{name?: string, tmp_name?: string, size?: int, error?: int}|null $file An entry from the request's uploaded files.
     * @param string $service Which service the file is for, which decides the file types accepted.
     * @param list<string>|null $extensions The file types accepted, when they are not the service's usual ones.
     * @throws InvalidUpload
     */
    public function save(?array $file, string $service = Service::PRINT, ?array $extensions = null): UploadedModel
    {
        $extensions ??= Service::extensions($service);
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ! is_uploaded_file($file['tmp_name'])) {
            throw new InvalidUpload(__('The file did not upload. Try again.', 'cad-quote-lite'));
        }
        if ($file['size'] > $this->settings->maxUploadBytes()) {
            throw new InvalidUpload(sprintf(
                /* translators: %s: a file size such as "50 MB" */
                __('That file is too large. The limit is %s.', 'cad-quote-lite'),
                size_format($this->settings->maxUploadBytes()),
            ));
        }
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (! in_array($extension, $extensions, true)) {
            throw new InvalidUpload(sprintf(
                /* translators: %s: a list of file types such as "STL, OBJ, 3MF" */
                __('Upload one of these file types: %s.', 'cad-quote-lite'),
                strtoupper(implode(', ', $extensions)),
            ));
        }

        $token = bin2hex(random_bytes(16));
        $directory = $this->directory();
        // WordPress moves the upload, into the plugin's own folder and under a name that is never taken from the browser.
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $intoOwnFolder = static fn (array $uploads): array => ['path' => $directory, 'subdir' => ''] + $uploads;
        add_filter('upload_dir', $intoOwnFolder);
        $moved = wp_handle_upload($file, [
            'test_form' => false,
            // The file type was checked above against the service's own list. These formats come as text or as binary,
            // and are not among the types WordPress knows, so its own check of the contents cannot pass them.
            'test_type' => false,
            'unique_filename_callback' => static fn (): string => $token . '.' . $extension,
        ]);
        remove_filter('upload_dir', $intoOwnFolder);
        if (! isset($moved['file'])) {
            throw new InvalidUpload(__('The file could not be saved. Try again.', 'cad-quote-lite'));
        }
        return $this->record($token, sanitize_file_name($file['name']), $moved['file'], $service);
    }

    /**
     * Keeps a file the plugin wrote itself, such as the details of an order, the same way an
     * upload is kept: with a token, a picture, and the same clean-up once nothing needs it.
     *
     * @param string $name What to call the file, with its extension.
     */
    public function saveGenerated(string $contents, string $name, string $service): UploadedModel
    {
        $token = bin2hex(random_bytes(16));
        $path = $this->directory() . '/' . $token . '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
        file_put_contents($path, $contents);
        return $this->record($token, $name, $path, $service);
    }

    private function record(string $token, string $originalName, string $path, string $service): UploadedModel
    {
        global $wpdb;
        $wpdb->insert(Schema::table('models'), [
            'token' => $token,
            'original_name' => $originalName,
            'stored_name' => basename($path),
            'size_bytes' => filesize($path),
            'service' => $service,
            'created_at' => current_time('mysql', true),
        ]);
        return new UploadedModel((int) $wpdb->insert_id, $token, $originalName, $path, $service);
    }

    public function find(string $token): ?UploadedModel
    {
        if (preg_match('/^[0-9a-f]{32}$/', $token) !== 1) {
            return null;
        }

        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM %i WHERE token = %s', Schema::table('models'), $token),
            ARRAY_A,
        );
        if ($row === null) {
            return null;
        }
        return new UploadedModel((int) $row['id'], $row['token'], $row['original_name'], $this->directory() . '/' . $row['stored_name'], $row['service']);
    }

    /** Keeps the quote form's picture of a part, for the shop's job cards. An unusable picture is ignored. */
    public function savePicture(UploadedModel $model, mixed $picture): void
    {
        $picture = Thumbnail::clean($picture);
        if ($picture !== '') {
            global $wpdb;
            $wpdb->update(Schema::table('models'), ['thumbnail' => $picture], ['id' => $model->id]);
        }
    }

    /** The picture kept for an upload, as a data address, or an empty string when there is none. */
    public function pictureOf(string $token): string
    {
        if (preg_match('/^[0-9a-f]{32}$/', $token) !== 1) {
            return '';
        }
        global $wpdb;
        return (string) $wpdb->get_var($wpdb->prepare('SELECT thumbnail FROM %i WHERE token = %s', Schema::table('models'), $token));
    }

    /**
     * Deletes uploads older than the given number of days, along with their estimates.
     * Files that belong to an order are kept for as long as the order exists, and so are files of quote
     * requests still waiting on the shop or the customer, and files something else has asked to keep.
     *
     * @return int How many files were removed.
     */
    public function purgeUnordered(int $olderThanDays): int
    {
        global $wpdb;
        // One placeholder for each line detail that names an upload, as wpdb asks for a list of values.
        $keys = implode(', ', array_fill(0, count($this->orderMeta), '%s'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $keys holds placeholders only, one per value passed.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, token, stored_name FROM %i
             WHERE created_at < %s
               AND token NOT IN (SELECT meta_value FROM %i WHERE meta_key IN ($keys))
               AND id NOT IN (SELECT model_id FROM %i WHERE status IN ('new', 'quoted'))",
            Schema::table('models'),
            gmdate('Y-m-d H:i:s', time() - $olderThanDays * DAY_IN_SECONDS),
            $wpdb->prefix . 'woocommerce_order_itemmeta',
            ...[...$this->orderMeta, Schema::table('requests')],
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        $kept = array_merge([], ...array_map(static fn (callable $tokens): array => $tokens(), $this->keepers));
        $rows = array_filter($rows, static fn (array $row): bool => ! in_array($row['token'], $kept, true));
        foreach ($rows as $row) {
            $this->remove((int) $row['id'], $row['stored_name']);
        }
        return count($rows);
    }

    /** Deletes one upload that turned out to be unusable, along with anything worked out from it. */
    public function discard(UploadedModel $model): void
    {
        $this->remove($model->id, basename($model->path));
    }

    private function remove(int $id, string $storedName): void
    {
        global $wpdb;
        wp_delete_file($this->directory() . '/' . $storedName);
        $wpdb->delete(Schema::table('estimates'), ['model_id' => $id]);
        foreach ($this->forgetters as $forget) {
            $forget($id);
        }
        $wpdb->delete(Schema::table('models'), ['id' => $id]);
    }

    /**
     * Checks whether a stranger could download an uploaded model straight from the web server.
     *
     * The folder is protected by an .htaccess rule, which Apache honours and nginx ignores, so this asks
     * the site for a throwaway file the same way a visitor would.
     *
     * @return bool|null True when files are reachable, false when they are blocked, null when the check could not run.
     */
    public function isPubliclyReadable(): ?bool
    {
        $name = 'probe-' . bin2hex(random_bytes(8)) . '.stl';
        $path = $this->directory() . '/' . $name;
        if (file_put_contents($path, 'tdpq-probe') === false) {
            return null;
        }
        $response = wp_remote_get(wp_upload_dir()['baseurl'] . '/' . self::FOLDER . '/' . $name, ['timeout' => 5]);
        wp_delete_file($path);

        if (is_wp_error($response)) {
            return null;
        }
        return wp_remote_retrieve_response_code($response) === 200 && wp_remote_retrieve_body($response) === 'tdpq-probe';
    }

    /** The folder's address path, for showing a shop owner which location to block. */
    public function publicPath(): string
    {
        return wp_parse_url(wp_upload_dir()['baseurl'], PHP_URL_PATH) . '/' . self::FOLDER . '/';
    }

    private function directory(): string
    {
        $directory = wp_upload_dir()['basedir'] . '/' . self::FOLDER;
        if (! is_dir($directory)) {
            wp_mkdir_p($directory);
            file_put_contents($directory . '/.htaccess', "Require all denied\n");
            file_put_contents($directory . '/index.php', "<?php\n");
        }
        return $directory;
    }
}
