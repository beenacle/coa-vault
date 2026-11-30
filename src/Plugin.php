<?php

declare(strict_types=1);

namespace CoaVault;

use CoaVault\Admin\AdminMenu;
use CoaVault\Admin\AdminRenderer;
use CoaVault\Admin\Assets as AdminAssets;
use CoaVault\Admin\BackfillController;
use CoaVault\Admin\BatchController;
use CoaVault\Admin\ProductCoverage;
use CoaVault\Admin\ProductPanel;
use CoaVault\Admin\ScanController;
use CoaVault\Admin\Settings;
use CoaVault\Data\CoaRepository;
use CoaVault\Data\Installer;
use CoaVault\Data\SizeAliasBuilder;
use CoaVault\Data\SizeAliasRepository;
use CoaVault\Frontend\Assets as FrontendAssets;
use CoaVault\Frontend\AutoInject;
use CoaVault\Frontend\Block;
use CoaVault\Frontend\RenderService;
use CoaVault\Frontend\Shortcode;
use CoaVault\Frontend\VariationInjector;

/**
 * Lightweight container / bootstrapper. Wires the data layer, admin, frontend and
 * REST. Migration lives in the separate "COA Vault — Migration" companion plugin,
 * which reads this container's repositories via records()/aliases().
 */
final class Plugin
{
    private static ?Plugin $instance = null;

    private ?CoaRepository $records = null;
    private ?SizeAliasRepository $aliases = null;
    private ?RenderService $renderer = null;

    public static function instance(): Plugin
    {
        return self::$instance ??= new self();
    }

    public function boot(): void
    {
        // Keep the schema current on plugin updates without requiring re-activation.
        Installer::maybe_upgrade();
        if (is_admin()) {
            add_action('admin_notices', [Installer::class, 'failure_notice']);
        }

        // Self-updates from GitHub Releases. Update checks only run in the admin, via
        // cron, or under WP-CLI, so there's no need to wire the hooks on the frontend.
        if (is_admin() || (defined('DOING_CRON') && DOING_CRON) || (defined('WP_CLI') && WP_CLI)) {
            (new \CoaVault\Update\GitHubUpdater(
                COA_VAULT_FILE,
                COA_VAULT_VERSION,
                'beenacle',
                'coa-vault'
            ))->register();
        }

        // COA is WooCommerce product data — bail if WooCommerce isn't active.
        if (!class_exists('WooCommerce')) {
            return;
        }

        $this->register_rest();
        $this->register_frontend();

        if (is_admin()) {
            $this->register_admin();
        }
    }

    private function register_rest(): void
    {
        (new \CoaVault\Rest\RestServiceProvider($this->records(), $this->renderer()))->register();
    }

    private function register_frontend(): void
    {
        // Let a site opt out of the bundled on-storefront renderers and supply its
        // own COA markup (e.g. a page-builder template fed from the same records).
        // Disable via the `coa_vault_frontend` option = '0' or the same-named filter.
        // REST stays available either way so a custom display can still resolve COAs.
        $enabled = (bool) apply_filters('coa_vault_frontend', get_option('coa_vault_frontend', '1') !== '0');
        if (!$enabled) {
            return;
        }

        $renderer = $this->renderer();
        (new VariationInjector())->register();
        (new Shortcode($renderer))->register();
        (new Block($renderer))->register();
        (new AutoInject($renderer))->register();
        (new FrontendAssets())->register();
    }

    private function register_admin(): void
    {
        $admin_renderer = new AdminRenderer($this->records(), new SizeAliasBuilder());
        (new ProductPanel($admin_renderer))->register();
        (new BatchController($this->records(), $admin_renderer))->register();
        (new ScanController())->register();
        (new BackfillController($this->records()))->register();
        (new AdminMenu($this->records()))->register();
        (new ProductCoverage($this->records()))->register();
        (new Settings())->register();
        (new AdminAssets())->register();
    }

    public function records(): CoaRepository
    {
        return $this->records ??= new CoaRepository();
    }

    public function aliases(): SizeAliasRepository
    {
        return $this->aliases ??= new SizeAliasRepository();
    }

    public function renderer(): RenderService
    {
        return $this->renderer ??= new RenderService($this->records());
    }
}
