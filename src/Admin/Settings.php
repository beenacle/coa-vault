<?php

declare(strict_types=1);

namespace CoaVault\Admin;

/**
 * Native Settings API page (COA → Settings). Surfaces the handful of plugin
 * options that until now existed only as DB flags / filters: storefront display,
 * automatic product-page placement, and the destructive uninstall cleanup.
 *
 * Stored values stay the exact '1'/'0' strings the frontend already reads, so
 * this is purely a UI over existing options — how they're consumed is unchanged.
 * The option group capability defaults to `manage_options`, matching the page,
 * so a shop manager who can enter COAs can't flip plugin-wide switches.
 */
final class Settings
{
    private const GROUP = 'coa_vault_settings';
    private const PAGE  = 'coa-vault-settings';

    /** Option holding the Anthropic API key (used only when the constant is absent). */
    public const KEY_OPTION = 'coa_vault_anthropic_key';

    /**
     * The Anthropic API key for AI certificate reading: a wp-config.php constant
     * takes precedence (keeps the secret out of the database), else the stored option.
     */
    public static function anthropic_key(): string
    {
        if (defined('COA_VAULT_ANTHROPIC_KEY') && (string) COA_VAULT_ANTHROPIC_KEY !== '') {
            return (string) COA_VAULT_ANTHROPIC_KEY;
        }
        return (string) get_option(self::KEY_OPTION, '');
    }

    /** AI extraction is available only when a key is configured (opt-in, harmless when unset). */
    public static function ai_enabled(): bool
    {
        return self::anthropic_key() !== '';
    }

    private static function key_from_constant(): bool
    {
        return defined('COA_VAULT_ANTHROPIC_KEY') && (string) COA_VAULT_ANTHROPIC_KEY !== '';
    }

    /**
     * A masked preview of the stored key for the settings field — confirms a key is
     * saved (and which one, via its tail) without exposing the secret. Keeps a short
     * leading slice and the last 4 chars, like a dashboard key display.
     */
    private static function mask_key(string $key): string
    {
        $len = strlen($key);
        if ($len <= 10) {
            return str_repeat('*', 10); // too short to reveal any portion safely
        }
        return substr($key, 0, 7) . str_repeat('*', 10) . substr($key, -4);
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'add_page']);
        add_action('admin_init', [$this, 'register_settings']);
    }

    public function add_page(): void
    {
        add_submenu_page(
            'coa-vault',
            __('COA Settings', 'coa-vault'),
            __('Settings', 'coa-vault'),
            'manage_options',
            self::PAGE,
            [$this, 'render']
        );
    }

    public function register_settings(): void
    {
        $bool = [
            'type'              => 'string',
            'sanitize_callback' => [self::class, 'sanitize_bool'],
        ];

        // One 3-way control over where the built-in output appears; its sanitizer
        // writes the legacy coa_vault_frontend / coa_vault_autoinject flags that the
        // renderers (and their same-named filters) still read, so consumers are
        // untouched and existing sites keep their behaviour.
        register_setting(self::GROUP, 'coa_vault_display_mode', [
            'type'              => 'string',
            'sanitize_callback' => [self::class, 'sanitize_display_mode'],
            'default'           => 'auto',
        ]);
        register_setting(self::GROUP, 'coa_vault_drop_data_on_uninstall', $bool + ['default' => '0']);
        register_setting(self::GROUP, 'coa_vault_date_order', [
            'type'              => 'string',
            'sanitize_callback' => [self::class, 'sanitize_date_order'],
            'default'           => '',
        ]);
        register_setting(self::GROUP, self::KEY_OPTION, [
            'type'              => 'string',
            'sanitize_callback' => [self::class, 'sanitize_key'],
            'default'           => '',
        ]);

        add_settings_section(
            'coa_vault_display',
            __('Display', 'coa-vault'),
            [$this, 'display_intro'],
            self::PAGE
        );
        add_settings_field(
            'coa_vault_display_mode',
            __('Storefront display', 'coa-vault'),
            [$this, 'field_display_mode'],
            self::PAGE,
            'coa_vault_display'
        );

        add_settings_section(
            'coa_vault_data',
            __('Data', 'coa-vault'),
            '__return_null', // no section intro; the field carries its own description
            self::PAGE
        );
        add_settings_field(
            'coa_vault_date_order',
            __('Certificate date order', 'coa-vault'),
            [$this, 'field_date_order'],
            self::PAGE,
            'coa_vault_data'
        );
        add_settings_field(
            'coa_vault_drop_data_on_uninstall',
            __('On uninstall', 'coa-vault'),
            [$this, 'field_uninstall'],
            self::PAGE,
            'coa_vault_data'
        );

        add_settings_section(
            'coa_vault_ai',
            __('AI extraction', 'coa-vault'),
            [$this, 'ai_intro'],
            self::PAGE
        );
        add_settings_field(
            self::KEY_OPTION,
            __('Anthropic API key', 'coa-vault'),
            [$this, 'field_key'],
            self::PAGE,
            'coa_vault_ai'
        );
    }

    /**
     * Preserve the stored key when the password field is submitted blank (the field
     * renders empty so the secret is never echoed back to the page). A non-empty
     * submit replaces it.
     *
     * @param mixed $value
     */
    public static function sanitize_key($value): string
    {
        // "Remove the saved key" — options.php has already verified the settings nonce.
        if (!empty($_POST[self::KEY_OPTION . '_remove'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return '';
        }
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return (string) get_option(self::KEY_OPTION, '');
        }
        return sanitize_text_field($value);
    }

    /**
     * Coerce a checkbox value to the stored '1'/'0' string. An unchecked box is
     * absent from POST, so options.php passes null here — which becomes '0'.
     *
     * @param mixed $value
     */
    public static function sanitize_bool($value): string
    {
        return empty($value) || $value === '0' ? '0' : '1';
    }

    public function render(): void
    {
        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('COA Settings', 'coa-vault') . '</h1>';
        // Custom top-level pages don't get core's options-head.php, so "Settings
        // saved." never shows unless the queued notices are printed here.
        settings_errors();
        echo '<form action="options.php" method="post">';
        settings_fields(self::GROUP);
        do_settings_sections(self::PAGE);
        submit_button();
        echo '</form>';
        echo '</div>';
    }

    public function display_intro(): void
    {
        echo '<p>' . wp_kses(
            sprintf(
                /* translators: 1: [coa_vault] shortcode, 2: archive shortcode, 3: block name */
                __('Place a certificate panel anywhere with the %1$s shortcode or the %3$s block; list every product&#8217;s COAs with %2$s.', 'coa-vault'),
                '<code>[coa_vault]</code>',
                '<code>[coa_vault all="true"]</code>',
                '<strong>' . esc_html__('COA Vault Panel', 'coa-vault') . '</strong>'
            ),
            ['code' => [], 'strong' => []]
        ) . '</p>';
    }

    /**
     * The current display mode, derived from the legacy flags (the source of truth)
     * so the selected radio always matches actual behaviour — no separate state to drift.
     */
    private static function current_mode(): string
    {
        if (get_option('coa_vault_frontend', '1') === '0') {
            return 'off';
        }
        return get_option('coa_vault_autoinject', '1') !== '0' ? 'auto' : 'manual';
    }

    public function field_display_mode(): void
    {
        $mode    = self::current_mode();
        $options = [
            'auto'   => __('Automatically, below the product summary', 'coa-vault'),
            'manual' => __('Only where I place the [coa_vault] shortcode or COA block', 'coa-vault'),
            'off'    => __('Don’t display — I provide my own markup', 'coa-vault'),
        ];

        echo '<fieldset>';
        foreach ($options as $value => $label) {
            printf(
                '<label style="display:block;margin:.35em 0;"><input type="radio" name="coa_vault_display_mode" value="%s"%s> %s</label>',
                esc_attr($value),
                checked($mode, $value, false),
                esc_html($label)
            );
        }
        echo '</fieldset>';
        echo '<p class="description">' . esc_html__('Where the plugin’s built-in certificate output appears. “Don’t display” also stops its frontend CSS/JS from loading — useful when a page-builder template or custom code renders COAs instead. The REST API and stored certificates stay available in every mode, so a custom display keeps working.', 'coa-vault') . '</p>';
    }

    /**
     * Map the 3-way display choice onto the legacy flags the renderers read:
     *   auto   → frontend on,  autoinject on
     *   manual → frontend on,  autoinject off
     *   off    → frontend off  (autoinject moot; cleared for tidiness)
     *
     * @param mixed $value
     */
    public static function sanitize_display_mode($value): string
    {
        $mode = in_array($value, ['auto', 'manual', 'off'], true) ? (string) $value : 'auto';
        update_option('coa_vault_frontend', $mode === 'off' ? '0' : '1');
        update_option('coa_vault_autoinject', $mode === 'auto' ? '1' : '0');
        return $mode;
    }

    /**
     * How to read an all-numeric certificate date. Only ambiguous dates depend on
     * this — 25/03/2026 is read correctly either way; 06/04/2026 is not.
     *
     * @param mixed $value
     */
    public static function sanitize_date_order($value): string
    {
        return in_array($value, ['dmy', 'mdy'], true) ? (string) $value : '';
    }

    public function field_date_order(): void
    {
        $current = \CoaVault\Support\Normalize::date_order();
        $options = [
            ''    => __('Ask me — don’t guess (recommended)', 'coa-vault'),
            'mdy' => __('Month first — 06/04/2026 is June 4 (US labs)', 'coa-vault'),
            'dmy' => __('Day first — 06/04/2026 is 6 April (EU/UK labs)', 'coa-vault'),
        ];

        echo '<fieldset>';
        foreach ($options as $value => $label) {
            printf(
                '<label style="display:block;margin:.35em 0;"><input type="radio" name="coa_vault_date_order" value="%s"%s> %s</label>',
                esc_attr($value),
                checked($current, $value, false),
                esc_html($label)
            );
        }
        echo '</fieldset>';
        echo '<p class="description">' . esc_html__('Certificates print dates like 06/04/2026 with nothing to say whether that is June 4 or 6 April, and guessing wrong silently back-dates a batch and can show the wrong certificate as “Latest”. Left on “Ask me”, such a date is not stored — the certificate is saved with the original text kept and the date left blank for you to fill in. This applies to dates the AI reads off a certificate too. Dates you pick in the editor, ISO dates (2026-06-04), dates with the month written out (4 Jun 2026), and unambiguous ones (25/03/2026) are always read correctly.', 'coa-vault') . '</p>';
    }

    public function field_uninstall(): void
    {
        $on = (bool) get_option('coa_vault_drop_data_on_uninstall');
        echo '<label><input type="checkbox" name="coa_vault_drop_data_on_uninstall" value="1"' . checked($on, true, false) . '> '
            . esc_html__('Delete all COA data when the plugin is deleted', 'coa-vault') . '</label>';
        echo '<p class="description">' . esc_html__('Off by default, so deleting the plugin keeps your certificates and nothing is lost by accident. Tick this only if you want the COA tables removed on uninstall.', 'coa-vault') . '</p>';
    }

    public function ai_intro(): void
    {
        echo '<p>' . esc_html__('Optional. With a key set, the “Scan / Import COA” button on a product reads the certificate image or PDF and pre-fills the batch, lab, purity, mass and date for you to review. Without a key, scanning still attaches the file and reads the QR verify link — you fill the numbers in yourself.', 'coa-vault') . '</p>';
    }

    public function field_key(): void
    {
        if (self::key_from_constant()) {
            echo '<p class="description">' . esc_html__('Configured via the COA_VAULT_ANTHROPIC_KEY constant in wp-config.php.', 'coa-vault') . '</p>';
            return;
        }
        $key    = (string) get_option(self::KEY_OPTION, '');
        $stored = $key !== '';
        printf(
            '<input type="password" name="%s" value="" autocomplete="off" class="regular-text" placeholder="%s">',
            esc_attr(self::KEY_OPTION),
            $stored ? esc_attr(self::mask_key($key)) : 'sk-ant-...'
        );
        if ($stored) {
            echo '<p class="description">' . esc_html__('A key is saved (shown masked in the field). Leave it blank to keep that key, or paste a new key to replace it.', 'coa-vault') . '</p>';
            printf(
                '<p><label><input type="checkbox" name="%s" value="1"> %s</label></p>',
                esc_attr(self::KEY_OPTION . '_remove'),
                esc_html__('Remove the saved key (turns AI reading off)', 'coa-vault')
            );
        }
        echo '<p class="description">' . esc_html__('Used only for the scan feature; around a cent or less per certificate. Stored in the database — for stronger secrecy define COA_VAULT_ANTHROPIC_KEY in wp-config.php instead. Only the certificate file you scan is sent, and it can contain anything printed on it.', 'coa-vault') . '</p>';
    }
}
