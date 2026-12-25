<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions\Wp;

use WC_Product;
use WC_Product_Variation;
use WooProductOptions\MetaKeys;
use WooProductOptions\Options;

/**
 * The plugin's PHP API: read and write a product's options. Options belong to the product (a variation shows
 * its product's). Writes are idempotent: applying the options a product already has changes nothing and saves
 * nothing.
 *
 * ```php
 * use WooProductOptions\Choice;
 * use WooProductOptions\Option;
 * use WooProductOptions\OptionType;
 * use WooProductOptions\Options;
 * use WooProductOptions\PriceType;
 * use WooProductOptions\Wp\ProductOptions;
 *
 * ProductOptions::set($productId, new Options([
 *     new Option('engraving', 'Engraving', OptionType::Text, price: 0.5, priceType: PriceType::PerCharacter, maxLength: 20),
 *     new Option('wrap', 'Gift wrap', OptionType::Choice, required: true, choices: [new Choice('None'), new Choice('Box', 8.0)]),
 * ]));
 * ProductOptions::set($productId, null); // no options
 * ```
 */
final class ProductOptions
{
    public static function get(WC_Product $product): ?Options
    {
        return Options::fromJson($product->get_meta(MetaKeys::OPTIONS, true, 'edit'));
    }

    /** The options the store shows for a product or variation (a variation's are its product's). */
    public static function of(WC_Product $product): ?Options
    {
        if ($product instanceof WC_Product_Variation) {
            $parent = wc_get_product($product->get_parent_id());

            return $parent instanceof WC_Product ? self::get($parent) : null;
        }

        return self::get($product);
    }

    /** Sets (or with null, removes) the options on the product object without saving it; returns whether anything changed. */
    public static function apply(WC_Product $product, ?Options $options): bool
    {
        $current = self::get($product);
        if ($options === null ? $current === null : $current !== null && $current->equals($options)) {
            return false;
        }
        if ($options === null) {
            $product->delete_meta_data(MetaKeys::OPTIONS);
        } else {
            $product->update_meta_data(MetaKeys::OPTIONS, $options->toJson());
        }

        return true;
    }

    /**
     * Sets (or with null, removes) a product's options and saves it when they changed; returns whether it saved.
     *
     * @api
     */
    public static function set(int $productId, ?Options $options): bool
    {
        $product = wc_get_product($productId);
        if (!$product instanceof WC_Product || !self::apply($product, $options)) {
            return false;
        }
        $product->save();

        return true;
    }
}
