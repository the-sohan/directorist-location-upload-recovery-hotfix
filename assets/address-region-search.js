(function () {
	'use strict';

	const addressSelector = 'input[name="address"].directorist-location-js';

	function coordinateFields(input) {
		const field = input.closest('.directorist-search-field');
		return [
			field?.querySelector('[name="cityLat"]'),
			field?.querySelector('[name="cityLng"]'),
		];
	}

	document.addEventListener(
		'input',
		function (event) {
			if (event.target.matches(addressSelector)) {
				coordinateFields(event.target).forEach(function (field) {
					if (field) field.value = '';
				});
			}
		},
		true,
	);

	const geocoding = new WeakMap();
	const resolved = new WeakMap();

	document.addEventListener(
		'submit',
		async function (event) {
			const form = event.target;
			const address = form?.querySelector(addressSelector);
			const maps = window.google?.maps;
			if (
				!address ||
				!(maps?.Geocoder || maps?.importLibrary) ||
				!/\d/.test(address.value)
			) {
				return;
			}

			const text = address.value.trim();
			const [latitude, longitude] = coordinateFields(address);
			if (resolved.get(address) === text) {
				resolved.delete(address);
				return;
			}
			if (!latitude || !longitude || (latitude.value && longitude.value)) {
				return;
			}

			event.preventDefault();
			event.stopImmediatePropagation();
			if (geocoding.has(address)) {
				return;
			}

			const attempt = {};
			geocoding.set(address, attempt);
			const zip = text.match(/^(\d{5})(?:-\d{4})?$/);
			const query = zip
				? { address: zip[1], componentRestrictions: { country: 'US' } }
				: { address: text };
			const complete = function (results, status) {
				if (geocoding.get(address) !== attempt) return;
				geocoding.delete(address);
				clearTimeout(timer);
				if (text !== address.value.trim()) {
					return;
				}

				resolved.set(address, text);
				const point = status === 'OK' && results?.[0]?.geometry?.location;
				if (point) {
					latitude.value = point.lat();
					longitude.value = point.lng();
				}

				form.requestSubmit(event.submitter || undefined);
			};
			const timer = setTimeout(complete, 5000);
			try {
				const Geocoder =
					maps.Geocoder || (await maps.importLibrary('geocoding')).Geocoder;
				if (geocoding.get(address) === attempt) new Geocoder().geocode(query, complete);
			} catch {
				complete();
			}
		},
		true,
	);
})();
