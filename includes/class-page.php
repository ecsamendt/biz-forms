<?php
namespace BizForms;

defined( 'ABSPATH' ) || exit;

/**
 * The tool page: the [biz_forms] shortcode, plus the protections that keep any
 * other script away from what users type (see README, "Security rules").
 *
 * On a page containing the shortcode we:
 *  1. dequeue every script WordPress would load except our own;
 *  2. send a Content Security Policy whose script-src allows only our nonce,
 *     which also blocks scripts that themes or plugins print directly;
 *  3. hide the admin bar and send no-cache headers.
 */
class Page {

	const SHORTCODE  = 'biz_forms';
	const HANDLE     = 'bizforms-app';
	const PDF_HANDLE = 'bizforms-pdf-lib'; // Bundled at a fixed version; never from a CDN.
	const PDF_LIB_VERSION = '1.17.1';

	/** @var bool */
	private static $active = false;

	/** @var string */
	private static $nonce = '';

	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_activate' ), 0 );
	}

	/** True while serving the tool page. */
	public static function is_active() {
		return self::$active;
	}

	public static function maybe_activate() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || ! has_shortcode( $post->post_content, self::SHORTCODE ) ) {
			return;
		}
		self::$active = true;
		self::$nonce  = base64_encode( random_bytes( 18 ) );

		nocache_headers();
		self::send_security_headers();

		add_filter( 'show_admin_bar', '__return_false', PHP_INT_MAX );
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), PHP_INT_MAX );
		// Catch scripts enqueued late, right before each print.
		add_action( 'wp_print_scripts', array( __CLASS__, 'strip_foreign_scripts' ), PHP_INT_MAX );
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'strip_foreign_scripts' ), 0 );

		add_filter( 'script_loader_tag', array( __CLASS__, 'nonce_script_tag' ), 10, 2 );
		add_filter( 'wp_inline_script_attributes', array( __CLASS__, 'nonce_inline_script' ) );
	}

	private static function send_security_headers() {
		if ( headers_sent() ) {
			return;
		}
		$upload = wp_get_upload_dir();
		$media  = self::origin( $upload['baseurl'] ?? '' );

		$directives = array(
			'default-src'     => "'self'",
			'script-src'      => "'nonce-" . self::$nonce . "'",
			'object-src'      => "'none'",
			'base-uri'        => "'self'",
			'form-action'     => "'self'",
			'frame-ancestors' => "'self'",
			// Our app only talks to this site (REST) and the media library (blank PDFs).
			'connect-src'     => trim( "'self' " . $media ),
			// Themes need their own styles, fonts and images; none of these can run code.
			'style-src'       => "'self' 'unsafe-inline' https:",
			'font-src'        => "'self' data: https:",
			'img-src'         => "'self' data: blob: https:",
			'frame-src'       => "'self' blob:",
			'worker-src'      => "'self' blob:",
		);
		/**
		 * Filter the tool page's CSP. Never add third-party sources to script-src
		 * or connect-src: that would let other code read what users type.
		 */
		$directives = (array) apply_filters( 'bizforms_csp_directives', $directives );

		$policy = array();
		foreach ( $directives as $name => $value ) {
			$policy[] = $name . ' ' . $value;
		}
		header( 'Content-Security-Policy: ' . implode( '; ', $policy ) );
		header( 'Referrer-Policy: same-origin' );
		header( 'X-Content-Type-Options: nosniff' );
	}

	private static function origin( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$origin = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		return self::origin_of_site() === $origin ? '' : $origin;
	}

	private static function origin_of_site() {
		$parts = wp_parse_url( home_url() );
		return ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}

	public static function enqueue() {
		wp_enqueue_style( self::HANDLE, BIZFORMS_URL . 'assets/css/app.css', array(), BIZFORMS_VERSION );

		if ( ! is_user_logged_in() ) {
			self::strip_foreign_scripts();
			return;
		}

		wp_register_script( self::PDF_HANDLE, BIZFORMS_URL . 'assets/vendor/pdf-lib.min.js', array(), self::PDF_LIB_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( self::HANDLE, BIZFORMS_URL . 'assets/js/app.js', array( self::PDF_HANDLE ), BIZFORMS_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			self::HANDLE,
			'window.BIZFORMS = ' . wp_json_encode( self::config() ) . ';',
			'before'
		);
		self::strip_foreign_scripts();
	}

	/** Dequeue everything that is not ours. */
	public static function strip_foreign_scripts() {
		$scripts = wp_scripts();
		foreach ( (array) $scripts->queue as $handle ) {
			if ( ! self::is_own( $handle ) ) {
				wp_dequeue_script( $handle );
			}
		}
	}

	private static function is_own( $handle ) {
		return self::HANDLE === $handle || self::PDF_HANDLE === $handle;
	}

	public static function nonce_script_tag( $tag, $handle ) {
		if ( ! self::is_own( $handle ) ) {
			return $tag;
		}
		return preg_replace( '/<script\b(?![^>]*\bnonce=)/', '<script nonce="' . esc_attr( self::$nonce ) . '"', $tag );
	}

	public static function nonce_inline_script( $attributes ) {
		if ( isset( $attributes['id'] ) && 0 === strpos( $attributes['id'], self::HANDLE . '-js-' ) ) {
			$attributes['nonce'] = self::$nonce;
		}
		return $attributes;
	}

	private static function config() {
		return array(
			'rest'    => esc_url_raw( rest_url( BIZFORMS_REST_NS . '/' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			// Spanish first: the tool always opens in Spanish; the user can switch to English.
			'lang'    => 'en' === apply_filters( 'bizforms_default_lang', 'es' ) ? 'en' : 'es',
			'version' => BIZFORMS_VERSION,
			'canUse'  => Access::user_can_use(),
		);
	}

	/** Shortcode output. Logged-out visitors get a Spanish message, never the form. */
	public static function render() {
		if ( ! is_user_logged_in() ) {
			$signup = get_option( 'bizforms_signup_url' );
			if ( ! $signup ) {
				$signup = get_option( 'users_can_register' ) ? wp_registration_url() : '';
			}
			$login = wp_login_url( get_permalink() );
			ob_start();
			?>
			<div class="bizforms bizforms--logged-out" lang="es">
				<h2>Licencias de Negocio</h2>
				<p>Esta herramienta gratuita le explica en español los registros que necesita su negocio y le ayuda a llenar los formularios.</p>
				<p>Para usarla, necesita una cuenta gratuita.</p>
				<p class="bizforms__actions">
					<?php if ( $signup ) : ?>
						<a class="bizforms__button" href="<?php echo esc_url( $signup ); ?>">Crear una cuenta gratis</a>
					<?php endif; ?>
					<a class="bizforms__button bizforms__button--secondary" href="<?php echo esc_url( $login ); ?>">Iniciar sesión</a>
				</p>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		return '<div id="bizforms-app" class="bizforms" lang="es" aria-live="polite">'
			. '<noscript><p>Esta herramienta necesita JavaScript. Actívelo en su navegador y recargue la página.</p></noscript>'
			. '<p class="bizforms__loading">Cargando…</p>'
			. '</div>';
	}
}
