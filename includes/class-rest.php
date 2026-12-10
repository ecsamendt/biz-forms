<?php
namespace BizForms;

defined( 'ABSPATH' ) || exit;

/**
 * REST API under /wp-json/bizforms/v1/.
 *
 * NO ROUTE ACCEPTS FORM ANSWERS. Requests carry only filing ids, step ids,
 * event names, and (for problem reports) a comment the user writes on purpose.
 * Every route uses Access::rest_permission (login + nonce).
 */
class Rest {

	const EVENTS = array( 'started', 'step', 'completed' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		$perm = array( Access::class, 'rest_permission' );

		register_rest_route(
			BIZFORMS_REST_NS,
			'/states',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_states' ),
				'permission_callback' => $perm,
			)
		);

		register_rest_route(
			BIZFORMS_REST_NS,
			'/packs/(?P<state>[A-Za-z]{2})',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_pack' ),
				'permission_callback' => $perm,
			)
		);

		register_rest_route(
			BIZFORMS_REST_NS,
			'/ack',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'acknowledge' ),
				'permission_callback' => $perm,
			)
		);

		register_rest_route(
			BIZFORMS_REST_NS,
			'/generate',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'generate' ),
				'permission_callback' => $perm,
				'args'                => array(
					'filing' => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => array( __CLASS__, 'sanitize_id' ) ),
				),
			)
		);

		register_rest_route(
			BIZFORMS_REST_NS,
			'/events',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'event' ),
				'permission_callback' => $perm,
				'args'                => array(
					'event'  => array( 'type' => 'string', 'required' => true, 'enum' => self::EVENTS ),
					'filing' => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => array( __CLASS__, 'sanitize_id' ) ),
					'step'   => array( 'type' => 'string', 'required' => false, 'sanitize_callback' => array( __CLASS__, 'sanitize_id' ) ),
				),
			)
		);

		register_rest_route(
			BIZFORMS_REST_NS,
			'/report',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'report' ),
				'permission_callback' => $perm,
				'args'                => array(
					'filing'  => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => array( __CLASS__, 'sanitize_id' ) ),
					'step'    => array( 'type' => 'string', 'required' => false, 'sanitize_callback' => array( __CLASS__, 'sanitize_id' ) ),
					'comment' => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_textarea_field' ),
				),
			)
		);
	}

	/** Ids are lowercase slugs; anything else becomes empty. */
	public static function sanitize_id( $value ) {
		$value = strtolower( (string) $value );
		return preg_match( '/^[a-z0-9][a-z0-9_-]{0,63}$/', $value ) ? $value : '';
	}

	/** Every state, each marked with whether a data pack exists for it. */
	public static function get_states() {
		$all       = json_decode( (string) file_get_contents( BIZFORMS_DIR . 'data/us-states.json' ), true );
		$available = array_flip( Packs::available_states() );
		$out       = array();
		foreach ( (array) $all as $s ) {
			$out[] = array(
				'code'      => $s['code'],
				'name'      => array( 'es' => $s['es'], 'en' => $s['en'] ),
				'available' => isset( $available[ $s['code'] ] ),
			);
		}
		return $out;
	}

	public static function get_pack( \WP_REST_Request $request ) {
		$pack = strtoupper( $request['state'] ) === Packs::FEDERAL ? null : Packs::merged( $request['state'] );
		if ( ! $pack ) {
			return new \WP_Error( 'bizforms_no_pack', __( 'Todavía no tenemos información para este estado.', 'biz-forms' ), array( 'status' => 404 ) );
		}
		$response = rest_ensure_response( Packs::for_browser( $pack ) );
		$response->header( 'Cache-Control', 'private, max-age=300' );
		return $response;
	}

	/** Records only that the user agreed to the disclaimer, and when. */
	public static function acknowledge() {
		update_user_meta( get_current_user_id(), 'bizforms_ack_at', gmdate( 'c' ) );
		return array( 'ok' => true );
	}

	/**
	 * Called by the browser right before it builds a document. Enforces the
	 * per-day limit and counts the generation (filing id and date only).
	 *
	 * The PDF is built in the browser, so this limit holds for normal use but a
	 * determined user could bypass it. That is accepted: it prevents casual
	 * abuse without ever sending answers to the server.
	 */
	public static function generate( \WP_REST_Request $request ) {
		if ( '' === $request['filing'] ) {
			return new \WP_Error( 'bizforms_bad_filing', 'Invalid filing.', array( 'status' => 400 ) );
		}
		$user  = get_current_user_id();
		$key   = 'bizforms_gen_' . gmdate( 'Ymd' );
		$count = (int) get_user_meta( $user, $key, true );
		if ( $count >= Access::daily_limit() ) {
			return new \WP_Error( 'bizforms_limit', __( 'Llegó al límite de documentos por hoy. Intente de nuevo mañana.', 'biz-forms' ), array( 'status' => 429 ) );
		}
		update_user_meta( $user, $key, $count + 1 );
		self::bump( $request['filing'], 'generated' );
		return array( 'ok' => true, 'remaining' => Access::daily_limit() - $count - 1 );
	}

	/** Aggregate counters only: date → filing → event[:step] → count. */
	public static function event( \WP_REST_Request $request ) {
		if ( '' === $request['filing'] ) {
			return new \WP_Error( 'bizforms_bad_filing', 'Invalid filing.', array( 'status' => 400 ) );
		}
		$name = $request['event'];
		if ( 'step' === $name && $request['step'] ) {
			$name .= ':' . $request['step'];
		}
		self::bump( $request['filing'], $name );
		return array( 'ok' => true );
	}

	private static function bump( $filing, $name ) {
		$stats = (array) get_option( 'bizforms_stats', array() );
		$day   = gmdate( 'Y-m-d' );
		$stats[ $day ][ $filing ][ $name ] = (int) ( $stats[ $day ][ $filing ][ $name ] ?? 0 ) + 1;
		// Keep the last 400 days.
		if ( count( $stats ) > 400 ) {
			ksort( $stats );
			$stats = array_slice( $stats, -400, null, true );
		}
		update_option( 'bizforms_stats', $stats, false );
	}

	/** Emails the admin. Carries filing, step and the user's own comment — never answers. */
	public static function report( \WP_REST_Request $request ) {
		$comment = trim( (string) $request['comment'] );
		if ( '' === $request['filing'] || '' === $comment ) {
			return new \WP_Error( 'bizforms_bad_report', __( 'Escriba un comentario.', 'biz-forms' ), array( 'status' => 400 ) );
		}
		$comment = mb_substr( $comment, 0, 2000 );
		$user    = wp_get_current_user();
		$body    = "Filing: {$request['filing']}\nStep: " . ( $request['step'] ?: '-' ) . "\nUser ID: {$user->ID}\n\nComment:\n{$comment}\n";
		wp_mail(
			get_option( 'bizforms_admin_email', get_option( 'admin_email' ) ),
			'[Licencias de Negocio] Problem report: ' . $request['filing'],
			$body
		);
		return array( 'ok' => true );
	}
}
