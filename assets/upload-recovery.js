(function ($, i18n) {
	'use strict';

	let refresh;

	function refreshListingNonces(config) {
		if (!refresh) {
			refresh = $.ajax({
				url: config.ajaxurl,
				method: 'POST',
				data: { action: 'directorist_location_hotfix_refresh_nonce' },
				dataType: 'json',
				timeout: 10000,
			})
				.then(function (response) {
					if (
						!response.success ||
						!response.data?.rest_nonce ||
						!response.data?.directorist_nonce
					) {
						return $.Deferred().reject().promise();
					}
					config.rest_nonce = response.data.rest_nonce;
					config.directorist_nonce = response.data.directorist_nonce;
				})
				.always(function () {
					refresh = undefined;
				});
		}
		return refresh;
	}

	$.ajaxPrefilter(function (options, original) {
		const config = window.directorist;
		if (
			!config?.ajaxurl ||
			original.directoristUploadRetried ||
			typeof options.error !== 'function'
		) {
			return;
		}

		const url = new URL(options.url, document.baseURI);
		const route = url.searchParams.get('rest_route') || url.pathname;
		if (
			url.origin !== location.origin ||
			!route.endsWith('/directorist/v1/temp-media-upload') ||
			String(options.type).toUpperCase() !== 'POST'
		) {
			return;
		}

		const showError = options.error;
		options.error = function (xhr, status, error) {
			let code;
			try {
				code = (xhr.responseJSON || JSON.parse(xhr.responseText))?.code;
			} catch {
				// Preserve the uploader's existing handling for other responses.
			}
			if (xhr.status !== 403 || code !== 'rest_cookie_invalid_nonce') {
				return showError.call(this, xhr, status, error);
			}

			const requestContext = this;
			refreshListingNonces(config)
				.done(function () {
					$.ajax($.extend({}, original, { directoristUploadRetried: true }));
				})
				.fail(function () {
					showError.call(
						requestContext,
						{
							responseText: JSON.stringify({
								message: $('<span>')
									.text(
										i18n.__(
											'Your session could not be refreshed. Sign in again in another tab, then remove and re-add your selected photos before retrying.',
											'directorist-location-upload-recovery-hotfix',
										),
									)
									.html(),
							}),
						},
						status,
						error,
					);
				});
		};
	});
})(jQuery, wp.i18n);
