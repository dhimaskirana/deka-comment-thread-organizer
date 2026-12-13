<?php

/**
 * Plugin Name:       Deka Comment Thread Organizer
 * Description:       Visually organize, nest, and restructure comment threads with drag-and-drop, rescue orphaned replies, and map standalone comments.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Dhimas Kirana
 * Author URI:        https://www.dhimaskirana.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       deka-comment-thread-organizer
 *
 * @package DekaCommentThreadOrganizer
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
	exit;
}

define('DCTO_VERSION', '1.0.0');
define('DCTO_PLUGIN_FILE', __FILE__);
define('DCTO_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DCTO_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once DCTO_PLUGIN_DIR . 'includes/class-dcto-plugin.php';
require_once DCTO_PLUGIN_DIR . 'includes/class-dcto-admin.php';
require_once DCTO_PLUGIN_DIR . 'includes/class-dcto-ajax.php';
require_once DCTO_PLUGIN_DIR . 'includes/class-dcto-renderer.php';

/**
 * Initialize the plugin.
 */
function dcto_init_plugin(): void {
	DCTO_Plugin::get_instance()->run();
}
add_action('plugins_loaded', 'dcto_init_plugin');