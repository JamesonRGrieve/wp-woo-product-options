<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WooProductOptions\Choice;
use WooProductOptions\Option;
use WooProductOptions\Options;
use WooProductOptions\OptionType;
use WooProductOptions\PriceType;
use WooProductOptions\Selection;

final class OptionsTest extends TestCase
{
    private static function mug(): Options
    {
        return new Options([
            new Option('engraving', 'Engraving', OptionType::Text, price: 0.5, priceType: PriceType::PerCharacter, maxLength: 10),
            new Option('wrap', 'Gift wrap', OptionType::Choice, true, [new Choice('None'), new Choice('Box', 8.0), new Choice('Premium', 10.0, PriceType::Percent)]),
            new Option('extras', 'Extras', OptionType::Checkboxes, false, [new Choice('Spoon', 2.0), new Choice('Lid', 3.0)]),
            new Option('ship', 'Ship on', OptionType::Date),
            new Option('art', 'Artwork', OptionType::File, price: 5.0),
        ]);
    }

    /**
     * @param list<array{0: string, 1: Option, 2: string}> $problems
     * @return list<string>
     */
    private static function reasons(array $problems): array
    {
        return array_map(static fn(array $problem): string => $problem[0] . ':' . $problem[1]->key, $problems);
    }

    public function testSelectsWhatWasGiven(): void
    {
        [$selections, $problems] = self::mug()->select([
            'engraving' => "  Dad \n rules ",
            'wrap' => 'Box',
            'extras' => ['Lid', ''],
            'ship' => '2027-02-14',
            'art' => '',
        ]);

        self::assertSame([], $problems);
        self::assertEquals([
            new Selection('engraving', 'Engraving', 'Dad rules'),
            new Selection('wrap', 'Gift wrap', '', ['Box']),
            new Selection('extras', 'Extras', '', ['Lid']),
            new Selection('ship', 'Ship on', '2027-02-14'),
        ], $selections, 'one-line text is collapsed; empty options make no selection');
    }

    public function testChecksEarlierSelectionsAgainstTheOptionsNow(): void
    {
        $chosen = [
            new Selection('engraving', 'Engraving', 'Dad'),
            new Selection('wrap', 'Gift wrap', '', ['Box']),
            new Selection('extras', 'Extras', '', ['Spoon', 'Lid']),
            new Selection('gone', 'No longer offered', 'x'),
        ];
        self::assertSame([], self::mug()->problems($chosen));
        self::assertSame(['required:wrap'], self::reasons(self::mug()->problems([$chosen[0]])));

        $now = new Options([
            new Option('engraving', 'Engraving', OptionType::Text, maxLength: 2),
            new Option('wrap', 'Gift wrap', OptionType::Choice, true, [new Choice('None')]),
            new Option('extras', 'Extras', OptionType::Checkboxes, false, [new Choice('Spoon')]),
        ]);
        self::assertSame(['too_long:engraving', 'unknown_choice:wrap', 'unknown_choice:extras'], self::reasons($now->problems($chosen)));
    }

    public function testNamesEveryProblem(): void
    {
        [, $problems] = self::mug()->select([
            'engraving' => 'far too long a text',
            'extras' => ['Saucer'],
            'ship' => '2027-02-30',
        ]);

        self::assertSame(['too_long:engraving', 'required:wrap', 'unknown_choice:extras', 'not_a_date:ship'], self::reasons($problems));
        self::assertSame(['unknown_choice:wrap'], self::reasons(self::mug()->select(['wrap' => 'Crate'])[1]));
    }

    public function testPricesTheSelections(): void
    {
        $mug = self::mug();
        [$selections] = $mug->select(['engraving' => 'Dad rules', 'wrap' => 'Premium', 'extras' => ['Spoon', 'Lid'], 'art' => 'https://shop.example/a.png']);

        // 8 characters × 0.50 + 10% of 20 + 2 + 3 + 5
        self::assertSame(16.0, $mug->price($selections, 20.0));
        self::assertSame(0.0, $mug->price([new Selection('gone', 'Gone', 'x')], 20.0), 'an option the product no longer has adds nothing');
    }

    public function testRoundTripsThroughJson(): void
    {
        $back = Options::fromJson(self::mug()->toJson());

        self::assertNotNull($back);
        self::assertTrue(self::mug()->equals($back));
        self::assertNull(Options::fromJson('[]'));
        self::assertNull(Options::fromJson('{"key":"x"}'));
        self::assertNull(Options::fromJson('[{"key":"Bad Key","label":"x","type":"text"}]'));
    }

    /** @return iterable<string, array{0: callable(): mixed}> */
    public static function invalid(): iterable
    {
        yield 'no options' => [static fn(): Options => new Options([])];
        yield 'a key twice' => [static fn(): Options => new Options([new Option('a', 'A', OptionType::Text), new Option('a', 'B', OptionType::Date)])];
        yield 'a choice option without choices' => [static fn(): Option => new Option('a', 'A', OptionType::Choice)];
        yield 'text with choices' => [static fn(): Option => new Option('a', 'A', OptionType::Text, false, [new Choice('x')])];
        yield 'a choice twice' => [static fn(): Option => new Option('a', 'A', OptionType::Choice, false, [new Choice('x'), new Choice('x', 1.0)])];
        yield 'a date priced per character' => [static fn(): Option => new Option('a', 'A', OptionType::Date, priceType: PriceType::PerCharacter)];
        yield 'a choice priced per character' => [static fn(): Choice => new Choice('x', 1.0, PriceType::PerCharacter)];
        yield 'a key with spaces' => [static fn(): Option => new Option('a b', 'A', OptionType::Text)];
        yield 'no label' => [static fn(): Option => new Option('a', ' ', OptionType::Text)];
    }

    /** @param callable(): mixed $make */
    #[DataProvider('invalid')]
    public function testRefusesWhatCantBeShown(callable $make): void
    {
        $this->expectException(InvalidArgumentException::class);
        $make();
    }
}
