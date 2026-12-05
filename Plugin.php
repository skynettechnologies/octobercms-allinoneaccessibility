<?php namespace SkynetTechnologies\AllInOneAccessibility;

use App;
use Backend;
use Event;
use SkynetTechnologies\AllInOneAccessibility\Classes\WidgetSite;
use System\Classes\PluginBase;
use Throwable;

/**
 * All in One Accessibility plugin.
 *
 * Settings > All in One Accessibility > Widget setting (controllers/Widget.php) sets up the widget and edits its
 * appearance, which Skynet Technologies stores for the website domain. Once set up, the widget
 * script is added to every CMS page while the plugin is enabled (Manage Plugins).
 */
class Plugin extends PluginBase
{
    public const PERMISSION = 'skynettechnologies.allinoneaccessibility.manage';

    // Version added to the backend icon stylesheet URL
    private const ICON_CSS_VERSION = '2.0.0';

    public function pluginDetails()
    {
        return [
            'name'        => 'skynettechnologies.allinoneaccessibility::lang.plugin.name',
            'description' => 'skynettechnologies.allinoneaccessibility::lang.plugin.description',
            'author'      => 'Skynet Technologies',
            'icon'        => 'icon-skynet-aioa',
            'homepage'    => 'https://www.skynettechnologies.com/october-cms-accessibility-widget',
        ];
    }

    public function boot()
    {
        // Backend: the All in One Accessibility icon (icon-skynet-aioa) for the Settings sidebar
        if (App::runningInBackend()) {
            Event::listen('backend.page.beforeDisplay', function ($controller) {
                $controller->addCss('/plugins/skynettechnologies/allinoneaccessibility/assets/css/backend-icon.css', self::ICON_CSS_VERSION);
            });
        }

        // October CMS 4 passes the page content by reference
        Event::listen('cms.page.postProcessContent', function ($controller, $url, $page, &$content) {
            $content = self::withWidget($content);
        });

        // October CMS 3 (still fired, deprecated, by October CMS 4: the widget is added only once)
        Event::listen('cms.page.postprocess', function ($controller, $url, $page, $dataHolder) {
            $dataHolder->content = self::withWidget($dataHolder->content);
        });
    }

    /**
     * Page content with the widget script, when the widget is set up for this domain.
     */
    private static function withWidget($content)
    {
        if (!is_string($content)) {
            return $content;
        }

        try {
            return WidgetSite::shouldShowWidget() ? WidgetSite::injectWidget($content) : $content;
        }
        catch (Throwable $e) {
            return $content; // never break a page because of the widget
        }
    }

    public function registerComponents()
    {
        // Kept so pages and layouts that still use the component keep working; it outputs nothing.
        return [
            \SkynetTechnologies\AllInOneAccessibility\Components\AllInOneAccessibility::class => 'allInOneAccessibility',
        ];
    }

    public function registerPermissions()
    {
        return [
            self::PERMISSION => [
                'tab'   => 'skynettechnologies.allinoneaccessibility::lang.plugin.name',
                'label' => 'skynettechnologies.allinoneaccessibility::lang.permissions.manage',
            ],
        ];
    }

    public function registerSettings()
    {
        return [
            'settings' => [
                // Settings sidebar: All in One Accessibility > Widget setting
                'label'       => 'skynettechnologies.allinoneaccessibility::lang.settings.label',
                'description' => 'skynettechnologies.allinoneaccessibility::lang.settings.description',
                'category'    => 'skynettechnologies.allinoneaccessibility::lang.plugin.name',
                'icon'        => 'icon-skynet-aioa', // assets/css/backend-icon.css
                'url'         => Backend::url('skynettechnologies/allinoneaccessibility/widget'),
                'order'       => 500,
                'keywords'    => 'accessibility wcag ada widget',
                'permissions' => [self::PERMISSION],
            ],
        ];
    }
}
