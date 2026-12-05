<?php

use SkynetTechnologies\AllInOneAccessibility\Classes\AioaConfig;
use SkynetTechnologies\AllInOneAccessibility\Classes\WidgetSite;

/**
 * Paid Features tab. Read, filled and checked by assets/js/paid-features.js and
 * saved together with the Appearance Design settings (paid plans only).
 * Free plan: the content is blurred and inert, with the
 * upgrade overlay on top (controllers/widget/_lock.php).
 */
?>
<div class="aioa-lockable">
  <div class="aioa-lock-content aioa-stack">
    <?= $this->makePartial('paid_mobile_position') ?>
    <?= $this->makePartial('paid_links') ?>
    <?= $this->makePartial('paid_toggles') ?>
  </div>
  <?= $this->makePartial('lock', ['lockId' => 'paid-lock', 'lockModifier' => '']) ?>
</div>
