<?php

use SkynetTechnologies\AllInOneAccessibility\Classes\AioaConfig;
use SkynetTechnologies\AllInOneAccessibility\Classes\WidgetSite;

/**
 * Tabs + widget settings form. Each Appearance Design section is its own partial
 * (_color, _widget_size, _position, _icon_type, _icon_size), the paid tabs are
 * _paid_features.php and _accessibility_score.php.
 * The form is read and filled by assets/js/settings-form.js (+ paid-features.js)
 * and saved by assets/js/save.js. The save bar shows on Appearance Design, and on Paid Features
 * on a paid plan (assets/js/tabs.js).
 */
?>
<?= $this->makePartial('tabs') ?>

<form id="widget-form" name="widget-form" class="aioa-form" novalidate>

  <!-- Appearance Design -->
  <div class="aioa-tabpanel" role="tabpanel" id="panel-appearance" aria-labelledby="tab-appearance" tabindex="0">
    <div class="aioa-columns">
      <?= $this->makePartial('color') ?>
      <?= $this->makePartial('widget_size') ?>
    </div>

    <?= $this->makePartial('position') ?>
    <?= $this->makePartial('icon_type') ?>
    <?= $this->makePartial('icon_size') ?>
  </div>

  <!-- Paid Features -->
  <div class="aioa-tabpanel" role="tabpanel" id="panel-paid" aria-labelledby="tab-paid" tabindex="0" hidden>
    <?= $this->makePartial('paid_features') ?>
  </div>

  <!-- Accessibility Score -->
  <div class="aioa-tabpanel" role="tabpanel" id="panel-score" aria-labelledby="tab-score" tabindex="0" hidden>
    <?= $this->makePartial('accessibility_score') ?>
  </div>

  <!-- Save bar (Appearance Design, and Paid Features on a paid plan); stays at the bottom of the screen while scrolling -->
  <div id="save-area">
    <?= $this->makePartial('save_bar') ?>
  </div>

</form>
