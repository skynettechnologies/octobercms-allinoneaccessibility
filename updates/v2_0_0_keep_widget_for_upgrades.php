<?php

use October\Rain\Database\Updates\Migration;
use SkynetTechnologies\AllInOneAccessibility\Models\Settings;

/**
 * Version 1.x added the widget to every page. Sites upgrading from it keep the widget on their
 * pages (legacy_active) until an administrator opens Settings > All in One Accessibility > Widget setting,
 * where the website's settings load and the widget is tied to its domain.
 *
 * Only sites that used version 1.x settings are affected (its settings were saved when the
 * settings form was opened); a site that had switched the widget off in 1.x keeps it off until
 * the settings page is opened. New installations show the widget once the settings page has
 * been opened and the website's settings loaded.
 */
return new class extends Migration
{
    private const LEGACY_SETTINGS_CODE = 'skynet_allinoneaccessibility_settings';

    public function up()
    {
        $value = Db::table('system_settings')->where('item', self::LEGACY_SETTINGS_CODE)->value('value');
        if ($value === null) {
            return;
        }

        $legacy = json_decode((string) $value, true);
        $enabled = !is_array($legacy) || !array_key_exists('aioa_is_enabled', $legacy) || (bool) $legacy['aioa_is_enabled'];
        if (!$enabled) {
            return;
        }

        Settings::set(['legacy_active' => 1]);
    }

    public function down()
    {
    }
};
