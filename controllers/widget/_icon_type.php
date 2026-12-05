<?php

use SkynetTechnologies\AllInOneAccessibility\Classes\AioaConfig;
use SkynetTechnologies\AllInOneAccessibility\Classes\WidgetSite;

/**
 * Settings > Icon type
 * The icon visitors click to open the widget (aioa-icon-type-1 ... AioaConfig::ICON_TYPE_COUNT),
 * shown in the chosen widget color. Icons are bundled in assets/images/icons.
 */
?>
<section class="aioa-card" aria-labelledby="icon-type-title">
  <h2 id="icon-type-title">Icon type</h2>
  <p class="aioa-desc">The icon visitors click to open the widget.</p>

  <fieldset class="aioa-fieldset">
    <legend class="visually-hidden">Select icon type</legend>
    <div class="aioa-icon-grid">
      <?php for ($index = 1; $index <= AioaConfig::ICON_TYPE_COUNT; $index++) : ?>
        <div class="aioa-icon-option">
          <input type="radio" class="aioa-radio" id="edit-type-<?php echo (int) $index; ?>" name="aioa_icon_type" value="aioa-icon-type-<?php echo (int) $index; ?>" <?php echo $index === 1 ? 'checked' : ''; ?> />
          <label for="edit-type-<?php echo (int) $index; ?>" class="aioa-icon-label">
            <span class="aioa-icon"><img src="<?php echo e($iconBase); ?>aioa-icon-type-<?php echo (int) $index; ?>.svg" alt="" width="32" height="32" loading="lazy" /></span>
            <span class="visually-hidden">Type <?php echo (int) $index; ?></span>
          </label>
        </div>
      <?php endfor; ?>
    </div>
  </fieldset>
</section>
