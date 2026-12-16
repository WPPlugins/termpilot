<?php
/**
 * Plugin Name:       TermPilot
 * Description:       Drag-and-drop order for categories, tags and custom taxonomies. The order is applied in the SQL query itself, so it survives caching. Imports the order from Custom Taxonomy Order and Category Order and Taxonomy Terms Order.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Alexandr Polyakov
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       termpilot
 *
 * Plugin files:
 * includes/core.php    — settings, reading and renumbering the order, import from term_order plugins.
 * includes/query.php   — ordering of term queries (terms_clauses).
 * admin/order-page.php — the Term Order screen, saving, settings, import.
 * admin/links.php      — links from term screens, warning about conflicting plugins.
 *
 * @package TermPilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TERMPILOT_VERSION', '1.0.0' );
define( 'TERMPILOT_FILE', __FILE__ );
define( 'TERMPILOT_DIR', plugin_dir_path( __FILE__ ) );
define( 'TERMPILOT_URL', plugin_dir_url( __FILE__ ) );

/** Term meta: the term's position in its taxonomy (depth-first index of the tree, from 1). */
define( 'TERMPILOT_META', '_termpilot_order' );

/** Option: plugin settings (taxonomies with manual order). */
define( 'TERMPILOT_OPTION', 'termpilot_settings' );

/** Admin page slug: edit.php?page=termpilot. */
define( 'TERMPILOT_PAGE', 'termpilot' );

require_once TERMPILOT_DIR . 'includes/core.php';
require_once TERMPILOT_DIR . 'includes/query.php';

register_activation_hook( __FILE__, 'termpilot_activate' );


if ( is_admin() ) {
	require_once TERMPILOT_DIR . 'admin/order-page.php';
	require_once TERMPILOT_DIR . 'admin/links.php';
}
