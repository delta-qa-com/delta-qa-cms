/*
 * SPDX-FileCopyrightText: Delta-QA
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * The page of the plugin: « Connect to Delta-QA » opens one window; the window, once it came back, closes itself
 * and shows the linked site in the page that opened it; the state of the first verification is read once the
 * page is shown, never while it loads; once verified, the latest photo of the home page, read through this admin.
 * The three boxes, read with the state, wait disabled until Delta-QA says how they are.
 */
(function () {
	'use strict';

	var settings = window.deltaQaAdmin;
	var POLL_MS = 5000;

	function openWindow(event) {
		var opened = window.open(event.currentTarget.href, 'delta-qa-connect', 'width=520,height=720');
		if (opened) {
			event.preventDefault();
			opened.focus();
		}
		// A blocked window: the link opens in this tab, and the connection comes back to this page.
	}

	function openedByThePage() {
		if (!window.opener || window.opener.closed) {
			return false;
		}
		try {
			return window.opener.location.origin === window.location.origin;
		} catch (crossOrigin) {
			return false;
		}
	}

	// The page the window came back to: in the window, it shows the result in the page that opened it and
	// closes; in a tab, it leaves for the page itself, which shows the result.
	function leaveTheReturnPage() {
		if (!document.querySelector('[data-delta-qa-done]')) {
			return false;
		}
		if (openedByThePage()) {
			window.opener.location.reload();
			window.close();
			return true;
		}
		var url = new URL(window.location.href);
		url.searchParams.delete('delta-qa-done');
		window.location.replace(url.toString());
		return true;
	}

	function show(status, message, link, linkLabel, spinning) {
		status.textContent = '';
		if (spinning) {
			var spinner = document.createElement('span');
			spinner.className = 'spinner is-active';
			status.appendChild(spinner);
		}
		status.appendChild(document.createTextNode(message));
		if (link) {
			var anchor = document.createElement('a');
			anchor.href = link;
			anchor.target = '_blank';
			anchor.rel = 'noopener';
			anchor.textContent = linkLabel;
			status.appendChild(document.createTextNode(' '));
			status.appendChild(anchor);
		}
	}

	// The photo comes through this admin, as an image or as the sentence that says why there is none.
	function showPhoto(status, url, label) {
		var place = document.createElement('p');
		place.className = 'delta-qa__photo';
		status.after(place);
		fetch(url, { credentials: 'same-origin' })
			.then(function (response) {
				if (!response.ok) {
					return response.text().then(function (sentence) {
						place.textContent = sentence;
					});
				}
				return response.blob().then(function (image) {
					var img = document.createElement('img');
					img.src = URL.createObjectURL(image);
					img.alt = label;
					place.appendChild(img);
				});
			})
			.catch(function () {
				place.textContent = settings.unreachable;
			});
	}

	// The boxes as Delta-QA keeps them, and the line that says which updates launch a verification.
	function showBoxes(boxes) {
		var fieldset = document.querySelector('[data-delta-qa-boxes]');
		var line = document.querySelector('[data-delta-qa-auto-status]');
		var save = document.querySelector('[data-delta-qa-save]');
		if (!fieldset || !boxes) {
			return;
		}
		var active = [];
		fieldset.querySelectorAll('[data-delta-qa-box]').forEach(function (input) {
			var box = input.getAttribute('data-delta-qa-box');
			input.checked = boxes[box] === true;
			if (input.checked) {
				active.push(settings.boxes[box]);
			}
		});
		fieldset.disabled = false;
		if (save) {
			save.disabled = false;
		}
		if (line) {
			line.textContent = active.length > 0
				? settings.autoVerifyOn.replace('%s', active.join(', '))
				: settings.autoVerifyOff;
		}
	}

	function readStatus(status) {
		var body = new URLSearchParams({ action: settings.statusAction, _ajax_nonce: settings.statusNonce });
		fetch(settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (response) {
				return response.json();
			})
			.then(function (answer) {
				if (!answer.success) {
					show(status, answer.data && answer.data.message ? answer.data.message : settings.unreachable);
					return;
				}
				var state = answer.data;
				showBoxes(state.autoVerify);
				show(status, state.message, state.link, state.linkLabel, state.state === 'verifying');
				if (state.photo) {
					showPhoto(status, state.photo, state.photoLabel);
				}
				if (state.state === 'verifying') {
					window.setTimeout(function () {
						readStatus(status);
					}, POLL_MS);
				}
			})
			.catch(function () {
				show(status, settings.unreachable);
			});
	}

	document.addEventListener('DOMContentLoaded', function () {
		if (leaveTheReturnPage()) {
			return;
		}
		document.querySelectorAll('[data-delta-qa-connect]').forEach(function (link) {
			link.addEventListener('click', openWindow);
		});
		var status = document.querySelector('[data-delta-qa-status]');
		if (status && settings) {
			readStatus(status);
		}
	});
})();
