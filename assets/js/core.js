/**
 * ---------------------------------------------------------------------------
 * core.js - shared namespace, configuration, state and helpers
 * ---------------------------------------------------------------------------
 * Loaded first. Every other script works through the settings namespace:
 *
 *   AIOA.config    fixed values (icon folder, API URLs, default settings)
 *   AIOA.state     values that change while the page is open
 *   AIOA.util      DOM and validation helpers
 *   AIOA.storage   localStorage that never throws
 *   AIOA.api       requests to the plugin's backend route (controllers/Widget.php, action "api")
 */
(function (window, document) {
  'use strict';

  const root = document.getElementById('skynetaccessibility-settings');
  const AIOA = window.SkynetAccessibilityWidget = { root };
  const boot = window.SkynetAccessibilityWidgetConfig;

  /* ---------- Configuration ---------- */

  AIOA.config = {
    iconBase: boot.iconBase || 'assets/images/icons/', // bundled icons (assets/images/icons)
    defaultColor: boot.defaultColor || '420083',
    routeUrl: boot.routeUrl,
    geoApiUrl: boot.geoApiUrl || 'https://ipapi.co/json', // EU check (in_eu), only before a website is registered

    // Used until the settings of a registered website are loaded
    defaults: {
      widget_position: 'bottom_right',
      widget_color_code: '#' + (boot.defaultColor || '420083'),
      widget_icon_type: 'aioa-icon-type-1',
      widget_icon_size: 'aioa-default-icon',
      widget_size: 0
    }
  };

  /* ---------- Helpers ---------- */

  const util = AIOA.util = {
    // Website host: a domain name or "localhost", never an IP address (same rules as the server's isValidDomain)
    DOMAIN_RE: /^(?:localhost|(?=.{3,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63})$/,

    /** First element that matches a CSS selector */
    $(selector) {
      return root.querySelector(selector);
    },

    /** Every element that matches a CSS selector, as an array */
    $$(selector) {
      return Array.from(root.querySelectorAll(selector));
    },

    /** "https://www.Example.com/shop" -> "www.example.com" (same rules as the server's normalizeDomain) */
    normalizeDomain(value) {
      return String(value || '').trim().toLowerCase()
        .replace(/^[a-z][a-z0-9+.-]*:\/\//, '') // scheme
        .replace(/[/?#].*$/, '')               // path, query, hash
        .replace(/:\d+$/, '')                  // port
        .replace(/^\.+|\.+$/g, '');
    },

    /** "#abc" / "aabbcc" -> "AABBCC", or null when the value is not a hex color */
    parseHex(value) {
      let hex = String(value || '').trim().replace(/^#/, '');
      if (/^[0-9a-f]{3}$/i.test(hex)) {
        hex = hex.split('').map((c) => c + c).join('');
      }
      return /^[0-9a-f]{6}$/i.test(hex) ? hex.toUpperCase() : null;
    },

    /** Value of the checked radio button in a group, or '' */
    checkedValue(name) {
      const input = root.querySelector('input[name="' + name + '"]:checked');
      return input ? input.value : '';
    },

    /** Check the radio button with the given value (ignored when it doesn't exist) */
    checkRadio(name, value) {
      const input = root.querySelector('input[name="' + name + '"][value="' + CSS.escape(String(value)) + '"]');
      if (input) {
        input.checked = true;
      }
    },

    /**
     * Saved widget position -> grid value. Older saves use the spelling
     * "middel_left" / "middel_right"; the grid uses "middle_left" / "middle_right".
     */
    positionValue(value) {
      return String(value || '').replace(/^middel_/, 'middle_');
    },

    /** Whole number from a field or API value ("40", 40.7, "0.500" -> 40, 40, 0); fallback when empty or not a number */
    wholeNumber(value, fallback) {
      if (value === null || value === undefined || String(value).trim() === '') {
        return fallback;
      }
      const number = Math.trunc(Number(value));
      return Number.isFinite(number) ? number : fallback;
    },

    // Largest exact position offset in px
    OFFSET_MAX: 250,

    /**
     * Fields that must hold a valid value before saving, such as an exact position ("0" is a
     * value, an empty field is not) or an exact icon size. isValid(input) is the rule; without
     * it a field only has to be filled in. Returns { check, reset }:
     *   check()  marks each invalid field (red border, aria-invalid), puts message in the
     *            error element under them and returns the first invalid field, or null
     *   reset()  clears the marks and the message
     * Once the message is shown, the marks follow what the admin types.
     */
    requiredFields(inputs, error, message, isValid) {
      const valid = isValid || ((input) => input.value.trim() !== '');
      const mark = (input, invalid) => {
        input.setAttribute('aria-invalid', invalid ? 'true' : 'false');
        const box = root.querySelector('[data-for="' + input.id + '"]');
        if (box) {
          box.classList.toggle('is-invalid', invalid);
        }
      };
      // The error element stays empty while hidden, so screen readers never read a stale message
      const show = (text) => {
        error.textContent = text;
        error.hidden = !text;
      };
      const check = () => {
        const invalid = inputs.filter((input) => !valid(input));
        inputs.forEach((input) => mark(input, invalid.includes(input)));
        show(invalid.length ? message : '');
        return invalid[0] || null;
      };
      const reset = () => {
        inputs.forEach((input) => mark(input, false));
        show('');
      };
      inputs.forEach((input) => {
        input.addEventListener('input', () => {
          if (!error.hidden) {
            check();
          }
        });
      });
      return { check: check, reset: reset };
    },

    /**
     * Whole numbers only in a number field: ".", ",", "e", "+" and "-" can't be typed, and a
     * pasted or dropped value such as "0.500" becomes a whole number (0). With max, the value
     * is also kept between 0 and max while typing.
     */
    wholeNumberField(input, max) {
      input.addEventListener('keydown', (e) => {
        if (!e.ctrlKey && !e.metaKey && ['.', ',', 'e', 'E', '+', '-'].includes(e.key)) {
          e.preventDefault();
        }
      });
      const normalize = () => {
        let number = util.wholeNumber(input.value, null);
        if (number === null) {
          return; // empty
        }
        if (max !== undefined) {
          number = Math.min(Math.max(number, 0), max);
        }
        if (String(number) !== input.value) {
          input.value = number;
        }
      };
      input.addEventListener('input', normalize);
      input.addEventListener('change', normalize);
    }
  };

  /* ---------- Storage ---------- */

  AIOA.storage = {
    get(key) {
      try { return window.localStorage.getItem(key) || ''; } catch (e) { return ''; }
    },
    set(key, value) {
      try { window.localStorage.setItem(key, value); } catch (e) { /* storage blocked */ }
    },
    remove(key) {
      try { window.localStorage.removeItem(key); } catch (e) { /* storage blocked */ }
    }
  };

  /* ---------- State ---------- */

  const domain = util.normalizeDomain(boot.domain || '');
  const activeDomain = domain !== 'localhost' && util.DOMAIN_RE.test(domain) ? domain : '';

  AIOA.state = {
    activeDomain: activeDomain, // website whose settings are shown ('' = none found)
    isPaid: false,              // true for a paid plan: Paid Features and Accessibility Score are unlocked
    customPosition: 0,          // 1 = exact offsets instead of the preset positions
    customSize: 0               // 1 = exact icon size instead of the preset sizes
  };

  /* ---------- API ---------- */

  /**
   * The October CMS backend session has ended (signed out, or no request for longer than the
   * session lifetime): October answers 403 "Invalid security token" (backend:token-mismatch),
   * 401, or sends the request to the sign-in page.
   */
  function sessionEnded(res, text) {
    return res.status === 401 ||
      (res.status === 403 && /token-mismatch|Invalid security token/i.test(text)) ||
      (res.redirected && /\/auth\/signin/.test(res.url));
  }

  /**
   * POST form fields and resolve with the parsed JSON (or the raw text).
   * null / undefined values are sent as empty strings.
   * Errors: err.sessionExpired is true when the backend session has ended; err.message is the
   * server's "error" text when it sent one.
   */
  function post(url, data) {
    const body = new URLSearchParams();
    Object.keys(data).forEach((key) => {
      const value = data[key];
      body.append(key, value === null || value === undefined ? '' : value);
    });

    return fetch(url, {
      method: 'POST',
      body: body,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    }).then((res) => res.text().then((text) => {
      if (sessionEnded(res, text)) {
        const err = new Error('Your October CMS session has expired. Reload the page and sign in again, then save your changes.');
        err.sessionExpired = true;
        throw err;
      }
      let json = null;
      try { json = JSON.parse(text); } catch (e) { /* not JSON */ }
      if (!res.ok) {
        throw new Error(json && typeof json.error === 'string' && json.error ? json.error : 'Request failed (' + res.status + ')');
      }
      return json !== null ? json : text;
    }));
  }

  AIOA.api = {
    route(operation, data) {
      return post(AIOA.config.routeUrl, Object.assign({}, data, {
        operation: operation,
        _token: boot.token // October CMS CSRF token
      }));
    }
  };
})(window, document);
