/**
 * @file
 * The page the connection window comes back to: in the window, it reloads the
 * page that opened it, which shows what happened, and closes; in a tab, it
 * leaves for the page of the module.
 */

(() => {
  // The page that opened this window still shows the module: left for another
  // one, it is not to be loaded again under what the person types there.
  function openedByThePage() {
    try {
      return Boolean(
        window.opener &&
        window.opener.document.querySelector('[data-delta-qa-connect]'),
      );
    } catch (crossOrigin) {
      return false;
    }
  }

  // Heard by delta_qa.admin.js, in a page cut from this window.
  new BroadcastChannel('delta-qa').postMessage('came back');
  if (openedByThePage()) {
    window.opener.location.reload();
    window.close();
    return;
  }
  window.location.replace(document.body.getAttribute('data-delta-qa-settings'));
})();
