/**
 * Pro WP Farms — pure vanilla JS (no jQuery).
 * Consumes pwfFrontend.catalog (CSF JSON) + markup data-price attributes.
 * Exclusive-none checkboxes + live price summary + required-group validation.
 * Does NOT focus or scroll on load — only after failed submit validation.
 */
(function () {
	'use strict';

	function cfg() {
		return window.pwfFrontend || {};
	}

	function catalog() {
		var conf = cfg();
		return conf.catalog && typeof conf.catalog === 'object' ? conf.catalog : { fields: {}, choices: {} };
	}

	function toNumber(value) {
		var n = parseFloat(String(value == null ? '0' : value).replace(/,/g, ''));
		return isFinite(n) ? n : 0;
	}

	function formatMoney(amount) {
		var conf = cfg();
		var decimals = typeof conf.decimals === 'number' ? conf.decimals : 2;
		var currency = conf.currency || '';
		var fixed = toNumber(amount).toFixed(decimals);
		return currency ? fixed + ' ' + currency : fixed;
	}

	/**
	 * Price for a choice: catalog.choices, then fields[field].choices_map (CSF).
	 */
	function choicePriceFromCatalog(fieldKey, choiceKey) {
		if (!fieldKey || !choiceKey) {
			return 0;
		}
		var cat = catalog();
		var maps = [];
		if (cat.choices && cat.choices[fieldKey] && typeof cat.choices[fieldKey] === 'object') {
			maps.push(cat.choices[fieldKey]);
		}
		if (
			cat.fields &&
			cat.fields[fieldKey] &&
			cat.fields[fieldKey].choices_map &&
			typeof cat.fields[fieldKey].choices_map === 'object'
		) {
			maps.push(cat.fields[fieldKey].choices_map);
		}
		var m;
		for (m = 0; m < maps.length; m += 1) {
			var def = maps[m][choiceKey];
			if (!def) {
				continue;
			}
			if (typeof def === 'object' && def.price != null && String(def.price) !== '') {
				var p = toNumber(def.price);
				if (p > 0 || (def.price !== '' && isFinite(parseFloat(def.price)))) {
					return p;
				}
			}
		}
		return 0;
	}

	function choiceLabelFromCatalog(fieldKey, choiceKey) {
		if (!fieldKey || !choiceKey) {
			return choiceKey;
		}
		var cat = catalog();
		var maps = [];
		if (cat.choices && cat.choices[fieldKey]) {
			maps.push(cat.choices[fieldKey]);
		}
		if (cat.fields && cat.fields[fieldKey] && cat.fields[fieldKey].choices_map) {
			maps.push(cat.fields[fieldKey].choices_map);
		}
		var m;
		for (m = 0; m < maps.length; m += 1) {
			var def = maps[m][choiceKey];
			if (!def) {
				continue;
			}
			if (typeof def === 'object' && def.label) {
				return String(def.label);
			}
			if (typeof def === 'string') {
				return def;
			}
		}
		return choiceKey;
	}

	function exclusiveNone(group) {
		var noneKey = group.getAttribute('data-exclusive-none');
		if (!noneKey) {
			return;
		}

		group.addEventListener('change', function (event) {
			var target = event.target;
			if (!target || target.type !== 'checkbox') {
				return;
			}

			var boxes = group.querySelectorAll('input[type="checkbox"]');
			var i;

			if (target.value === noneKey && target.checked) {
				for (i = 0; i < boxes.length; i += 1) {
					if (boxes[i] !== target) {
						boxes[i].checked = false;
					}
				}
				return;
			}

			if (target.value !== noneKey && target.checked) {
				for (i = 0; i < boxes.length; i += 1) {
					if (boxes[i].value === noneKey) {
						boxes[i].checked = false;
					}
				}
			}
		});
	}

	function closestField(el) {
		var node = el;
		while (node && node !== document) {
			if (node.classList && node.classList.contains('pwf-field')) {
				return node;
			}
			node = node.parentNode;
		}
		return null;
	}

	function setInvalid(fieldEl, isInvalid) {
		if (!fieldEl || !fieldEl.classList) {
			return;
		}
		fieldEl.classList.toggle('is-invalid', !!isInvalid);
		fieldEl.setAttribute('aria-invalid', isInvalid ? 'true' : 'false');
		if (isInvalid) {
			fieldEl.setAttribute('aria-describedby', 'pwf-validation-errors');
		} else {
			fieldEl.removeAttribute('aria-describedby');
		}
	}

	function fieldLabelText(field) {
		if (!field) {
			return '';
		}
		var lab = field.querySelector('.pwf-field__label');
		if (!lab) {
			return field.getAttribute('data-field') || '';
		}
		return lab.textContent.replace(/\s*\*\s*$/, '').replace(/\s+/g, ' ').trim();
	}

	function formatFieldRequired(label) {
		var tpl =
			(cfg().i18n && cfg().i18n.fieldRequired) || 'الحقل مطلوب: %s';
		return String(tpl).replace('%s', label || '');
	}

	function getAlertEl(root) {
		if (!root) {
			return null;
		}
		return (
			root.querySelector('[data-pwf-alert]') ||
			root.querySelector('.pwf-alert')
		);
	}

	function showValidationAlert(root, messages) {
		var alertEl = getAlertEl(root);
		var list = messages && messages.length ? messages : [];
		var fallback =
			(cfg().i18n && cfg().i18n.required) ||
			'يرجى إكمال الحقول المطلوبة قبل الإضافة للسلة.';
		var text = list.length ? list.join(' — ') : fallback;

		if (alertEl) {
			alertEl.hidden = false;
			alertEl.textContent = text;
			alertEl.classList.add('is-visible');
		}

		if (root && typeof root.scrollIntoView === 'function') {
			root.scrollIntoView({ behavior: 'smooth', block: 'center' });
		}
	}

	function hideValidationAlert(root) {
		var alertEl = getAlertEl(root);
		if (!alertEl) {
			return;
		}
		alertEl.hidden = true;
		alertEl.textContent = '';
		alertEl.classList.remove('is-visible');
	}

	function isFieldFilled(field) {
		if (!field) {
			return true;
		}

		var select = field.querySelector('select.pwf-field__input');
		if (select) {
			return !!(select.value && String(select.value).trim() !== '');
		}

		var radios = field.querySelectorAll('.pwf-radios input[type="radio"]');
		if (radios.length) {
			var r;
			for (r = 0; r < radios.length; r += 1) {
				if (radios[r].checked) {
					return true;
				}
			}
			return false;
		}

		var checkGroup = field.querySelector(
			'.pwf-checkboxes[data-required="1"], .pwf-checkboxes'
		);
		if (checkGroup && field.getAttribute('data-required') === '1') {
			return !!checkGroup.querySelector('input[type="checkbox"]:checked');
		}
		if (field.querySelector('.pwf-checkboxes[data-required="1"]')) {
			var cg = field.querySelector('.pwf-checkboxes[data-required="1"]');
			return !!cg.querySelector('input[type="checkbox"]:checked');
		}

		var textLike = field.querySelector(
			'input.pwf-field__input[type="text"], input.pwf-field__input[type="number"], input.pwf-field__input[type="date"], input.pwf-field__input--date, textarea.pwf-field__input'
		);
		if (textLike) {
			return !!(textLike.value && String(textLike.value).trim() !== '');
		}

		var requiredInput = field.querySelector(
			'input[required], select[required], textarea[required]'
		);
		if (requiredInput) {
			var type = (requiredInput.type || '').toLowerCase();
			if (type === 'radio' || type === 'checkbox') {
				var name = requiredInput.name;
				if (!name) {
					return requiredInput.checked;
				}
				var group = field.querySelectorAll(
					'input[name="' + name.replace(/"/g, '\\"') + '"]'
				);
				var g;
				for (g = 0; g < group.length; g += 1) {
					if (group[g].checked) {
						return true;
					}
				}
				return false;
			}
			return !!(requiredInput.value && String(requiredInput.value).trim() !== '');
		}

		return true;
	}

	/**
	 * Client-side required validation for all PWF field types.
	 * Blocks FunnelKit / WC AJAX before the request leaves the page.
	 *
	 * @return {{ok:boolean,messages:string[],firstBad:Element|null}}
	 */
	function validateOptions(root) {
		var result = { ok: true, messages: [], firstBad: null };
		if (!root) {
			return result;
		}

		var fields = root.querySelectorAll('.pwf-field');
		var i;
		for (i = 0; i < fields.length; i += 1) {
			var field = fields[i];
			var required =
				field.getAttribute('data-required') === '1' ||
				!!field.querySelector(
					'[required], .pwf-checkboxes[data-required="1"]'
				);
			if (field.classList.contains('is-hidden') || field.getAttribute('aria-hidden') === 'true') {
				setInvalid(field, false);
				continue;
			}
			if (!required) {
				setInvalid(field, false);
				continue;
			}
			var filled = isFieldFilled(field);
			setInvalid(field, !filled);
			if (!filled) {
				result.ok = false;
				result.messages.push(formatFieldRequired(fieldLabelText(field)));
				if (!result.firstBad) {
					result.firstBad = field;
				}
			}
		}

		return result;
	}

	/**
	 * Validate CSF required fields + HTML5 constraints; show on-page alert.
	 * Returns true when add-to-cart may proceed.
	 */
	function ensureValidBeforeCart(root) {
		relocateNearAddToCart();
		var options =
			root ||
			document.querySelector('form.cart .pwf-options') ||
			document.querySelector('form.variations_form .pwf-options') ||
			document.querySelector('.et_pb_wc_add_to_cart .pwf-options') ||
			document.querySelector('.pwf-options');
		if (!options) {
			return true;
		}

		var check = validateOptions(options);
		var shipNote = options.querySelector('.pwf-ship-note:not([hidden])');
		if (shipNote && shipNote.textContent) {
			check.ok = false;
			check.messages.push(shipNote.textContent);
			if (!check.firstBad) {
				check.firstBad = closestField(shipNote);
			}
		}
		var form = options.closest('form');
		var html5Ok = true;
		if (form && typeof form.checkValidity === 'function') {
			html5Ok = form.checkValidity();
			if (!html5Ok) {
				var invalidNative = form.querySelector(':invalid');
				var badField = invalidNative ? closestField(invalidNative) : null;
				if (badField) {
					setInvalid(badField, true);
					if (!check.firstBad) {
						check.firstBad = badField;
					}
					check.ok = false;
					var label = fieldLabelText(badField);
					if (label) {
						check.messages.push(formatFieldRequired(label));
					}
				}
			}
		}

		if (check.ok && html5Ok) {
			hideValidationAlert(options);
			return true;
		}

		showValidationAlert(options, check.messages);
		if (check.firstBad && typeof check.firstBad.scrollIntoView === 'function') {
			check.firstBad.scrollIntoView({ behavior: 'smooth', block: 'center' });
		}
		return false;
	}

	function clearInvalidOnChange(root) {
		function clearFromEvent(event) {
			var target = event.target;
			if (!target) {
				return;
			}
			var field = closestField(target);
			if (field) {
				field.classList.remove('is-invalid');
			}
			var options =
				root.classList && root.classList.contains('pwf-options')
					? root
					: root.closest
						? root.closest('.pwf-options')
						: null;
			if (options && !options.querySelector('.pwf-field.is-invalid')) {
				hideValidationAlert(options);
			}
		}
		root.addEventListener('change', clearFromEvent);
		root.addEventListener('input', clearFromEvent);
	}

	function isShippingCityField(field) {
		if (!field) {
			return false;
		}
		if (field.getAttribute('data-shipping-city') === '1') {
			return true;
		}
		var fieldKey = field.getAttribute('data-field') || '';
		var cat = catalog();
		if (fieldKey && cat.fields && cat.fields[fieldKey] && cat.fields[fieldKey].is_shipping) {
			return true;
		}
		return false;
	}

	function isDeliveryRowField(field) {
		if (!field) {
			return false;
		}
		if (field.getAttribute('data-delivery-city') === '1' || field.getAttribute('data-shipping-city') === '1') {
			return true;
		}
		var fieldKey = field.getAttribute('data-field') || '';
		return fieldKey === 'delivery_city' || fieldKey === 'shipping_city';
	}

	function omitCityFromExtras(field, root) {
		if (isShippingCityField(field)) {
			return true;
		}
		return !!(root.querySelector('[data-pwf-summary="ship"]') && isDeliveryRowField(field));
	}

	function deliveryCityField(root) {
		return root.querySelector('[data-delivery-city="1"], [data-shipping-city="1"], [data-field="delivery_city"], [data-field="shipping_city"]');
	}

	function fieldOpen(el) {
		var field = closestField(el);
		return !field || !field.classList.contains('is-hidden');
	}

	function priceFromEl(el, choiceKey) {
		if (!el) {
			return 0;
		}
		var field = closestField(el);
		var fieldKey = field ? field.getAttribute('data-field') : '';
		if (el.hasAttribute('data-price')) {
			var attrPrice = toNumber(el.getAttribute('data-price'));
			if (attrPrice > 0) {
				return attrPrice;
			}
			// data-price="0" or empty — still try catalog (CSF may have price).
		}
		return fieldKey ? choicePriceFromCatalog(fieldKey, choiceKey) : 0;
	}

	function selectedOptionPrice(selectEl) {
		if (!selectEl || !selectEl.options || selectEl.selectedIndex < 0) {
			return 0;
		}
		var opt = selectEl.options[selectEl.selectedIndex];
		if (!opt || !opt.value) {
			return 0;
		}
		return priceFromEl(opt, opt.value);
	}

	function selectedRadioPrice(root) {
		var checked = root.querySelectorAll('.pwf-radios input[type="radio"]:checked');
		var total = 0;
		var i;
		for (i = 0; i < checked.length; i += 1) {
			if (!fieldOpen(checked[i]) || omitCityFromExtras(closestField(checked[i]), root)) {
				continue;
			}
			total += priceFromEl(checked[i], checked[i].value);
		}
		return total;
	}

	function sumCheckedPrices(root, selector) {
		var nodes = root.querySelectorAll(selector);
		var total = 0;
		var i;
		for (i = 0; i < nodes.length; i += 1) {
			if (!nodes[i].checked || !fieldOpen(nodes[i])) {
				continue;
			}
			total += priceFromEl(nodes[i], nodes[i].value);
		}
		return total;
	}

	function collectExtra(root) {
		var extra = 0;
		var selects = root.querySelectorAll('select.pwf-field__input');
		var s;
		for (s = 0; s < selects.length; s += 1) {
			if (!fieldOpen(selects[s]) || omitCityFromExtras(closestField(selects[s]), root)) {
				continue;
			}
			extra += selectedOptionPrice(selects[s]);
		}
		extra += selectedRadioPrice(root);
		extra += sumCheckedPrices(root, '.pwf-paid-addons input[type="checkbox"]');
		extra += sumCheckedPrices(root, '.pwf-checkboxes input[type="checkbox"]');
		return extra;
	}

	function collectPricedLines(root) {
		var lines = [];
		var selects = root.querySelectorAll('select.pwf-field__input');
		var s;
		for (s = 0; s < selects.length; s += 1) {
			var sel = selects[s];
			if (!fieldOpen(sel)) {
				continue;
			}
			var opt = sel.options && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
			if (!opt || !opt.value) {
				continue;
			}
			var field = closestField(sel);
			if (omitCityFromExtras(field, root)) {
				continue;
			}
			var price = priceFromEl(opt, opt.value);
			if (price <= 0) {
				continue;
			}
			var fieldKey = field ? field.getAttribute('data-field') : '';
			var fieldLabel = '';
			if (field) {
				var lab = field.querySelector('.pwf-field__label');
				fieldLabel = lab ? lab.textContent.replace(/\s*\*\s*$/, '').trim() : '';
			}
			var choiceLabel = choiceLabelFromCatalog(fieldKey, opt.value);
			lines.push({
				label: fieldLabel ? fieldLabel + ': ' + choiceLabel : choiceLabel,
				price: price
			});
		}

		var radios = root.querySelectorAll('.pwf-radios input[type="radio"]:checked');
		var r;
		for (r = 0; r < radios.length; r += 1) {
			var radio = radios[r];
			if (omitCityFromExtras(closestField(radio), root)) {
				continue;
			}
			var rp = priceFromEl(radio, radio.value);
			if (rp <= 0) {
				continue;
			}
			var rf = closestField(radio);
			var rk = rf ? rf.getAttribute('data-field') : '';
			var rl = '';
			if (rf) {
				var rlab = rf.querySelector('.pwf-field__label');
				rl = rlab ? rlab.textContent.replace(/\s*\*\s*$/, '').trim() : '';
			}
			var rcl = choiceLabelFromCatalog(rk, radio.value);
			lines.push({ label: rl ? rl + ': ' + rcl : rcl, price: rp });
		}

		var checks = root.querySelectorAll(
			'.pwf-paid-addons input[type="checkbox"]:checked, .pwf-checkboxes input[type="checkbox"]:checked'
		);
		var c;
		for (c = 0; c < checks.length; c += 1) {
			var box = checks[c];
			var bp = priceFromEl(box, box.value);
			if (bp <= 0) {
				continue;
			}
			var bf = closestField(box);
			var bk = bf ? bf.getAttribute('data-field') : '';
			var bl = '';
			if (bf) {
				var blab = bf.querySelector('.pwf-field__label');
				bl = blab ? blab.textContent.replace(/\s*\*\s*$/, '').trim() : '';
			}
			var bcl = choiceLabelFromCatalog(bk, box.value);
			lines.push({ label: bl ? bl + ': ' + bcl : bcl, price: bp });
		}

		return lines;
	}

	/**
	 * Delivery fee preview for a city choice, from the server-side map.
	 *
	 * pwfFrontend.cityFees is keyed by "<field key>|<choice key>" and holds one
	 * amount per state slot (default / live / slaughtered). A missing slot means
	 * the state is not offered for that city, so no fee is invented.
	 *
	 * @param {Element} cityField Delivery-city field element.
	 * @param {string}  choiceKey Selected choice key.
	 * @param {string}  state     live|slaughtered|''.
	 * @return {number|null} Amount or null when the city has no fee.
	 */
	function cityFeeFor(cityField, choiceKey, state) {
		var conf = cfg();
		var map = conf.cityFees;
		if (!map || typeof map !== 'object' || !choiceKey) {
			return null;
		}
		var fieldKey = cityField ? cityField.getAttribute('data-field') || '' : '';
		var row = map[fieldKey + '|' + choiceKey];
		if (!row || typeof row !== 'object') {
			return null;
		}
		var slot = state === 'live' ? 'live' : (state === 'slaughtered' ? 'slaughtered' : 'default');
		if (!Object.prototype.hasOwnProperty.call(row, slot)) {
			return null;
		}
		var amount = toNumber(row[slot]);
		return amount > 0 ? amount : null;
	}

	/**
	 * Quantity from the add-to-cart form that owns these options (min 1).
	 *
	 * @param {Element} root Options root.
	 * @return {number}
	 */
	function cartQtyInput(root) {
		var form = (root && root.closest && root.closest('form.cart')) || document.querySelector('form.cart');
		return form ? form.querySelector('input.qty, input[name="quantity"]') : null;
	}

	function cartQty(root) {
		var input = cartQtyInput(root);
		var n = input ? parseFloat(input.value) : 1;
		return isNaN(n) || n < 1 ? 1 : n;
	}

	function updateSummary(root) {
		var summary = root.querySelector('.pwf-summary');
		if (!summary) {
			return;
		}

		var base = toNumber(cfg().basePrice);
		var extra = collectExtra(root);
		var ship = deliverySummary(root);
		/* 1.5.96.3 (t465): the cart bakes extras into the unit price, so the line is (base + extras) × qty; delivery is one order fee. */
		var qty = cartQty(root);
		var total = (base + extra) * qty;
		if (ship.include && ship.kind === 'amount') {
			total += ship.amount;
		}
		var lines = collectPricedLines(root);

		var extraEl = summary.querySelector('[data-pwf-summary="extra"]');
		var extraRow = summary.querySelector('[data-pwf-summary-row="extra"]');
		var baseEl = summary.querySelector('[data-pwf-summary="base"]');
		var totalEl = summary.querySelector('[data-pwf-summary="total"]');
		var linesEl = summary.querySelector('[data-pwf-summary="lines"]');
		var shipEl = summary.querySelector('[data-pwf-summary="ship"]');

		if (shipEl) {
			shipEl.classList.toggle('pwf-summary__value--text', ship.kind !== 'amount');
			if (ship.kind === 'amount') {
				shipEl.textContent = formatMoney(ship.amount);
			} else {
				shipEl.textContent = ship.text;
			}
		}
		syncSticky(root, total);
		var dockPrice = document.querySelector('.pwf-dock .pwf-dock-price');
		if (dockPrice) {
			dockPrice.textContent = formatMoney(total);
		}
		syncWhatsapp(root, ship);
		var times = qty > 1 ? ' × ' + qty : '';
		if (extraEl) {
			extraEl.textContent = formatMoney(extra) + times;
		}
		if (extraRow) {
			// The extra-cost row only exists while a paid option adds to the price.
			extraRow.hidden = !(extra > 0);
		}
		if (baseEl) {
			baseEl.textContent = formatMoney(base) + times;
		}
		if (totalEl) {
			totalEl.textContent = formatMoney(total);
		}
		if (linesEl) {
			linesEl.textContent = '';
			if (lines.length) {
				linesEl.hidden = false;
				var li;
				for (li = 0; li < lines.length; li += 1) {
					var item = document.createElement('li');
					item.className = 'pwf-summary__line';
					item.textContent = lines[li].label + ' — ' + formatMoney(lines[li].price);
					linesEl.appendChild(item);
				}
			} else {
				linesEl.hidden = true;
			}
		}

	}

	function deliverySummary(root) {
		var row = root.querySelector('[data-pwf-ship-hint]');
		var hint = row ? row.getAttribute('data-pwf-ship-hint') || '' : '';
		var missing = row ? row.getAttribute('data-pwf-ship-unpriced') || '' : '';
		var include = row ? row.getAttribute('data-pwf-ship-in-total') !== '0' : false;
		var city = deliveryCityField(root);
		if (!row || !city || city.classList.contains('is-hidden')) {
			return { kind: 'hint', text: hint, amount: 0, include: false };
		}
		var selected = city.querySelector('option:checked, input[type="radio"]:checked');
		if (!selected || !selected.value) {
			return { kind: 'hint', text: hint, amount: 0, include: include };
		}
		var state = currentShipState(root);
		var column = state === 'live' ? 'data-price-live' : (state === 'slaughtered' ? 'data-price-slaughtered' : '');
		var raw = '';
		if (column && selected.hasAttribute(column)) {
			raw = selected.getAttribute(column);
		} else if (selected.hasAttribute('data-price-legacy')) {
			raw = selected.getAttribute('data-price-legacy');
		} else if (selected.hasAttribute('data-price')) {
			raw = selected.getAttribute('data-price');
		}
		raw = raw === null ? '' : String(raw).trim();
		if (raw !== '' && isFinite(Number(raw)) && Number(raw) > 0) {
			return { kind: 'amount', text: '', amount: Number(raw), include: include };
		}

		// No saved PWF fee for this city/state: use the server preview, which is
		// the PWF city fee when set, otherwise the matching WooCommerce zone
		// flat-rate cost. A city without any fee keeps the fallback text.
		var preview = cityFeeFor(city, selected.value, state);
		if (preview !== null) {
			return { kind: 'amount', text: '', amount: preview, include: include };
		}

		return { kind: 'unpriced', text: missing, amount: 0, include: include };
	}

	function bindSummary(root) {
		if (!root.querySelector('.pwf-summary')) {
			return;
		}

		root.addEventListener('change', function (event) {
			var field = closestField(event.target);
			applyDepends(root, field ? field.getAttribute('data-field') : '');
			syncShippingPrices(root);
			updateSummary(root);
		});
		root.addEventListener('input', function () {
			updateSummary(root);
		});
		/* The qty box sits outside the options card; listen on the document so re-rendered inputs still count. */
		var onQty = function (event) {
			var el = event.target;
			if (el && el.matches && el.matches('input.qty, input[name="quantity"]') && !root.contains(el)) {
				updateSummary(root);
			}
		};
		document.addEventListener('input', onQty);
		document.addEventListener('change', onQty);
		updateSummary(root);
	}

	function selectedKeys(field) {
		var keys = [];
		if (!field) {
			return keys;
		}
		var select = field.querySelector('select');
		if (select && select.value) {
			keys.push(select.value);
		}
		var inputs = field.querySelectorAll('input[type="radio"]:checked, input[type="checkbox"]:checked');
		var i;
		for (i = 0; i < inputs.length; i += 1) {
			if (inputs[i].value) {
				keys.push(inputs[i].value);
			}
		}
		var text = field.querySelector('input[type="text"], input[type="number"], textarea');
		if (text && text.value && keys.length === 0) {
			keys.push(text.value);
		}
		return keys;
	}

	function clearFieldValue(input) {
		if (!input) {
			return;
		}
		if (input.type === 'checkbox' || input.type === 'radio') {
			input.checked = false;
			return;
		}
		if (input.tagName === 'SELECT') {
			input.selectedIndex = 0;
			return;
		}
		input.value = '';
	}

	function setFieldOpen(field, open, moveFocus) {
		var inputs = field.querySelectorAll('input, select, textarea');
		var i;
		field.classList.toggle('is-hidden', !open);
		if (open) {
			field.hidden = false;
			field.removeAttribute('hidden');
			field.removeAttribute('aria-hidden');
			field.inert = false;
		} else {
			field.hidden = true;
			field.setAttribute('hidden', '');
			field.setAttribute('aria-hidden', 'true');
			field.inert = true;
		}
		for (i = 0; i < inputs.length; i += 1) {
			if (!open) {
				clearFieldValue(inputs[i]);
			}
			inputs[i].disabled = !open;
		}
		if (open) {
			restoreSelectChoices(field.closest('.pwf-options') || field);
		}
		if (open && moveFocus) {
			var focusable = field.querySelector('input:not([disabled]), select:not([disabled]), textarea:not([disabled])');
			if (focusable && typeof focusable.focus === 'function') {
				focusable.focus({ preventScroll: false });
			}
		}
	}

	
	/**
	 * Per-choice visibility (data-show-if on labels). Rule ops: in (is any of,
	 * default), not_in (is none of), set (field has a value), empty (no value).
	 * Hides non-matching choices,
	 * clears invalid selections, marks single-visible groups, refreshes price.
	 *
	 * @param {Element} root Options root.
	 * @return {boolean} True when a selected choice was cleared.
	 */
	function applyChoiceShowIf(root) {
		if (!root) {
			return false;
		}
		var cleared = false;
		var labels = root.querySelectorAll('.pwf-radio[data-show-if], .pwf-check[data-show-if]');
		var i;
		for (i = 0; i < labels.length; i += 1) {
			var label = labels[i];
			var raw = label.getAttribute('data-show-if') || '';
			var rules;
			try {
				rules = JSON.parse(raw);
			} catch (err) {
				rules = null;
			}
			var show = true;
			if (rules && rules.length) {
				var r;
				for (r = 0; r < rules.length; r += 1) {
					var rule = rules[r] || {};
					var fieldKey = rule.field || '';
					var values = rule.values || [];
					var op = rule.op || 'in';
					if (!fieldKey) {
						continue;
					}
					if ((op === 'in' || op === 'not_in') && !values.length) {
						continue;
					}
					var field = root.querySelector('.pwf-field[data-field="' + fieldKey + '"]');
					var selected = [];
					if (field) {
						var inputs = field.querySelectorAll('input:checked, select');
						var j;
						for (j = 0; j < inputs.length; j += 1) {
							var el = inputs[j];
							if (el.tagName === 'SELECT') {
								if (el.value) {
									selected.push(String(el.value));
								}
							} else if (el.value) {
								selected.push(String(el.value));
							}
						}
					}
					var match = false;
					if (op === 'set') {
						match = selected.length > 0;
					} else if (op === 'empty') {
						match = selected.length === 0;
					} else {
						var hit = false;
						var v;
						for (v = 0; v < values.length; v += 1) {
							if (selected.indexOf(String(values[v])) !== -1) {
								hit = true;
								break;
							}
						}
						match = op === 'not_in' ? !hit : hit;
					}
					if (!match) {
						show = false;
						break;
					}
				}
			}
			label.classList.toggle('is-choice-hidden', !show);
			label.hidden = !show;
			label.style.display = show ? '' : 'none';
			var input = label.querySelector('input');
			if (input) {
				input.disabled = !show;
				if (!show && input.checked) {
					input.checked = false;
					cleared = true;
				}
			}
		}
		var groups = root.querySelectorAll('.pwf-radios, .pwf-checkboxes, .pwf-paid-addons');
		for (i = 0; i < groups.length; i += 1) {
			var group = groups[i];
			var kids = group.querySelectorAll(':scope > .pwf-radio, :scope > .pwf-check');
			var visible = 0;
			var k;
			for (k = 0; k < kids.length; k += 1) {
				if (!kids[k].classList.contains('is-choice-hidden') && !kids[k].hidden) {
					visible += 1;
				}
			}
			group.classList.toggle('is-single', visible === 1);
		}
		return cleared;
	}

function applyDepends(root, changedKey) {
		var nodes = root.querySelectorAll('.pwf-field[data-field]');
		var byKey = {};
		var i;
		for (i = 0; i < nodes.length; i += 1) {
			byKey[nodes[i].getAttribute('data-field')] = nodes[i];
		}
		var posted = {};
		Object.keys(byKey).forEach(function (key) {
			posted[key] = selectedKeys(byKey[key]);
		});
		var memo = {};
		var stack = {};
		function active(key) {
			if (Object.prototype.hasOwnProperty.call(memo, key)) {
				return memo[key];
			}
			if (stack[key] || !byKey[key]) {
				memo[key] = false;
				return false;
			}
			var raw = byKey[key].getAttribute('data-depends');
			var rules = [];
			if (raw) {
				try {
					rules = JSON.parse(raw);
				} catch (error) {
					rules = [];
				}
			}
			if (!rules || !rules.length) {
				memo[key] = true;
				return true;
			}
			stack[key] = true;
			var ok = true;
			var r;
			for (r = 0; r < rules.length; r += 1) {
				var rule = rules[r];
				var parent = rule.parent;
				var wanted = rule.values || [];
				var have = posted[parent] || [];
				if (!active(parent)) {
					ok = false;
					break;
				}
				if (rule.op === 'set') {
					ok = have.length > 0;
				} else if (rule.op === 'neq') {
					ok = have.every(function (value) {
						return wanted.indexOf(value) === -1;
					});
				} else if (rule.op === 'any') {
					ok = have.some(function (value) {
						return wanted.indexOf(value) !== -1;
					});
				} else {
					ok = wanted.length > 0 && wanted.every(function (value) {
						return have.indexOf(value) !== -1;
					});
				}
				if (!ok) {
					break;
				}
			}
			delete stack[key];
			memo[key] = ok;
			return ok;
		}
		Object.keys(byKey).forEach(function (key) {
			var field = byKey[key];
			if (!field.hasAttribute('data-depends')) {
				return;
			}
			var open = active(key);
			var was = !field.classList.contains('is-hidden');
			setFieldOpen(field, open, open && !was && changedKey && field.getAttribute('data-depends').indexOf(changedKey) !== -1);
		});
		Object.keys(byKey).forEach(function (key) {
			var controls = [];
			Object.keys(byKey).forEach(function (child) {
				var raw = byKey[child].getAttribute('data-depends') || '';
				if (raw.indexOf('"parent":"' + key + '"') !== -1) {
					controls.push(byKey[child].id);
				}
			});
			var control = byKey[key].querySelector('select, input[type="radio"], input[type="checkbox"]');
			if (!control) {
				return;
			}
			if (controls.length) {
				control.setAttribute('aria-controls', controls.join(' '));
				control.setAttribute('aria-expanded', byKey[key].classList.contains('is-hidden') ? 'false' : 'true');
			}
		});
	}

	function choiceLabelText(choice) {
		if (!choice) {
			return '';
		}
		if (typeof choice === 'string') {
			return choice;
		}
		return choice.label ? String(choice.label) : '';
	}

	function currentShipState(root) {
		var cat = catalog();
		var fields = (cat && cat.fields) || {};
		var choices = (cat && cat.choices) || {};
		var city = null;
		Object.keys(fields).forEach(function (key) {
			var row = fields[key];
			if (city || !row) {
				return;
			}
			if (row.is_shipping || key === 'delivery_city' || key === 'shipping_city') {
				city = row;
				city.key = key;
			}
		});
		var source = city && city.state_field ? city.state_field : '';
		var liveKeys = city && city.state_live ? String(city.state_live).split(/\s*,\s*/) : [];
		var deadKeys = city && city.state_slaughtered ? String(city.state_slaughtered).split(/\s*,\s*/) : [];
		if (!source) {
			Object.keys(choices).some(function (key) {
				var live = false;
				var dead = false;
				Object.keys(choices[key] || {}).forEach(function (choiceKey) {
					var label = choiceLabelText(choices[key][choiceKey]);
					if (label.indexOf('مذبوح') !== -1) {
						dead = true;
					} else if (label.indexOf('حي') !== -1) {
						live = true;
					}
				});
				if (live && dead) {
					source = key;
					return true;
				}
				return false;
			});
		}
		if (!source) {
			return '';
		}
		var field = root.querySelector('.pwf-field[data-field="' + source + '"]');
		var values = selectedKeys(field);
		var dead = false;
		var live = false;
		values.forEach(function (value) {
			if (deadKeys.indexOf(value) !== -1) {
				dead = true;
			}
			if (liveKeys.indexOf(value) !== -1) {
				live = true;
			}
			var label = choiceLabelText(choices[source] && choices[source][value]);
			if (label.indexOf('مذبوح') !== -1) {
				dead = true;
			} else if (label.indexOf('حي') !== -1) {
				live = true;
			}
		});
		if (dead) {
			return 'slaughtered';
		}
		if (live) {
			return 'live';
		}
		return '';
	}

	function syncShippingPrices(root) {
		var city = root.querySelector('[data-shipping-city="1"]');
		if (!city || city.classList.contains('is-hidden')) {
			return;
		}
		var state = currentShipState(root);
		var note = city.querySelector('.pwf-ship-note');
		var selected = city.querySelector('option:checked, input[type="radio"]:checked');
		var nodes = city.querySelectorAll('option, input[type="radio"]');
		var i;
		var blocked = false;
		var cityName = '';
		for (i = 0; i < nodes.length; i += 1) {
			var node = nodes[i];
			if (!node.hasAttribute('data-price-legacy') && node.hasAttribute('data-price')) {
				node.setAttribute('data-price-legacy', node.getAttribute('data-price'));
			}
			var amount = node.getAttribute('data-price-legacy') || node.getAttribute('data-price') || '0';
			var column = state === 'live' ? 'data-price-live' : (state === 'slaughtered' ? 'data-price-slaughtered' : '');
			if (column && node.hasAttribute(column)) {
				amount = node.getAttribute(column);
				if (amount === '' && node === selected) {
					blocked = true;
					cityName = (node.textContent || node.value || '').trim();
				}
			}
			if (amount === '') {
				amount = '0';
			}
			node.setAttribute('data-price', amount);
		}
		if (note) {
			if (blocked) {
				var conf = cfg();
				var chosen = state === 'live' ? (conf.i18n && conf.i18n.shipLive) || 'حي' : (conf.i18n && conf.i18n.shipDead) || 'مذبوح';
				var other = state === 'live' ? (conf.i18n && conf.i18n.shipDead) || 'مذبوح' : (conf.i18n && conf.i18n.shipLive) || 'حي';
				var template = (conf.i18n && conf.i18n.shipUnavailable) || 'مدينة %1$s غير متاحة للتوصيل وهي %2$s. يمكنك اختيار %3$s، أو مدينة أخرى.';
				note.textContent = template.replace('%1$s', cityName).replace('%2$s', chosen).replace('%3$s', other);
				note.hidden = false;
			} else {
				note.hidden = true;
				note.textContent = '';
			}
		}
	}

	function syncSticky(root, total) {
		var bar = root.querySelector('[data-pwf-sticky]');
		if (!bar) {
			return;
		}
		var totalEl = bar.querySelector('[data-pwf-sticky-total]');
		if (totalEl) {
			totalEl.textContent = formatMoney(total);
		}
		var kg = bar.querySelector('[data-pwf-sticky-kg]');
		var conf = cfg();
		if (kg) {
			if (bar.getAttribute('data-pwf-sticky-kg') === '1' && conf.perKg) {
				kg.hidden = false;
				kg.textContent = conf.perKg;
			} else {
				kg.hidden = true;
				kg.textContent = '';
			}
		}
	}

	function isPlaceholderChoice(text) {
		var t = String(text || '').replace(/\s+/g, ' ').trim();
		return (
			t === '' ||
			t === 'اختر' ||
			t === 'تحديد أحد الخيارات' ||
			t === 'Choose an option' ||
			t === 'Select an option' ||
			t === '—' ||
			t === '–' ||
			t === '-' ||
			t === 'N/A'
		);
	}

	function fieldShown(field) {
		if (!field || !field.classList) {
			return false;
		}
		if (field.classList.contains('is-hidden') || field.hidden) {
			return false;
		}
		if (field.getAttribute('aria-hidden') === 'true' || field.inert) {
			return false;
		}
		return true;
	}

	function directSpanText(node) {
		var parent = node && node.parentNode;
		if (!parent || !parent.children) {
			return '';
		}
		var i;
		for (i = 0; i < parent.children.length; i += 1) {
			var child = parent.children[i];
			if (child.tagName === 'SPAN' && !(child.classList && child.classList.contains('screen-reader-text'))) {
				return child.textContent.replace(/\s+/g, ' ').trim();
			}
		}
		return '';
	}

	function shownChoice(field, value, node) {
		var fromNode = '';
		if (node && node.tagName === 'OPTION') {
			fromNode = node.textContent.replace(/\s+/g, ' ').trim();
		} else if (node) {
			fromNode = directSpanText(node);
		}
		if (fromNode && !isPlaceholderChoice(fromNode)) {
			return fromNode;
		}
		var fromCat = choiceLabelFromCatalog(field.getAttribute('data-field') || '', value);
		if (fromCat && fromCat !== value && !isPlaceholderChoice(fromCat)) {
			return fromCat;
		}
		return '';
	}

	function submittedFieldLines(root) {
		var lines = [];
		var fields = root.querySelectorAll('.pwf-field[data-field]');
		var i;
		for (i = 0; i < fields.length; i += 1) {
			var field = fields[i];
			if (!fieldShown(field) || isShippingCityField(field) || isDeliveryRowField(field)) {
				continue;
			}
			var values = [];
			var controls = field.querySelectorAll(
				'textarea.pwf-field__input, select.pwf-field__input, input.pwf-field__input, input.pwf-radio__input, input[type="checkbox"]'
			);
			var c;
			for (c = 0; c < controls.length; c += 1) {
				var control = controls[c];
				if (!control || control.disabled) {
					continue;
				}
				var text = '';
				if (control.tagName === 'SELECT') {
					if (!control.value) {
						continue;
					}
					var opt = control.options && control.selectedIndex >= 0 ? control.options[control.selectedIndex] : null;
					text = shownChoice(field, control.value, opt);
				} else if (control.type === 'radio' || control.type === 'checkbox') {
					if (!control.checked || !control.value) {
						continue;
					}
					text = shownChoice(field, control.value, control);
				} else {
					text = String(control.value || '').replace(/[ \t]+\n/g, '\n').trim();
				}
				if (!text || isPlaceholderChoice(text)) {
					continue;
				}
				var price = priceFromEl(control, control.value);
				if (price > 0) {
					text += ' — ' + formatMoney(price);
				}
				values.push(text);
			}
			if (!values.length) {
				continue;
			}
			var label = fieldLabelText(field);
			lines.push(label ? label + ': ' + values.join('، ') : values.join('، '));
		}
		return lines;
	}

	function messageVars(root, ship) {
		var conf = cfg();
		var weight = '';
		var variation = root.closest('form');
		if (variation) {
			var selected = variation.querySelector('.variations select option:checked');
			if (selected && selected.value) {
				weight = selected.textContent.trim();
			}
		}
		var options = submittedFieldLines(root);
		var city = '';
		var cityBox = deliveryCityField(root);
		var cityField = cityBox ? cityBox.querySelector('option:checked, input:checked') : null;
		if (cityField && cityField.value) {
			city = (cityField.textContent || cityField.value).trim();
		}
		var delivery = '';
		var shipEl = root.querySelector('[data-pwf-summary="ship"]');
		if (shipEl) {
			delivery = shipEl.textContent.trim();
		}
		var totalEl = root.querySelector('[data-pwf-summary="total"]');
		return {
			product: conf.productName || '',
			weight: weight,
			options: options.join('\n'),
			city: city,
			delivery: delivery,
			total: totalEl ? totalEl.textContent.trim() : '',
			url: conf.productUrl || ''
		};
	}

	function fillTemplate(template, vars) {
		return String(template || '').replace(/\{(product|weight|options|city|delivery|total|url)\}/g, function (token, key) {
			return Object.prototype.hasOwnProperty.call(vars, key) ? vars[key] : '';
		});
	}

	function syncWhatsapp(root, ship) {
		var link = root.querySelector('[data-pwf-wa]');
		if (!link) {
			return;
		}
		var number = String(link.getAttribute('data-pwf-wa-number') || '').replace(/\D+/g, '');
		if (!number) {
			link.hidden = true;
			link.removeAttribute('href');
			return;
		}
		var text = fillTemplate(link.getAttribute('data-pwf-wa-template') || '', messageVars(root, ship));
		link.hidden = false;
		link.setAttribute('href', 'https://wa.me/' + number + '?text=' + encodeURIComponent(text));
	}

	function bindSticky(root) {
		var bar = root.querySelector('[data-pwf-sticky]');
		if (!bar || bar.getAttribute('data-pwf-sticky-bound') === '1') {
			return;
		}
		bar.setAttribute('data-pwf-sticky-bound', '1');
		var button = bar.querySelector('[data-pwf-sticky-submit]');
		if (button) {
			button.addEventListener('click', function () {
				var form = root.closest('form');
				var submit = form ? form.querySelector('.single_add_to_cart_button, button[type="submit"], input[type="submit"]') : null;
				if (submit) {
					submit.click();
				}
			});
		}
		var max = Number(bar.getAttribute('data-pwf-sticky-bp') || '767');
		function place() {
			var wide = window.innerWidth > max;
			var atc = document.querySelector('.single_add_to_cart_button');
			var atcSeen = false;
			if (bar.getAttribute('data-pwf-sticky-hide-atc') === '1' && atc && !wide) {
				var box = atc.getBoundingClientRect();
				atcSeen = box.bottom > 0 && box.top < window.innerHeight;
			}
			var show = !wide && !atcSeen;
			bar.hidden = !show;
			var height = show ? bar.getBoundingClientRect().height : 0;
			document.documentElement.style.setProperty('--pwf-sticky-total-h', Math.ceil(height) + 'px');
		}
		place();
		window.addEventListener('resize', place, { passive: true });
		window.addEventListener('scroll', place, { passive: true });
		if (window.IntersectionObserver) {
			var atc = document.querySelector('.single_add_to_cart_button');
			if (atc) {
				var observer = new IntersectionObserver(place, { threshold: 0.2 });
				observer.observe(atc);
			}
		}
	}

	function bindChoiceHelp(root) {
		var selects = root.querySelectorAll('select.pwf-field__input');
		function paint(select) {
			var note = select.parentNode ? select.parentNode.querySelector('[data-pwf-choice-help]') : null;
			if (!note) {
				return;
			}
			var option = select.options && select.selectedIndex >= 0 ? select.options[select.selectedIndex] : null;
			var text = option ? (option.getAttribute('data-description') || '') : '';
			note.textContent = text;
			note.hidden = text === '';
		}
		var i;
		for (i = 0; i < selects.length; i += 1) {
			paint(selects[i]);
			selects[i].addEventListener('change', function (event) {
				paint(event.target);
			});
		}
		var tips = root.querySelectorAll('.pwf-choice-tip__btn');
		for (i = 0; i < tips.length; i += 1) {
			tips[i].addEventListener('click', function (event) {
				event.preventDefault();
				var text = event.currentTarget.parentNode.querySelector('.pwf-choice-tip__text');
				if (!text) {
					return;
				}
				var open = text.hidden;
				text.hidden = !open;
				event.currentTarget.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		}
	}

	function bootRoot(root) {
		applyDepends(root, '');
		restoreSelectChoices(root);
		syncShippingPrices(root);
		var groups = root.querySelectorAll('.pwf-checkboxes');
		var i;
		for (i = 0; i < groups.length; i += 1) {
			exclusiveNone(groups[i]);
		}

		if (window.pwfDatepicker && typeof window.pwfDatepicker.enhanceRoot === 'function') {
			window.pwfDatepicker.enhanceRoot(root);
		}

		bindSummary(root);
		bindSticky(root);
		bindChoiceHelp(root);
		applyChoiceShowIf(root);
		if (root.getAttribute('data-pwf-depends-bound') !== '1') {
			root.setAttribute('data-pwf-depends-bound', '1');
			root.addEventListener('change', function (event) {
				var field = closestField(event.target);
				applyDepends(root, field ? field.getAttribute('data-field') : '');
				applyChoiceShowIf(root);
				restoreSelectChoices(root);
				syncOptionsIntoCartForm();
				syncShippingPrices(root);
				updateSummary(root);
			});
		}
		clearInvalidOnChange(root);

		var form = root.closest('form');
		if (!form || form.getAttribute('data-pwf-bound') === '1') {
			return;
		}

		form.setAttribute('data-pwf-bound', '1');
		form.addEventListener('submit', function (event) {
			if (!ensureValidBeforeCart(root)) {
				event.preventDefault();
			}
		});
	}

	/**
	 * Block invalid adds on the standard WC add-to-cart control (same form.cart).
	 */
	/**
	 * Options may live in the picker slot (outside form.cart). Mirror posted
	 * values into the Woo form so native POST and AJAX both carry them.
	 *
	 * @return {void}
	 */
	function syncOptionsIntoCartForm() {
		var options = document.querySelector('.pwf-options');
		var cart =
			document.querySelector('form.cart') ||
			document.querySelector('form.variations_form');
		if (!options || !cart) {
			return;
		}
		var leftover = cart.querySelector('[data-pwf-mirror]');
		if (cart.contains(options)) {
			if (leftover && leftover.parentNode) {
				leftover.parentNode.removeChild(leftover);
			}
			return;
		}
		var holder = leftover;
		if (!holder) {
			holder = document.createElement('div');
			holder.setAttribute('data-pwf-mirror', '1');
			holder.hidden = true;
			cart.appendChild(holder);
		}
		holder.textContent = '';
		var nodes = options.querySelectorAll('input, select, textarea');
		var i;
		for (i = 0; i < nodes.length; i += 1) {
			var el = nodes[i];
			if (!el.name || el.disabled) {
				continue;
			}
			var type = (el.type || '').toLowerCase();
			if ((type === 'radio' || type === 'checkbox') && !el.checked) {
				continue;
			}
			var hidden = document.createElement('input');
			hidden.type = 'hidden';
			hidden.name = el.name;
			hidden.value = el.value;
			holder.appendChild(hidden);
		}
	}

	/**
	 * Defense in depth: WooCommerce treats every `.variations select` as a product
	 * attribute. The options slot is printed after the table; if cached markup still
	 * has pwf selects inside it, keep only weight/attribute selects.
	 *
	 * @return {void}
	 */
	function limitWooAttributeFields() {
		if (!window.jQuery) {
			return;
		}
		var $ = window.jQuery;
		function slim(inst) {
			if (!inst || !inst.$form || typeof inst.$form.find !== 'function') {
				return;
			}
			inst.$attributeFields = inst.$form.find(
				'.variations select[name^="attribute_"], .variations select[data-pwf-wc-select]'
			);
		}
		if (!window.__pwfWooAttrBound) {
			window.__pwfWooAttrBound = true;
			$(document).on('wc_variation_form', function (event, inst) {
				slim(inst);
			});
		}
		$('form.variations_form').each(function () {
			var events = $._data(this, 'events') || {};
			Object.keys(events).forEach(function (type) {
				(events[type] || []).forEach(function (handler) {
					if (handler && handler.data && handler.data.variationForm) {
						slim(handler.data.variationForm);
					}
				});
			});
		});
	}

	/**
	 * Stop pwf field events from reaching Woo's delegated `.variations select` handler.
	 *
	 * @param {Element} root Options card.
	 * @return {void}
	 */
	function isolateOptionsFromWoo(root) {
		if (!root || root.getAttribute('data-pwf-woo-isolated') === '1') {
			return;
		}
		root.setAttribute('data-pwf-woo-isolated', '1');
		root.addEventListener('change', function (event) {
			if (event && event.stopPropagation) {
				event.stopPropagation();
			}
		});
		if (window.jQuery) {
			window.jQuery(root).on('change.pwfIsolate', function (event) {
				if (event && event.stopPropagation) {
					event.stopPropagation();
				}
			});
		}
	}

	/**
	 * Relocating .pwf-options can run before Woo binds found_variation. If the
	 * weight select already has a value but variation_id is still 0, re-fire change.
	 *
	 * @return {void}
	 */
	function syncWooVariationSelection() {
		if (!window.jQuery) {
			return;
		}
		limitWooAttributeFields();
		var $form = window.jQuery('form.variations_form');
		if (!$form.length) {
			return;
		}
		var vid = String($form.find('input[name="variation_id"]').val() || '');
		if (vid && vid !== '0') {
			return;
		}
		var $sel = $form.find('select[data-pwf-wc-select], select[name^="attribute_"]').first();
		if (!$sel.length) {
			$sel = window.jQuery('select[data-pwf-wc-select], select[name^="attribute_pa_"]').first();
		}
		if ($sel.length && $sel.val()) {
			$sel.trigger('change');
		}
	}

	function optionsRoot() {
		return (
			document.querySelector('form.cart .pwf-options') ||
			document.querySelector('form.variations_form .pwf-options') ||
			document.querySelector('.pwf-options')
		);
	}

	function installAddToCartGuard() {
		if (window.__pwfAtcGuard) {
			return;
		}
		window.__pwfAtcGuard = true;

		document.addEventListener(
			'click',
			function (event) {
				var target = event.target;
				if (!target || !target.closest) {
					return;
				}
				var pickerAdd = target.closest('[data-pwf-add]');
				if (pickerAdd) {
					var pickerOptions = optionsRoot();
					if (pickerOptions && !ensureValidBeforeCart(pickerOptions)) {
						event.preventDefault();
						event.stopPropagation();
						return;
					}
					syncOptionsIntoCartForm();
					var atc = document.querySelector(
						'form.cart .single_add_to_cart_button, form.variations_form .single_add_to_cart_button'
					);
					if (atc && atc !== pickerAdd) {
						event.preventDefault();
						event.stopPropagation();
						if (atc.disabled || (atc.classList && atc.classList.contains('disabled'))) {
							return;
						}
						atc.click();
					}
					return;
				}
				var btn = target.closest(
					'.single_add_to_cart_button, button[name="add-to-cart"], .ajax_add_to_cart'
				);
				if (!btn) {
					return;
				}
				var form = btn.closest('form.cart, form.variations_form');
				var options = (form && form.querySelector('.pwf-options')) || optionsRoot();
				if (!options) {
					return;
				}
				syncOptionsIntoCartForm();
				if (!ensureValidBeforeCart(options)) {
					event.preventDefault();
					event.stopPropagation();
				}
			},
			true
		);
	}

	/**
	 * After a successful WC add, refresh cart fragments (standard WC event).
	 */
	function installCartFragmentRefresh() {
		if (window.__pwfFragmentsBound || !window.jQuery) {
			return;
		}
		window.__pwfFragmentsBound = true;
		window.jQuery(document.body).on('added_to_cart', function () {
			window.jQuery(document.body).trigger('wc_fragment_refresh');
		});
	}

	/**
	 * Variations table Woo uses for attribute matching.
	 *
	 * @return {Element|null}
	 */
	function variationsTable() {
		return document.querySelector(
			'form.variations_form table.variations, form.cart table.variations, table.variations'
		);
	}

	/**
	 * Cached 1.5.85 markup put the slot inside the table. Hoist it after </table>
	 * so Woo's `.variations select` matcher never sees city/cutting.
	 *
	 * @param {Element} slot Slot node.
	 * @return {Element}
	 */
	function hoistSlotAfterTable(slot) {
		var table = variationsTable();
		if (!slot || !table || !table.parentNode) {
			return slot;
		}
		if (table.contains(slot)) {
			table.parentNode.insertBefore(slot, table.nextSibling);
		}
		return slot;
	}

	/**
	 * Picker slot after table.variations (never inside it). Cached markup without
	 * a slot still gets one in that same place; last resort is before .pwf-actions.
	 *
	 * @return {Element|null}
	 */
	function ensureOptionsSlot() {
		var slot = document.querySelector('[data-pwf-options-slot]');
		if (slot) {
			return hoistSlotAfterTable(slot);
		}
		return null;
	}

	/**
	 * Move .pwf-options into the picker slot (before the single CTA) or, if
	 * there is no slot, into the cart form. Hook placement used to set
	 * data-pwf-relocated and skip this, which left the card inside the clipped
	 * native ATC wrap. No scrollTo / focus steal.
	 */
	/**
	 * Chrome drops <option> nodes when a disabled/hidden <select> is moved.
	 * Rebuild missing choices from the CSF catalog payload.
	 *
	 * @param {Element} root Options root.
	 * @return {void}
	 */
	function restoreSelectChoices(root) {
		if (!root) {
			return;
		}
		var cat = catalog();
		var maps = (cat && cat.choices) || {};
		var selects = root.querySelectorAll('select[name^="pwf_"]');
		var i;
		for (i = 0; i < selects.length; i += 1) {
			var sel = selects[i];
			var key = String(sel.getAttribute('name') || '')
				.replace(/^pwf_/, '')
				.replace(/\[\]$/, '');
			var map = maps[key];
			if (!map || typeof map !== 'object') {
				continue;
			}
			var keys = Object.keys(map);
			if (!keys.length) {
				continue;
			}
			var have = Object.create(null);
			var o;
			for (o = 0; o < sel.options.length; o += 1) {
				if (sel.options[o].value) {
					have[sel.options[o].value] = true;
				}
			}
			for (o = 0; o < keys.length; o += 1) {
				if (have[keys[o]]) {
					continue;
				}
				var opt = document.createElement('option');
				opt.value = keys[o];
				opt.textContent = choiceLabelText(map[keys[o]]) || keys[o];
				sel.appendChild(opt);
			}
		}
	}

	function optionsAlreadyInSlot() {
		var form = document.querySelector('.pwf-options');
		var slot = document.querySelector('[data-pwf-options-slot]');
		if (!(form && slot && slot.contains(form))) {
			return false;
		}
		return !(slot.closest && slot.closest('table.variations'));
	}

	function relocateNearAddToCart() {
		var form = document.querySelector('.pwf-options');
		if (!form) {
			return false;
		}
		var wrap = form.closest('.pwf-options-fallback');
		if (optionsAlreadyInSlot()) {
			form.setAttribute('data-pwf-relocated', '1');
			restoreSelectChoices(form);
			if (wrap && wrap.parentNode && !wrap.querySelector('.pwf-options')) {
				wrap.parentNode.removeChild(wrap);
			}
			return false;
		}
		var slot = ensureOptionsSlot();
		if (slot && slot.contains(form)) {
			form.setAttribute('data-pwf-relocated', '1');
			restoreSelectChoices(form);
			return false;
		}
		if (form.getAttribute('data-pwf-relocated') === '1') {
			return false;
		}
		var cart =
			document.querySelector('form.cart') ||
			document.querySelector('form.variations_form') ||
			document.querySelector('.et_pb_wc_add_to_cart form');
		if (cart && cart.contains(form)) {
			form.setAttribute('data-pwf-relocated', '1');
			return false;
		}
		return false;
	}

	/**
	 * Whether a value already exists in an AJAX data field (scalar or array).
	 *
	 * @param {*} existing Existing data[name].
	 * @param {string} value Candidate value.
	 * @return {boolean}
	 */
	function ajaxDataHasValue(existing, value) {
		var needle = String(value);
		var i;
		if (Object.prototype.toString.call(existing) === '[object Array]') {
			for (i = 0; i < existing.length; i += 1) {
				if (String(existing[i]) === needle) {
					return true;
				}
			}
			return false;
		}
		return String(existing) === needle;
	}

	/**
	 * Merge unique pwf_* fields from form.cart into WC AJAX add-to-cart data.
	 * Never double-append keys/values already present (FunnelKit/WC may have them).
	 * Uses the documented `adding_to_cart` event (no XHR/fetch patching).
	 */
	function installWooAddingToCartFields() {
		if (window.__pwfAddingToCart || !window.jQuery) {
			return;
		}
		window.__pwfAddingToCart = true;

		window.jQuery(document.body).on('adding_to_cart', function (event, $button, data) {
			relocateNearAddToCart();
			syncOptionsIntoCartForm();
			if (!data || typeof data !== 'object') {
				return;
			}

			var $btn = $button && $button.jquery ? $button : window.jQuery($button);
			var $form = $btn.closest('form.cart, form.variations_form');
			if (!$form.length) {
				$form = window.jQuery('form.cart, form.variations_form').first();
			}
			var options = optionsRoot();
			if (!options) {
				return;
			}

			if (!ensureValidBeforeCart(options)) {
				event.preventDefault();
				return false;
			}

			var serialized = window.jQuery(options)
				.add($form)
				.find('input, select, textarea')
				.serializeArray();
			var seenPair = Object.create(null);
			var i;
			for (i = 0; i < serialized.length; i += 1) {
				var name = serialized[i].name;
				var value = serialized[i].value;
				if (!name || name.indexOf('pwf_') !== 0) {
					continue;
				}
				var pairKey = name + '\0' + String(value);
				if (seenPair[pairKey]) {
					continue;
				}
				seenPair[pairKey] = true;

				var isArrayName = name.slice(-2) === '[]';
				if (Object.prototype.hasOwnProperty.call(data, name)) {
					if (ajaxDataHasValue(data[name], value)) {
						continue;
					}
					if (Object.prototype.toString.call(data[name]) === '[object Array]') {
						data[name].push(value);
					} else if (isArrayName) {
						data[name] = [data[name], value];
					}
					// Scalar already set to a different value — keep existing (no overwrite/duplicate).
					continue;
				}
				if (isArrayName) {
					data[name] = [value];
				} else {
					data[name] = value;
				}
			}
		});
	}

	/** Never leave focus inside PWF on initial boot (no autofocus / load steal). */
	function releaseBootFocus() {
		var active = document.activeElement;
		if (!active || typeof active.blur !== 'function') {
			return;
		}
		if (active.closest && active.closest('.pwf-options')) {
			active.blur();
		}
	}

	/**
	 * Apply variation display_price into pwfFrontend.basePrice and refresh summaries.
	 *
	 * @param {number|string|null} price Variation display price.
	 * @return {void}
	 */
	function setBasePriceFromVariation(price) {
		if (price == null || price === '') {
			return;
		}
		var conf = cfg();
		conf.basePrice = String(price);
		window.pwfFrontend = conf;
		var roots = document.querySelectorAll('.pwf-options');
		var i;
		for (i = 0; i < roots.length; i += 1) {
			updateSummary(roots[i]);
		}
	}

	/**
	 * Keep summary basePrice aligned with the selected WC variation (standard event).
	 */
	function installVariationBaseSync() {
		if (window.__pwfVariationBase || !window.jQuery) {
			return;
		}
		window.__pwfVariationBase = true;
		window.jQuery(document.body).on('found_variation', 'form.variations_form', function (event, variation) {
			if (!variation || variation.display_price == null) {
				return;
			}
			setBasePriceFromVariation(variation.display_price);
		});
		window.jQuery(document.body).on('reset_data', 'form.variations_form', function () {
			var conf = cfg();
			if (conf._initialBasePrice != null) {
				setBasePriceFromVariation(conf._initialBasePrice);
			}
		});
	}

	function boot() {
		if (window.__pwfFrontendBooted) {
			return;
		}
		window.__pwfFrontendBooted = true;

		try {
			var conf = cfg();
			if (conf && conf._initialBasePrice == null && conf.basePrice != null) {
				conf._initialBasePrice = conf.basePrice;
				window.pwfFrontend = conf;
			}
			installAddToCartGuard();
			installWooAddingToCartFields();
			installCartFragmentRefresh();
			installVariationBaseSync();
			var roots = document.querySelectorAll('.pwf-options');
			var i;
			for (i = 0; i < roots.length; i += 1) {
				bootRoot(roots[i]);
				isolateOptionsFromWoo(roots[i]);
			}
			restoreSelectChoices(document.querySelector('.pwf-options'));
			releaseBootFocus();
			function placeOptionsCard() {
				if (optionsAlreadyInSlot()) {
					var inSlot = optionsRoot();
					if (inSlot) {
						inSlot.setAttribute('data-pwf-relocated', '1');
						restoreSelectChoices(inSlot);
					}
					syncOptionsIntoCartForm();
					return;
				}
				relocateNearAddToCart();
				restoreSelectChoices(optionsRoot());
				syncOptionsIntoCartForm();
			}
			limitWooAttributeFields();
			placeOptionsCard();
			syncWooVariationSelection();
			if (!optionsAlreadyInSlot()) {
				if (window.jQuery) {
					window.jQuery(document.body).one('found_variation', placeOptionsCard);
				}
				window.setTimeout(placeOptionsCard, 800);
			}
			window.setTimeout(syncWooVariationSelection, 100);
			window.setTimeout(syncWooVariationSelection, 800);
		} catch (err) {
			if (typeof console !== 'undefined' && console.error) {
				console.error('Pro WP Farms frontend boot failed', err);
			}
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
	window.addEventListener('pageshow', function () {
		var roots = document.querySelectorAll('.pwf-options');
		var i;
		for (i = 0; i < roots.length; i += 1) {
			applyDepends(roots[i], '');
			restoreSelectChoices(roots[i]);
			syncShippingPrices(roots[i]);
			updateSummary(roots[i]);
		}
	});
})();
