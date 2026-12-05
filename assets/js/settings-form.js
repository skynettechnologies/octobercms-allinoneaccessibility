/**
 * ---------------------------------------------------------------------------
 * settings-form.js - the widget settings form
 * ---------------------------------------------------------------------------
 *   AIOA.form.settingsFrom(result)  API response -> settings with defaults
 *   AIOA.form.fill(settings)        put settings into the form
 *   AIOA.form.collect()             validate + read the form as API parameters
 *                                   (+ the Paid Features tab on a paid plan, see paid-features.js).
 *                                   Every problem is shown at once: the fields are marked in red,
 *                                   the first one's tab opens and one message names them all.
 *   AIOA.form.setDirty(bool)        "You have unsaved changes" indicator
 * Also handles the color picker, the preset / custom switches and the
 * live previews (icon images, mini website, --widget-color).
 */
(function (AIOA, document) {
  'use strict';

  const { $, $$, parseHex, checkedValue, checkRadio, positionValue, wholeNumber, wholeNumberField } = AIOA.util;
  const state = AIOA.state;
  const config = AIOA.config;

  const SIZE_MIN = 20;
  const SIZE_MAX = 150;

  /** Rule for a number field: a whole number from min to max */
  const wholeIn = (min, max) => (input) => {
    const value = wholeNumber(input.value, null);
    return value !== null && value >= min && value <= max;
  };

  // Exact position: both values are required while "Set an exact position in pixels" is on
  // (0 is a value, an empty field is not)
  const positionFields = AIOA.util.requiredFields(
    [$('#custom_position_x_value'), $('#custom_position_y_value')],
    $('#custom-position-error'),
    'Enter a horizontal and a vertical position from 0 to ' + AIOA.util.OFFSET_MAX + ' px.',
    wholeIn(0, AIOA.util.OFFSET_MAX)
  );

  // Exact icon size: a whole number from 20 to 150 px while "Set an exact size in pixels" is on
  const sizeField = AIOA.util.requiredFields(
    [$('#widget_icon_size_custom')],
    $('#size-error'),
    'Enter an exact icon size from ' + SIZE_MIN + ' to ' + SIZE_MAX + ' px.',
    wholeIn(SIZE_MIN, SIZE_MAX)
  );

  /* =========================================================================
   * Settings <-> form
   * ======================================================================= */

  /** Normalize a widget settings response; anything missing falls back to the defaults */
  function settingsFrom(result) {
    const defaults = config.defaults;
    return {
      widget_position: positionValue(result.widget_position) || defaults.widget_position,
      widget_color_code: result.widget_color_code || defaults.widget_color_code,
      widget_icon_type: result.widget_icon_type || defaults.widget_icon_type,
      widget_icon_size: result.widget_icon_size || defaults.widget_icon_size,
      widget_size: result.widget_size || defaults.widget_size,
      widget_icon_size_custom: wholeNumber(result.widget_icon_size_custom, '') || '',
      // null = not saved for that side; 0 is a saved value
      widget_position_top: wholeNumber(result.widget_position_top, null),
      widget_position_bottom: wholeNumber(result.widget_position_bottom, null),
      widget_position_left: wholeNumber(result.widget_position_left, null),
      widget_position_right: wholeNumber(result.widget_position_right, null)
    };
  }

  /**
   * The saved side of one axis: [value, direction]. Only one side is saved at a time; 0 px is a
   * saved value too. When both sides hold a value, the one above 0 wins, otherwise the first.
   */
  function savedOffset(first, firstDirection, second, secondDirection) {
    const hasFirst = first !== null;
    const hasSecond = second !== null;
    if (hasFirst && hasSecond) {
      return first > 0 || !(second > 0) ? [first, firstDirection] : [second, secondDirection];
    }
    if (hasFirst) {
      return [first, firstDirection];
    }
    if (hasSecond) {
      return [second, secondDirection];
    }
    return [0, firstDirection]; // nothing saved: 0 px, default direction
  }

  /** Put settings into the form. state.customPosition / customSize must be set first. */
  function fill(settings) {
    $('#custom-position-switcher').checked = state.customPosition === 1;
    $('#custom-size-switcher').checked = state.customSize === 1;
    syncCustomPosition();
    syncCustomSize();

    setColor(settings.widget_color_code);

    checkRadio('position', settings.widget_position);
    updateMiniWidget();
    checkRadio('widget_size', settings.widget_size);
    checkRadio('aioa_icon_type', settings.widget_icon_type);
    checkRadio('aioa_icon_size', settings.widget_icon_size);
    updateIconImages(settings.widget_icon_type);

    $('#widget_icon_size_custom').value = settings.widget_icon_size_custom;

    // Exact offsets: the saved side of each axis (right / bottom by default)
    const [x, xDirection] = savedOffset(settings.widget_position_right, 'cust-pos-to-the-right',
      settings.widget_position_left, 'cust-pos-to-the-left');
    $('#custom_position_x_value').value = x;
    $('#custom_position_x_dir').value = xDirection;

    const [y, yDirection] = savedOffset(settings.widget_position_bottom, 'cust-pos-to-the-lower',
      settings.widget_position_top, 'cust-pos-to-the-upper');
    $('#custom_position_y_value').value = y;
    $('#custom_position_y_dir').value = yDirection;

    positionFields.reset();
    sizeField.reset();
  }

  /**
   * Every problem of the form (this tab and, on a paid plan, the Paid Features tab):
   * [{ field, tab, name, title, text }]. Invalid fields are marked in red.
   */
  function validate() {
    const problems = [];

    if (!parseHex($('#colorcode').value)) {
      setColorError(true);
      problems.push({ field: $('#colorcode'), tab: 'appearance', name: 'Widget color',
        title: 'Invalid color', text: 'Enter a valid hex color code, for example FF5733.' });
    }

    // Exact position: an empty field is never saved as 0
    const badOffset = state.customPosition === 1 ? positionFields.check() : null;
    if (badOffset) {
      problems.push({ field: badOffset, tab: 'appearance', name: 'Widget position',
        title: 'Position missing', text: 'Enter the exact position (0 - 250 px), or turn off "Set an exact position in pixels".' });
    }

    const badSize = state.customSize === 1 ? sizeField.check() : null;
    if (badSize) {
      problems.push({ field: badSize, tab: 'appearance', name: 'Icon size for desktop',
        title: 'Invalid icon size', text: 'Enter an exact icon size from ' + SIZE_MIN + ' to ' + SIZE_MAX + ' px.' });
    }

    // Paid Features: paid plans only
    return state.isPaid ? problems.concat(AIOA.paid.validate()) : problems;
  }

  /** "A", "A and B", "A, B and C" */
  function joinNames(names) {
    return names.length > 1 ? names.slice(0, -1).join(', ') + ' and ' + names[names.length - 1] : names[0];
  }

  /** Point the admin at what needs a fix: the first problem's tab and field, and one toast for all of them */
  function report(problems) {
    const first = problems[0];
    AIOA.tabs.select(first.tab);
    first.field.focus();
    if (problems.length === 1) {
      AIOA.ui.toast('error', first.title, first.text);
    } else {
      AIOA.ui.toast('error', 'Check the fields marked in red', joinNames(problems.map((p) => p.name)) + ' need a fix before you can save.');
    }
  }

  /**
   * Validate the form and build the parameters for widget-setting-update-platform.
   * Shows what is wrong (every problem at once) and returns null when the form is invalid.
   */
  function collect() {
    const problems = validate();
    if (problems.length) {
      report(problems);
      return null;
    }

    const hex = parseHex($('#colorcode').value);

    // Whole pixels only (the fields never hold decimals, see wholeNumberField)
    const widget_icon_size_custom = String(wholeNumber($('#widget_icon_size_custom').value, ''));

    // Exact offsets: only the chosen direction of each axis is sent
    const custom_position_x = wholeNumber($('#custom_position_x_value').value, 0);
    const custom_position_y = wholeNumber($('#custom_position_y_value').value, 0);
    const x_position_direction = $('#custom_position_x_dir').value;
    const y_position_direction = $('#custom_position_y_dir').value;

    let widget_position_right = null;
    let widget_position_left = null;
    let widget_position_top = null;
    let widget_position_bottom = null;

    if (x_position_direction === 'cust-pos-to-the-right') {
      widget_position_right = custom_position_x;
    } else if (x_position_direction === 'cust-pos-to-the-left') {
      widget_position_left = custom_position_x;
    }

    if (y_position_direction === 'cust-pos-to-the-lower') {
      widget_position_bottom = custom_position_y;
    } else if (y_position_direction === 'cust-pos-to-the-upper') {
      widget_position_top = custom_position_y;
    }

    const params = {
      u: state.activeDomain,
      widget_position: checkedValue('position'),
      is_widget_custom_position: state.customPosition,
      is_widget_custom_size: state.customSize,
      widget_color_code: '#' + hex,
      widget_icon_type: checkedValue('aioa_icon_type'),
      widget_icon_size: checkedValue('aioa_icon_size'),
      widget_size: checkedValue('widget_size'),
      widget_icon_size_custom: widget_icon_size_custom,
      widget_position_right: widget_position_right,
      widget_position_left: widget_position_left,
      widget_position_top: widget_position_top,
      widget_position_bottom: widget_position_bottom
    };

    // Paid Features: paid plans only (the tab holds the saved values by then, see app.js)
    if (state.isPaid) {
      Object.assign(params, AIOA.paid.collect());
    }

    return params;
  }

  /* =========================================================================
   * Previews and switches
   * ======================================================================= */

  /** Show the selected icon type in every preview image (.iconimg) */
  function updateIconImages(iconType) {
    $$('.iconimg').forEach((img) => {
      img.src = config.iconBase + iconType + '.svg';
    });
  }

  /** Move the icon in the "Your website" preview to the selected position */
  function updateMiniWidget() {
    const input = AIOA.root.querySelector('input[name="position"]:checked');
    if (input) {
      $('#mini-widget').style.setProperty('--gx', input.dataset.gx);
      $('#mini-widget').style.setProperty('--gy', input.dataset.gy);
    }
  }

  /** Preset position grid <-> exact offsets */
  function syncCustomPosition() {
    const on = $('#custom-position-switcher').checked;
    state.customPosition = on ? 1 : 0;
    $('#custom-position-controls').hidden = !on;
    $('#position_html').hidden = on;
    if (!on) {
      positionFields.reset();
    }
  }

  /** Preset icon sizes <-> exact size */
  function syncCustomSize() {
    const on = $('#custom-size-switcher').checked;
    state.customSize = on ? 1 : 0;
    $('#custom-size-controls').hidden = !on;
    $('#select_icon_size').hidden = on;
    if (!on) {
      sizeField.reset();
    }
  }

  /* =========================================================================
   * Color picker
   * ======================================================================= */

  function setColorError(show) {
    $('#colorcode-error').hidden = !show;
    $('#colorcode').setAttribute('aria-invalid', show ? 'true' : 'false');
    $('[data-for="colorcode"]').classList.toggle('is-invalid', show);
  }

  /**
   * Apply a color to the picker, the presets and the live preview (--widget-color).
   * @param {string} value   any hex format; invalid values fall back to the default color
   * @param {boolean} keepText leave the hex field as typed (while the admin is typing)
   */
  function setColor(value, keepText) {
    const hex = parseHex(value) || config.defaultColor;
    if (!keepText) {
      $('#colorcode').value = hex;
    }
    $('#colorpicker').value = '#' + hex.toLowerCase();
    AIOA.root.style.setProperty('--widget-color', '#' + hex);
    setColorError(false);
    $$('.aioa-preset').forEach((btn) => {
      btn.setAttribute('aria-pressed', String(btn.dataset.color === hex));
    });
  }

  /* =========================================================================
   * Save bar: unsaved changes indicator
   * ======================================================================= */

  function setDirty(dirty) {
    $('#savebar').classList.toggle('is-dirty', dirty);
    $('#save-state-text').textContent = dirty ? 'You have unsaved changes' : 'All changes saved';
  }

  /* =========================================================================
   * Event listeners
   * ======================================================================= */

  // Color picker, hex field, presets, reset
  $('#colorpicker').addEventListener('input', (e) => setColor(e.target.value));

  $('#colorcode').addEventListener('input', (e) => {
    const clean = e.target.value.replace(/[^0-9a-f]/gi, '').slice(0, 6).toUpperCase();
    if (clean !== e.target.value) {
      e.target.value = clean;
    }
    if (clean.length === 6) {
      setColor(clean, true);
    }
  });

  $('#colorcode').addEventListener('blur', (e) => {
    const hex = parseHex(e.target.value);
    if (hex) {
      setColor(hex);
    } else {
      setColorError(true);
    }
  });

  $$('.aioa-preset').forEach((btn) => {
    btn.addEventListener('click', () => {
      setColor(btn.dataset.color);
      setDirty(true);
    });
  });

  $('#color-reset').addEventListener('click', () => {
    setColor(config.defaultColor);
    setDirty(true);
  });

  // Any change marks the form as unsaved; Enter must not submit the form
  $('#widget-form').addEventListener('input', () => setDirty(true));
  $('#widget-form').addEventListener('change', () => setDirty(true));
  $('#widget-form').addEventListener('submit', (e) => e.preventDefault());

  // Preset / custom switches
  $('#custom-position-switcher').addEventListener('change', syncCustomPosition);
  $('#custom-size-switcher').addEventListener('change', syncCustomSize);

  // Whole pixels only: exact offsets kept within 0 - 250 px while typing,
  // the exact icon size (20 - 150 px) is checked when saving
  ['#custom_position_x_value', '#custom_position_y_value'].forEach((selector) => {
    wholeNumberField($(selector), AIOA.util.OFFSET_MAX);
  });
  wholeNumberField($('#widget_icon_size_custom'));

  // Live previews
  $$('input[name="position"]').forEach((radio) => {
    radio.addEventListener('change', updateMiniWidget);
  });

  $$('input[name="aioa_icon_type"]').forEach((radio) => {
    radio.addEventListener('change', () => updateIconImages(radio.value));
  });

  AIOA.form = {
    settingsFrom: settingsFrom,
    fill: fill,
    collect: collect,
    setDirty: setDirty
  };
})(window.SkynetAccessibilityWidget, document);
