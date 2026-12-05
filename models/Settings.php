<?php namespace SkynetTechnologies\AllInOneAccessibility\Models;

use Model;

/**
 * Plugin settings stored in October CMS (system_settings). The widget appearance itself
 * is stored by Skynet Technologies for the website domain, not here.
 *
 *   ready_domain    domain whose settings loaded successfully (registered); the widget is
 *                   only added to pages served for this domain
 *   legacy_active   1 for sites upgraded from version 1.x, so the widget stays on their pages
 *                   until the settings page is opened (updates/v2_0_0_keep_widget_for_upgrades.php)
 * The widget is on while the plugin is enabled (Settings > Software Updates > Manage Plugins).
 */
class Settings extends Model
{
    public $implement = [\System\Behaviors\SettingsModel::class];

    public $settingsCode = 'skynettechnologies_allinoneaccessibility_widget';

    // Required by the settings behavior; the settings page itself is controllers/Widget.php
    public $settingsFields = 'fields.yaml';
}
