<?php namespace SkynetTechnologies\AllInOneAccessibility\Components;

use Cms\Classes\ComponentBase;

/**
 * Kept for compatibility with version 1.x: pages and layouts that still include this
 * component keep working. Since version 2.0 the plugin adds the widget to every page
 * itself, so the component outputs nothing; it can be removed from your theme.
 */
class AllInOneAccessibility extends ComponentBase
{
    public function componentDetails()
    {
        return [
            'name'        => 'All in One Accessibility (not needed)',
            'description' => 'Not needed since version 2.0: the widget is added to every page automatically. Safe to remove.',
        ];
    }

    public function defineProperties()
    {
        return [];
    }

    /**
     * Version 1.x templates printed this URL. Empty since version 2.0, so an overridden
     * component partial does not add a second widget.
     */
    public function getWidgetTokenParam()
    {
        return '';
    }
}
