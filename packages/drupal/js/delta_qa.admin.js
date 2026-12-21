/**
 * @file
 * The page of the module: « Connect to Delta-QA » opens one window; the state
 * of the last verification is read once the page is shown, never while it
 * loads; once verified, the latest photo of the home page, read through this
 * admin. The three boxes wait disabled until Delta-QA says how they are.
 *
 * SPDX-FileCopyrightText: Delta-QA
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, drupalSettings, once) => {
  const POLL_MS = 5000;

  function show(status, message, link, linkLabel) {
    status.textContent = message;
    if (link) {
      const anchor = document.createElement('a');
      anchor.href = link;
      anchor.target = '_blank';
      anchor.rel = 'noopener';
      anchor.textContent = linkLabel;
      status.append(' ', anchor);
    }
  }

  // The photo comes through this admin, as an image or as the sentence that
  // says why there is none.
  function showPhoto(status, label, settings) {
    const place = document.createElement('p');
    place.className = 'delta-qa__photo';
    status.after(place);
    fetch(status.dataset.deltaQaPhoto, { credentials: 'same-origin' })
      .then((response) => {
        if (!response.ok) {
          return response.text().then((sentence) => {
            place.textContent = sentence;
          });
        }
        return response.blob().then((image) => {
          const img = document.createElement('img');
          img.src = URL.createObjectURL(image);
          img.alt = label;
          place.append(img);
        });
      })
      .catch(() => {
        place.textContent = settings.unreachable;
      });
  }

  // The boxes as Delta-QA keeps them, and the line that says which updates
  // launch a verification.
  function showBoxes(boxes, settings) {
    const fieldset = document.querySelector('[data-delta-qa-boxes]');
    const line = document.querySelector('[data-delta-qa-auto-status]');
    const save = document.querySelector('[data-delta-qa-save]');
    if (!fieldset || !boxes) {
      return;
    }
    const active = [];
    fieldset.querySelectorAll('[data-delta-qa-box]').forEach((input) => {
      const box = input.getAttribute('data-delta-qa-box');
      input.checked = boxes[box] === true;
      if (input.checked) {
        active.push(settings.boxes[box]);
      }
    });
    fieldset.removeAttribute('disabled');
    if (save) {
      save.removeAttribute('disabled');
    }
    if (line) {
      line.textContent =
        active.length > 0
          ? settings.autoVerifyOn.replace('@updates', active.join(', '))
          : settings.autoVerifyOff;
    }
  }

  function readStatus(status, settings) {
    // The address is in the page: its CSRF token is valid there only.
    fetch(status.dataset.deltaQaStatus, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    })
      .then((response) => response.json())
      .then((answer) => {
        if (!answer.state) {
          show(status, answer.message || settings.unreachable);
          return;
        }
        showBoxes(answer.autoVerify, settings);
        show(status, answer.message, answer.link, answer.linkLabel);
        if (answer.photo) {
          showPhoto(status, answer.photoLabel, settings);
        }
        if (answer.state === 'verifying') {
          window.setTimeout(() => readStatus(status, settings), POLL_MS);
        }
      })
      .catch(() => {
        show(status, settings.unreachable);
      });
  }

  Drupal.behaviors.deltaQaAdmin = {
    attach(context) {
      once('delta-qa-connect', '[data-delta-qa-connect]', context).forEach(
        (link) => {
          link.addEventListener('click', (event) => {
            const opened = window.open(
              link.href,
              'delta-qa-connect',
              'width=520,height=720',
            );
            // A blocked window: the link opens in this tab, and the connection
            // comes back to this page.
            if (opened) {
              event.preventDefault();
              opened.focus();
            }
          });
        },
      );
      const settings = drupalSettings.deltaQa;
      once('delta-qa-status', '[data-delta-qa-status]', context).forEach(
        (status) => {
          if (settings) {
            readStatus(status, settings);
          }
        },
      );
    },
  };
})(Drupal, drupalSettings, once);
