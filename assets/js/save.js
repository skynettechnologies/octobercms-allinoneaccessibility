/**
 * ---------------------------------------------------------------------------
 * save.js - "Save Changes"
 * ---------------------------------------------------------------------------
 * Sends the settings to Skynet through the authenticated October CMS backend route.
 * The website is always registered by the time the settings are shown (app.js).
 * When the backend session has ended, the message says so and offers to reload the page.
 */
(function (AIOA) {
  'use strict';

  const { $ } = AIOA.util;

  function save() {
    const params = AIOA.form.collect();
    if (!params) {
      return; // invalid form, the problem is already shown
    }

    const button = $('#submit');
    AIOA.ui.setBusy(button, true, 'Saving…');

    AIOA.api.route('saveWidgetSettings', params)
      .then(() => {
        AIOA.form.setDirty(false);
        AIOA.ui.toast('success', 'Settings saved successfully!', 'It may take a few seconds for changes to appear on your website.');
      })
      .catch((err) => {
        console.error('AJAX error:', err);
        if (err && err.sessionExpired) {
          AIOA.ui.toast('error', 'Your session has expired.', 'Your settings were not saved. Reload the page and sign in again, then save your changes.',
            { href: window.location.href, label: 'Reload page', sameTab: true });
          return;
        }
        AIOA.ui.toast('error', 'Something went wrong.', 'Your settings were not saved. ' +
          (err instanceof TypeError ? 'Please check your connection and try again.' : 'Please try again.'));
      })
      .finally(() => AIOA.ui.setBusy(button, false));
  }

  $('#submit').addEventListener('click', save);
})(window.SkynetAccessibilityWidget);
