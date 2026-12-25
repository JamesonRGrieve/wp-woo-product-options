# SPDX-License-Identifier: AGPL-3.0-or-later
# Copyright (C) 2026 Jameson Grieve
"""Options from the product page to the order, and to the next order, on a real WordPress and WooCommerce.

python3 -I tests/WordPress <site url>, with WP set to the wp command.
"""

import json
import re
import secrets
import sys

from shop import Shop, Visitor, at

SETUP = r"""
use WooProductOptions\Choice;
use WooProductOptions\Option;
use WooProductOptions\Options;
use WooProductOptions\OptionType;
use WooProductOptions\PriceType;
use WooProductOptions\Wp\ProductOptions;
$mug = new WC_Product_Simple();
$mug->set_name('Mug');
$mug->set_regular_price('20');
$mug->save();
ProductOptions::set($mug->get_id(), new Options([
    new Option('engraving', 'Engraving', OptionType::Text, price: 0.5, priceType: PriceType::PerCharacter,
        maxLength: 10),
    new Option('wrap', 'Gift wrap', OptionType::Choice, true, [new Choice('None'), new Choice('Box', 8.0)]),
    new Option('extras', 'Extras', OptionType::Checkboxes, false, [new Choice('Spoon', 2.0), new Choice('Lid', 3.0)]),
]));
$buyer = wc_create_new_customer('sam@example.com', 'sam', wp_generate_password());
echo wp_json_encode(['mug' => $mug->get_id(), 'buyer' => $buyer]);
"""
CHOSEN = {"wpo[engraving]": "Dad", "wpo[wrap]": "Box", "wpo[extras][]": "Lid"}
# 20, three letters at 0.50, a box at 8 and a lid at 3.
MUG = ("Mug", 1, 3250)


def add(shop: Shop, who: Visitor, fields: dict[str, str]) -> str:
    """Send the product page's form."""
    mug = str(shop.id["mug"])
    return who.post(f"/?p={mug}", {"add-to-cart": mug, "quantity": "1"} | fields)


def choose(shop: Shop) -> None:
    """Choose on the page, wrongly and rightly."""
    page = shop.visitor().page(shop.id["mug"])
    wanted = ('name="wpo[engraving]"', 'maxlength="10"', "+$0.50 per character", "Box (+$8.00)")
    offered = [text in page for text in wanted]
    shop.check("the page offers the options and their prices", passed=all(offered), found=offered)
    who = shop.visitor()
    wrong = [
        add(shop, who, {"wpo[engraving]": "Dad"}),
        add(shop, who, {"wpo[wrap]": "Gold leaf"}),
        add(shop, who, {"wpo[wrap]": "None", "wpo[engraving]": "Far too long a name"}),
    ]
    told = [text in page for text, page in zip(("is required", "has no choice", "at most 10"), wrong, strict=True)]
    shop.check("each mistake is named", passed=all(told) and who.lines() == [], found=(told, who.lines()))
    status, answer = who.add(shop.id["mug"])
    shop.check("a button that skips the options adds nothing", passed=status >= 400 and who.lines() == [], found=answer)
    add(shop, who, CHOSEN)
    add(shop, who, {"wpo[wrap]": "None"})
    shop.check("each set of choices is its own line", passed=who.lines() == [MUG, ("Mug", 1, 2000)], found=who.lines())
    shown = at(who.store("cart")[1], "items", 0, "item_data")
    texts = [text in str(shown) for text in ("Engraving", "Dad", "Gift wrap", "Box", "Extras", "Lid")]
    shop.check("the cart shows what was chosen", passed=all(texts), found=shown)


def bought(shop: Shop) -> int:
    """Order it: the order says what was chosen."""
    who = shop.visitor()
    add(shop, who, CHOSEN)
    status, answer = who.pay()
    number = at(answer, "order_id")
    shop.check("the order goes through", passed=status == 200 and isinstance(number, int), found=answer)
    line = shop.php(
        f"$line = current(wc_get_order({number})->get_items()); echo $line->get_total(), '|', "
        "$line->get_meta('Engraving'),"
        "'|', $line->get_meta('Gift wrap'), '|', $line->get_meta('Extras');"
    )
    shop.check("its line keeps the choices and their price", passed=line == "32.5|Dad|Box|Lid", found=line)
    return number if isinstance(number, int) else 0


def signed_in(shop: Shop) -> Visitor:
    """Let the customer in."""
    who = shop.visitor()
    password = secrets.token_urlsafe()
    shop.php(f"wp_set_password('{password}', {shop.id['buyer']});")
    page = who.ask("/?pagename=my-account")[1]
    token = re.search(r'name="woocommerce-login-nonce" value="([^"]+)"', page)
    fields = {"username": "sam", "password": password, "login": "Log in"}
    who.post("/?pagename=my-account", fields | {"woocommerce-login-nonce": token[1] if token else ""})
    who.nonce = ""
    return who


def again(shop: Shop, who: Visitor, number: int) -> None:
    """Press "Order again" on an order."""
    address = f"wc_get_order({number})->get_view_order_url()"
    url: str = json.loads(shop.php(f"wp_set_current_user({shop.id['buyer']}); echo wp_json_encode({address});"))
    link = re.search(r'href="([^"]*order_again=[^"]*)"', who.ask(url.removeprefix(shop.site))[1])
    shop.check("the old order offers to be placed again", passed=link is not None)
    if link is not None:
        who.ask(link[1].replace("&#038;", "&").replace("&amp;", "&").removeprefix(shop.site))


def repeated(shop: Shop, number: int) -> None:
    """Place the order again, before and after the options change."""
    shop.php(
        f"$order = wc_get_order({number}); $order->set_customer_id({shop.id['buyer']});"
        "$order->set_status('completed'); $order->save();"
    )
    who = signed_in(shop)
    again(shop, who, number)
    shop.check("ordered again it keeps its choices", passed=who.lines() == [MUG], found=who.lines())
    shop.php(
        "use WooProductOptions\\Choice; use WooProductOptions\\Option; use WooProductOptions\\Options;"
        "use WooProductOptions\\OptionType; use WooProductOptions\\Wp\\ProductOptions;"
        f"ProductOptions::set({shop.id['mug']}, new Options([new Option('wrap', 'Gift wrap', OptionType::Choice, true,"
        "[new Choice('None'), new Choice('Bag', 4.0)])]));"
    )
    status, answer = who.pay()
    told = "has no choice" in str(answer)
    shop.check("a choice that is gone can't be ordered", passed=status >= 400 and told, found=answer)
    who.store("cart/remove-item", {"key": at(who.store("cart")[1], "items", 0, "key")})
    again(shop, who, number)
    shop.check("nor ordered again", passed=who.lines() == [], found=who.lines())


def main() -> int:
    """Run every check; 1 when one failed."""
    shop = Shop(sys.argv[1], SETUP)
    choose(shop)
    number = bought(shop)
    repeated(shop, number)
    return shop.finish("WooProductOptions", "wp-woo-product-options")


if __name__ == "__main__":
    sys.exit(main())
