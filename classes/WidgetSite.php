<?php namespace SkynetTechnologies\AllInOneAccessibility\Classes;

use Backend\Models\User;
use Config;
use Request;
use SkynetTechnologies\AllInOneAccessibility\Models\Settings;

/**
 * ---------------------------------------------------------------------------
 * All in One Accessibility - website, upgrade link and widget script
 * ---------------------------------------------------------------------------
 */
class WidgetSite
{
    /**
     * Domain of the website: the host of the application URL (APP_URL), or the host the
     * current request was made for when the application URL is not a usable domain
     * (for example still "http://localhost" on a live website).
     */
    public static function domain(): string
    {
        $configured = SkynetApi::normalizeDomain((string) parse_url((string) Config::get('app.url'), PHP_URL_HOST));
        if ($configured !== 'localhost' && SkynetApi::isValidDomain($configured)) {
            return $configured;
        }

        return SkynetApi::normalizeDomain(Request::getHost());
    }

    /**
     * True when the widget belongs on the public pages served for the current domain: its
     * settings loaded for this domain on the settings page, or the site was upgraded from
     * version 1.x and the settings page has not been opened since. (A disabled plugin does not
     * run at all, so disabling it in Manage Plugins removes the widget.)
     */
    public static function shouldShowWidget(): bool
    {
        return Settings::get('legacy_active') || Settings::get('ready_domain') === self::domain();
    }

    /**
     * Add the widget script before </body> of a rendered page, once.
     */
    public static function injectWidget(string $content): string
    {
        if (stripos($content, 'aioa-adawidget') !== false || stripos($content, '</body>') === false) {
            return $content;
        }

        $tag = '<script id="aioa-adawidget" src="' . e(AioaConfig::WIDGET_SCRIPT_URL) . '" defer></script>';
        $position = strripos($content, '</body>');

        return substr($content, 0, $position) . $tag . "\n" . substr($content, $position);
    }

    /**
     * "Upgrade to Paid Plan" link, with the trial form prefilled from the website and the backend user.
     */
    public static function upgradeUrl(string $domain, ?User $user): string
    {
        $query = http_build_query([
            'website'    => $domain,
            'email'      => $user->email ?? '',
            'company'    => (string) Config::get('app.name'),
            'first_name' => $user->first_name ?? '',
            'last_name'  => $user->last_name ?? '',
        ], '', '&', PHP_QUERY_RFC3986);

        return AioaConfig::UPGRADE_URL . '?' . $query;
    }

    /**
     * Element id slug: "top_left" => "top-left", "aioa-extra-small-icon" => "extra-small".
     */
    public static function slug(string $value): string
    {
        return str_replace(['aioa-', '-icon', '_'], ['', '', '-'], $value);
    }
}
