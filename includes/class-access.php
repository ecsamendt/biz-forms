<?php
namespace BizForms;

defined( 'ABSPATH' ) || exit;

/**
 * Who may use the tool. Any logged-in user; no membership level is checked.
 */
class Access {

	/**
	 * Permission callback for every REST route: logged in AND a valid REST nonce.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public static function rest_permission( $request ) {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bizforms_login', __( 'Debe iniciar sesión.', 'biz-forms' ), array( 'status' => 401 ) );
		}
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error( 'bizforms_nonce', __( 'La sesión venció. Recargue la página.', 'biz-forms' ), array( 'status' => 403 ) );
		}
		if ( ! self::user_can_use() ) {
			return new \WP_Error( 'bizforms_forbidden', __( 'Su cuenta todavía no puede usar esta herramienta.', 'biz-forms' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Extra gate for the current user. Filterable so the site can require a
	 * verified email (open question in the spec) without changing this plugin.
	 */
	public static function user_can_use() {
		return (bool) apply_filters( 'bizforms_user_can_use', is_user_logged_in(), get_current_user_id() );
	}

	/** Documents a user may generate per day. */
	public static function daily_limit() {
		return (int) apply_filters( 'bizforms_daily_limit', (int) get_option( 'bizforms_daily_limit', 20 ) );
	}
}
