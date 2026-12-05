# Changelog

All notable changes to this plugin are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0] - 2026-11-11

### Added

- New settings page under **Settings → All in One Accessibility → Widget setting**, matching the All in One Accessibility plugins for other platforms:
  - **Appearance Design** tab: widget color (picker, hex code, presets), widget size, position (presets or exact pixels), 29 icon types and icon size (presets or exact pixels), with live previews.
  - **Paid Features** tab for paid plans: widget position for mobile, custom accessibility statement and report-a-problem links, external link navigation and open/close sound.
  - **Accessibility Score** tab for paid plans: score, violations and alt text remediated, pages scanned and the PDF report. The score is shown as 99% at most, never 100%. Alt Text Remediated shows the same counts as the Skynet dashboard (`alt_count` from check-website: alt text updated / updated + missing alt text). When the plan has expired, the tab shows "Your plan has expired" with a **Renew Plan** button, and no score or violation data is loaded.
  - Free plan upgrade banner with a prefilled trial link, and a **Dashboard** button for paid plans. **Dashboard**, **Renew Plan** and **Sign in to Skynet** sign in to the Skynet dashboard automatically (the `manage_domain` link from check-website, kept for 15 minutes). When one is clicked before the link has loaded, the new tab opens right away and continues to the dashboard once the link arrives.
  - Follows the backend color mode (Settings → Branding & Appearance, or the account menu): light or dark, no separate theme switch.
  - The exact widget position (desktop and mobile) must be filled in: whole pixels from 0 to 250. The exact icon size must be a whole number from 20 to 150 px.
  - Saving checks the whole form at once: every field that needs a fix is marked in red with a message under it, the first one's tab opens, and one notice names them all. The marks clear when the matching option is turned off.
  - When the backend session has expired, saving says so and offers to reload the page; while there are unsaved changes the page keeps the session alive.
- The All in One Accessibility icon in the Settings sidebar. The settings page is listed as **All in One Accessibility → Widget setting**.
- A "Manage the accessibility widget" backend permission.

### Changed

- New domains are registered for the free widget with the administrator's name and email, and the EU check (ipapi.co) runs once in the administrator's browser during setup instead of on every request on the server.
- The widget script is added before `</body>` of every page once the widget is set up for the website's domain (the settings page has been opened). Themes no longer need a `{% scripts %}` placeholder.
- The `allInOneAccessibility` component outputs nothing; it is kept so existing layouts keep working and can be removed.
- No longer requires the RainLab.Translate plugin.
- Requests to the Skynet Technologies API use a timeout and handle errors.
- A website is only treated as "not registered" when Skynet Technologies answers successfully; during an outage the page shows "try again" and never registers the website again.
- The widget is on while the plugin is enabled; disable the plugin in **Settings → Software Updates → Manage Plugins** to remove it. The settings page has no separate enable / disable switch.

### Fixed

- An exact widget position of 0 px loads with the saved direction (for example "0 px to the top" no longer loads as "to the bottom").

### Upgrading from 1.x

Sites that used version 1.x settings keep the widget on their pages until the settings page is opened; a site that had switched the widget off in 1.x shows it again once the settings page has been opened (disable the plugin to keep it off).
