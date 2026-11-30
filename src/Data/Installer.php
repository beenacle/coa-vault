<?php

declare(strict_types=1);

namespace CoaVault\Data;

/**
 * Table provisioning + schema versioning. Handles single-site activation,
 * plugin-update upgrades (without re-activation), and multisite new-blog creation.
 */
final class Installer
{
    /** register_activation_hook callback. */
    public static function activate(bool $network_wide = false): void
    {
        if (is_multisite() && $network_wide) {
            // number => 0: get_sites() defaults to 100, silently skipping the rest
            // of a larger network.
            foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $blog_id) {
                switch_to_blog((int) $blog_id);
                self::install();
                restore_current_blog();
            }
            return;
        }
        self::install();
    }

    /** wp_initialize_site callback — provision a freshly created network site. */
    public static function on_new_site(\WP_Site $site): void
    {
        // is_plugin_active_for_network() lives in an admin include that isn't always
        // loaded when a site is created programmatically (front-end signup, WP-CLI).
        if (!function_exists('is_plugin_active_for_network')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if (!is_plugin_active_for_network(plugin_basename(COA_VAULT_FILE))) {
            return;
        }
        switch_to_blog((int) $site->blog_id);
        self::install();
        restore_current_blog();
    }

    /** Transient holding the last failed install's database error; retries wait on it. */
    private const FAILED = 'coa_vault_install_failed';

    /**
     * Run on every boot; cheap no-op once the stored version matches the code. After a
     * failed install (no CREATE/ALTER privilege) it retries hourly rather than running
     * dbDelta on every request, and admins see why.
     */
    public static function maybe_upgrade(): void
    {
        if (get_option('coa_vault_db_version') === COA_VAULT_DB_VERSION) {
            return;
        }
        if (get_transient(self::FAILED) !== false) {
            return;
        }
        if (!self::install()) {
            global $wpdb;
            set_transient(self::FAILED, (string) ($wpdb->last_error ?: 'unknown error'), HOUR_IN_SECONDS);
        }
    }

    /** admin_notices: say the tables could not be created/updated, once a failure is cached. */
    public static function failure_notice(): void
    {
        $error = get_transient(self::FAILED);
        if ($error === false || !current_user_can('manage_options')) {
            return;
        }
        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html(sprintf(
                /* translators: %s: the database error message */
                __('COA Vault could not create or update its database tables (%s). Certificates cannot be saved until it can. Check that the database user has the CREATE and ALTER privileges; COA Vault retries every hour.', 'coa-vault'),
                (string) $error
            ))
        );
    }

    /** @return bool True once the tables and this version's columns exist. */
    private static function install(): bool
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        foreach (Schema::ddl() as $statement) {
            dbDelta($statement);
        }

        // Only record success once the tables actually exist — otherwise a failed
        // dbDelta (e.g. missing CREATE privilege) is never retried until the next
        // version bump. Autoloaded: maybe_upgrade() reads it on every boot.
        global $wpdb;
        foreach ([Schema::records_table(), Schema::characteristics_table(), Schema::aliases_table()] as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
                return false;
            }
        }

        // Existing tables also have to have gained this version's COLUMNS. dbDelta adds
        // them with ALTER, which can fail on its own (no ALTER privilege, row-size limit)
        // — recording success then would strand the site on a half-migrated schema that
        // maybe_upgrade() never retries, silently dropping every characteristic written.
        $chars = Schema::characteristics_table();
        if ($wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$chars} LIKE %s", 'spec_text')) !== 'spec_text') {
            return false;
        }

        update_option('coa_vault_db_version', COA_VAULT_DB_VERSION, true);
        delete_transient(self::FAILED);
        return true;
    }
}
