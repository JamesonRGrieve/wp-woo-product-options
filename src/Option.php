<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions;

use InvalidArgumentException;

/**
 * One option a buyer fills in on the product page. Its key is stable (a source's option ID, or one the admin
 * gives) so a cart or order keeps meaning the same option when its label changes. Text, date and file options
 * carry their own price; choice options price each choice.
 */
final readonly class Option
{
    /** @var list<Choice> */
    public array $choices;

    /** @param list<Choice> $choices */
    public function __construct(
        public string $key,
        public string $label,
        public OptionType $type,
        public bool $required = false,
        array $choices = [],
        public float $price = 0.0,
        public PriceType $priceType = PriceType::Flat,
        public ?int $maxLength = null,
    ) {
        if (preg_match('/^[a-z0-9_-]{1,64}$/', $key) !== 1) {
            throw new InvalidArgumentException("An option key is 1–64 lowercase letters, digits, - or _, got \"{$key}\".");
        }
        if (trim($label) === '') {
            throw new InvalidArgumentException("The option \"{$key}\" needs a label.");
        }
        if ($type->hasChoices() !== ($choices !== [])) {
            throw new InvalidArgumentException($type->hasChoices()
                ? "The option \"{$label}\" needs at least one choice."
                : "The option \"{$label}\" is {$type->value}, which has no choices.");
        }
        $labels = array_map(static fn(Choice $choice): string => $choice->label, $choices);
        if (count(array_unique($labels)) !== count($labels)) {
            throw new InvalidArgumentException("The option \"{$label}\" has the same choice twice.");
        }
        if ($priceType === PriceType::PerCharacter && $type !== OptionType::Text && $type !== OptionType::Textarea) {
            throw new InvalidArgumentException("Only text can be priced per character; \"{$label}\" is {$type->value}.");
        }
        if ($maxLength !== null && $maxLength < 1) {
            throw new InvalidArgumentException("The option \"{$label}\"'s maximum length must be at least 1.");
        }
        $this->choices = $choices;
    }

    public function choice(string $label): ?Choice
    {
        foreach ($this->choices as $choice) {
            if ($choice->label === $label) {
                return $choice;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type->value,
            'required' => $this->required,
            'choices' => array_map(static fn(Choice $choice): array => $choice->toArray(), $this->choices),
            'price' => $this->price,
            'price_type' => $this->priceType->value,
            'max_length' => $this->maxLength,
        ];
    }

    public static function fromArray(mixed $value): ?self
    {
        if (!is_array($value) || !is_string($value['key'] ?? null) || !is_string($value['label'] ?? null)) {
            return null;
        }
        $type = OptionType::tryFrom(is_string($value['type'] ?? null) ? $value['type'] : '');
        $choices = [];
        foreach (is_array($value['choices'] ?? null) ? $value['choices'] : [] as $raw) {
            $choice = Choice::fromArray($raw);
            if ($choice === null) {
                return null;
            }
            $choices[] = $choice;
        }
        $price = $value['price'] ?? 0.0;
        $maxLength = $value['max_length'] ?? null;
        if ($type === null) {
            return null;
        }
        try {
            return new self(
                $value['key'],
                $value['label'],
                $type,
                ($value['required'] ?? false) === true,
                $choices,
                is_int($price) || is_float($price) ? (float) $price : 0.0,
                PriceType::tryFrom(is_string($value['price_type'] ?? null) ? $value['price_type'] : '') ?? PriceType::Flat,
                is_int($maxLength) ? $maxLength : null,
            );
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
