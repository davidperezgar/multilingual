<?php
/**
 * Plugin Name:       Multilingual
 * Plugin URI:        https://github.com/davidperezgar/multilingual
 * Description:       Feature plugin exploring multilingual content for WordPress core: one post with its translations in post meta and in its blocks.
 * Version:           0.1.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            David Pérez
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       multilingual
 *
 * @package Multilingual
 */

defined( 'ABSPATH' ) || exit;

define( 'MULTILINGUAL_VERSION', '0.1.0' );
define( 'MULTILINGUAL_FILE', __FILE__ );
define( 'MULTILINGUAL_DIR', plugin_dir_path( __FILE__ ) );

require_once MULTILINGUAL_DIR . 'includes/languages.php';
require_once MULTILINGUAL_DIR . 'includes/language.php';
require_once MULTILINGUAL_DIR . 'includes/post-types.php';
require_once MULTILINGUAL_DIR . 'includes/storage.php';
require_once MULTILINGUAL_DIR . 'includes/meta.php';
require_once MULTILINGUAL_DIR . 'includes/translations.php';
require_once MULTILINGUAL_DIR . 'includes/class-multilingual-provider.php';
require_once MULTILINGUAL_DIR . 'includes/class-multilingual-blocks-provider.php';
require_once MULTILINGUAL_DIR . 'includes/class-multilingual-meta-provider.php';
require_once MULTILINGUAL_DIR . 'includes/providers.php';
require_once MULTILINGUAL_DIR . 'includes/status.php';
require_once MULTILINGUAL_DIR . 'includes/origin.php';
require_once MULTILINGUAL_DIR . 'includes/class-multilingual-block-html.php';
require_once MULTILINGUAL_DIR . 'includes/block-translations.php';
require_once MULTILINGUAL_DIR . 'includes/content.php';
require_once MULTILINGUAL_DIR . 'includes/query.php';
require_once MULTILINGUAL_DIR . 'includes/search.php';
require_once MULTILINGUAL_DIR . 'includes/urls.php';
require_once MULTILINGUAL_DIR . 'includes/links.php';
require_once MULTILINGUAL_DIR . 'includes/rest-api.php';
require_once MULTILINGUAL_DIR . 'includes/abilities.php';
require_once MULTILINGUAL_DIR . 'includes/machine-translation.php';
require_once MULTILINGUAL_DIR . 'includes/editor.php';
require_once MULTILINGUAL_DIR . 'includes/classic-editor.php';
require_once MULTILINGUAL_DIR . 'includes/frontend.php';
require_once MULTILINGUAL_DIR . 'includes/sitemaps.php';
require_once MULTILINGUAL_DIR . 'includes/terms.php';
require_once MULTILINGUAL_DIR . 'includes/admin-terms.php';
require_once MULTILINGUAL_DIR . 'includes/admin-lists.php';
require_once MULTILINGUAL_DIR . 'includes/media.php';
require_once MULTILINGUAL_DIR . 'includes/site-content.php';
require_once MULTILINGUAL_DIR . 'includes/switcher.php';
require_once MULTILINGUAL_DIR . 'includes/browser-language.php';
require_once MULTILINGUAL_DIR . 'includes/settings.php';
require_once MULTILINGUAL_DIR . 'includes/translatable-settings.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once MULTILINGUAL_DIR . 'includes/class-multilingual-cli-command.php';
	require_once MULTILINGUAL_DIR . 'includes/class-multilingual-cli-language-command.php';
	require_once MULTILINGUAL_DIR . 'includes/class-multilingual-cli-translation-command.php';
	WP_CLI::add_command( 'multilingual', 'Multilingual_CLI_Command' );
	WP_CLI::add_command( 'multilingual language', 'Multilingual_CLI_Language_Command' );
	WP_CLI::add_command( 'multilingual translation', 'Multilingual_CLI_Translation_Command' );
}

register_activation_hook( __FILE__, 'multilingual_activate' );
