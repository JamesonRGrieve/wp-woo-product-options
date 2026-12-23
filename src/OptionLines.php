<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions;

use InvalidArgumentException;

/**
 * The admin's text form of a product's options, one per line:
 *
 *     key | Label | type[:max length] | required | price | choices
 *
 * - type: text, textarea, choice, checkboxes, date or file;
 * - required: `required`, or empty;
 * - price (text, date and file): `2.50` flat, `10%` of the product's price, or `0.25/char` per character;
 * - choices (choice and checkboxes), separated by `;`, each `Label`, `Label +2.50` or `Label +10%`.
 *
 * Trailing empty parts may be left out; blank lines are skipped. For example:
 *
 *     engraving | Engraving | text:20 | | 0.50/char
 *     wrap | Gift wrap | choice | required | | None; Paper +3; Box +8
 */
final class OptionLines
{
    public const REQUIRED = 'required';
    private const PER_CHARACTER = '/char';

    /**
     * @throws InvalidArgumentException naming the first line that can't be read
     */
    public static function parse(string $text): ?Options
    {
        $options = [];
        foreach (preg_split('/\R/', $text) ?: [] as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $number = $index + 1;
            try {
                $options[] = self::option($line);
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException("Line {$number}: {$e->getMessage()}", 0, $e);
            }
        }
        return $options === [] ? null : new Options($options);
    }

    public static function format(?Options $options): string
    {
        if ($options === null) {
            return '';
        }

        return implode("\n", array_map(static function (Option $option): string {
            $parts = [
                $option->key,
                $option->label,
                $option->type->value . ($option->maxLength === null ? '' : ":{$option->maxLength}"),
                $option->required ? self::REQUIRED : '',
                $option->type->hasChoices() ? '' : self::price($option->price, $option->priceType),
                implode('; ', array_map(static fn(Choice $choice): string => $choice->label . (
                    $choice->price === 0.0 ? '' : ' ' . ($choice->price > 0 ? '+' : '') . self::price($choice->price, $choice->priceType)
                ), $option->choices)),
            ];
            while ($parts !== [] && end($parts) === '') {
                array_pop($parts);
            }

            $line = implode(' | ', $parts);
            do {
                $line = (string) preg_replace('/\|  \|/', '| |', $line, -1, $count);
            } while ($count > 0);

            return $line;
        }, $options->options));
    }

    private static function option(string $line): Option
    {
        $parts = array_map(trim(...), explode('|', $line));
        if (count($parts) < 3 || count($parts) > 6) {
            throw new InvalidArgumentException('expected "key | Label | type | required | price | choices".');
        }
        [$typeName, $maxLength] = array_pad(explode(':', $parts[2], 2), 2, null);
        $type = OptionType::tryFrom((string) $typeName) ?? throw new InvalidArgumentException("unknown type \"{$typeName}\".");
        if ($maxLength !== null && preg_match('/^\d+$/', $maxLength) !== 1) {
            throw new InvalidArgumentException("a maximum length is a whole number, got \"{$maxLength}\".");
        }
        $required = $parts[3] ?? '';
        if ($required !== '' && $required !== self::REQUIRED) {
            throw new InvalidArgumentException("the fourth part is \"required\" or empty, got \"{$required}\".");
        }
        [$price, $priceType] = self::parsePrice($parts[4] ?? '');
        $choices = [];
        foreach (array_filter(array_map(trim(...), explode(';', $parts[5] ?? '')), static fn(string $choice): bool => $choice !== '') as $choice) {
            if (preg_match('/^(.+?)\s+([+-]\d+(?:\.\d+)?%?)$/', $choice, $match) === 1) {
                [$choicePrice, $choiceType] = self::parsePrice(ltrim($match[2], '+'));
                $choices[] = new Choice($match[1], $choicePrice, $choiceType);
            } else {
                $choices[] = new Choice($choice);
            }
        }

        return new Option($parts[0], $parts[1], $type, $required === self::REQUIRED, $choices, $price, $priceType, $maxLength === null ? null : (int) $maxLength);
    }

    /** @return array{0: float, 1: PriceType} */
    private static function parsePrice(string $price): array
    {
        if ($price === '') {
            return [0.0, PriceType::Flat];
        }
        if (preg_match('/^(-?\d+(?:\.\d+)?)(%|\/char)?$/', $price, $match) !== 1) {
            throw new InvalidArgumentException("a price is like 2.50, 10% or 0.25/char, got \"{$price}\".");
        }
        $type = match ($match[2] ?? '') {
            '%' => PriceType::Percent,
            self::PER_CHARACTER => PriceType::PerCharacter,
            default => PriceType::Flat,
        };

        return [(float) $match[1], $type];
    }

    private static function price(float $price, PriceType $type): string
    {
        if ($price === 0.0 && $type === PriceType::Flat) {
            return '';
        }
        $amount = rtrim(rtrim(number_format($price, 4, '.', ''), '0'), '.');

        return $amount . match ($type) {
            PriceType::Flat => '',
            PriceType::Percent => '%',
            PriceType::PerCharacter => self::PER_CHARACTER,
        };
    }
}
