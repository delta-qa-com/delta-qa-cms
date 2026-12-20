/**
 * @file
 * The page the connection window comes back to: in the window, it reloads the
 * page that opened it, which shows what happened, and closes; in a tab, it
 * leaves for the page of the module.
 *
 * SPDX-FileCopyrightText: Delta-QA
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
(() => {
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

  if (openedByThePage()) {
    window.opener.location.reload();
    window.close();
    return;
  }
  window.location.replace(document.body.getAttribute('data-delta-qa-settings'));
})();
