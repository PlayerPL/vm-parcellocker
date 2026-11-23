/**
 * Front-end GeoWidget controller for Parcel Locker Shipping for VirtueMart (InPost).
 *
 * Uses a single delegated click listener and a single delegated keydown listener on document
 * so map controls and manual input survive VirtueMart AJAX #cart-view replacements and work
 * under strict Content-Security-Policy rules without inline event handlers.
 *
 * @package     Joomla.Plugin.VmShipment.Parcellocker
 * @license     GNU General Public License version 2; see LICENSE
 * SPDX-License-Identifier: GPL-2.0-only
 */

(function () {
	'use strict';

	if (window.ParcelLockerWidget && window.ParcelLockerWidget._initialized) {
		if (typeof window.ParcelLockerWidget.sync === 'function') {
			window.ParcelLockerWidget.sync();
		}
		return;
	}

	var loadedSdkBase = null;
	var activeMethodId = null;

	function formatPointAddress(point) {
		if (!point || !point.address_details) {
			return '';
		}
		var d = point.address_details;
		var streetLine = [d.street, d.building_number].filter(Boolean).join(' ');
		return [d.city, streetLine].filter(Boolean).join(', ');
	}

	function findWrapper(methodId) {
		return document.querySelector('.parcellocker-widget-wrapper[data-method-id="' + methodId + '"]');
	}

	function hideVmPreloader() {
		var preloaders = document.querySelectorAll('div.vm-preloader');
		for (var i = 0; i < preloaders.length; i++) {
			preloaders[i].classList.add('hidden');
		}
	}

	function checkMethodRadio(methodId) {
		var radio = document.getElementById('shipment_id_' + methodId);
		if (radio && !radio.checked) {
			radio.checked = true;
		}
	}

	function hideErrorBanners() {
		var root = document.getElementById('cart-view') || document;
		var errors = root.querySelectorAll('.parcellocker-error');
		for (var i = 0; i < errors.length; i++) {
			errors[i].hidden = true;
			errors[i].style.display = 'none';
		}
	}

	function updateCartBadges(methodId, code) {
		var wrapper = findWrapper(methodId);
		var prefix = (wrapper && wrapper.getAttribute('data-locker-prefix')) || 'Paczkomat';
		var badgeText = prefix + ' ' + code;
		var root = document.getElementById('cart-view') || document;

		var label = document.querySelector('label[for="shipment_id_' + methodId + '"]');
		if (label && !label.querySelector('b.parcellocker_title, [data-parcellocker-badge="1"]')) {
			var host = label.querySelector('.vmshipment') || label;
			var costSpan = host.querySelector('.vmshipment_cost');
			var badge = document.createElement('b');
			badge.className = 'parcellocker_title';
			badge.setAttribute('data-parcellocker-badge', '1');
			badge.textContent = badgeText;
			var space = document.createTextNode(' ');
			if (costSpan && costSpan.parentNode === host) {
				host.insertBefore(space, costSpan);
				host.insertBefore(badge, costSpan);
			} else {
				host.appendChild(space);
				host.appendChild(badge);
			}
		}

		var badges = root.querySelectorAll('b.parcellocker_title, [data-parcellocker-badge="1"]');
		for (var i = 0; i < badges.length; i++) {
			badges[i].textContent = badgeText;
		}
	}

	function syncSelectionUi(methodId, rawCode, rawAddr, updateAddressFields) {
		var code = String(rawCode || '').trim();
		var addrStr = String(rawAddr || '').trim();
		var wrapper = findWrapper(methodId);

		var codeInput = document.getElementById('parcellocker_code_' + methodId);
		if (codeInput) {
			codeInput.value = code;
		}

		var manualInput = document.getElementById('parcellocker_' + methodId);
		if (manualInput && manualInput !== document.activeElement) {
			manualInput.value = code;
		}

		if (updateAddressFields) {
			var addrInput = document.getElementById('parcellocker_addr_' + methodId);
			if (addrInput) {
				addrInput.value = addrStr;
			}

			var infoEl = document.getElementById('parcellocker_info_' + methodId);
			if (infoEl) {
				if (code !== '') {
					infoEl.textContent = code + (addrStr !== '' ? ', ' + addrStr : '');
				} else {
					infoEl.textContent = (wrapper && wrapper.getAttribute('data-no-selected')) || '';
				}
			}
		}

		if (code !== '') {
			checkMethodRadio(methodId);
			updateCartBadges(methodId, code);
			hideErrorBanners();
		}
	}

	function ensureCallback(methodId) {
		var cbName = 'onParcelLockerSelected_' + methodId;
		window[cbName] = function (point) {
			if (!point || !point.name) {
				return;
			}
			var code = String(point.name).trim();
			var addrStr = formatPointAddress(point);
			syncSelectionUi(methodId, code, addrStr, true);
			closeMap(methodId, true);
		};
	}

	function loadGeowidgetSdk(sdkBase) {
		if (!sdkBase) {
			return Promise.resolve();
		}

		if (loadedSdkBase && loadedSdkBase !== sdkBase) {
			console.warn(
				'[Parcel locker] InPost GeoWidget SDK is already loaded from ' +
				loadedSdkBase +
				'; browser CustomElementRegistry only allows one <inpost-geowidget> definition per page (requested: ' +
				sdkBase +
				').'
			);
		}

		var cssHref = sdkBase.replace(/\/+$/, '') + '/inpost-geowidget.css';
		var jsSrc = sdkBase.replace(/\/+$/, '') + '/inpost-geowidget.js';

		if (!document.querySelector('link[data-parcellocker-geowidget-css="1"], link[href="' + cssHref + '"]')) {
			var link = document.createElement('link');
			link.rel = 'stylesheet';
			link.href = cssHref;
			link.setAttribute('data-parcellocker-geowidget-css', '1');
			document.head.appendChild(link);
		}

		if (!loadedSdkBase) {
			loadedSdkBase = sdkBase;
		}

		if (window.customElements && window.customElements.get('inpost-geowidget')) {
			return Promise.resolve();
		}

		if (!document.querySelector('script[data-parcellocker-geowidget-js="1"], script[src="' + jsSrc + '"]')) {
			var script = document.createElement('script');
			script.src = jsSrc;
			script.defer = true;
			script.setAttribute('data-parcellocker-geowidget-js', '1');
			document.head.appendChild(script);
		}

		if (window.customElements && typeof window.customElements.whenDefined === 'function') {
			return window.customElements.whenDefined('inpost-geowidget');
		}

		return Promise.resolve();
	}

	function ensureGeowidgetElement(map, methodId) {
		if (map.getAttribute('data-parcellocker-ready') === '1' && map.querySelector('inpost-geowidget')) {
			return;
		}

		var existing = map.querySelector('inpost-geowidget');
		if (existing) {
			map.setAttribute('data-parcellocker-ready', '1');
			return;
		}

		var widget = document.createElement('inpost-geowidget');
		widget.setAttribute('onpoint', 'onParcelLockerSelected_' + methodId);
		widget.setAttribute('token', map.getAttribute('data-token') || '');
		widget.setAttribute('language', map.getAttribute('data-language') || 'pl');
		widget.setAttribute('config', map.getAttribute('data-config') || 'parcelCollect');
		map.appendChild(widget);
		map.setAttribute('data-parcellocker-ready', '1');
	}

	function openMap(methodId) {
		var map = document.getElementById('parcellocker_map_' + methodId);
		var btn = document.getElementById('parcellocker_btn_' + methodId);
		if (!map) {
			return;
		}

		// Unhide container FIRST so it has non-zero dimensions before GeoWidget initializes
		map.hidden = false;
		map.style.display = 'block';
		activeMethodId = String(methodId);

		ensureCallback(methodId);

		var sdkBase = map.getAttribute('data-sdk-base') || '';
		ensureGeowidgetElement(map, methodId);

		loadGeowidgetSdk(sdkBase).then(function () {
			ensureGeowidgetElement(map, methodId);
			window.dispatchEvent(new Event('resize'));
		});

		if (btn) {
			var closeText = btn.getAttribute('data-close-text');
			if (closeText) {
				btn.textContent = closeText;
			}
			btn.setAttribute('aria-expanded', 'true');
		}

		var closeBtn = map.querySelector('[data-parcellocker-action="close"]');
		if (closeBtn && typeof closeBtn.focus === 'function') {
			closeBtn.focus();
		}

		window.dispatchEvent(new Event('resize'));
	}

	function closeMap(methodId, restoreFocus) {
		var map = document.getElementById('parcellocker_map_' + methodId);
		var btn = document.getElementById('parcellocker_btn_' + methodId);
		if (map) {
			map.hidden = true;
			map.style.display = 'none';
		}

		if (activeMethodId === String(methodId)) {
			activeMethodId = null;
		}

		if (btn) {
			var openText = btn.getAttribute('data-open-text');
			if (openText) {
				btn.textContent = openText;
			}
			btn.setAttribute('aria-expanded', 'false');
			if (restoreFocus && typeof btn.focus === 'function') {
				btn.focus();
			}
		}
	}

	function toggleMap(methodId) {
		var map = document.getElementById('parcellocker_map_' + methodId);
		if (!map) {
			return;
		}
		var isOpen = !map.hidden && map.style.display !== 'none';
		if (isOpen) {
			closeMap(methodId, true);
		} else {
			openMap(methodId);
		}
	}

	function syncAllCallbacks() {
		var wrappers = document.querySelectorAll('.parcellocker-widget-wrapper[data-method-id]');
		for (var i = 0; i < wrappers.length; i++) {
			var mid = wrappers[i].getAttribute('data-method-id');
			if (mid) {
				ensureCallback(mid);
			}
		}
	}

	// Single delegated click listener on document for map toggle/close buttons
	document.addEventListener('click', function (evt) {
		var target = evt.target && typeof evt.target.closest === 'function'
			? evt.target.closest('[data-parcellocker-action]')
			: null;
		if (!target) {
			return;
		}

		evt.preventDefault();
		evt.stopPropagation();
		hideVmPreloader();
		setTimeout(hideVmPreloader, 0);

		var action = target.getAttribute('data-parcellocker-action');
		var methodId = target.getAttribute('data-method-id');
		if (!methodId) {
			var wrapper = target.closest('.parcellocker-widget-wrapper');
			methodId = wrapper ? wrapper.getAttribute('data-method-id') : null;
		}
		if (!methodId) {
			return;
		}

		if (action === 'toggle') {
			toggleMap(methodId);
		} else if (action === 'close') {
			closeMap(methodId, true);
		}
	});

	// Single delegated keydown listener on document for Escape (close map) and Enter in manual input (M5)
	document.addEventListener('keydown', function (evt) {
		if (evt.isComposing) {
			return;
		}

		var manualInput = evt.target && typeof evt.target.closest === 'function'
			? evt.target.closest('[data-parcellocker-manual="1"]')
			: null;

		if (manualInput && evt.key === 'Enter') {
			evt.preventDefault();
			var methodId = manualInput.getAttribute('data-method-id');
			if (!methodId) {
				var wrapper = manualInput.closest('.parcellocker-widget-wrapper');
				methodId = wrapper ? wrapper.getAttribute('data-method-id') : null;
			}
			var code = String(manualInput.value || '').trim();
			manualInput.value = code;
			if (methodId) {
				checkMethodRadio(methodId);
				if (code !== '') {
					syncSelectionUi(methodId, code, '', false);
				}
			}
			return;
		}

		if (evt.key === 'Escape' || evt.key === 'Esc') {
			if (activeMethodId) {
				evt.preventDefault();
				closeMap(activeMethodId, true);
				return;
			}
			var openMaps = document.querySelectorAll('.parcellocker-map-container:not([hidden])');
			for (var i = 0; i < openMaps.length; i++) {
				var mid = openMaps[i].getAttribute('data-method-id');
				if (mid) {
					evt.preventDefault();
					closeMap(mid, true);
					break;
				}
			}
		}
	});

	// Live input listener on manual locker input
	document.addEventListener('input', function (evt) {
		var manualInput = evt.target && typeof evt.target.closest === 'function'
			? evt.target.closest('[data-parcellocker-manual="1"]')
			: null;
		if (!manualInput) {
			return;
		}
		var methodId = manualInput.getAttribute('data-method-id');
		if (!methodId) {
			var wrapper = manualInput.closest('.parcellocker-widget-wrapper');
			methodId = wrapper ? wrapper.getAttribute('data-method-id') : null;
		}
		if (!methodId) {
			return;
		}
		var code = String(manualInput.value || '').trim();
		if (code !== '') {
			syncSelectionUi(methodId, code, '', false);
		}
	});

	window.addEventListener('inpost.geowidget.escape', function () {
		if (activeMethodId) {
			closeMap(activeMethodId, true);
		}
	});

	window.ParcelLockerWidget = {
		_initialized: true,
		openMap: openMap,
		closeMap: closeMap,
		toggleMap: toggleMap,
		sync: syncAllCallbacks
	};

	syncAllCallbacks();
})();
