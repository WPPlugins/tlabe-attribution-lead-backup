/**
 * Tlabe LeadVault First-Party Attribution Engine
 *
 * Captures first-touch and last-touch UTM parameters, ad click IDs
 * (gclid, fbclid, wbraid, gbraid, msclkid, ttclid), landing page URL,
 * and referrer into first-party cookies.
 *
 * IMPORTANT: Never appends UTMs to internal <a> links or CTAs, preventing
 * GA4 mid-session resets and broken attribution reports.
 */
(function (window, document) {
	'use strict';

	var config = window.tlabeLeadVaultConfig || {
		cookieDays: 90,
		cookiePrefix: 'tlv_'
	};

	var TRACKED_PARAMS = [
		'utm_source',
		'utm_medium',
		'utm_campaign',
		'utm_term',
		'utm_content',
		'gclid',
		'fbclid',
		'wbraid',
		'gbraid',
		'msclkid',
		'ttclid'
	];

	function sanitizeValue(val) {
		if (!val || typeof val !== 'string') {
			return '';
		}
		return val.trim().slice(0, 255);
	}

	function setCookie(name, value, days) {
		var expires = '';
		if (days && days > 0) {
			var date = new Date();
			date.setTime(date.getTime() + days * 24 * 60 * 60 * 1000);
			expires = '; expires=' + date.toUTCString();
		}
		var secure = window.location.protocol === 'https:' ? '; Secure' : '';
		document.cookie =
			encodeURIComponent(name) +
			'=' +
			encodeURIComponent(value) +
			expires +
			'; path=/; SameSite=Lax' +
			secure;
	}

	function getCookie(name) {
		var target = encodeURIComponent(name) + '=';
		var parts = document.cookie ? document.cookie.split('; ') : [];
		for (var i = 0; i < parts.length; i++) {
			if (parts[i].indexOf(target) === 0) {
				try {
					return decodeURIComponent(parts[i].slice(target.length));
				} catch (e) {
					return '';
				}
			}
		}
		return '';
	}

	function readJsonCookie(name) {
		var raw = getCookie(name);
		if (!raw) {
			return null;
		}
		try {
			var parsed = JSON.parse(raw);
			return parsed && typeof parsed === 'object' ? parsed : null;
		} catch (e) {
			return null;
		}
	}

	function getQueryParams() {
		var result = {};
		if (!window.location.search) {
			return result;
		}
		try {
			var params = new URLSearchParams(window.location.search);
			for (var i = 0; i < TRACKED_PARAMS.length; i++) {
				var key = TRACKED_PARAMS[i];
				var val = sanitizeValue(params.get(key));
				if (val) {
					result[key] = val;
				}
			}
		} catch (e) {
			// Fallback for older browsers.
		}
		return result;
	}

	function classifyChannel(touch) {
		if (touch.gclid || touch.wbraid || touch.gbraid || touch.msclkid) {
			return 'paid_search';
		}
		if (touch.fbclid || touch.ttclid) {
			return 'paid_social';
		}

		var medium = (touch.utm_medium || '').toLowerCase();
		if (['cpc', 'ppc', 'paidsearch', 'paid_search', 'sem'].indexOf(medium) !== -1) {
			return 'paid_search';
		}
		if (['paid_social', 'paidsocial', 'social-paid', 'fb', 'meta', 'tiktok'].indexOf(medium) !== -1) {
			return 'paid_social';
		}
		if (medium === 'organic') {
			return 'organic';
		}
		if (medium === 'referral') {
			return 'referral';
		}

		var ref = (touch.referrer || '').toLowerCase();
		if (ref) {
			var searchEngines = ['google.', 'bing.', 'duckduckgo.', 'yahoo.', 'ecosia.', 'baidu.', 'yandex.'];
			for (var i = 0; i < searchEngines.length; i++) {
				if (ref.indexOf(searchEngines[i]) !== -1) {
					return 'organic';
				}
			}
			return 'referral';
		}

		return 'direct';
	}

	function isExternalReferrer(ref) {
		if (!ref) {
			return false;
		}
		try {
			var refHost = new URL(ref).hostname.toLowerCase();
			var curHost = window.location.hostname.toLowerCase();
			return refHost !== curHost;
		} catch (e) {
			return false;
		}
	}

	function captureAttribution() {
		var days = parseInt(config.cookieDays, 10) || 90;
		var ftKey = config.cookiePrefix + 'first_touch';
		var ltKey = config.cookiePrefix + 'last_touch';

		var query = getQueryParams();
		var hasTrackingParams = Object.keys(query).length > 0;
		var externalRef = isExternalReferrer(document.referrer) ? sanitizeValue(document.referrer) : '';
		var landingUrl = sanitizeValue(window.location.href.split('#')[0]);

		var existingFirst = readJsonCookie(ftKey);
		var existingLast = readJsonCookie(ltKey);

		var currentTouch = {};
		for (var i = 0; i < TRACKED_PARAMS.length; i++) {
			var param = TRACKED_PARAMS[i];
			currentTouch[param] = query[param] || '';
		}
		currentTouch.landing_url = landingUrl;
		currentTouch.referrer = externalRef;
		currentTouch.channel = classifyChannel(currentTouch);
		currentTouch.captured_at = new Date().toISOString();

		if (!existingFirst) {
			setCookie(ftKey, JSON.stringify(currentTouch), days);
			existingFirst = currentTouch;
		}

		if (hasTrackingParams || !existingLast || externalRef) {
			setCookie(ltKey, JSON.stringify(currentTouch), days);
			existingLast = currentTouch;
		}

		return {
			first_touch: existingFirst,
			last_touch: existingLast
		};
	}

	function populateFormHiddenFields(attribution) {
		var lt = attribution.last_touch || {};
		var ft = attribution.first_touch || {};

		var fieldMap = {
			tlv_utm_source: lt.utm_source || ft.utm_source || '',
			tlv_utm_medium: lt.utm_medium || ft.utm_medium || '',
			tlv_utm_campaign: lt.utm_campaign || ft.utm_campaign || '',
			tlv_utm_term: lt.utm_term || ft.utm_term || '',
			tlv_utm_content: lt.utm_content || ft.utm_content || '',
			tlv_gclid: lt.gclid || ft.gclid || '',
			tlv_fbclid: lt.fbclid || ft.fbclid || '',
			tlv_wbraid: lt.wbraid || ft.wbraid || '',
			tlv_gbraid: lt.gbraid || ft.gbraid || '',
			tlv_msclkid: lt.msclkid || ft.msclkid || '',
			tlv_ttclid: lt.ttclid || ft.ttclid || '',
			tlv_channel: lt.channel || ft.channel || 'direct',
			tlv_landing_url: ft.landing_url || lt.landing_url || '',
			tlv_referrer: ft.referrer || lt.referrer || '',
			tlv_first_touch_source: ft.utm_source || '',
			tlv_first_touch_campaign: ft.utm_campaign || ''
		};

		var forms = document.querySelectorAll('form');
		for (var f = 0; f < forms.length; f++) {
			var form = forms[f];
			if (
				form.getAttribute('role') === 'search' ||
				form.classList.contains('search-form') ||
				form.id === 'loginform'
			) {
				continue;
			}

			var keys = Object.keys(fieldMap);
			for (var k = 0; k < keys.length; k++) {
				var fieldName = keys[k];
				var value = fieldMap[fieldName];

				var shortName = fieldName.replace(/^tlv_/, '');
				var selectors = [
					'input[name="' + fieldName + '"]',
					'input[name="' + shortName + '"]',
					'input[name="form_fields[' + shortName + ']"]',
					'input[name="form_fields[' + fieldName + ']"]'
				];

				var matched = form.querySelectorAll(selectors.join(','));
				if (matched.length > 0) {
					for (var m = 0; m < matched.length; m++) {
						matched[m].value = value;
					}
				} else {
					var hidden = document.createElement('input');
					hidden.type = 'hidden';
					hidden.name = fieldName;
					hidden.value = value;
					hidden.setAttribute('data-tlabe-leadvault-auto', '1');
					form.appendChild(hidden);
				}
			}
		}
	}

	function nodeHasForm(node) {
		if (!node || node.nodeType !== 1) {
			return false;
		}
		if (node.getAttribute('data-tlabe-leadvault-auto') === '1') {
			return false;
		}
		if (node.tagName === 'FORM') {
			return true;
		}
		return typeof node.querySelector === 'function' && Boolean(node.querySelector('form'));
	}

	function init() {
		var attribution = captureAttribution();
		populateFormHiddenFields(attribution);

		if (typeof MutationObserver === 'function' && document.body) {
			var debounceTimer = null;
			var observer = new MutationObserver(function (mutations) {
				var foundForm = false;
				for (var i = 0; i < mutations.length; i++) {
					var added = mutations[i].addedNodes;
					if (!added || added.length === 0) {
						continue;
					}
					for (var j = 0; j < added.length; j++) {
						if (nodeHasForm(added[j])) {
							foundForm = true;
							break;
						}
					}
					if (foundForm) {
						break;
					}
				}
				if (!foundForm) {
					return;
				}
				if (debounceTimer) {
					window.clearTimeout(debounceTimer);
				}
				debounceTimer = window.setTimeout(function () {
					debounceTimer = null;
					populateFormHiddenFields(attribution);
				}, 150);
			});
			observer.observe(document.body, { childList: true, subtree: true });
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})(window, document);
