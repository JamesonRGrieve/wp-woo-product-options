<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions;

/**
 * What a buyer gave for one option: its text, date or file (as `value`), or the choices ticked. Kept on the cart
 * line and copied onto the order line, with the option's label as it read when bought.
 */
final readonly class Selection
{
    /** @param list<string> $choices */
    public function __construct(
        public string $key,
        public string $label,
        public string $value = '',
        public array $choices = [],
    ) {}

    /** How the selection reads on a cart, order or invoice line. */
    public function display(): string
    {
        return $this->choices !== [] ? implode(', ', $this->choices) : $this->value;
    }

    /** @return array{key: string, label: string, value: string, choices: list<string>} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'value' => $this->value, 'choices' => $this->choices];
    }

    public static function fromArray(mixed $value): ?self
    {
        if (!is_array($value) || !is_string($value['key'] ?? null) || !is_string($value['label'] ?? null)) {
            return null;
        }
        $choices = is_array($value['choices'] ?? null) ? array_values(array_filter($value['choices'], is_string(...))) : [];

        return new self($value['key'], $value['label'], is_string($value['value'] ?? null) ? $value['value'] : '', $choices);
    }
}
