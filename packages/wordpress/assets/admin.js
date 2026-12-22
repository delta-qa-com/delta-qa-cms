/*
 * SPDX-FileCopyrightText: Delta-QA
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * The page of the plugin: « Connect to Delta-QA » opens one window, which closes itself once it came back and shows
 * the linked site in the page that opened it. The state of the site and the latest photo of its home page are read
 * once the page is shown, never while it loads. The three boxes wait, disabled, until Delta-QA says how they are.
 */
(function () {
	'use strict';

	var settings = window.deltaQaAdmin;
	var POLL_MS = 5000;
	var RELOAD_MS = 1000;
	var CHANNEL = 'delta-qa';
	var opened = null;
	var cameBack = false;
	var leaving = false;
	var said = '';

	function openWindow(event) {
		opened = window.open(event.currentTarget.href, 'delta-qa-connect', 'width=520,height=720');
		if (opened) {
			event.preventDefault();
			opened.focus();
		}
		// A blocked window: the link opens in this tab, and the connection comes back to this page.
	}

	// The window did not show its result here: the person closed it, or a sign-in page on its way cut it from this page.
	// This one then shows what the site is now — once the person comes to it, for what a gesture gives is said once, in
	// the window they look at.
	function showWhatTheWindowDid() {
		if (cameBack || (opened && opened.closed)) {
			window.setTimeout(function () {
				if (!leaving) {
					window.location.reload();
				}
			}, RELOAD_MS);
		}
	}

	// The page that opened this window still shows the plugin: left for another one, it is not to be loaded again under
	// what the person types there.
	function openedByThePage() {
		try {
			return Boolean(window.opener && window.opener.document.querySelector('[data-delta-qa-connect]'));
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
		new BroadcastChannel(CHANNEL).postMessage('came back');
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

	// Read again every few seconds while a check runs, the state is written only when it changes: a screen reader says
	// each writing.
	function show(status, answer) {
		var toSay = [answer.state, answer.message, answer.link].join('\n');
		if (toSay === said) {
			return;
		}
		said = toSay;
		status.textContent = '';
		if (answer.state === 'under_way') {
			var spinner = document.createElement('span');
			spinner.className = 'spinner is-active';
			status.appendChild(spinner);
		}
		status.appendChild(document.createTextNode(answer.message));
		if (answer.link) {
			var anchor = document.createElement('a');
			anchor.href = answer.link;
			anchor.textContent = answer.linkLabel;
			if (answer.connects) {
				anchor.addEventListener('click', openWindow);
			} else {
				anchor.target = '_blank';
				anchor.rel = 'noopener';
			}
			status.appendChild(document.createTextNode(' '));
			status.appendChild(anchor);
		}
	}

	// The photo comes through this admin. Without one, the same address says why, in a sentence.
	function showPhoto(url, label) {
		var place = document.querySelector('[data-delta-qa-photo]');
		if (!place || place.getAttribute('data-delta-qa-photo') === url) {
			return;
		}
		place.setAttribute('data-delta-qa-photo', url);
		place.textContent = '';
		var img = document.createElement('img');
		img.alt = label;
		img.addEventListener('error', function () {
			fetch(url, { credentials: 'same-origin' })
				.then(function (response) {
					var sentence = (response.headers.get('Content-Type') || '').indexOf('text/plain') === 0;
					return sentence ? response.text() : settings.unread;
				})
				.catch(function () {
					return settings.unread;
				})
				.then(function (sentence) {
					place.textContent = sentence;
				});
		});
		img.src = url;
		place.appendChild(img);
	}

	// The boxes as Delta-QA keeps them, and the line that says which updates check the site. Read again while a
	// check runs, they are left as the person ticks them.
	function showBoxes(boxes) {
		var fieldset = document.querySelector('[data-delta-qa-boxes]');
		var line = document.querySelector('[data-delta-qa-auto-status]');
		var save = document.querySelector('[data-delta-qa-save]');
		if (!fieldset || !fieldset.disabled) {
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
				if (!answer.data) {
					throw new Error('This admin gave no state of the site');
				}
				if (answer.data.unlinked) {
					// The page says why the site is no longer linked, and offers to connect it.
					window.location.reload();
					return;
				}
				show(status, answer.data);
				if (!answer.success) {
					return;
				}
				showBoxes(answer.data.autoVerify);
				if (answer.data.photo) {
					showPhoto(answer.data.photo, answer.data.photoLabel);
				}
				if (answer.data.state === 'under_way') {
					window.setTimeout(function () {
						readStatus(status);
					}, POLL_MS);
				}
			})
			.catch(function () {
				show(status, { message: settings.unread });
			});
	}

	document.addEventListener('DOMContentLoaded', function () {
		if (leaveTheReturnPage()) {
			return;
		}
		document.querySelectorAll('[data-delta-qa-connect]').forEach(function (link) {
			link.addEventListener('click', openWindow);
		});
		window.addEventListener('beforeunload', function () {
			leaving = true;
		});
		window.addEventListener('focus', showWhatTheWindowDid);
		var status = document.querySelector('[data-delta-qa-status]');
		if (status && settings) {
			readStatus(status);
		}
		new BroadcastChannel(CHANNEL).addEventListener('message', function () {
			cameBack = true;
		});
	});
})();
