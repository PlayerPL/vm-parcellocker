/**
 * Playwright headless-browser tests for Parcel Locker Shipping for VirtueMart (InPost).
 *
 * Scenarios (see tests/browser/README.md for how to configure the shop for each mode):
 * 1. Guest cart, no country, oncheckout_ajax=1: method hidden -> select Poland -> method appears through
 *    VirtueMart's AJAX #cart-view swap (no page reload) -> map button opens the map, <inpost-geowidget> has size.
 * 2. window.onParcelLockerSelected_N({...}) fills #parcellocker_code_N and every .parcellocker_title badge,
 *    hides .parcellocker-error and checks the radio.
 * 3. Keyboard: Enter on the map button opens exactly once, Escape closes and restores focus.
 * 4. Manual mode (empty token): typing a code + Enter does not submit the form, checks radio, updates badge.
 * 5. Quantity change makes the method disappear and reappear (AJAX swaps) -> map button still works.
 *    (Under strict CSP, scenarios 1 and 5 need VirtueMart's own AJAX, whose inline scripts the policy
 *    blocks: 1 runs as 1s without the country step, 5 is skipped. See tests/browser/README.md.)
 * 6. Strict CSP (VM_TEST_CSP=strict): enforced policy without 'unsafe-inline' in script-src; the suite
 *    collects securitypolicyviolation events and fails on any caused by the plugin; VirtueMart core and
 *    GeoWidget SDK violations are recorded separately in test-results/csp-violations.json.
 *
 * Env: VM_BASE_URL, VM_PARCELLOCKER_METHOD_ID (default 2), VM_PRODUCT_ID (default 201),
 *      VM_POLAND_COUNTRY_ID (default 170), VM_TEST_MODE=token|manual (default token),
 *      VM_TEST_CSP=strict|off (default off).
 *
 * @package     Joomla.Plugin.VmShipment.Parcellocker
 * @license     GNU General Public License version 2; see LICENSE
 * SPDX-License-Identifier: GPL-2.0-only
 */

import { test as base, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const METHOD_ID = process.env.VM_PARCELLOCKER_METHOD_ID || '2';
const POLAND_COUNTRY_ID = process.env.VM_POLAND_COUNTRY_ID || '170';
const PRODUCT_ID = process.env.VM_PRODUCT_ID || '201';
const MODE = process.env.VM_TEST_MODE || 'token';
const STRICT_CSP = process.env.VM_TEST_CSP === 'strict';

const PLUGIN_ASSET_RE = /plg_vmshipment_parcellocker|parcellocker\.(js|css)/i;
const GEOWIDGET_HOST_RE = /geowidget|inpost/i;

const INIT_SCRIPT = () => {
	window.__cspViolations = [];
	document.addEventListener('securitypolicyviolation', (e) => {
		const t = e.target;
		window.__cspViolations.push({
			directive: e.violatedDirective,
			effective: e.effectiveDirective,
			blocked: e.blockedURI,
			source: e.sourceFile,
			line: e.lineNumber,
			sample: e.sample,
			disposition: e.disposition,
			inPluginMarkup: !!(t && t.closest && t.closest('.parcellocker-widget-wrapper')),
			element: t && t.outerHTML ? t.outerHTML.slice(0, 160) : '',
		});
	});
};

/** Fixture: collects CSP violations (events + "Refused to ..." console lines) and asserts after each test. */
const test = base.extend({
	page: async ({ page }, use, testInfo) => {
		await page.addInitScript(INIT_SCRIPT);
		const consoleRefusals = [];
		page.on('console', (msg) => {
			const text = msg.text();
			if (/^Refused to |Content Security Policy/i.test(text)) {
				consoleRefusals.push(text);
			}
		});
		const docHeaders = [];
		page.on('response', (res) => {
			if (res.request().resourceType() === 'document') {
				docHeaders.push(res.headers());
			}
		});

		await use(page);
		if (testInfo.status === 'skipped') {
			return;
		}

		let events = [];
		try {
			events = await page.evaluate(() => window.__cspViolations || []);
		} catch {
			// page already closed/navigated
		}
		const isPlugin = (v) => v.inPluginMarkup || PLUGIN_ASSET_RE.test(v.blocked) || PLUGIN_ASSET_RE.test(v.source || '')
			|| /parcellocker/i.test(v.sample || '') || /parcellocker/i.test(v.element || '');
		const isGeowidget = (v) => GEOWIDGET_HOST_RE.test(v.blocked) || GEOWIDGET_HOST_RE.test(v.source || '');
		// GeoWidget SDK first: it injects an iframe with a style attribute inside the plugin's markup.
		const sdk = events.filter(isGeowidget);
		const plugin = events.filter((v) => !isGeowidget(v) && isPlugin(v));
		const core = events.filter((v) => !isGeowidget(v) && !isPlugin(v));

		if (STRICT_CSP) {
			const dir = path.resolve('test-results');
			fs.mkdirSync(dir, { recursive: true });
			const file = path.join(dir, `csp-violations-${testInfo.project.name}-${MODE}.json`);
			let all = {};
			try { all = JSON.parse(fs.readFileSync(file, 'utf8')); } catch { /* first write */ }
			all[testInfo.title] = { plugin, geowidgetSdk: sdk, core, consoleRefusals };
			fs.writeFileSync(file, JSON.stringify(all, null, 2));
			await testInfo.attach('csp-violations', { body: JSON.stringify({ plugin, sdk, core, consoleRefusals }, null, 2), contentType: 'application/json' });
		}
		expect(plugin, 'CSP violations caused by the plugin assets/markup').toEqual([]);
		if (STRICT_CSP) {
			expect(docHeaders.some((h) => h['content-security-policy']), 'document must carry an enforced Content-Security-Policy').toBe(true);
		}
	},
});

async function addProductToCart(page) {
	// Product page first (loads the shop assets; under strict CSP its violations are recorded by the fixture).
	await page.goto(`/index.php?option=com_virtuemart&view=productdetails&virtuemart_product_id=${PRODUCT_ID}`);
	// Submit the product's own add-to-cart form (incl. its CSRF token) without the page JavaScript. The
	// product page button is VirtueMart's own JS, which a strict CSP breaks (see tests/browser/README.md),
	// and is not what this suite verifies.
	const fields = await page.evaluate((pid) => {
		const idInput = document.querySelector(`input[name="virtuemart_product_id[]"][value="${pid}"]`);
		if (!idInput || !idInput.form) {
			return {};
		}
		const out = { task: 'add' };
		for (const el of idInput.form.elements) {
			if (el.type === 'hidden' && el.name) {
				out[el.name] = el.value;
			}
		}
		out['virtuemart_product_id[]'] = pid;
		out['quantity[]'] = '1';
		return out;
	}, PRODUCT_ID);
	expect(fields.task, 'add-to-cart form found').toBe('add');
	const res = await page.request.post('/index.php', { form: fields });
	expect(res.ok()).toBe(true);
	await page.goto('/index.php?option=com_virtuemart&view=cart');
	await expect(page.locator('#cart-view')).toBeVisible();
	await expect(page.locator('#cart-view .quantity-input').first()).toBeVisible();
	await expect(page.locator('#cart-view .quantity-input').first()).toHaveValue('1');
}

/** Run an action that makes VirtueMart swap #cart-view over AJAX and wait for that swap (no navigation). */
async function waitForCartSwap(page, action) {
	const response = page.waitForResponse((r) => r.request().method() === 'POST' && r.url().includes('/index.php') && r.ok(), { timeout: 15000 });
	await action();
	await response;
	await page.waitForLoadState('networkidle');
}

async function markPage(page) {
	await page.evaluate(() => { window.__noReloadMarker = 'alive'; });
}
async function expectNoReload(page) {
	expect(await page.evaluate(() => window.__noReloadMarker), 'page must not have been reloaded (AJAX swap expected)').toBe('alive');
}

async function selectPoland(page) {
	const countrySelect = page.locator('#virtuemart_country_id_field');
	await expect(countrySelect).toHaveValue('');
	await expect(page.locator(`#shipment_id_${METHOD_ID}`)).toHaveCount(0);
	await markPage(page);
	await waitForCartSwap(page, () => countrySelect.selectOption(POLAND_COUNTRY_ID, { force: true }));
	await expectNoReload(page);
	await expect(page.locator('#virtuemart_country_id_field')).toHaveValue(POLAND_COUNTRY_ID);
	await expect(page.locator(`#shipment_id_${METHOD_ID}`)).toBeVisible();
}

/**
 * Make the parcel locker method appear. Normally through the guest country AJAX swap. Under a strict CSP
 * VirtueMart's own inline scripts (which register that AJAX listener) are blocked, so the setup script must
 * be run with country=none and the method is simply present on page load.
 */
async function revealMethod(page) {
	if (STRICT_CSP) {
		await expect(page.locator(`#shipment_id_${METHOD_ID}`)).toBeVisible();
	} else {
		await selectPoland(page);
	}
}

async function expectWidgetHasSize(page) {
	const geowidget = page.locator(`#parcellocker_map_${METHOD_ID} inpost-geowidget`);
	await expect(geowidget).toHaveCount(1);
	await expect.poll(async () => {
		const box = await geowidget.boundingBox();
		return box ? Math.min(box.width, box.height) : 0;
	}, { message: '<inpost-geowidget> must have non-zero width and height', timeout: 20000 }).toBeGreaterThan(0);
}

const POINT = {
	name: 'WAW01N',
	address_details: { city: 'Warszawa', street: 'Marszalkowska', building_number: '1' },
};

test.describe('Parcel locker VirtueMart cart (browser)', () => {
	test.describe('token mode', () => {
		test.skip(MODE !== 'token', 'needs VM_TEST_MODE=token (method with GeoWidget token)');

		test('1: method hidden without country, appears via AJAX after selecting Poland, map opens', async ({ page }) => {
			test.skip(STRICT_CSP, 'VirtueMart core AJAX is dead under strict CSP; see test 1s');
			await addProductToCart(page);
			await selectPoland(page);

			const mapBtn = page.locator(`#parcellocker_btn_${METHOD_ID}`);
			const mapContainer = page.locator(`#parcellocker_map_${METHOD_ID}`);
			await expect(mapBtn).toBeVisible();
			await expect(mapContainer).toBeHidden();
			await expect(mapBtn).toHaveAttribute('aria-expanded', 'false');

			await mapBtn.click();
			await expect(mapContainer).toBeVisible();
			await expect(mapBtn).toHaveAttribute('aria-expanded', 'true');
			await expectWidgetHasSize(page);
		});

		test('1s: (strict CSP) method present on load, map button opens the map, widget has size', async ({ page }) => {
			test.skip(!STRICT_CSP, 'strict-CSP variant of test 1');
			await addProductToCart(page);
			await revealMethod(page);
			const mapBtn = page.locator(`#parcellocker_btn_${METHOD_ID}`);
			const mapContainer = page.locator(`#parcellocker_map_${METHOD_ID}`);
			await expect(mapContainer).toBeHidden();
			await mapBtn.click();
			await expect(mapContainer).toBeVisible();
			await expect(mapBtn).toHaveAttribute('aria-expanded', 'true');
			await expectWidgetHasSize(page);
		});

		test('2: simulated point pick fills code, every badge, hides error, checks radio', async ({ page }) => {
			await addProductToCart(page);
			await revealMethod(page);

			await expect(page.locator(`#shipment_id_${METHOD_ID}`)).not.toBeChecked();
			await page.locator(`#parcellocker_btn_${METHOD_ID}`).click();
			await expect(page.locator(`#parcellocker_map_${METHOD_ID}`)).toBeVisible();

			await page.evaluate(([mid, point]) => {
				const cb = window['onParcelLockerSelected_' + mid];
				if (typeof cb !== 'function') {
					throw new Error('Missing callback onParcelLockerSelected_' + mid);
				}
				cb(point);
			}, [METHOD_ID, POINT]);

			await expect(page.locator(`#parcellocker_code_${METHOD_ID}`)).toHaveValue('WAW01N');
			await expect(page.locator(`#parcellocker_addr_${METHOD_ID}`)).toHaveValue('Warszawa, Marszalkowska 1');
			await expect(page.locator(`#parcellocker_info_${METHOD_ID}`)).toHaveText('WAW01N, Warszawa, Marszalkowska 1');
			await expect(page.locator(`#shipment_id_${METHOD_ID}`)).toBeChecked();
			// map closes after a pick
			await expect(page.locator(`#parcellocker_map_${METHOD_ID}`)).toBeHidden();

			const badges = page.locator('#cart-view .parcellocker_title');
			expect(await badges.count(), 'at least the info line and the label badge').toBeGreaterThanOrEqual(2);
			for (const badge of await badges.all()) {
				await expect(badge).toContainText('WAW01N');
			}
			await expect(page.locator(`label[for="shipment_id_${METHOD_ID}"] b.parcellocker_title`)).toContainText('WAW01N');

			const errors = page.locator('.parcellocker-error');
			for (const err of await errors.all()) {
				await expect(err).toBeHidden();
			}
		});

		test('3: keyboard Enter opens once, Escape closes and restores focus', async ({ page }) => {
			await addProductToCart(page);
			await revealMethod(page);

			const mapBtn = page.locator(`#parcellocker_btn_${METHOD_ID}`);
			const mapContainer = page.locator(`#parcellocker_map_${METHOD_ID}`);
			await page.evaluate((mid) => {
				window.__hiddenToggles = 0;
				new MutationObserver((list) => {
					window.__hiddenToggles += list.filter((m) => m.attributeName === 'hidden').length;
				}).observe(document.getElementById('parcellocker_map_' + mid), { attributes: true, attributeFilter: ['hidden'] });
			}, METHOD_ID);

			await mapBtn.focus();
			await expect(mapBtn).toBeFocused();
			await page.keyboard.press('Enter');
			await expect(mapContainer).toBeVisible();
			await expect(mapBtn).toHaveAttribute('aria-expanded', 'true');
			await page.waitForTimeout(500);
			await expect(mapContainer, 'must stay open (not open-then-close)').toBeVisible();
			await expect(mapBtn).toHaveAttribute('aria-expanded', 'true');
			expect(await page.evaluate(() => window.__hiddenToggles), 'container hidden attribute toggled exactly once').toBe(1);

			await page.keyboard.press('Escape');
			await expect(mapContainer).toBeHidden();
			await expect(mapBtn).toHaveAttribute('aria-expanded', 'false');
			await expect(mapBtn).toBeFocused();
		});

		test('5: method disappears and reappears after quantity AJAX swaps, map still opens', async ({ page }) => {
			test.skip(STRICT_CSP, 'needs VirtueMart AJAX, which a strict CSP blocks (VM inline scripts)');
			await addProductToCart(page);
			await selectPoland(page);
			await expect(page.locator(`#parcellocker_btn_${METHOD_ID}`)).toBeVisible();

			// The bs5 cart changes quantity with the +/- buttons, which update the input and fire VirtueMart's AJAX update.
			const clickQuantityButton = async (kind) => {
				await waitForCartSwap(page, () => page.locator(`#cart-view .vm-cart-item-quantity_${kind}`).first().click());
			};

			await clickQuantityButton('plus'); // nbproducts_stop=1 on the method -> not applicable
			await expectNoReload(page);
			await expect(page.locator('#cart-view .quantity-input').first()).toHaveValue('2');
			await expect(page.locator(`#shipment_id_${METHOD_ID}`), 'method must disappear above the product limit').toHaveCount(0);
			await expect(page.locator(`#parcellocker_btn_${METHOD_ID}`)).toHaveCount(0);

			await clickQuantityButton('minus');
			await expectNoReload(page);
			await expect(page.locator(`#shipment_id_${METHOD_ID}`), 'method must reappear').toBeVisible();

			const mapBtn = page.locator(`#parcellocker_btn_${METHOD_ID}`);
			await expect(mapBtn).toBeVisible();
			await mapBtn.click();
			await expect(page.locator(`#parcellocker_map_${METHOD_ID}`)).toBeVisible();
			await expect(mapBtn).toHaveAttribute('aria-expanded', 'true');
			await expectWidgetHasSize(page);
		});
	});

	test.describe('manual mode', () => {
		test.skip(MODE !== 'manual', 'needs VM_TEST_MODE=manual (method with empty inpost_token)');

		test('4: Enter in the manual input does not submit the form, checks radio, updates badge', async ({ page }) => {
			await addProductToCart(page);
			await revealMethod(page);

			const manualInput = page.locator(`#parcellocker_${METHOD_ID}[data-parcellocker-manual="1"]`);
			await expect(manualInput).toBeVisible();
			await expect(page.locator(`#shipment_id_${METHOD_ID}`)).not.toBeChecked();

			const urlBefore = page.url();
			const requests = [];
			page.on('request', (req) => {
				if (req.isNavigationRequest() || req.method() === 'POST') {
					requests.push(`${req.method()} ${req.url()}`);
				}
			});

			await manualInput.focus();
			await manualInput.fill('KRA01M');
			// the input listener may fire an AJAX update for the radio; let everything settle before the Enter press
			await page.waitForLoadState('networkidle');
			requests.length = 0;
			await manualInput.focus();
			await page.keyboard.press('Enter');
			await page.waitForTimeout(1500);

			expect(requests, 'Enter must not submit the form or navigate').toEqual([]);
			expect(page.url()).toBe(urlBefore);
			await expect(manualInput).toHaveValue('KRA01M');
			await expect(page.locator(`#shipment_id_${METHOD_ID}`)).toBeChecked();
			const badge = page.locator(`label[for="shipment_id_${METHOD_ID}"] b.parcellocker_title`);
			await expect(badge).toContainText('KRA01M');
		});
	});

	test.describe('strict CSP', () => {
		test.skip(!STRICT_CSP, 'needs VM_TEST_CSP=strict and a shop configured with setup-shop.php csp=strict');

		test('6: policy is enforced, nonce based and has no unsafe-inline in script-src', async ({ page }) => {
			const resPromise = page.waitForResponse((r) => r.request().resourceType() === 'document');
			await page.goto('/index.php?option=com_virtuemart&view=cart');
			const res = await resPromise;
			const csp = res.headers()['content-security-policy'];
			expect(csp, 'enforcing Content-Security-Policy header (not Report-Only)').toBeTruthy();
			const scriptSrc = csp.split(';').map((s) => s.trim()).find((s) => s.startsWith('script-src'));
			expect(scriptSrc, 'script-src directive').toBeTruthy();
			expect(scriptSrc).not.toContain("'unsafe-inline'");
			expect(scriptSrc).toMatch(/'nonce-[^']+'/);
			expect(res.headers()['content-security-policy-report-only']).toBeUndefined();
			// scenarios 1-5 (token) / 4 (manual) of this suite run under the same policy and fail on plugin violations
		});
	});
});
