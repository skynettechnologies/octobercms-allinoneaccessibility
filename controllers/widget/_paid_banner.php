<?php

use SkynetTechnologies\AllInOneAccessibility\Classes\AioaConfig;
use SkynetTechnologies\AllInOneAccessibility\Classes\WidgetSite;

/**
 * Paid plan notice with the "Dashboard" button.
 * Shown instead of the upgrade notice when is_free_widget = 0. The button
 * opens the automatic dashboard sign-in link ("manage_domain" from check-website),
 * which assets/js/app.js loads and puts on the button.
 */
?>
<section id="paid_plan_block" class="aioa-notice" aria-labelledby="paid-title" hidden>
  <div class="aioa-notice-body">
    <p class="aioa-tag is-success">Paid plan active</p>
    <h2 id="paid-title">All pro features are unlocked</h2>
    <p>Manage features, accessibility reports and widget analytics from your dashboard.</p>
  </div>
  <div class="aioa-notice-action">
    <a id="skynet-dashboard-link" class="aioa-btn aioa-btn-primary" href="<?php echo e(AioaConfig::DASHBOARD_LOGIN_URL); ?>" target="_blank" rel="noopener noreferrer">
      Dashboard
      <span class="visually-hidden">(opens in a new tab)</span>
    </a>
  </div>
</section>
