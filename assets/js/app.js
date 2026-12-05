/**
 * ---------------------------------------------------------------------------
 * app.js - loads the widget settings and starts the page
 * ---------------------------------------------------------------------------
 * Loaded last. The website domain comes from the October CMS application URL
 * (APP_URL), or from the address the backend is opened on.
 *
 * 1. The server route (action fetchWidgetSettings) loads its settings. It never
 *    registers anything.
 * 2. A website that is not registered yet answers {"not_registered": true}. Only then
 *    the page asks ipapi.co whether the admin is in the EU, and registers the
 *    free widget (action registerDomain -> add-user-domain) with:
 *      no_required_eu  0 = EU (ipapi.co in_eu: true)
 *                      1 = not EU (in_eu: false, or ipapi.co did not answer)
 *      name            admin name, or the website
 *      email           admin email, or no-reply@<website>
 * 3. Then the settings are shown.
 *
 * ipapi.co and registerDomain are each requested at most once per page. After a
 * website has been sent for registration, the page does not send it again for
 * 10 minutes, not on "Try again" and not after a reload (localStorage
 * "aioa-registered:<website>"); it only loads the settings again.
 */
(function (AIOA, window) {
  'use strict';

  const { $ } = AIOA.util;
  const state = AIOA.state;

  const REGISTERED_KEY = 'aioa-registered:';
  const REGISTER_AGAIN_AFTER = 10 * 60 * 1000; // ms: no second registration of a website before this
  const GEO_TIMEOUT = 8000;                    // ms to wait for ipapi.co

  let registerSent = false; // registerDomain was requested on this page
  let euRequest = null;     // the one ipapi.co request of this page

  /** Show the error view; Try again only helps when there is a website to load */
  function showError(message, title) {
    $('#error-title').textContent = title || 'We couldn\'t load your widget settings';
    $('#error-message').textContent = message;
    $('#retry-btn').hidden = !state.activeDomain;
    AIOA.ui.setView('error_block');
  }

  /** Route answer -> result, or an error (err.pending: the website is still being set up) */
  function checkResult(result) {
    if (!result || typeof result !== 'object') {
      throw new Error('Unexpected response from the server.');
    }
    if (result.error) {
      const err = new Error(result.error);
      err.pending = result.pending === true;
      throw err;
    }
    return result;
  }

  /** Load state.activeDomain, registering it first when it is not registered yet */
  function loadSettings() {
    if (!state.activeDomain) {
      showError('Set APP_URL to your website address, or open the backend on your website\'s domain, before setting up the widget.',
        'A valid domain is required');
      return;
    }

    AIOA.ui.setView('load');

    AIOA.api.route('fetchWidgetSettings', { url: state.activeDomain })
      .then(checkResult)
      .then((result) => (result.not_registered ? registerWebsite() : result))
      .then(applyResult)
      .catch((err) => {
        console.error('Error:', err);
        if (err.pending) {
          showError(err.message, 'Your widget is being set up');
        } else if (err.sessionExpired) {
          showError(err.message, 'Your session has expired');
        } else {
          showError(err instanceof TypeError ? 'Please check your connection and try again.' : (err.message || 'Please try again.'));
        }
      });
  }

  /* ---------- Registration (at most once) ---------- */

  function registeredRecently() {
    const sentAt = Number(AIOA.storage.get(REGISTERED_KEY + state.activeDomain)) || 0;
    return sentAt > 0 && Date.now() - sentAt < REGISTER_AGAIN_AFTER;
  }

  /** Register the free widget for state.activeDomain and resolve with its settings */
  function registerWebsite() {
    if (registerSent || registeredRecently()) {
      const err = new Error('Your website was just registered, and its settings are not ready yet. Please try again in a moment.');
      err.pending = true;
      return Promise.reject(err);
    }
    registerSent = true;
    AIOA.storage.set(REGISTERED_KEY + state.activeDomain, String(Date.now()));

    return noRequiredEu()
      .then((noRequiredEuValue) => AIOA.api.route('registerDomain', {
        no_required_eu: noRequiredEuValue
      }))
      .then(checkResult);
  }

  /**
   * Is the admin in the EU? ipapi.co, at most once per page.
   * Resolves with no_required_eu: 0 when in_eu is true, otherwise 1 (also when ipapi.co fails).
   */
  function noRequiredEu() {
    if (!euRequest) {
      const controller = new AbortController();
      const timer = window.setTimeout(() => controller.abort(), GEO_TIMEOUT);
      euRequest = window.fetch(AIOA.config.geoApiUrl, { credentials: 'omit', signal: controller.signal })
        .then((res) => res.json())
        .then((data) => (data && data.in_eu === true ? 0 : 1))
        .catch(() => 1)
        .finally(() => window.clearTimeout(timer));
    }
    return euRequest;
  }

  /* ---------- Settings ---------- */

  /** Show the saved settings, the plan (notice, tab order and locks) and the site line */
  function applyResult(result) {
    AIOA.storage.remove(REGISTERED_KEY + state.activeDomain); // registered: nothing left to wait for

    state.customPosition = Number(result.is_widget_custom_position) === 1 ? 1 : 0;
    state.customSize = Number(result.is_widget_custom_size) === 1 ? 1 : 0;

    AIOA.form.fill(AIOA.form.settingsFrom(result));
    AIOA.paid.fill(result);
    AIOA.plan.render(result.is_free_widget);
    AIOA.form.setDirty(false);
    AIOA.ui.setView('settings_block');

    // Paid plan: load check-website now, so the dashboard buttons open the automatic
    // sign-in link directly and the score card gets the alt text counts.
    // A canceled trial can still appear paid in the widget settings response.
    if (state.isPaid) {
      loadWebsiteStatus()
        .then((result) => {
          if (result.canceled === true) {
            AIOA.plan.render(0, true);
          }
        })
        .catch(() => {
          // The score card shows the scanner's alt text value; a click on a dashboard
          // button tries again
          sendAltText(null);
        });
    }
  }

  /* ---------- Dashboard buttons ---------- */

  // "Dashboard", "Renew Plan" (plan expired) and "Login to your account" (plan canceled)
  // open the automatic sign-in link from check-website ("manage_domain").
  const DASHBOARD_LINKS = ['#skynet-dashboard-link', '#score-renew-link', '#skynet-account-login'];
  let dashboardLink = '';      // the automatic sign-in link, once loaded
  let dashboardRequest = null; // the request in progress

  /** Alt text counts for the score card (score.js): a ratio, or null to use the scanner's value */
  function sendAltText(altText) {
    AIOA.root.dispatchEvent(new CustomEvent('aioa:alt-text', { detail: { altText: altText } }));
  }

  /** Ask the server route for check-website (getWebsiteStatus): the link goes on the
   *  dashboard buttons, the alt text counts to the score card */
  function loadWebsiteStatus() {
    if (!dashboardRequest) {
      dashboardRequest = AIOA.api.route('getWebsiteStatus')
        .then((result) => {
          if (!result || typeof result !== 'object' || result.error) {
            throw new Error((result && result.error) || 'Unexpected response from the server.');
          }
          if (/^https:\/\//i.test(result.link || '')) {
            dashboardLink = result.link;
            DASHBOARD_LINKS.forEach((selector) => {
              $(selector).href = dashboardLink;
            });
          }
          sendAltText(result.alt_text && typeof result.alt_text === 'object' ? result.alt_text : null);
          return result;
        })
        .finally(() => {
          dashboardRequest = null;
        });
    }
    return dashboardRequest;
  }

  // Clicked before the link was loaded (Skynet takes about 15 seconds) or after its request
  // failed: open the tab right away, so the browser does not block it, and send it to the
  // link once it is loaded. Without a link from Skynet, the tab opens the regular sign-in
  // page (the button's href).
  DASHBOARD_LINKS.forEach((selector) => {
    const button = $(selector);
    button.addEventListener('click', (e) => {
      if (dashboardLink) {
        return; // the href already is the automatic sign-in link
      }
      e.preventDefault();
      const fallback = button.href;
      const tab = window.open('', '_blank');
      if (!tab) {
        window.location.href = fallback;
        return;
      }
      tab.opener = null;
      try {
        tab.document.title = 'Opening your dashboard…';
        tab.document.body.style.font = '16px/1.5 system-ui, sans-serif';
        tab.document.body.style.margin = '40px';
        tab.document.body.textContent = 'Opening your All in One Accessibility dashboard…';
      } catch (err) {
        // The tab still opens the dashboard
      }
      loadWebsiteStatus()
        .catch(() => null)
        .then(() => {
          tab.location.href = dashboardLink || fallback;
        });
    });
  });

  $('#retry-btn').addEventListener('click', loadSettings);

  /* ---------- Session ---------- */

  // October CMS ends the backend session after a while without requests (SESSION_LIFETIME,
  // 120 minutes by default); saving then fails. While there are unsaved changes, the page
  // keeps the session alive so the changes can still be saved.
  const KEEP_ALIVE_EVERY = 10 * 60 * 1000; // ms
  window.setInterval(() => {
    if ($('#savebar').classList.contains('is-dirty')) {
      AIOA.api.route('keepAlive').catch(() => {
        // Already ended: saving shows "Your session has expired"
      });
    }
  }, KEEP_ALIVE_EVERY);

  /* ---------- Start ---------- */

  loadSettings();
})(window.SkynetAccessibilityWidget, window);
