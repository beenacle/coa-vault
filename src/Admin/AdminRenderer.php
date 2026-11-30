<?php

declare(strict_types=1);

namespace CoaVault\Admin;

use CoaVault\Data\CoaRepository;
use CoaVault\Data\SizeAliasBuilder;
use CoaVault\Support\Vocab;

/**
 * Renders the admin COA list + the add/edit form. Shared by the product metabox
 * and the AJAX controller (which returns a fresh list after each write).
 */
final class AdminRenderer
{
    public function __construct(
        private CoaRepository $records,
        private SizeAliasBuilder $aliases,
    ) {
    }

    public function render_list(int $product_id): string
    {
        $records = $this->records->find_by_product($product_id, true, false);
        if ($records === []) {
            return '<p class="coa-admin-empty">' . esc_html__('No COA batches yet.', 'coa-vault') . '</p>';
        }

        $rows = '';
        foreach ($records as $r) {
            $report = $r['report']['url'] !== ''
                ? '<a href="' . esc_url($r['report']['url']) . '" target="_blank" rel="noopener">' . esc_html(ucfirst((string) $r['report']['kind'])) . '</a>'
                : '—';
            if (!empty($r['report']['verify_url'])) {
                $report .= ' · <a href="' . esc_url((string) $r['report']['verify_url']) . '" target="_blank" rel="noopener">' . esc_html__('verify', 'coa-vault') . '</a>';
            }
            $size  = $r['size_token'] !== '' ? esc_html($r['size_token']) : ($r['applies_all_sizes'] ? esc_html__('All sizes', 'coa-vault') : '—');
            $latest = $r['is_latest'] ? ' <span class="coa-admin-latest">' . esc_html__('latest', 'coa-vault') . '</span>' : '';

            // A date the plugin refused to guess at (an ambiguous 06/04/2026) is kept as
            // the certificate's own text — show it so it can be corrected, not lost.
            $raw  = (string) ($r['analysis_date_raw'] ?? '');
            $date = ($r['analysis_date'] ?? '') !== ''
                ? esc_html((string) $r['analysis_date'])
                : ($raw !== ''
                    ? '<span class="coa-admin-date-raw" title="' . esc_attr__('This date could not be read unambiguously, so it was not stored. Set the certificate date order in COA → Settings, or edit this batch and pick the date.', 'coa-vault') . '">'
                        . esc_html($raw) . ' <em>' . esc_html__('(not set)', 'coa-vault') . '</em></span>'
                    : '—');

            $rows .= sprintf(
                '<tr data-record="%s">
                    <td>%s%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td>
                    <td><button type="button" class="button-link coa-edit">%s</button> | <button type="button" class="button-link coa-delete" data-id="%d">%s</button></td>
                </tr>',
                esc_attr((string) wp_json_encode($r)),
                $size,
                $latest,
                esc_html($r['batch'] !== '' ? $r['batch'] : '—'),
                esc_html($r['lab']['label'] !== '' ? $r['lab']['label'] : '—'),
                $date,
                $r['purity_pct'] !== null ? esc_html((string) $r['purity_pct']) . '%' : '—',
                $r['mass_mg'] !== null ? esc_html((string) $r['mass_mg']) . 'mg' : '—',
                $report,
                esc_html__('Edit', 'coa-vault'),
                (int) $r['id'],
                esc_html__('Delete', 'coa-vault')
            );
        }

        return '<table class="widefat striped coa-admin-table">
            <thead><tr>
                <th>' . esc_html__('Size', 'coa-vault') . '</th>
                <th>' . esc_html__('Batch', 'coa-vault') . '</th>
                <th>' . esc_html__('Lab', 'coa-vault') . '</th>
                <th>' . esc_html__('Date', 'coa-vault') . '</th>
                <th>' . esc_html__('Purity', 'coa-vault') . '</th>
                <th>' . esc_html__('Mass', 'coa-vault') . '</th>
                <th>' . esc_html__('Report', 'coa-vault') . '</th>
                <th>' . esc_html__('Actions', 'coa-vault') . '</th>
            </tr></thead>
            <tbody>' . $rows . '</tbody>
        </table>';
    }

    /**
     * The size as shoppers see it ("2.5 mg"). A global attribute's stored value is its term
     * SLUG ("2-5-mg"); the variation's get_attribute() gives the term name instead.
     */
    private static function size_label(\CoaVault\Data\SizeAlias $alias): string
    {
        if (!$alias->variation_id || $alias->attribute_slug === '' || !function_exists('wc_get_product')) {
            return '';
        }
        $variation = wc_get_product($alias->variation_id);
        return $variation instanceof \WC_Product
            ? trim(wp_strip_all_tags((string) $variation->get_attribute($alias->attribute_slug)))
            : '';
    }

    public function render_form(int $product_id): string
    {
        // Lab is a free-text field with suggestions (a <datalist>): the standard labs
        // PLUS any custom lab already used anywhere (self-extending) — so a lab typed
        // once shows up next time. Admins can still type a brand-new one.
        $lab_names = array_values(Vocab::LABS);
        foreach ($this->records->distinct_labs() as $label) {
            if ($label !== '' && !in_array($label, $lab_names, true)) {
                $lab_names[] = $label;
            }
        }
        $labs = '';
        foreach ($lab_names as $label) {
            $labs .= sprintf('<option value="%s"></option>', esc_attr($label));
        }

        // "Applies to" options, built from the product's REAL variations so admins
        // pick a size instead of typing a token or hunting a variation id. Each
        // option carries its variation id; selecting it fills both behind the scenes.
        // Simple products (no size variations) get only the whole-product option.
        $sizes = '<option value="" data-variation-id="">' . esc_html__('Whole product (all sizes)', 'coa-vault') . '</option>';
        foreach ($this->aliases->for_product($product_id) as $token => $alias) {
            $label  = self::size_label($alias) ?: ($alias->term_value !== '' ? $alias->term_value : $token);
            $sizes .= sprintf(
                '<option value="%s" data-variation-id="%s">%s</option>',
                esc_attr($token),
                esc_attr((string) ($alias->variation_id ?? '')),
                esc_html($label)
            );
        }

        return '<div class="coa-admin-form" data-product-id="' . esc_attr((string) $product_id) . '">
            <h4 class="coa-admin-form-title">' . esc_html__('Add / edit COA batch', 'coa-vault') . '</h4>
            <p class="coa-form-mode description" role="status" aria-live="polite"></p>
            <input type="hidden" class="coa-f-id" value="">
            <input type="hidden" class="coa-f-date-raw" value="">
            <input type="hidden" class="coa-f-variation" value="">

            <div class="coa-media">
                <input type="hidden" class="coa-f-fileid" value="">
                <input type="file" class="coa-scan-input" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" hidden>
                <div class="coa-drop">
                    <span class="dashicons dashicons-media-document coa-drop-icon" aria-hidden="true"></span>
                    <p class="coa-drop-text">' . esc_html__('Drag a certificate here, or', 'coa-vault') . '</p>
                    <p class="coa-drop-actions">
                        <button type="button" class="button button-primary coa-upload">' . esc_html__('Upload', 'coa-vault') . '</button>
                        <button type="button" class="button coa-pick-media">' . esc_html__('Media Library', 'coa-vault') . '</button>
                    </p>
                    <span class="description">' . esc_html__('Reads the QR code and fields for you and attaches the file. Optional — you can also just type the details below.', 'coa-vault') . '</span>
                    <div class="coa-drop-loading" aria-hidden="true">
                        <span class="spinner is-active"></span>
                        <span class="coa-drop-loading-text">' . esc_html__('Reading certificate…', 'coa-vault') . '</span>
                    </div>
                </div>
                <div class="coa-media-set" hidden>
                    <span class="coa-thumb" aria-hidden="true"></span>
                    <span class="coa-media-meta">
                        <strong class="coa-f-filename"></strong>
                        <span class="coa-media-sub"></span>
                        <span class="coa-media-actions">
                            <button type="button" class="button-link coa-reread" title="' . esc_attr__('Read the figures off this file again with AI and review the changes', 'coa-vault') . '">' . esc_html__('Re-read data', 'coa-vault') . '</button>
                            <button type="button" class="button-link coa-replace">' . esc_html__('Replace', 'coa-vault') . '</button>
                            <button type="button" class="button-link coa-remove-media">' . esc_html__('Remove', 'coa-vault') . '</button>
                        </span>
                    </span>
                </div>
                <span class="coa-scan-status" role="status" aria-live="polite"></span>
            </div>

            <p>
                <label>' . esc_html__('Applies to', 'coa-vault') . ' <select class="coa-f-size-select">' . $sizes . '</select></label>
                <label>' . esc_html__('Batch', 'coa-vault') . ' <input type="text" class="coa-f-batch"></label>
                <label>' . esc_html__('Lab', 'coa-vault') . ' <input type="text" class="coa-f-lab" list="coa-vault-labs" placeholder="' . esc_attr__('Type or pick a lab', 'coa-vault') . '"><datalist id="coa-vault-labs">' . $labs . '</datalist></label>
                <label>' . esc_html__('Date', 'coa-vault') . ' <input type="date" class="coa-f-date"></label>
            </p>
            <p>
                <label>' . esc_html__('Purity %', 'coa-vault') . ' <input type="number" step="0.0001" class="coa-f-purity"></label>
                <label>' . esc_html__('Mass mg', 'coa-vault') . ' <input type="number" step="0.0001" class="coa-f-mass"></label>
            </p>

            <details class="coa-advanced">
                <summary>' . esc_html__('Advanced — report URL &amp; verify link', 'coa-vault') . '</summary>
                <p class="coa-f-report-row">
                    <label>' . esc_html__('Report URL', 'coa-vault') . ' <input type="url" class="coa-f-url" placeholder="https://"></label>
                    <label>' . esc_html__('Verify / source link', 'coa-vault') . ' <input type="url" class="coa-f-verify" placeholder="https://janoshik.com/... or chromate.org/verify?..."></label>
                </p>
            </details>

            <div class="coa-f-chars">
                <strong>' . esc_html__('Extra characteristics', 'coa-vault') . '</strong>
                <div class="coa-f-chars-rows"></div>
                <button type="button" class="button coa-add-char">' . esc_html__('+ Add characteristic', 'coa-vault') . '</button>
            </div>
            <p class="coa-f-actions">
                <button type="button" class="button button-primary coa-save">' . esc_html__('Save batch', 'coa-vault') . '</button>
                <button type="button" class="button coa-cancel">' . esc_html__('Clear', 'coa-vault') . '</button>
                <span class="spinner"></span>
            </p>
        </div>';
    }
}
