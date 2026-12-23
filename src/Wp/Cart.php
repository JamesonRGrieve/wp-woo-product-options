<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions\Wp;

use WC_Cart;
use WC_Order_Item_Product;
use WC_Product;
use WeakMap;
use WooProductOptions\MetaKeys;
use WooProductOptions\Selection;

/**
 * Selections on cart and order lines: each line's price includes what its options add, the cart shows them under
 * the product, and the order line keeps each as a visible row (its label → its value, as invoices and emails
 * print it) plus all of them as JSON.
 */
final class Cart
{
    /** @var WeakMap<WC_Product, float>|null each line product's price before options, so a recalculation never adds twice */
    private static ?WeakMap $base = null;

    public static function register(): void
    {
        add_action('woocommerce_before_calculate_totals', self::prices(...), 30);
        add_filter('woocommerce_get_item_data', self::show(...), 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', self::orderLine(...), 10, 3);
    }

    public static function prices(mixed $cart): void
    {
        if (!$cart instanceof WC_Cart) {
            return;
        }
        self::$base ??= new WeakMap();
        foreach ($cart->get_cart() as $line) {
            $product = is_array($line) ? ($line['data'] ?? null) : null;
            $selections = is_array($line) ? self::selections($line) : [];
            $options = $product instanceof WC_Product && $selections !== [] ? ProductOptions::of($product) : null;
            if ($options === null || !$product instanceof WC_Product) {
                continue;
            }
            if (!isset(self::$base[$product])) {
                $price = $product->get_price('edit');
                self::$base[$product] = is_numeric($price) ? (float) $price : 0.0;
            }
            $base = self::$base[$product];
            $product->set_price((string) ($base + $options->price($selections, $base)));
        }
    }

    /**
     * Under a cart line: each option and what was given.
     *
     * @return array<array-key, mixed>|mixed
     */
    public static function show(mixed $data, mixed $line): mixed
    {
        if (!is_array($data) || !is_array($line)) {
            return $data;
        }
        foreach (self::selections($line) as $selection) {
            $data[] = ['key' => $selection->label, 'value' => self::value($selection)];
        }

        return $data;
    }

    public static function orderLine(mixed $item, mixed $key, mixed $line): void
    {
        if (!$item instanceof WC_Order_Item_Product || !is_array($line)) {
            return;
        }
        $selections = self::selections($line);
        if ($selections === []) {
            return;
        }
        foreach ($selections as $selection) {
            $item->add_meta_data($selection->label, $selection->display());
        }
        $item->add_meta_data(MetaKeys::ORDER_SELECTIONS, (string) wp_json_encode(array_map(static fn(Selection $selection): array => $selection->toArray(), $selections)), true);
    }

    /**
     * @param array<array-key, mixed> $line
     * @return list<Selection>
     */
    public static function selections(array $line): array
    {
        $raw = $line[MetaKeys::CART_SELECTIONS] ?? [];
        $selections = [];
        foreach (is_array($raw) ? $raw : [] as $value) {
            $selection = Selection::fromArray($value);
            if ($selection !== null) {
                $selections[] = $selection;
            }
        }

        return $selections;
    }

    /** A file selection shows as its file name, linked; others as their text. */
    private static function value(Selection $selection): string
    {
        if ($selection->choices === [] && wp_http_validate_url($selection->value) !== false) {
            return sprintf('<a href="%s">%s</a>', esc_url($selection->value), esc_html(wp_basename($selection->value)));
        }

        return esc_html($selection->display());
    }
}
