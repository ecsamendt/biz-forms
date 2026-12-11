<?php
/**
 * Plugin Name:       Licencias de Negocio
 * Description:       Guía en español para los registros de negocio en EE. UU. Las respuestas nunca se guardan. / Spanish-first guide to US business filings. Answers are never stored.
 * Version:           0.5.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Su Socio de Negocios
 * License:           GPL-2.0-or-later
 * Text Domain:       biz-forms
 *
 * SECURITY RULES (see README.md, "Security rules"):
 *  - Never store, log or transmit anything a user types into a form.
 *  - Never let third-party scripts run on the tool page.
 *  - Never put form values in error messages or logs.
 */

defined( 'ABSPATH' ) || exit;

define( 'BIZFORMS_VERSION', '0.5.0' );
define( 'BIZFORMS_FILE', __FILE__ );
define( 'BIZFORMS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BIZFORMS_URL', plugin_dir_url( __FILE__ ) );
define( 'BIZFORMS_REST_NS', 'bizforms/v1' );

require_once BIZFORMS_DIR . 'includes/class-access.php';
require_once BIZFORMS_DIR . 'includes/class-packs.php';
require_once BIZFORMS_DIR . 'includes/class-templates.php';
require_once BIZFORMS_DIR . 'includes/class-rest.php';
require_once BIZFORMS_DIR . 'includes/class-page.php';
require_once BIZFORMS_DIR . 'includes/class-admin.php';

// Weekly download of the blank official forms (see class-templates.php).
register_activation_hook( __FILE__, array( 'BizForms\Templates', 'schedule' ) );
register_deactivation_hook( __FILE__, array( 'BizForms\Templates', 'unschedule' ) );

add_action( 'plugins_loaded', function () {
	BizForms\Rest::init();
	BizForms\Page::init();
	BizForms\Templates::init();
	if ( is_admin() ) {
		BizForms\Admin::init();
	}
} );
