<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions;

/** How an option's (or a choice's) price adds to the product's. */
enum PriceType: string
{
    /** A fixed amount. */
    case Flat = 'flat';
    /** A percentage of the product's price. */
    case Percent = 'percent';
    /** An amount per character of text entered (spaces not counted). */
    case PerCharacter = 'per_character';

    /** The amount this price adds, for a product priced $base and (for per-character) the text given. */
    public function amount(float $price, float $base, string $text = ''): float
    {
        return match ($this) {
            self::Flat => $price,
            self::Percent => $base * $price / 100.0,
            self::PerCharacter => $price * (float) mb_strlen((string) preg_replace('/\s+/u', '', $text)),
        };
    }
}
