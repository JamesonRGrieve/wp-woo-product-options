<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions;

use InvalidArgumentException;

/** One choice of a choice or checkboxes option, with what it adds to the price. */
final readonly class Choice
{
    public function __construct(
        public string $label,
        public float $price = 0.0,
        public PriceType $priceType = PriceType::Flat,
    ) {
        if (trim($label) === '') {
            throw new InvalidArgumentException('A choice needs a label.');
        }
        if ($priceType === PriceType::PerCharacter) {
            throw new InvalidArgumentException("The choice \"{$label}\" can't be priced per character; only text can.");
        }
    }

    /** @return array{label: string, price: float, price_type: string} */
    public function toArray(): array
    {
        return ['label' => $this->label, 'price' => $this->price, 'price_type' => $this->priceType->value];
    }

    public static function fromArray(mixed $value): ?self
    {
        if (!is_array($value) || !is_string($value['label'] ?? null)) {
            return null;
        }
        $price = $value['price'] ?? 0.0;
        $type = PriceType::tryFrom(is_string($value['price_type'] ?? null) ? $value['price_type'] : '') ?? PriceType::Flat;
        try {
            return new self($value['label'], is_int($price) || is_float($price) ? (float) $price : 0.0, $type);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
