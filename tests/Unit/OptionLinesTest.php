<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WooProductOptions\Choice;
use WooProductOptions\Option;
use WooProductOptions\OptionLines;
use WooProductOptions\Options;
use WooProductOptions\OptionType;
use WooProductOptions\PriceType;

final class OptionLinesTest extends TestCase
{
    private const TEXT = "engraving | Engraving | text:20 | | 0.5/char\nwrap | Gift wrap | choice | required | | None; Box +8; Premium +10%\nnote | Note | textarea";

    public function testParsesOneOptionPerLine(): void
    {
        self::assertEquals(new Options([
            new Option('engraving', 'Engraving', OptionType::Text, price: 0.5, priceType: PriceType::PerCharacter, maxLength: 20),
            new Option('wrap', 'Gift wrap', OptionType::Choice, true, [new Choice('None'), new Choice('Box', 8.0), new Choice('Premium', 10.0, PriceType::Percent)]),
            new Option('note', 'Note', OptionType::Textarea),
        ]), OptionLines::parse(self::TEXT . "\n\n"));
    }

    public function testFormatsBackToTheSameText(): void
    {
        self::assertSame(self::TEXT, OptionLines::format(OptionLines::parse(self::TEXT)));
        self::assertNull(OptionLines::parse(" \n"));
        self::assertSame('', OptionLines::format(null));
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function unreadable(): iterable
    {
        yield 'too few parts' => ['a | A', 'Line 1: expected'];
        yield 'an unknown type' => ["a | A | text\nb | B | colour", 'Line 2: unknown type "colour"'];
        yield 'a bad required part' => ['a | A | text | yes', 'Line 1: the fourth part'];
        yield 'a bad price' => ['a | A | text | | two dollars', 'Line 1: a price is like'];
        yield 'a choice option without choices' => ['a | A | choice', 'Line 1: The option "A" needs at least one choice.'];
        yield 'a key twice' => ["a | A | text\na | B | date", 'Two options have the same key.'];
    }

    #[DataProvider('unreadable')]
    public function testNamesWhatItCantRead(string $text, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        OptionLines::parse($text);
    }
}
