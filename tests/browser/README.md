# Browser tests (`tests/browser/`)

Playwright tests that drive the real cart of a local Joomla 5.4 + VirtueMart 4.8 Docker shop
(local untracked `docker/docker-compose.yml` harness, compose project `vm-parcellocker-test`, or any running Joomla 5 + VirtueMart 4 container specified via `VM_CONTAINER`) and check the front-end behaviour of
`plg_vmshipment_parcellocker`: AJAX cart (`oncheckout_ajax=1`), GeoWidget map, point pick, keyboard handling,
manual-code mode and a strict Content-Security-Policy.

## 1. Start the shop and install the plugin build

```bash
docker compose -f docker/docker-compose.yml --env-file docker/.env up -d
# the site listens on 127.0.0.1:${VM_PORT:-9080}; docker/.env may override VM_PORT (e.g. 80)
```

Install the ZIP you want to test (build it from a clean checkout, not a half-edited working tree):

```bash
cp dist/plg_vmshipment_parcellocker-<version>.zip /tmp/   # or build into dist/ (mounted at /packages/dist)
docker exec vm-parcellocker-test-web-1 bash -c '
  cp /packages/dist/plg_vmshipment_parcellocker-<version>.zip /var/www/html/tmp/ &&
  chown www-data /var/www/html/tmp/plg_vmshipment_parcellocker-<version>.zip &&
  su -s /bin/bash www-data -c "php /var/www/html/cli/joomla.php extension:install --path=/var/www/html/tmp/plg_vmshipment_parcellocker-<version>.zip";
  rm -f /var/www/html/tmp/plg_vmshipment_parcellocker-*.zip'
```

`docker/docker-compose.yml` needs `INPOST_TOKEN` (a GeoWidget JWT) in `docker/.env` for token mode. The sandbox
token works with `INPOST_SANDBOX=1`.

## 2. Configure the shop for a pass

`setup-shop.php` (run inside the container as `www-data`, piped through stdin so nothing has to be mounted)
sets, idempotently:

- VirtueMart `oncheckout_ajax=1`, guests allowed, no TOS checkbox;
- Poland (VM country id 170) published (the sample data ships with it unpublished);
- the parcel locker method: `countries=[170]` (or none), `nbproducts_stop=1` (so the method disappears when the cart
  holds more than one item), token (from the container's `INPOST_TOKEN`, never printed) or empty token
  (manual mode), sandbox flag;
- Joomla's core `System - HTTP Headers` plugin: CSP in enforce mode for the site client, nonces on, `script-src`
  and `style-src` without `'unsafe-inline'`, or CSP off.

Use the wrappers:

```bash
cd tests/browser
npm run shop:token             # token mode, no CSP        (tests 1, 2, 3, 5)
npm run shop:manual            # manual mode, no CSP       (test 4)
npm run shop:token:strict      # token mode, strict CSP    (tests 1s, 2, 3, 6)
npm run shop:manual:strict     # manual mode, strict CSP   (tests 4, 6)
# or directly, with every option:
./setup-shop.sh mode=token sandbox=1 country=170 limit=1 csp=off
```

`VM_CONTAINER` overrides the container name. The wrappers run `docker exec`, so `docker` must be usable.

## 3. Run

```bash
cd tests/browser
npm install
npx playwright install chromium
# Use the port the shop really listens on (compose default 9080, docker/.env may set another):
export VM_BASE_URL=http://127.0.0.1:9080

npm run shop:token  && npx playwright test
npm run shop:manual && VM_TEST_MODE=manual npx playwright test
npm run shop:token:strict  && VM_TEST_CSP=strict npx playwright test
npm run shop:manual:strict && VM_TEST_MODE=manual VM_TEST_CSP=strict npx playwright test
```

Both Playwright projects (`desktop-chromium`, `mobile-pixel7`) run each time. A test belonging to the other
mode is skipped, never silently passed.

Environment variables: `VM_BASE_URL` (default `http://127.0.0.1:9080`), `VM_PARCELLOCKER_METHOD_ID` (2; on a freshly bootstrapped shop the id is printed by `setup-shop` as `method=N` and may differ, e.g. 3),
`VM_PRODUCT_ID` (201, a plain product without variants), `VM_POLAND_COUNTRY_ID` (170),
`VM_TEST_MODE=token|manual`, `VM_TEST_CSP=strict|off`.

## What the tests check

| # | Scenario | Mode |
|---|----------|------|
| 1 | Guest cart, no country: method not shown; select Poland, method appears through VirtueMart's AJAX `#cart-view` swap (page not reloaded); map button opens the map and `<inpost-geowidget>` has non-zero size | token |
| 1s | Strict-CSP variant of 1 (no country step, see below) | token, strict |
| 2 | `window.onParcelLockerSelected_N({...})` fills `#parcellocker_code_N`, the address, every `.parcellocker_title`; error banners hidden; radio checked | token |
| 3 | Enter on the map button opens exactly once (the `hidden` attribute toggles once), Escape closes and focus returns to the button | token |
| 4 | Manual code + Enter: no navigation/POST for 1.5 s, radio checked, badge updated | manual |
| 5 | Quantity +/- swaps the cart through AJAX: method disappears, reappears, map button still opens the map | token |
| 6 | Strict CSP is enforced (not Report-Only), nonce based, no `'unsafe-inline'` in `script-src` | strict |

Every test also runs a fixture that listens for `securitypolicyviolation` events (and "Refused to ..." console
messages). Under `VM_TEST_CSP=strict`, violations are split into plugin, GeoWidget SDK and VirtueMart core; the
test fails on any plugin violation, and all three lists are written to
`test-results/csp-violations-<project>-<mode>.json`.

## Strict CSP and VirtueMart core

VirtueMart prints its own cart/product-page scripts as inline `<script>` elements without a nonce and uses inline
event handlers and `style` attributes. A strict CSP therefore blocks them (about 27 to 41 violations per
page, all listed in the JSON). Consequences observed on VirtueMart 4.8.8:

- the guest country `<select>` no longer triggers the AJAX `#cart-view` swap, the quantity +/- buttons no longer
  update the cart, and the product-page "Add to Cart" button does not add the product;
- hence with strict CSP the suite adds the product by posting the product's own add-to-cart form, uses the
  `country=none` setup so the method is present on load (test 1s instead of 1) and skips test 5.

These breakages are VirtueMart's, not the plugin's; they are recorded, not hidden.

The plugin itself produces no CSP violation on full page loads (its `parcellocker.js`/`.css` come from `<head>` through
Joomla's asset manager). Its inline `#cart-js` bootstrap (`<script id="parcellocker-cart-js">`) is only emitted in
partial responses (`tmpl=component` / `X-Requested-With`, i.e. VirtueMart's AJAX update), which a strict CSP
already breaks because VirtueMart's own AJAX does not run; the suite therefore cannot exercise that path under
strict CSP.

## GeoWidget hosts for a CSP allow-list

Observed with `page.on('request')` while the real map was opened, panned, zoomed and searched (headless Chromium).
The map itself is an `<iframe>` created by the SDK, so the first column is the page's CSP (what the shop must
allow) and the iframe loads from its own host.

Sandbox (`sandbox=1`, SDK `https://sandbox-easy-geowidget-sdk.easypack24.net`):

| Resource | Hosts |
|----------|-------|
| script (page) | `https://sandbox-easy-geowidget-sdk.easypack24.net` |
| stylesheet (page) | `https://sandbox-easy-geowidget-sdk.easypack24.net` |
| frame | `https://sandbox-easy-geowidget.easypack24.net` |
| script / stylesheet / font / xhr / image (inside the frame) | `https://sandbox-easy-geowidget.easypack24.net` |
| xhr / fetch (inside the frame) | `https://sandbox-api-gateway-pl.easypack24.net`, `https://inpost.pl` |
| image (inside the frame) | `https://osm.inpost.pl` (map tiles), `https://geowidget.easypack24.net` (marker images), `https://sandbox-easy-geowidget.easypack24.net` |

Production (`sandbox=0`, SDK `https://geowidget.inpost.pl`; loaded with the sandbox token, so the data requests
answer 403 but the SDK, frame and tiles load):

| Resource | Hosts |
|----------|-------|
| script (page) | `https://geowidget.inpost.pl` |
| stylesheet (page) | `https://geowidget.inpost.pl` |
| frame | `https://geowidget-app.inpost.pl` |
| script / stylesheet / font / xhr / fetch / image (inside the frame) | `https://geowidget-app.inpost.pl` |
| xhr (inside the frame) | `https://api.inpost.pl`, `https://inpost.pl` |
| image (inside the frame) | `https://osm.inpost.pl` |

Minimal policy that worked in the strict run (scripts and styles are the only restricted types there):
`script-src 'self' 'nonce-...' <sdk host>; style-src 'self' 'nonce-...' <sdk host>`. The SDK also injects inline
`<style>` elements and an iframe with a `style` attribute, which `style-src` without `'unsafe-inline'` blocks
(recorded under `geowidgetSdk` in the JSON; the map still works). Sites that also set `frame-src`, `img-src`,
`font-src` or `connect-src` need the hosts above in those directives.
