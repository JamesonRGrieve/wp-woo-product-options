<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions\Wp;

use InvalidArgumentException;
use WC_Admin_Meta_Boxes;
use WC_Product;
use WooProductOptions\OptionLines;

/**
 * The product's options in the product editor, on the General tab, one per line (OptionLines). Clearing it
 * removes them. WooCommerce checks the editor's nonce and the user's capability before the save hook runs. An
 * entry that can't be read is refused with a notice naming its line, and the old options are kept.
 */
final class AdminFields
{
    private const DOMAIN = 'wp-woo-product-options';
    private const FIELD = '_wpo_options_text';

    public static function register(): void
    {
        add_action('woocommerce_product_options_general_product_data', self::fields(...));
        add_action('woocommerce_admin_process_product_object', self::save(...));
    }

    public static function fields(): void
    {
        global $product_object;
        if (!$product_object instanceof WC_Product) {
            return;
        }
        // WooCommerce prints a field's help beside a half-width textarea, where a long one runs into the box edge:
        // put it on its own line under the field.
        echo '<style>.wpo-settings .form-field .description{display:block;clear:both;padding:.4em 0 0;margin:0}</style>';
        echo '<div class="options_group wpo-settings">';
        woocommerce_wp_textarea_input([
            'id' => self::FIELD,
            'label' => __('Product options', self::DOMAIN),
            'description' => __('One per line: key | Label | type | required | price | choices. Types: text (text:20 for at most 20 characters), textarea, choice, checkboxes, date, file. Price: 2.50, 10% or 0.25/char. Choices: None; Paper +3; Box +10%. E.g. "wrap | Gift wrap | choice | required | | None; Box +8".', self::DOMAIN),
            'desc_tip' => false,
            'rows' => 5,
            'style' => 'font-family: monospace;',
            'value' => OptionLines::format(ProductOptions::get($product_object)),
        ]);
        echo '</div>';
    }

    public static function save(mixed $product): void
    {
        if (!$product instanceof WC_Product) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the editor's nonce.
        $text = is_string($_POST[self::FIELD] ?? null) ? wp_unslash($_POST[self::FIELD]) : '';
        try {
            ProductOptions::apply($product, OptionLines::parse($text));
        } catch (InvalidArgumentException $e) {
            WC_Admin_Meta_Boxes::add_error(sprintf(
                /* translators: %s: what is wrong with the options */
                __('The product options weren\'t saved: %s', self::DOMAIN),
                $e->getMessage(),
            ));
        }
    }
}
