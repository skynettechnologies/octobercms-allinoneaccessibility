<?php

use SkynetTechnologies\AllInOneAccessibility\Classes\AioaConfig;
use SkynetTechnologies\AllInOneAccessibility\Classes\WidgetSite;

/**
 * Accessibility Score tab (assets/js/score.js).
 * Paid plan: the scan results load the first time the tab opens, and show as
 * loading, error, "scanning in progress" (no results yet) or the score card.
 * Free plan: a sample card, blurred, with the upgrade overlay.
 */
?>
<div class="aioa-lockable">

  <!-- Free plan: example card behind the blur -->
  <div class="aioa-lock-content" id="score-sample" aria-hidden="true" hidden>
    <?= $this->makePartial('score_card', ['sample' => true]) ?>
  </div>

  <!-- Paid plan -->
  <div id="score-live">
    <div class="aioa-loading aioa-card" id="score-loading" role="status" hidden>
      <span class="aioa-spinner" aria-hidden="true"></span>
      <span>Loading your accessibility score…</span>
    </div>

    <section class="aioa-card aioa-error-card" id="score-error" hidden>
      <h2>We couldn't load your accessibility score</h2>
      <p id="score-error-text">Please check your connection and try again.</p>
      <button type="button" class="aioa-btn aioa-btn-primary" id="score-retry">Try again</button>
    </section>

    <!-- No scan results yet (the scanner answered no_scan) -->
    <section class="aioa-card aioa-error-card" id="score-empty" hidden>
      <h2>Scanning in progress</h2>
      <p>Website scanning is in progress. It may take a few days, depending on the number of web pages and other factors. Once it is complete, the system will send a confirmation to your registered email.</p>
    </section>

    <!-- Plan expired (the scanner answered expired): no score or violations are shown -->
    <section class="aioa-card aioa-error-card" id="score-expired" hidden>
      <h2>Your plan has expired</h2>
      <p id="score-expired-text">Renew your plan to see your accessibility score and the violations found on your website.</p>
      <a id="score-renew-link" class="aioa-btn aioa-btn-primary" href="<?= e(AioaConfig::DASHBOARD_LOGIN_URL) ?>" target="_blank" rel="noopener noreferrer">
        Renew Plan<span class="visually-hidden"> (opens in a new tab)</span>
      </a>
    </section>

    <?= $this->makePartial('score_card', ['sample' => false]) ?>
  </div>

  <?= $this->makePartial('lock', ['lockId' => 'score-lock', 'lockModifier' => 'is-center']) ?>
</div>
