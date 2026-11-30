<?php

declare(strict_types=1);

namespace CoaVault\Admin;

use CoaVault\Data\CoaRepository;
use CoaVault\Data\RecordInput;

/**
 * AJAX save/delete for COA batches from the product metabox. Nonce + cap guarded.
 * Both actions return the freshly rendered list so the UI updates in place.
 */
final class BatchController
{
    public const NONCE = 'coa_vault_admin';

    public function __construct(
        private CoaRepository $records,
        private AdminRenderer $renderer,
    ) {
    }

    public function register(): void
    {
        add_action('wp_ajax_coa_save_batch', [$this, 'save']);
        add_action('wp_ajax_coa_delete_batch', [$this, 'delete']);
    }

    public function save(): void
    {
        $this->guard();

        $input = (array) wp_unslash($_POST['coa'] ?? []); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $error = RecordInput::validate($input);
        if ($error !== null) {
            wp_send_json_error(['message' => $error], 400);
        }
        [$columns, $chars] = RecordInput::to_columns($input);

        $id = isset($input['id']) && $input['id'] !== '' ? (int) $input['id'] : null;
        if ($id !== null) {
            // An edit belongs to the product the record is stored under, not whatever
            // product_id the request names — authorize against that one.
            $existing = $this->records->find($id, false);
            if ($existing === null) {
                // Stale edit: the record was deleted elsewhere (another tab/user).
                wp_send_json_error(['message' => __('That COA no longer exists — it may have been deleted. Reload the page.', 'coa-vault')], 409);
            }
            $product_id = (int) $existing['product_id'];
            unset($columns['product_id']); // immutable on edit
        } else {
            $product_id = (int) $columns['product_id'];
            if ($product_id <= 0 || get_post_type($product_id) !== 'product') {
                wp_send_json_error(['message' => __('Missing product.', 'coa-vault')], 400);
            }
        }
        $this->guard_product($product_id);

        // A completely empty submit (stray click on the blank form) would store an
        // all-"—" row; require at least one substantive value.
        if (!RecordInput::has_content($columns, $chars)) {
            wp_send_json_error(['message' => __('Nothing to save — add at least one value or a certificate.', 'coa-vault')], 400);
        }

        $saved = $this->records->save_from_admin($id, $columns, $chars);
        if ($saved === 0) {
            wp_send_json_error(['message' => __('That COA no longer exists — it may have been deleted. Reload the page.', 'coa-vault')], 409);
        }
        if ($saved < 0) {
            wp_send_json_error(['message' => __('The database refused to save this COA. Nothing was changed — try again, or check the values.', 'coa-vault')], 500);
        }

        wp_send_json_success([
            'list_html' => $this->renderer->render_list($product_id),
        ]);
    }

    public function delete(): void
    {
        $this->guard();

        $id         = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $product_id = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;
        $record     = $id > 0 ? $this->records->find($id, false) : null;
        if ($record !== null) {
            $product_id = (int) $record['product_id'];
        }
        $this->guard_product($product_id);
        if ($record !== null) {
            $this->records->delete($id);
        }

        wp_send_json_success([
            'list_html' => $this->renderer->render_list($product_id),
        ]);
    }

    /**
     * edit_products only says the user may edit SOME products; a COA belongs to one, so
     * check that product too (a vendor-style role must not touch another seller's COAs).
     */
    private function guard_product(int $product_id): void
    {
        if ($product_id <= 0 || !current_user_can('edit_post', $product_id)) {
            wp_send_json_error(['message' => __('Not allowed.', 'coa-vault')], 403);
        }
    }

    private function guard(): void
    {
        if (!check_ajax_referer(self::NONCE, 'nonce', false) || !current_user_can('edit_products')) {
            wp_send_json_error(['message' => __('Not allowed.', 'coa-vault')], 403);
        }
    }
}
