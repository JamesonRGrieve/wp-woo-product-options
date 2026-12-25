<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions\Tests\Unit\Wp;

use WooProductOptions\Choice;
use WooProductOptions\Option;
use WooProductOptions\Options;
use WooProductOptions\OptionType;
use WooProductOptions\PriceType;
use WooProductOptions\Wp\ProductOptions;

final class CartTest extends ShopTestCase
{
    private const WANTED = ['wpo' => ['engraving' => 'Anna', 'wrap' => 'Box']];

    private int $mug = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mug = self::product('Mug', '20');
        ProductOptions::set($this->mug, new Options([
            new Option('engraving', 'Engraving', OptionType::Text, price: 0.5, priceType: PriceType::PerCharacter, maxLength: 10),
            new Option('wrap', 'Gift wrap', OptionType::Choice, true, [new Choice('None'), new Choice('Box', 8.0)]),
        ]));
    }

    public function testChoicesCostWhatTheyCost(): void
    {
        self::assertTrue(self::add($this->mug, 1, self::WANTED), self::said());
        self::assertSame([['Mug', 1, 30.0]], self::lines());
        self::assertSame([['Mug', 1, 30.0]], self::lines(), 'counted again');
    }

    public function testWhatIsMissing(): void
    {
        self::assertFalse(self::add($this->mug));
        self::assertStringContainsString('Gift wrap', self::said());
    }

    public function testAnOrderPlacedAgainKeepsThem(): void
    {
        self::add($this->mug, 1, self::WANTED);
        $order = self::placed();
        self::assertSame(30.0, (float) $order->get_total());
        self::cart()->empty_cart();
        $item = current($order->get_items());
        self::assertInstanceOf(\WC_Order_Item_Product::class, $item);
        $data = apply_filters('woocommerce_order_again_cart_item_data', [], $item, $order);
        self::assertIsArray($data);
        self::assertTrue(apply_filters('woocommerce_add_to_cart_validation', true, $this->mug, 1, 0, [], $data), self::said());
        self::cart()->add_to_cart($this->mug, 1, 0, [], $data);

        self::assertSame([['Mug', 1, 30.0]], self::lines());
    }

    public function testAChoiceThatIsGoneCannotBeOrdered(): void
    {
        self::add($this->mug, 1, self::WANTED);
        ProductOptions::set($this->mug, new Options([new Option('wrap', 'Gift wrap', OptionType::Choice, true, [new Choice('None')])]));
        // The next page reads the product anew.
        $lines = self::cart()->get_cart_contents();
        $key = array_key_first($lines);
        self::assertIsArray($lines[$key]);
        $lines[$key]['data'] = self::read($this->mug);
        self::cart()->set_cart_contents($lines);

        self::assertIsString(self::order());
    }
}
