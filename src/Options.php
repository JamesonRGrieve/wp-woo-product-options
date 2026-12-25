<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions;

use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;

/**
 * A product's options, in the order the product page shows them. Reads what a buyer submitted into selections
 * (with the reasons any can't be accepted) and prices them. Stored as JSON product meta.
 */
final readonly class Options
{
    /** Why a submission can't be accepted (the WordPress layer words each for the buyer). */
    public const REQUIRED = 'required';
    public const UNKNOWN_CHOICE = 'unknown_choice';
    public const NOT_A_DATE = 'not_a_date';
    public const TOO_LONG = 'too_long';

    /** @var list<Option> */
    public array $options;

    /** @param list<Option> $options */
    public function __construct(array $options)
    {
        if ($options === []) {
            throw new InvalidArgumentException('A product with options needs at least one.');
        }
        $keys = array_map(static fn(Option $option): string => $option->key, $options);
        if (count(array_unique($keys)) !== count($keys)) {
            throw new InvalidArgumentException('Two options have the same key.');
        }
        $this->options = $options;
    }

    public function option(string $key): ?Option
    {
        foreach ($this->options as $option) {
            if ($option->key === $key) {
                return $option;
            }
        }

        return null;
    }

    /**
     * The buyer's selections from what was submitted (by option key: a string, or a list of strings for
     * checkboxes; a file option's value is the stored upload's URL), and why any can't be accepted: each problem is
     * [reason constant, the option, the offending text]. Options left empty make no selection.
     *
     * @param array<array-key, mixed> $submitted
     * @return array{0: list<Selection>, 1: list<array{0: string, 1: Option, 2: string}>}
     */
    public function select(array $submitted): array
    {
        $selections = [];
        $errors = [];
        foreach ($this->options as $option) {
            $raw = $submitted[$option->key] ?? null;
            if ($option->type === OptionType::Checkboxes) {
                $given = is_array($raw) ? array_values(array_filter(array_map(self::text(...), $raw), static fn(string $label): bool => $label !== '')) : [];
                $unknown = array_filter($given, static fn(string $label): bool => $option->choice($label) === null);
                if ($unknown !== []) {
                    $errors[] = [self::UNKNOWN_CHOICE, $option, implode(', ', $unknown)];
                } elseif ($given !== []) {
                    $selections[] = new Selection($option->key, $option->label, '', $given);
                } elseif ($option->required) {
                    $errors[] = [self::REQUIRED, $option, ''];
                }
                continue;
            }
            $value = self::text($raw);
            if ($option->type === OptionType::Text) {
                $value = trim((string) preg_replace('/\s+/u', ' ', $value));
            }
            if ($value === '') {
                if ($option->required) {
                    $errors[] = [self::REQUIRED, $option, ''];
                }
                continue;
            }
            $error = match (true) {
                $option->type === OptionType::Choice && $option->choice($value) === null => self::UNKNOWN_CHOICE,
                $option->type === OptionType::Date && !self::isDate($value) => self::NOT_A_DATE,
                $option->maxLength !== null && mb_strlen($value) > $option->maxLength => self::TOO_LONG,
                default => null,
            };
            if ($error !== null) {
                $errors[] = [$error, $option, $value];
                continue;
            }
            $selections[] = $option->type === OptionType::Choice
                ? new Selection($option->key, $option->label, '', [$value])
                : new Selection($option->key, $option->label, $value);
        }

        return [$selections, $errors];
    }

    /**
     * Why selections made earlier (in a cart, or on an order) can't be accepted as the options are now; see select().
     *
     * @param list<Selection> $selections
     * @return list<array{0: string, 1: Option, 2: string}>
     */
    public function problems(array $selections): array
    {
        $submitted = [];
        foreach ($selections as $selection) {
            $many = $this->option($selection->key)?->type === OptionType::Checkboxes;
            $submitted[$selection->key] = $many ? $selection->choices : ($selection->choices[0] ?? $selection->value);
        }

        return $this->select($submitted)[1];
    }

    /**
     * What the selections add to one unit priced $base, to the cent. A selection of an option the product no
     * longer has, or of a choice it no longer offers, adds nothing.
     *
     * @param list<Selection> $selections
     */
    public function price(array $selections, float $base): float
    {
        $total = 0.0;
        foreach ($selections as $selection) {
            $option = $this->option($selection->key);
            if ($option === null) {
                continue;
            }
            if ($option->type->hasChoices()) {
                foreach ($selection->choices as $label) {
                    $choice = $option->choice($label);
                    $total += $choice === null ? 0.0 : $choice->priceType->amount($choice->price, $base);
                }
            } elseif ($selection->value !== '') {
                $total += $option->priceType->amount($option->price, $base, $selection->value);
            }
        }

        return round($total, 2);
    }

    public function equals(self $other): bool
    {
        return $this->toJson() === $other->toJson();
    }

    public function toJson(): string
    {
        return json_encode(
            array_map(static fn(Option $option): array => $option->toArray(), $this->options),
            JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE,
        );
    }

    /** The options stored by toJson(), or null when the value is empty or isn't one. */
    public static function fromJson(mixed $json): ?self
    {
        if (!is_string($json) || $json === '') {
            return null;
        }
        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($data) || !array_is_list($data)) {
            return null;
        }
        $options = [];
        foreach ($data as $raw) {
            $option = Option::fromArray($raw);
            if ($option === null) {
                return null;
            }
            $options[] = $option;
        }
        try {
            return new self($options);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : '';
    }

    private static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
