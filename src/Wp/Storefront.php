<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions\Wp;

use WC_Product;
use WooProductOptions\MetaKeys;
use WooProductOptions\Option;
use WooProductOptions\Options;
use WooProductOptions\OptionType;
use WooProductOptions\PriceType;
use WooProductOptions\Selection;

/**
 * A product's options on its page, before the add-to-cart button, and the check of what the buyer gave before
 * it goes into the cart. Uploaded files are stored in the uploads folder (WordPress's allowed types and size
 * limit apply) and the selection keeps the file's URL.
 */
final class Storefront
{
    private const DOMAIN = 'wp-woo-product-options';
    private const UPLOAD_FOLDER = '/wp-woo-product-options';

    /** @var array<int, list<Selection>> selections checked in this request, by product ID, for the cart item */
    private static array $checked = [];

    public static function register(): void
    {
        add_action('woocommerce_before_add_to_cart_button', self::fields(...));
        add_filter('woocommerce_add_to_cart_validation', self::validate(...), 20, 6);
        add_filter('woocommerce_add_cart_item_data', self::itemData(...), 10, 2);
    }

    public static function fields(): void
    {
        global $product;
        $options = $product instanceof WC_Product ? ProductOptions::of($product) : null;
        if ($options === null) {
            return;
        }
        $base = is_numeric($product->get_price()) ? (float) $product->get_price() : 0.0;
        echo '<div class="wpo-options">';
        foreach ($options->options as $option) {
            self::field($option, $base);
        }
        echo '</div>';
        if (array_filter($options->options, static fn(Option $option): bool => $option->type === OptionType::File) !== []) {
            // The add-to-cart form isn't multipart; a file option needs it to be.
            echo "<script>document.currentScript.closest('form').enctype='multipart/form-data';</script>";
        }
    }

    private static function field(Option $option, float $base): void
    {
        $id = 'wpo-' . $option->key;
        $name = MetaKeys::FIELD . '[' . $option->key . ']';
        $required = $option->required ? ' required' : '';
        $label = esc_html($option->label) . ($option->required ? ' <abbr class="required" title="' . esc_attr__('required', self::DOMAIN) . '">*</abbr>' : '');
        $cost = $option->type->hasChoices() ? '' : self::cost($option->price, $option->priceType, $base);
        echo '<p class="form-row wpo-option wpo-option--' . esc_attr($option->type->value) . '">';
        if ($option->type === OptionType::Checkboxes) {
            echo '<span class="wpo-option__label">' . $label . '</span>';
            foreach ($option->choices as $choice) {
                printf(
                    '<label class="wpo-option__choice"><input type="checkbox" name="%s[]" value="%s"> %s%s</label>',
                    esc_attr($name),
                    esc_attr($choice->label),
                    esc_html($choice->label),
                    esc_html(self::cost($choice->price, $choice->priceType, $base)),
                );
            }
            echo '</p>';

            return;
        }
        printf('<label for="%s">%s%s</label>', esc_attr($id), $label, esc_html($cost));
        $attributes = sprintf('id="%s" name="%s"%s', esc_attr($id), esc_attr($name), $required);
        $maxLength = $option->maxLength === null ? '' : sprintf(' maxlength="%d"', $option->maxLength);
        echo match ($option->type) {
            OptionType::Text => "<input type=\"text\" class=\"input-text\" {$attributes}{$maxLength}>",
            OptionType::Textarea => "<textarea class=\"input-text\" rows=\"3\" {$attributes}{$maxLength}></textarea>",
            OptionType::Date => "<input type=\"date\" class=\"input-text\" {$attributes}>",
            OptionType::File => '<input type="file" ' . $attributes . '>',
            default => self::select($option, $attributes, $base),
        };
        echo '</p>';
    }

    private static function select(Option $option, string $attributes, float $base): string
    {
        $html = "<select {$attributes}><option value=\"\">" . esc_html__('Choose…', self::DOMAIN) . '</option>';
        foreach ($option->choices as $choice) {
            $html .= sprintf('<option value="%s">%s%s</option>', esc_attr($choice->label), esc_html($choice->label), esc_html(self::cost($choice->price, $choice->priceType, $base)));
        }

        return $html . '</select>';
    }

    /** " (+$2.50)", " (+$0.25 per character)" or "" for a free one. */
    private static function cost(float $price, PriceType $type, float $base): string
    {
        if ($price === 0.0) {
            return '';
        }
        $money = static fn(float $amount): string => html_entity_decode(wp_strip_all_tags(wc_price($amount)));
        $text = match ($type) {
            PriceType::Flat => $money($price),
            PriceType::Percent => $money($base * $price / 100.0),
            /* translators: %s: price per character */
            PriceType::PerCharacter => sprintf(__('%s per character', self::DOMAIN), $money($price)),
        };

        return ' (' . ($price > 0 ? '+' : '') . $text . ')';
    }

    /** Refuses the add to cart, with a notice per problem, when the options given can't be accepted. */
    public static function validate(mixed $valid, mixed $productId, mixed $quantity = 1, mixed $variationId = 0, mixed $variation = [], mixed $data = []): mixed
    {
        $product = is_int($productId) || is_string($productId) ? wc_get_product((int) $productId) : null;
        $options = $product instanceof WC_Product ? ProductOptions::of($product) : null;
        if ($valid !== true || $options === null) {
            return $valid;
        }
        if (is_array($data) && isset($data[MetaKeys::CART_SELECTIONS])) {
            // An order placed again brings its selections along.
            return self::accepts($options, Cart::selections($data));
        }
        // WooCommerce's add-to-cart handler reads the same request; nonces aren't used on the product form.
        $posted = $_POST[MetaKeys::FIELD] ?? [];
        $submitted = is_array($posted) ? wp_unslash($posted) : [];
        foreach ($options->options as $option) {
            if ($option->type === OptionType::File) {
                $url = self::upload($option);
                if ($url === false) {
                    return false;
                }
                $submitted[$option->key] = $url ?? '';
            }
        }
        [$selections, $problems] = $options->select($submitted);
        if (!self::report($problems)) {
            return false;
        }
        self::$checked[$product->get_id()] = $selections;

        return true;
    }

    /**
     * Whether the product still takes these selections, with a notice per problem.
     *
     * @param list<Selection> $selections
     */
    public static function accepts(Options $options, array $selections): bool
    {
        return self::report($options->problems($selections));
    }

    /** @param list<array{0: string, 1: Option, 2: string}> $problems */
    private static function report(array $problems): bool
    {
        foreach ($problems as [$reason, $option, $text]) {
            wc_add_notice(esc_html(self::problem($reason, $option, $text)), 'error');
        }

        return $problems === [];
    }

    /**
     * The checked selections go on the cart item (so different selections make different lines).
     *
     * @return array<array-key, mixed>|mixed
     */
    public static function itemData(mixed $data, mixed $productId): mixed
    {
        $id = is_int($productId) || is_string($productId) ? (int) $productId : 0;
        if (!is_array($data) || !isset(self::$checked[$id]) || isset($data[MetaKeys::CART_SELECTIONS])) {
            return $data;
        }
        $data[MetaKeys::CART_SELECTIONS] = array_map(static fn(Selection $selection): array => $selection->toArray(), self::$checked[$id]);
        unset(self::$checked[$id]);

        return $data;
    }

    /** The buyer's message for a problem Options::select() found. */
    private static function problem(string $reason, Option $option, string $text): string
    {
        return match ($reason) {
            /* translators: 1: option name, 2: the choices given */
            Options::UNKNOWN_CHOICE => sprintf(__('"%1$s" has no choice "%2$s".', self::DOMAIN), $option->label, $text),
            /* translators: %s: option name */
            Options::NOT_A_DATE => sprintf(__('"%s" needs a date.', self::DOMAIN), $option->label),
            /* translators: 1: option name, 2: maximum number of characters */
            Options::TOO_LONG => sprintf(__('"%1$s" is at most %2$d characters.', self::DOMAIN), $option->label, $option->maxLength ?? 0),
            /* translators: %s: option name */
            default => sprintf(__('"%s" is required.', self::DOMAIN), $option->label),
        };
    }

    /**
     * Stores a file option's upload; null when none was sent, false (with a notice) when it was refused.
     */
    private static function upload(Option $option): string|false|null
    {
        $files = $_FILES[MetaKeys::FIELD] ?? null;
        if (!is_array($files) || !is_array($files['name'] ?? null) || ($files['name'][$option->key] ?? '') === '') {
            return null;
        }
        $part = static function (string $name) use ($files, $option): mixed {
            $values = $files[$name] ?? null;

            return is_array($values) ? $values[$option->key] ?? null : null;
        };
        $name = $part('name');
        $type = $part('type');
        $tmp = $part('tmp_name');
        $file = [
            'name' => is_string($name) ? $name : '',
            'type' => is_string($type) ? $type : '',
            'tmp_name' => is_string($tmp) ? $tmp : '',
            'error' => is_numeric($part('error')) ? (int) $part('error') : UPLOAD_ERR_NO_FILE,
            'size' => is_numeric($part('size')) ? (int) $part('size') : 0,
        ];
        if (!function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $folder = static function (array $dirs): array {
            $path = is_string($dirs['basedir'] ?? null) ? $dirs['basedir'] : '';
            $url = is_string($dirs['baseurl'] ?? null) ? $dirs['baseurl'] : '';

            return [...$dirs, 'subdir' => self::UPLOAD_FOLDER, 'path' => $path . self::UPLOAD_FOLDER, 'url' => $url . self::UPLOAD_FOLDER];
        };
        add_filter('upload_dir', $folder);
        $result = wp_handle_upload($file, ['test_form' => false]);
        remove_filter('upload_dir', $folder);
        if (!is_string($result['url'] ?? null)) {
            wc_add_notice(sprintf(
                /* translators: 1: option name, 2: why the upload failed */
                __('The file for "%1$s" wasn\'t accepted: %2$s', self::DOMAIN),
                $option->label,
                is_string($result['error'] ?? null) ? $result['error'] : __('unknown error', self::DOMAIN),
            ), 'error');

            return false;
        }

        return $result['url'];
    }
}
