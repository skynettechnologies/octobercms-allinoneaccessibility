<?php

use SkynetTechnologies\AllInOneAccessibility\Controllers\Widget;

/**
 * Settings > All in One Accessibility > Widget setting
 * The settings are loaded by assets/js/app.js. The widget is on while the plugin is enabled
 * (Settings > Software Updates > Manage Plugins); the page itself has no on / off switch.
 */
?>
<div id="skynetaccessibility-settings">
  <div class="aioa-page">

    <?= $this->makePartial('header') ?>

    <div>
      <?= $this->makePartial('status') ?>

      <!-- Settings (shown once loading has finished) -->
      <div id="settings_block" hidden>
        <?= $this->makePartial('upgrade_banner') ?>
        <?= $this->makePartial('paid_banner') ?>
        <?= $this->makePartial('site_strip') ?>
        <?= $this->makePartial('settings_form') ?>
      </div>
    </div>
  </div>

  <!-- Toast notifications (assets/js/ui.js) -->
  <div class="aioa-toasts" id="toasts" aria-live="polite"></div>
</div>

<script>window.SkynetAccessibilityWidgetConfig = <?= json_encode($bootConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<?php foreach (Widget::SCRIPTS as $script): ?>
  <script src="<?= e($scriptBase . $script . '.js?v=' . Widget::assetVersion('js/' . $script . '.js')) ?>"></script>
<?php endforeach ?>
