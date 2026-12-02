[Polski](README.md) | English

# Parcel Locker Shipping for VirtueMart (InPost)

A VirtueMart 4 shipment plugin for Joomla 5 that lets customers select an InPost Paczkomat parcel locker at checkout using the official InPost GeoWidget map, with a manual locker-code fallback when no GeoWidget token is configured.

> **Trademark & non-affiliation notice:** *InPost* and *Paczkomat* are registered trademarks of InPost sp. z o.o. This project is an independent open-source VirtueMart plugin and is not affiliated with, endorsed by, or maintained by InPost.
>
> **Origin:** This plugin is the successor to the 2015 InPost parcel locker plugin for VirtueMart by Norbert Sulżycki.

## Features

- Interactive **InPost GeoWidget v5** map drawer inside VirtueMart cart & checkout (when an API token is configured), supporting both standard parcel collection (`parcelCollect`) and cash-on-delivery (`parcelCollectPayment`) modes.
- **AJAX-ready & lazy-loaded map assets:** Front-end CSS and controller JS register on initial cart load via `WebAssetManager` (with an idempotent `#cart-js` bootstrap fallback for custom OPC templates), and the GeoWidget SDK is loaded lazily on first map open inside a visible container.
- **Manual locker-code input fallback** when no GeoWidget token is set (with Enter-key guard preventing accidental cart form submission).
- **Server-side checkout validation** (`plgVmOnCheckoutCheckDataShipment`) ensuring a parcel locker is chosen before order confirmation, without blocking virtual/non-shipping carts.
- **Resilient session lifecycle & order storage:** Preserves the selected locker across failed/cancelled payment attempts, clears it once the cart is emptied or a different method is confirmed, and records the locker in the order history (`#__virtuemart_order_histories`) if the shipment row cannot be saved.
- Standard VirtueMart restrictions, pricing, and multi-currency conversion: countries, allowed/blocking categories, weight range, item count range, order amount range, shipping cost, package fee, tax rule, and free-shipping threshold (with localized thousands-separator parsing).
- Displays the chosen locker code and address in front-end order details, order emails, invoice/print views (via `plgVmOnShowOrderFEShipment`), and back-end order details — even if the shipment method is later unpublished.
- Self-contained localization included covering all 9 InPost Group countries plus Central Europe: Czech (`cs-CZ`), Dutch (`nl-NL`), English (`en-GB`), French (`fr-FR`), German (`de-DE`), Italian (`it-IT`), Polish (`pl-PL`), Portuguese (`pt-PT`), Slovak (`sk-SK`), and Spanish (`es-ES`).

## Requirements & Tested Version Matrix

- **PHP:** `8.1.0+` minimum, **`8.3+` recommended** (aligned with [Joomla 5.4 technical requirements](https://manual.joomla.org/docs/5.4/get-started/technical-requirements/); declared in `<php_minimum>8.1</php_minimum>` for Joomla's update checker and enforced during install/update by `src/script.php` `preflight()`).
- **Joomla / VirtueMart:** Targeted at **Joomla 5.x** and **VirtueMart 4.x** (uses Joomla 5 `Factory`, `DatabaseInterface`, `HtmlDocument` / `WebAssetManager`, `ServiceProviderInterface` installer script, and 2-argument `SessionInterface` methods without relying on deprecated Joomla 3/4/5 shims).

| Component | Tested Version | Notes |
|---|---|---|
| PHP | `8.3.37` (live Docker) / `8.1`, `8.2`, `8.3.36` & `8.4` (offline & CI) | Minimum `8.1.0`, recommended `8.3+` |
| Joomla | `5.4.10` (Cassiopeia) | Clean ZIP install, checkout and order emails (Mailpit), uninstall |
| VirtueMart | `4.8.8.11687` (sample data) | Guest and AJAX checkout (`oncheckout_ajax=1`), locker block/switch/free-shipping, localized amounts, BE/FE order views |
| Browser | Chromium via Playwright `1.65.1` (desktop and Pixel 7 emulation) | Method revealed by AJAX country and quantity changes, map open/close, keyboard, manual entry, strict nonce-based CSP (`tests/browser/`) |

> **Joomla 6:** Not supported yet, because VirtueMart 4.8.8 itself is not Joomla 6 ready. The plugin is prepared for it: on Joomla 5.4.10 with "Log Deprecated API" enabled, the live test runs logged no deprecation entries from the plugin, and the code uses only the 2-argument session API and other non-deprecated Joomla 5 APIs.

## Installation

1. Download `plg_vmshipment_parcellocker-X.Y.Z.zip` from [GitHub Releases](https://github.com/PlayerPL/vm-parcellocker/releases), or build it locally with `./build/build.sh`.
2. In Joomla Administrator, go to **System → Install → Extensions** and upload the ZIP package.
3. Enable the plugin: **System → Manage → Plugins**, search for **Parcel Locker Shipping for VirtueMart (InPost)** (`vmshipment / parcellocker`), and set its status to **Enabled**.
4. Go to **VirtueMart → Shop → Shipment Methods → New**, select **Parcel Locker Shipping for VirtueMart (InPost)** as the shipment plugin, configure its settings, and save.

## Configuration

1. Obtain a public **GeoWidget API token** from your InPost Parcel Manager account at `manager.paczkomaty.pl` (**My Account → API → Geowidget**), or from `sandbox-manager.paczkomaty.pl` for Sandbox testing (see official [InPost GeoWidget v5 documentation](https://dokumentacja-inpost.atlassian.net/wiki/spaces/PL/pages/50069505/Geowidget+v5)).
2. Paste the token into the **InPost GeoWidget token** field in the VirtueMart shipment method configuration.

| Setting | Purpose |
|---|---|
| **InPost GeoWidget token** | Public GeoWidget API token from `manager.paczkomaty.pl` (or `sandbox-manager.paczkomaty.pl` for Sandbox). When empty, checkout displays a plain text field for manual locker code entry. |
| **InPost GeoWidget environment** | `Production` (`geowidget.inpost.pl`) for live store tokens or `Sandbox` (`sandbox-easy-geowidget-sdk.easypack24.net`) for test tokens from `sandbox-manager.paczkomaty.pl`. |
| **InPost GeoWidget mode** | `parcelCollect` (default, standard parcel collection points) or `parcelCollectPayment` (points supporting cash-on-delivery / COD payment). |
| **Map button style** | Visual preset for the cart map open/close buttons (`primary` default, `secondary`, `outline`, `inpost`, or `link`). Ignored when **Custom button CSS classes** is filled. |
| **Custom button CSS classes** | Optional space-separated CSS classes applied to the map buttons (supports Bootstrap, UIkit, and Tailwind CSS utilities such as `hover:bg-yellow-400 md:px-4 py-0.5 w-1/2`); overrides **Map button style** when non-empty. |
| **Countries / Categories / Blocking categories** | Standard VirtueMart availability restrictions. |
| **Weight / Products / Order amount bounds** | Numeric min/max bounds (default weight stop: `25`, default unit: `KG`). |
| **Cost / Package fee / Tax / Free shipping amount** | Shipping pricing and free-shipping threshold (`salesPrice >= free_shipment`), converted from the method's configured currency to the vendor currency. Accepts localized decimal and thousands separators (e.g. `12,50` or `1.000,00`); ambiguous single-separator 3-digit values such as `1.000` or `1,000` are rejected on save with a warning, and the field keeps its previously saved value (`0.250` and other values starting with `0` are read as decimals). |
| **Logos** | Optional image displayed next to the shipment method title. |

## Content Security Policy (CSP)

- **Plugin assets:** The plugin's front-end (`media/plg_vmshipment_parcellocker/css/parcellocker.css`, `media/plg_vmshipment_parcellocker/js/parcellocker.js`) and back-end (`media/plg_vmshipment_parcellocker/css/parcellocker-admin.css`) assets are external files registered via Joomla's `WebAssetManager`. The plugin's HTML has no inline `onclick`, `onkeydown` or `style` attributes. On a full page load the plugin adds no inline script, so it causes no CSP violations under a strict nonce-based policy (no `'unsafe-inline'` in `script-src`), tested with Joomla's HTTP Headers plugin.
- **AJAX cart responses:** When VirtueMart refreshes the cart by AJAX (`tmpl=component`) or another extension loads it with a jQuery AJAX request, the plugin adds a small loader to `#cart-js` via `vmJsApi::addJScript()`, for one-page-checkout extensions whose first page load never included `parcellocker.js`. VirtueMart prints it as an inline `<script>` without a nonce, so a strict CSP blocks it. On standard VirtueMart carts that is harmless: `parcellocker.js` is already loaded in `<head>`.
- **VirtueMart core under a strict CSP:** VirtueMart 4.8.8 itself relies on inline scripts and inline event handlers. With `'unsafe-inline'` removed from `script-src`, the country select no longer refreshes the cart, the quantity buttons stop updating it, and the product page "Add to Cart" button does not work. Check your shop before enforcing such a policy.
- **InPost GeoWidget v5:** The SDK loads its script and stylesheet into the page and renders the map in an iframe; the map's own data and tile requests come from that iframe and are not covered by your page's policy. Hosts measured in Chromium (sandbox with a sandbox token; production loaded with the same token, so its in-frame data requests returned 403):

  | Directive | Production | Sandbox |
  |---|---|---|
  | `script-src`, `style-src` | `https://geowidget.inpost.pl` | `https://sandbox-easy-geowidget-sdk.easypack24.net` |
  | `frame-src` | `https://geowidget-app.inpost.pl` | `https://sandbox-easy-geowidget.easypack24.net` |

  The SDK also inserts inline `<style>` elements and an inline `style` attribute on its iframe. A strict `style-src` blocks them; the map still worked in testing, but add `'unsafe-inline'` to `style-src` if the widget looks wrong.

## What Is Stored on the Order

When an order is confirmed, the plugin stores a row in `#__virtuemart_shipment_plg_parcellocker` containing:

- standard VirtueMart shipment metadata (`virtuemart_order_id`, `order_number`, `virtuemart_shipmentmethod_id`, bare `shipment_name`, `order_weight` as `decimal(15,4)`, `shipment_weight_unit`, `shipment_cost`, `shipment_package_fee`, `tax_id`),
- `locker_code` (`varchar(50)`): sanitized parcel locker code,
- `locker_address` (`varchar(300)`): sanitized street/city address returned by GeoWidget (empty in manual mode).

The same row can also be written by another plugin through the integration trigger `plgVmOnStoreParcelLockerForOrder`, for orders that are not created through the customer checkout. The table and columns are the same. See [Integration API for other plugins](#integration-api-for-other-plugins).

## Integration API for other plugins

Another plugin, such as a payment integration, may create VirtueMart orders from a server-to-server request that has no customer session. Such a plugin can store the customer's parcel locker for the order through the trigger `plgVmOnStoreParcelLockerForOrder`, available since 1.1.0. Normal checkout does not need it: the plugin stores the locker itself when the order is confirmed.

The trigger takes these parameters, in this order:

- `VirtueMartCart $cart`: the cart the order was created from. Products and prices must already be prepared, because the stored order weight and the free-shipping decision are computed from it. An empty `cartPrices` is tolerated and means no free shipping.
- `array $order`: the array returned by `VirtueMartModelOrders::getOrder()` for the created order. It must contain `details` and `BT`, with `virtuemart_order_id`, `order_number`, `virtuemart_shipmentmethod_id` and `order_status`.
- `string $lockerCode`: the InPost point code, for example `RSL218`.
- `string $lockerAddress` (optional, default empty string): the locker address. It may be empty.

The trigger uses the normal VirtueMart plugin event mechanism. The caller must import the `vmshipment` plugin group first, because `vDispatcher::trigger()` on Joomla 4 and 5 does not import plugins:

```php
vDispatcher::importVMPlugins('vmshipment');
$results = vDispatcher::trigger('plgVmOnStoreParcelLockerForOrder', [$cart, $order, 'RSL218', $lockerAddress]);
$stored  = in_array(true, $results, true);
```

The method returns the following values:

- `true`: the locker is stored for the order. This is also returned for an identical repeated call, where nothing is written again, and when an existing row for the order had an empty locker code (for example a row written for an order created in the VirtueMart back office). That row is then completed in place.
- `false`: the input is invalid (no `BT` object, or an order ID that is not positive), the locker code is empty after sanitizing, a different locker is already stored for the order (it is not overwritten, and the conflict is logged with `vmError`), or nothing could be saved. When the shipment row cannot be stored, the locker is written to the order history instead and the result is still `true`. `false` means that both attempts failed.
- `null`: not applicable. The order's shipment method is not a method of this plugin, or the method no longer exists.

Joomla ignores `null` results of legacy plugin listeners. The array returned by `vDispatcher::trigger()` therefore contains only `true` or `false` values from this plugin. It is empty when the order does not use a parcel locker method, or when this plugin is not installed or not enabled. Nothing happens in those cases.

- **Idempotent:** calling the trigger again for the same order and locker code is safe. The trigger never adds a second row for an order that already has one.
- **Session:** the trigger never reads or writes the session, and it never sets the confirmed-order session marker. It is therefore safe to call from an anonymous server request.
- **Untrusted input:** HTML tags and control characters are removed, whitespace is collapsed, and the code and address are cut to 50 and 300 characters. Display code escapes the values on output.
- **No getter:** the plugin does not offer an API to read the locker back.

## Known Limitations

- **Manual fallback validation:** Without a GeoWidget token, the manual text input accepts any text up to 50 characters (HTML tags and control characters are stripped, whitespace is collapsed) and does not verify whether the entered code exists in the InPost network.
- **No CSRF token on the locker selection:** The posted locker code and address (`parcellocker_<method ID>` and `parcellocker_addr_<method ID>`) are not protected by a CSRF token. VirtueMart 4.8.10 itself does not check a token when its cart `updatecart` and `setshipment` tasks change the shipment or payment method, so the plugin follows the same model. The customer still sees the selected locker in the cart before confirming the order. In map mode the code comes from a read-only text field that the map fills in (the address from a hidden field), so a crafted POST can submit any text up to 50 characters. It is only sanitized, never checked against the InPost network, the same as in the manual fallback.
- **Session locker scope:** Selected locker data is stored under prefixed session keys (`plgVmShipmentParcellocker.locker_code`, `plgVmShipmentParcellocker.locker_address`, `plgVmShipmentParcellocker.confirmed_order_id`). Single-method stores are unaffected; if multiple parcel locker methods are active simultaneously, selecting a locker updates the active session selection.
- **Single GeoWidget environment per page:** Browser `CustomElementRegistry` only allows `<inpost-geowidget>` to be defined once per document. If a store publishes both a Production method and a Sandbox method on the same cart page, the first method opened determines which GeoWidget SDK is loaded (and the browser console logs a warning if the second method specifies a different SDK host).
- **GeoWidget UI language:** InPost GeoWidget natively supports `pl`, `en`, and `uk`; other Joomla site languages (such as `cs-CZ`, `de-DE`, `es-ES`, `fr-FR`, `it-IT`, `nl-NL`, `pt-PT`, or `sk-SK`) fall back to `en`.

## Development & Verification

```bash
# Install development tools (PHPStan, PHPCS with the Joomla standard)
composer install

# PHP & JS syntax lint
composer lint
node --check src/media/js/parcellocker.js

# Run offline unit, security, XML & translation test suite
composer test

# Build reproducible installable Joomla ZIP package into dist/
./build/build.sh

# Full quality gate (lint + offline tests + PHPStan level 5 + Joomla PHPCS)
composer check
```

## Reporting Bugs & Security Issues

- **Bugs and feature requests:** Please check existing issues first and open an issue using the [Bug Report](https://github.com/PlayerPL/vm-parcellocker/issues/new?template=bug_report.yml) or [Feature Request](https://github.com/PlayerPL/vm-parcellocker/issues/new?template=feature_request.yml) template. Reports missing required Joomla / VirtueMart / PHP versions or reproduction steps will be labeled `needs-info`.
- **Security vulnerabilities:** Do **not** open a public issue. Follow the private reporting process in [`SECURITY.md`](SECURITY.md).

## License

Released under the **GNU General Public License v2.0 only** (`GPL-2.0-only`). See [`LICENSE`](LICENSE) for the full license text.
