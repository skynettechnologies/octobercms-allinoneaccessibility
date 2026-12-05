<?php

use SkynetTechnologies\AllInOneAccessibility\Classes\AioaConfig;

/**
 * Page header: logo and page title. The page follows the October CMS backend color mode
 * (Settings > Branding & Appearance), see assets/css/tokens.css.
 */
?>
<header class="aioa-header">
  <div class="aioa-brand">
    <svg class="aioa-logo" viewBox="0 0 81.296 81.296" aria-hidden="true" focusable="false">
      <circle class="aioa-logo-circle" cx="40.648" cy="40.648" r="40.648" />
      <path fill="#fff" transform="translate(6.249 6.244)" d="<?= e(AioaConfig::LOGO_PATH) ?>" />
    </svg>
    <div>
      <h2>All in One Accessibility</h2>
      <p>Powered by Skynet Technologies</p>
    </div>
  </div>

</header>
