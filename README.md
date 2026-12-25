# wp-woo-product-options

Product options and add-ons that aren't variants, priced in the cart and kept on order lines.

A companion to [wp-woo-idempotent-importer](https://github.com/JamesonRGrieve/wp-woo-idempotent-importer):
the importer mirrors stores from Shopify, BigCommerce, Squarespace, Wix, Magento, Lightspeed, Ecwid, Etsy and
Square into WooCommerce, and must enforce everything the source store enforced. Where WooCommerce can't hold
a concern natively, a companion plugin like this one holds it, one plugin per concern.

## Scope

- Text fields, choices with price modifiers, dates and file uploads.
- Flat, percentage and per-character pricing; required and optional options.
- Selected options carried onto cart, order and invoice lines.

## Contract

- A stable data model and a PHP API the importer writes into idempotently: an unchanged source causes zero
  writes.
- Usable on its own as a WooCommerce plugin, with an admin UI to view and edit its records.
- Requires WooCommerce; it does nothing until they are active.

## What it does

Options are set on a product (on its General tab, one per line, or through the PHP API); its variations show
them too. On the product page each option is a field before the add-to-cart button:

| Type | Field | Priced |
|---|---|---|
| `text`, `textarea` | text, with an optional maximum length | flat, % of the product's price, or per character (spaces not counted) |
| `choice` | a drop-down of its choices | each choice: flat or % |
| `checkboxes` | a checkbox per choice | each choice ticked: flat or % |
| `date` | a date | flat or % |
| `file` | an upload (WordPress's allowed types and size limit) | flat or % |

A required option must be filled in. What the buyer gives is checked before the product goes into the cart (each
problem is a notice), the line's price includes what the options add, and the selections show under the cart
line and stay on the order line as visible rows (so emails and invoices print them) plus `_wpo_selections` JSON.
Different selections of one product are different cart lines.

## PHP API

```php
use WooProductOptions\Choice;
use WooProductOptions\Option;
use WooProductOptions\OptionType;
use WooProductOptions\Options;
use WooProductOptions\PriceType;
use WooProductOptions\Wp\ProductOptions;

// Saves only when the options differ from what the product has (returns whether it saved).
ProductOptions::set($productId, new Options([
    new Option('engraving', 'Engraving', OptionType::Text, price: 0.5, priceType: PriceType::PerCharacter, maxLength: 20),
    new Option('wrap', 'Gift wrap', OptionType::Choice, required: true, choices: [
        new Choice('None'),
        new Choice('Box', 8.0),
        new Choice('Premium', 10.0, PriceType::Percent),
    ]),
]));
ProductOptions::set($productId, null);       // no options

ProductOptions::apply($product, $options);   // on the object, without saving (returns whether anything changed)
ProductOptions::get($product);               // its Options, or null
```

An option's key (lowercase letters, digits, `-`, `_`) stays stable so carts and orders keep meaning the same
option when its label changes. The options are product meta (`_wpo_options`, JSON).

Uses the classic add-to-cart form; a block-based product page's add-to-cart button doesn't show the fields.

## Status

Options, product-page fields, validation, cart pricing and order-line meta are built, with unit tests; `tools/site-test.sh`
checks them on a real WordPress and WooCommerce.

## Development

```
composer install   # also wires the pre-commit hook
bash tools/ci.sh <result dir>   # the whole gate, in podman: format, types, tests, coverage, ratchets, audit
```

## License

AGPL-3.0-or-later.
