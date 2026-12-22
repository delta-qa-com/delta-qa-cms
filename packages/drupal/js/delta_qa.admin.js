/**
 * @file
 * The page of the module: "Connect to Delta-QA" opens one window. The state
 * of the site and the latest photo of its home page are read once the page is
 * shown, never while it loads. The three boxes wait, disabled, until Delta-QA
 * says how they are.
 */

((Drupal, drupalSettings, once) => {
  const POLL_MS = 5000;
  const RELOAD_MS = 1000;
  let opened = null;
  let cameBack = false;
  let leaving = false;
  let said = '';

  function openWindow(event) {
    opened = window.open(
      event.currentTarget.href,
      'delta-qa-connect',
      'width=520,height=720',
    );
    // A blocked window: the link opens in this tab, and the connection comes
    // back to this page.
    if (opened) {
      event.preventDefault();
      opened.focus();
    }
  }

  // The window did not show its result here: the person closed it, or a sign-in
  // page on its way cut it from this page. This one then shows what the site is
  // now — once the person comes to it, for what a gesture gives is said once, in
  // the window they look at.
  function showWhatTheWindowDid() {
    if (cameBack || (opened && opened.closed)) {
      window.setTimeout(() => {
        if (!leaving) {
          window.location.reload();
        }
      }, RELOAD_MS);
    }
  }

  // Read again every few seconds while a check runs, the state is written only
  // when it changes: a screen reader says each writing.
  function show(place, answer) {
    const address = answer.connects
      ? place.dataset.deltaQaConnectAddress
      : answer.link;
    const toSay = [answer.message, address].join('\n');
    if (toSay === said) {
      return;
    }
    said = toSay;
    place.textContent = answer.message;
    if (!address) {
      return;
    }
    const anchor = document.createElement('a');
    anchor.href = address;
    anchor.textContent = answer.linkLabel;
    if (answer.connects) {
      anchor.addEventListener('click', openWindow);
    } else {
      anchor.target = '_blank';
      anchor.rel = 'noopener';
    }
    place.append(' ', anchor);
  }

  // The photo comes through this admin. Without one, the same address says
  // why, in a sentence.
  function showPhoto(check, label, settings) {
    const place = document.querySelector('[data-delta-qa-photo]');
    if (!place || place.dataset.deltaQaCheck === check) {
      return;
    }
    place.dataset.deltaQaCheck = check;
    // The photo of a check never changes: the browser keeps it.
    const address = `${place.dataset.deltaQaPhoto}&check=${encodeURIComponent(check)}`;
    const image = document.createElement('img');
    image.alt = label;
    image.addEventListener('error', () => {
      fetch(address, { credentials: 'same-origin' })
        .then((response) => {
          const type = response.headers.get('Content-Type') || '';
          return type.startsWith('text/plain')
            ? response.text()
            : settings.unread;
        })
        .catch(() => settings.unread)
        .then((sentence) => {
          place.textContent = sentence;
        });
    });
    image.src = address;
    place.replaceChildren(image);
  }

  // The boxes as Delta-QA keeps them, and the line that says which updates
  // check the site. Read again while a check runs, they are left as the person
  // ticks them.
  function showBoxes(boxes, settings) {
    const fieldset = document.querySelector('[data-delta-qa-boxes]');
    const save = document.querySelector('[data-delta-qa-save]');
    const line = document.querySelector('.delta-qa__auto-status');
    if (!fieldset || !fieldset.disabled) {
      return;
    }
    const active = [];
    fieldset.querySelectorAll('[data-delta-qa-box]').forEach((input) => {
      const box = input.dataset.deltaQaBox;
      input.checked = boxes[box] === true;
      if (input.checked) {
        active.push(settings.boxes[box]);
      }
    });
    fieldset.disabled = false;
    save.disabled = false;
    // Drupal gives it to a button drawn disabled, and its themes then refuse
    // the mouse.
    save.classList.remove('is-disabled');
    line.textContent =
      active.length > 0
        ? settings.autoVerifyOn.replace('@updates', active.join(', '))
        : settings.autoVerifyOff;
  }

  function readState(place, settings) {
    fetch(place.dataset.deltaQaStatus, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    })
      .then((response) => response.json())
      .then((answer) => {
        if (answer.unlinked) {
          // The page says why the site is no longer linked, and offers to
          // connect it.
          window.location.reload();
          return;
        }
        show(place, answer);
        if (!answer.state) {
          return;
        }
        showBoxes(answer.autoVerify, settings);
        if (answer.check) {
          showPhoto(answer.check, answer.photoLabel, settings);
        }
        if (answer.state === 'under_way') {
          window.setTimeout(() => readState(place, settings), POLL_MS);
        }
      })
      .catch(() => {
        show(place, { message: settings.unread });
      });
  }

  Drupal.behaviors.deltaQaAdmin = {
    attach(context) {
      once('delta-qa-window', 'html').forEach(() => {
        window.addEventListener('beforeunload', () => {
          leaving = true;
        });
        window.addEventListener('focus', showWhatTheWindowDid);
        // Told by delta_qa.return.js.
        new BroadcastChannel('delta-qa').addEventListener('message', () => {
          cameBack = true;
        });
      });
      once('delta-qa-connect', '[data-delta-qa-connect]', context).forEach(
        (link) => link.addEventListener('click', openWindow),
      );
      once('delta-qa-status', '[data-delta-qa-status]', context).forEach(
        (place) => readState(place, drupalSettings.deltaQa),
      );
    },
  };
})(Drupal, drupalSettings, once);
