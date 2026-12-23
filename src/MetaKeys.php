<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions;

/** Where the plugin keeps its data: product meta, cart item data and order item meta. */
final class MetaKeys
{
    /** Product meta: the Options as JSON. */
    public const OPTIONS = '_wpo_options';
    /** Cart item data: the selections, each Selection::toArray(). */
    public const CART_SELECTIONS = 'wpo_selections';
    /** Order item meta: the selections as JSON (each is also a visible meta row, its label → its value). */
    public const ORDER_SELECTIONS = '_wpo_selections';
    /** The form field the product page posts the options under (`wpo[<key>]`). */
    public const FIELD = 'wpo';
}
