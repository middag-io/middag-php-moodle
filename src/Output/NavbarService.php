<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Output;

use core\context\system as context_system;
use core\exception\moodle_exception;
use Middag\Moodle\Support\CapabilitySupport;
use Middag\Moodle\Support\VersionSupport;

/**
 * Renders a dropdown menu in the Moodle user navigation bar.
 *
 * The library ships no menu of its own: the consumer passes every item, so the
 * menu, its labels, its links and who sees it belong to the consumer. The
 * dropdown is shown only to users holding the capability the consumer names
 * (`moodle/site:config` by default) in the system context, and is rendered
 * through the consumer's `navbar-usernavigation` Mustache template.
 *
 * Uses only moodle/support/ dependencies (deptrac: MoodleInternal layer).
 * Typically called from the consumer's `lib.php` `render_navbar_output`
 * callback, which is free to collect items from hooks before calling it.
 *
 * @api
 */
final class NavbarService
{
    /** Default ARIA label of the dropdown toggle. */
    public const string DEFAULT_ARIA_LABEL = 'Menu';

    /** Default DOM id of the dropdown toggle. */
    public const string DEFAULT_TOGGLE_ID = 'navbar-action-menu-toggle';

    /** Default DOM id of the dropdown menu. */
    public const string DEFAULT_MENU_ID = 'navbar-action-menu';

    /** Default capability a user needs, in the system context, to see the dropdown. */
    public const string DEFAULT_CAPABILITY = 'moodle/site:config';

    /**
     * Render the navbar dropdown HTML from the consumer's items.
     *
     * Each item is either a link `{url, name}` or a divider `{separator: true}`.
     * Links accept extra fields the template may use:
     *  - icon: FontAwesome icon name (e.g. 'home', 'plus', 'cog')
     *  - badge: string badge text (e.g. '3', 'new')
     *  - badge_color: Bootstrap badge color (e.g. 'danger', 'warning', 'info')
     *
     * Items that are neither a link nor a divider are dropped. When no item is
     * left, or the user lacks $capability in the system context, nothing is
     * rendered.
     *
     * Item URLs are not filtered or validated: a `javascript:` or `data:` URL is
     * passed to the template as given. The items come from the consumer's own
     * code, which must pass only trusted URLs (for example built with
     * `moodle_url`) and never a URL taken from user input.
     *
     * $templateContext carries any extra data the consumer's template needs
     * (for example a badge next to the toggle). It is merged into the template
     * context; the keys this method builds (`hasitems`, `actionitems`,
     * `dropdown_toggle_attr`, `dropdown_menu_align`, `aria_label_user`,
     * `toggle_id`, `menu_id`) take precedence over the same keys in it.
     *
     * @param string                           $component       the plugin component, such as `local_example`
     * @param array<int, array<string, mixed>> $items           the menu items, in display order
     * @param array<string, mixed>             $templateContext extra template data, merged into the context
     * @param string                           $ariaLabel       ARIA label of the dropdown toggle
     * @param string                           $toggleId        DOM id of the dropdown toggle
     * @param string                           $menuId          DOM id of the dropdown menu
     * @param string                           $capability      capability required, in the system context, to see the dropdown
     *
     * @return string HTML rendered via Mustache template, or '' when nothing is shown
     *
     * @throws moodle_exception
     */
    public static function render(
        string $component,
        array $items,
        array $templateContext = [],
        string $ariaLabel = self::DEFAULT_ARIA_LABEL,
        string $toggleId = self::DEFAULT_TOGGLE_ID,
        string $menuId = self::DEFAULT_MENU_ID,
        string $capability = self::DEFAULT_CAPABILITY,
    ): string {
        global $OUTPUT;

        if (!CapabilitySupport::has($capability, context_system::instance())) {
            return '';
        }

        // Sanitize: keep valid items (url+name) and separators.
        $items = array_values(array_filter(
            $items,
            static fn (array $item): bool => !empty($item['separator']) || isset($item['url'], $item['name']),
        ));

        if ($items === []) {
            return '';
        }

        // Compatibility: Moodle < 5.0 (BS4) vs >= 5.0 (BS5).
        $is50plus = VersionSupport::atLeast('5.0');

        $templatecontext = [
            ...$templateContext,
            'hasitems' => count($items),
            'actionitems' => $items,
            'dropdown_toggle_attr' => $is50plus ? 'data-bs-toggle="dropdown"' : 'data-toggle="dropdown"',
            'dropdown_menu_align' => $is50plus ? 'dropdown-menu-end' : 'dropdown-menu-right',
            'aria_label_user' => $ariaLabel,
            'toggle_id' => $toggleId,
            'menu_id' => $menuId,
        ];

        return $OUTPUT->render_from_template($component . '/navbar-usernavigation', $templatecontext);
    }
}
