<?php

declare(strict_types=1);

namespace CoaVault\Data;

use CoaVault\Support\Normalize;

/**
 * A single COA batch — the atomic unit users manage and the canonical shape the
 * migration produces. Carries its own characteristics (→ wp_coa_vault_characteristics).
 */
final class CoaRecord
{
    /** @var Characteristic[] */
    public array $characteristics = [];

    public function __construct(
        public int $product_id,
        public ?int $variation_id = null,
        public string $size_token = '',
        public string $batch = '',
        public bool $batch_inferred = false,
        public string $lab_slug = '',
        public string $lab_label = '',
        public ?string $analysis_date = null,
        public string $analysis_date_raw = '',
        public ?float $purity_pct = null,
        public ?float $mass_mg = null,
        public ?int $report_file_id = null,
        public string $report_url = '',
        public string $verify_url = '',
        public string $report_kind = 'none',
        public int $sort_order = 0,
        public bool $applies_all_sizes = false,
        public string $source_site = '',
        public string $source_type = '',
        public ?int $source_post_id = null,
        public ?int $source_row_index = null,
        public string $source_hash = '',
        public array $extra = [],
    ) {
    }

    /**
     * Column => value map for $wpdb, excluding id/timestamps/run_id which the
     * repository manages. Strings are clipped to their Schema widths: wpdb rejects the
     * whole row when any one value is too long.
     *
     * @return array<string,mixed>
     */
    public function to_row(): array
    {
        return [
            'product_id'        => $this->product_id,
            'variation_id'      => $this->variation_id,
            'size_token'        => Normalize::clip($this->size_token, 32),
            'batch'             => Normalize::clip($this->batch, 190),
            'batch_inferred'    => $this->batch_inferred ? 1 : 0,
            'lab_slug'          => Normalize::clip($this->lab_slug, 64),
            'lab_label'         => Normalize::clip($this->lab_label, 128),
            'analysis_date'     => $this->analysis_date,
            'analysis_date_raw' => Normalize::clip($this->analysis_date_raw, 64),
            'purity_pct'        => $this->purity_pct,
            'mass_mg'           => $this->mass_mg,
            'report_file_id'    => $this->report_file_id,
            'report_url'        => strlen($this->report_url) <= 2048 ? $this->report_url : '',
            'verify_url'        => strlen($this->verify_url) <= 2048 ? $this->verify_url : '',
            'report_kind'       => Normalize::clip($this->report_kind, 8),
            'sort_order'        => $this->sort_order,
            'applies_all_sizes' => $this->applies_all_sizes ? 1 : 0,
            'source_site'       => Normalize::clip($this->source_site, 64),
            'source_type'       => Normalize::clip($this->source_type, 32),
            'source_post_id'    => $this->source_post_id,
            'source_row_index'  => $this->source_row_index,
            'source_hash'       => $this->source_hash,
            'extra'             => $this->extra === [] ? null : wp_json_encode($this->extra),
        ];
    }
}
