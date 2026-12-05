<?php namespace SkynetTechnologies\AllInOneAccessibility\Controllers;

use Backend;
use BackendMenu;
use Backend\Classes\Controller;
use Request;
use Response;
use SkynetTechnologies\AllInOneAccessibility\Classes\AioaConfig;
use SkynetTechnologies\AllInOneAccessibility\Classes\SkynetApi;
use SkynetTechnologies\AllInOneAccessibility\Classes\WidgetSite;
use SkynetTechnologies\AllInOneAccessibility\Models\Settings;
use SkynetTechnologies\AllInOneAccessibility\Plugin;
use System\Classes\SettingsManager;
use Url;

/**
 * Settings > All in One Accessibility > Widget setting
 *
 *   index   the settings page (controllers/widget/index.php)
 *   api     POST: JSON route used by the settings page scripts (assets/js/core.js, AIOA.api.route)
 *
 * The widget is on while the plugin is enabled (Settings > Software Updates > Manage Plugins),
 * so the page has no enable / disable switch of its own.
 */
class Widget extends Controller
{
    public $requiredPermissions = [Plugin::PERMISSION];

    // Version added to the asset URLs, so browsers load new files after an update
    public const ASSET_VERSION = '2.0.0';

    private const ASSET_PATH = 'plugins/skynettechnologies/allinoneaccessibility/assets/';

    // Loaded in this order: tokens first, responsive last
    private const STYLES = ['tokens', 'base', 'components', 'banners', 'settings', 'tabs', 'paid', 'score', 'responsive', 'october'];

    // Loaded in this order: core first, app last
    public const SCRIPTS = ['core', 'ui', 'tabs', 'plan', 'paid-features', 'score', 'settings-form', 'save', 'app'];

    public function __construct()
    {
        parent::__construct();

        BackendMenu::setContext('October.System', 'system', 'settings');
        SettingsManager::setContext('SkynetTechnologies.AllInOneAccessibility', 'settings');
    }

    public function index()
    {
        $this->pageTitle = 'All in One Accessibility';

        foreach (self::STYLES as $style) {
            $this->addCss('/' . self::ASSET_PATH . 'css/' . $style . '.css', self::assetVersion('css/' . $style . '.css'));
        }

        $domain = WidgetSite::domain();

        $this->vars['domain'] = $domain;
        $this->vars['iconBase'] = Url::asset(self::ASSET_PATH . 'images/icons') . '/';
        $this->vars['scriptBase'] = Url::asset(self::ASSET_PATH . 'js') . '/';
        $this->vars['upgradeUrl'] = WidgetSite::upgradeUrl($domain, $this->user);
        $this->vars['bootConfig'] = [
            'domain'       => $domain,
            'iconBase'     => $this->vars['iconBase'],
            'defaultColor' => AioaConfig::DEFAULT_COLOR,
            'routeUrl'     => Backend::url('skynettechnologies/allinoneaccessibility/widget/api'),
            'token'        => csrf_token(),
            'geoApiUrl'    => AioaConfig::GEO_API,
        ];
    }

    /**
     * Version for an asset URL: the plugin version plus the file's modification time,
     * so browsers also load a changed file when the plugin version stays the same.
     */
    public static function assetVersion(string $file): string
    {
        $mtime = @filemtime(plugins_path('skynettechnologies/allinoneaccessibility/assets/' . $file));

        return self::ASSET_VERSION . ($mtime ? '.' . $mtime : '');
    }

    /**
     * JSON route of the settings page. "operation" selects the action:
     *   fetchWidgetSettings  settings | {"not_registered": true} | {"error": ...}
     *   registerDomain       register the free widget (once), then its settings
     *   getWebsiteStatus     paid plan: dashboard sign-in link, canceled, alt text counts (check-website)
     *   fetchScanDetails     Accessibility Score tab
     *   saveWidgetSettings   {"saved": bool}
     *   keepAlive            {"ok": true}: keeps the backend session alive while there are unsaved changes
     * The website is always the domain of this October CMS site (WidgetSite::domain()).
     */
    public function api()
    {
        if (!Request::isMethod('post')) {
            return Response::json(['error' => 'Method not allowed.'], 405);
        }
        if (post('operation') === 'keepAlive') {
            return Response::json(['ok' => true]);
        }

        $request = ['url' => WidgetSite::domain()];
        if ($request['url'] === 'localhost' || !SkynetApi::isValidDomain($request['url'])) {
            return Response::json(['error' => 'Set APP_URL to your website address, or open the backend on your website\'s domain, before setting up the widget.']);
        }

        switch ((string) post('operation')) {
            case 'fetchWidgetSettings':
                $response = SkynetApi::fetchWidgetSettings($request);
                break;

            case 'registerDomain':
                $request['username'] = trim(($this->user->first_name ?? '') . ' ' . ($this->user->last_name ?? '')) ?: ($this->user->login ?? '');
                $request['email'] = $this->user->email ?? '';
                $request['no_required_eu'] = post('no_required_eu') === '0' ? '0' : '1';
                $response = SkynetApi::registerDomain($request);
                break;

            case 'getWebsiteStatus':
                return Response::json(SkynetApi::getWebsiteStatus($request));

            case 'fetchScanDetails':
                return Response::json(SkynetApi::getScanDetails($request));

            case 'saveWidgetSettings':
                $status = SkynetApi::saveWidgetSettings($request['url'], (array) post());
                return Response::json(['saved' => $status], $status ? 200 : 502);

            default:
                return Response::json(['error' => 'Unknown action.'], 400);
        }

        // Settings loaded: the widget can be shown on this domain
        if ($response && empty($response['error']) && empty($response['not_registered'])) {
            Settings::set(['ready_domain' => $request['url'], 'legacy_active' => 0]);
        }

        return Response::json($response);
    }
}
