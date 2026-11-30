<?php

declare(strict_types=1);

namespace CoaVault\Frontend;

/**
 * Server-rendered Gutenberg block `coa-vault/panel` for block-theme product templates.
 * Renders through the shared RenderService, so it matches the shortcode + REST.
 */
final class Block
{
    public function __construct(private RenderService $renderer)
    {
    }

    public function register(): void
    {
        add_action('init', [$this, 'register_block']);
    }

    public function register_block(): void
    {
        if (!function_exists('register_block_type')) {
            return;
        }
        // The editor half. A block registered only in PHP is never listed in the block
        // inserter: the editor needs a client-side registerBlockType for it.
        wp_register_script(
            'coa-vault-panel-editor',
            COA_VAULT_URL . 'blocks/coa-panel/editor.js',
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render'],
            COA_VAULT_VERSION,
            true
        );
        wp_set_script_translations('coa-vault-panel-editor', 'coa-vault');
        register_block_type(COA_VAULT_PATH . 'blocks/coa-panel', [
            'render_callback' => [$this, 'render'],
        ]);
    }

    /**
     * @param array<string,mixed> $attributes
     */
    public function render(array $attributes = []): string
    {
        $product_id = (int) ($attributes['productId'] ?? 0);
        if ($product_id === 0) {
            $product_id = $this->renderer->context_product_id();
        }
        if ($product_id === 0) {
            return '';
        }
        return $this->renderer->render_for_product($product_id);
    }
}
