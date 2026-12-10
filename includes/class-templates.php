<?php
namespace BizForms;

defined( 'ABSPATH' ) || exit;

/**
 * Blank official PDFs, downloaded from the agencies.
 *
 * Each PDF filing in a pack names its blank form's address ("source_url").
 * Once a week the server downloads it and compares it with the copy in use:
 *
 *  - Same file: nothing happens.
 *  - Different file: the new one is kept aside as "pending", the copy in use
 *    keeps working, and the admin gets an email. An admin switches to the new
 *    version (or keeps the current one) on the Licencias screen, after checking
 *    that the plugin's field list still matches the form.
 *
 * The first download of a form goes into use right away when every field the
 * plugin fills is in it. Agencies that block automated downloads get a manual
 * upload on the Licencias screen instead.
 *
 * Only blank government forms are downloaded and stored here. Nothing a user
 * types is ever involved.
 */
class Templates {

	const HOOK      = 'bizforms_check_templates';
	const OPTION    = 'bizforms_template_state';
	const DIR       = 'bizforms-templates';
	const MAX_BYTES = 15728640; // 15 MB.
	const KEEP_IGNORED = 10;

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'check_all' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/** Weekly check; the first one runs a minute after the plugin is active. */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'weekly', self::HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	// ------------------------------------------------------------------ what to fetch

	/**
	 * Every PDF filing across all packs: id => [ name, source_url, page, fields ].
	 * "fields" are the PDF field names the plugin fills for that filing.
	 */
	public static function filings() {
		$out = array();
		foreach ( Packs::all_codes() as $code ) {
			$pack = Packs::get( $code );
			if ( ! $pack ) {
				continue;
			}
			$pack = Packs::expand( $pack );
			foreach ( (array) ( $pack['filings'] ?? array() ) as $f ) {
				if ( 'pdf' !== ( $f['method'] ?? '' ) || empty( $f['id'] ) || isset( $out[ $f['id'] ] ) ) {
					continue;
				}
				$out[ $f['id'] ] = array(
					'state'      => $code,
					'name'       => $f['name']['en'] ?? $f['id'],
					'template'   => $f['template'] ?? '',
					'revision'   => $f['form_revision'] ?? '',
					'source_url' => $f['source_url'] ?? '',
					'page'       => $f['url'] ?? '',
					'fields'     => self::mapped_fields( $f ),
				);
			}
		}
		return $out;
	}

	/** PDF field names a filing writes to, from field targets and outputs. */
	private static function mapped_fields( array $f ) {
		$names = array();
		foreach ( (array) ( $f['fields'] ?? array() ) as $field ) {
			$targets = $field['target'] ?? array();
			if ( isset( $targets['pdf_field'] ) ) {
				$targets = array( $targets );
			}
			foreach ( (array) $targets as $t ) {
				if ( ! empty( $t['pdf_field'] ) ) {
					$names[] = $t['pdf_field'];
				}
			}
		}
		foreach ( (array) ( $f['outputs'] ?? array() ) as $o ) {
			foreach ( array( 'pdf_field', 'pdf_checkbox' ) as $k ) {
				if ( ! empty( $o[ $k ] ) ) {
					$names[] = $o[ $k ];
				}
			}
		}
		return array_values( array_unique( $names ) );
	}

	// ------------------------------------------------------------------ state

	public static function state() {
		return (array) get_option( self::OPTION, array() );
	}

	/** Save, then delete stored files no version refers to any more. */
	private static function save_state( array $state ) {
		update_option( self::OPTION, $state, false );
		foreach ( $state as $id => $s ) {
			self::prune( $id, $s );
		}
	}

	/**
	 * Delete a form's stored files that are not its active, pending or previous
	 * version. (Two versions can be the same file, so files are never deleted
	 * one by one.)
	 */
	private static function prune( $id, array $s ) {
		$keep = array();
		foreach ( array( 'active', 'pending', 'previous' ) as $k ) {
			if ( ! empty( $s[ $k ]['file'] ) ) {
				$keep[ $s[ $k ]['file'] ] = true;
			}
		}
		$pattern = '/^' . preg_quote( sanitize_file_name( $id ), '/' ) . '-[0-9a-f]{12}\.pdf$/';
		foreach ( glob( self::base_dir() . '*.pdf' ) ?: array() as $path ) {
			$file = basename( $path );
			if ( preg_match( $pattern, $file ) && ! isset( $keep[ $file ] ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/** Public URL of the copy in use, or ''. Built from the current uploads URL, so it survives a site move. */
	public static function url( $id ) {
		$s = self::state();
		return empty( $s[ $id ]['active']['file'] ) ? '' : self::file_url( $s[ $id ]['active']['file'] );
	}

	/** Public URL of a stored file. */
	public static function file_url( $file ) {
		return self::base_url() . rawurlencode( basename( (string) $file ) );
	}

	/** Map of filing id => URL of the copy in use. */
	public static function urls() {
		$out = array();
		foreach ( array_keys( self::state() ) as $id ) {
			$url = self::url( $id );
			if ( $url ) {
				$out[ $id ] = $url;
			}
		}
		return $out;
	}

	/** Mapped fields missing from a stored version (field names compared by their last part). */
	public static function missing_fields( $id, array $version ) {
		$filings = self::filings();
		if ( empty( $filings[ $id ] ) ) {
			return array();
		}
		$have = array();
		foreach ( (array) ( $version['fields'] ?? array() ) as $name ) {
			$have[ self::short_name( $name ) ] = true;
		}
		$missing = array();
		foreach ( $filings[ $id ]['fields'] as $name ) {
			if ( ! isset( $have[ self::short_name( $name ) ] ) ) {
				$missing[] = $name;
			}
		}
		return $missing;
	}

	/** "topmostSubform[0].Page1[0].f1_2[0]" and "f1_2[0]" both become "f1_2[0]". */
	private static function short_name( $name ) {
		$parts = explode( '.', (string) $name );
		return end( $parts );
	}

	/** Forms with a new version waiting, or a download problem. */
	public static function attention() {
		$out = array();
		foreach ( self::state() as $id => $s ) {
			if ( ! empty( $s['pending'] ) || ! empty( $s['error'] ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	// ------------------------------------------------------------------ checking

	/** Download every form and record what changed. Sends one email if anything needs a person. */
	public static function check_all() {
		$news = array();
		foreach ( self::filings() as $id => $f ) {
			$note = self::check( $id, $f );
			if ( $note ) {
				$news[ $id ] = $note;
			}
		}
		if ( $news ) {
			self::alert( $news );
		}
		return $news;
	}

	/**
	 * Check one form. Returns a line for the alert email, or ''.
	 */
	public static function check( $id, array $f ) {
		$all = self::state();
		$s   = $all[ $id ] ?? array();
		$s['checked_at'] = time();

		if ( empty( $f['source_url'] ) ) {
			$all[ $id ] = $s;
			self::save_state( $all );
			return '';
		}

		$got = self::download( $f['source_url'] );
		if ( is_wp_error( $got ) ) {
			sleep( 5 ); // One retry for passing network trouble.
			$got = self::download( $f['source_url'] );
		}
		if ( is_wp_error( $got ) ) {
			$s['error']        = $got->get_error_message();
			$s['error_since']  = $s['error_since'] ?? time();
			$s['error_checks'] = (int) ( $s['error_checks'] ?? 0 ) + 1;
			$all[ $id ]        = $s;
			self::save_state( $all );
			// Alert once: right away if there is no copy in use, otherwise when it fails
			// two checks in a row (a one-off outage is not worth an email). The copy in
			// use keeps working meanwhile.
			$alert_at = empty( $s['active'] ) ? 1 : 2;
			return $s['error_checks'] === $alert_at ? sprintf( '%s: could not download the blank form (%s). %s', $f['name'], $s['error'], empty( $s['active'] ) ? 'The form is not available to users until it is uploaded by hand.' : 'Users still get the copy in use.' ) : '';
		}
		unset( $s['error'], $s['error_since'], $s['error_checks'] );

		$sha = hash( 'sha256', $got );
		$known = array_filter(
			array(
				$s['active']['sha'] ?? '',
				$s['pending']['sha'] ?? '',
			)
		);
		if ( in_array( $sha, $known, true ) || in_array( $sha, (array) ( $s['ignored'] ?? array() ), true ) ) {
			$all[ $id ] = $s;
			self::save_state( $all );
			return '';
		}

		$version = ( $sha === ( $s['previous']['sha'] ?? '' ) ) ? $s['previous'] : self::store( $id, $got, 'download' );
		if ( is_wp_error( $version ) ) {
			$s['error'] = $version->get_error_message();
			$all[ $id ] = $s;
			self::save_state( $all );
			return sprintf( '%s: %s', $f['name'], $s['error'] );
		}

		$missing = self::missing_fields( $id, $version );

		if ( empty( $s['active'] ) && ! $missing ) {
			// First copy and it has every field: put it in use.
			$s['active'] = $version;
			$all[ $id ]  = $s;
			self::save_state( $all );
			return '';
		}

		$version['same_fields'] =! empty( $s['active'] ) && self::same_fields( $s['active'], $version );
		$s['pending']           = $version;
		$all[ $id ]             = $s;
		self::save_state( $all );

		if ( empty( $s['active'] ) ) {
			return sprintf( '%s: downloaded, but %d field(s) the plugin fills are not in the file. It is not in use yet.', $f['name'], count( $missing ) );
		}
		if ( $missing ) {
			return sprintf( '%s: the agency changed the form. %d field(s) the plugin fills are no longer in it, so the field list must be updated before switching. Users still get the current copy.', $f['name'], count( $missing ) );
		}
		if ( $version['same_fields'] ) {
			return sprintf( '%s: the agency re-published the form with the same fields. Probably safe to switch; check the printed text first. Users still get the current copy.', $f['name'] );
		}
		return sprintf( '%s: the agency changed the form. Every field the plugin fills is still there, but others were added or removed. Check it before switching. Users still get the current copy.', $f['name'] );
	}

	private static function same_fields( array $a, array $b ) {
		$x = (array) ( $a['fields'] ?? array() );
		$y = (array) ( $b['fields'] ?? array() );
		sort( $x );
		sort( $y );
		return $x === $y;
	}

	/** @return string|\WP_Error The PDF bytes. */
	private static function download( $url ) {
		if ( 0 !== stripos( $url, 'https://' ) ) {
			return new \WP_Error( 'bizforms_url', 'the address must start with https://' );
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 45,
				'redirection'         => 5,
				'limit_response_size' => self::MAX_BYTES,
				'user-agent'          => 'LicenciasDeNegocio/' . BIZFORMS_VERSION . ' (WordPress plugin; weekly check for blank form updates)',
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'bizforms_http', $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new \WP_Error( 'bizforms_http', 'the agency\'s site answered ' . $code . ( 404 === $code ? ' (not found: the form may have moved)' : '' ) );
		}
		$body = (string) wp_remote_retrieve_body( $response );
		if ( 0 !== strpos( ltrim( substr( $body, 0, 1024 ) ), '%PDF-' ) ) {
			return new \WP_Error( 'bizforms_type', 'the address did not return a PDF (the site may block automated downloads)' );
		}
		return $body;
	}

	// ------------------------------------------------------------------ files

	private static function base_dir() {
		return trailingslashit( wp_get_upload_dir()['basedir'] ) . self::DIR . '/';
	}

	private static function base_url() {
		return trailingslashit( wp_get_upload_dir()['baseurl'] ) . self::DIR . '/';
	}

	/**
	 * Save PDF bytes as a new version of a form.
	 *
	 * @return array|\WP_Error Version: file, sha, fields, at, how ('download' or 'upload').
	 */
	public static function store( $id, $bytes, $how ) {
		if ( 0 !== strpos( ltrim( substr( (string) $bytes, 0, 1024 ) ), '%PDF-' ) ) {
			return new \WP_Error( 'bizforms_type', 'the file is not a PDF' );
		}
		if ( strlen( $bytes ) > self::MAX_BYTES ) {
			return new \WP_Error( 'bizforms_size', 'the file is larger than 15 MB' );
		}
		$dir = self::base_dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return new \WP_Error( 'bizforms_dir', 'could not create the uploads/' . self::DIR . ' folder' );
		}
		if ( ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$sha  = hash( 'sha256', $bytes );
		$file = sanitize_file_name( $id ) . '-' . substr( $sha, 0, 12 ) . '.pdf';
		if ( false === file_put_contents( $dir . $file, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return new \WP_Error( 'bizforms_write', 'could not save the file' );
		}
		return array(
			'file'   => $file,
			'sha'    => $sha,
			'fields' => self::field_names( $bytes ),
			'at'     => time(),
			'how'    => $how,
			'bytes'  => strlen( $bytes ),
		);
	}

	/**
	 * Form field names in a PDF (each field's own name, the /T entry), read
	 * from the file and from its compressed object streams. Good enough to
	 * tell whether the fields a pack fills are still there.
	 */
	public static function field_names( $bytes ) {
		$chunks = array( $bytes );
		// Some files have no line break before "endstream"; zlib ignores trailing bytes.
		if ( preg_match_all( '/stream\r?\n(.*?)endstream/s', $bytes, $m ) ) {
			foreach ( $m[1] as $data ) {
				$plain = @gzuncompress( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				if ( false !== $plain && false !== strpos( $plain, '/T' ) ) {
					$chunks[] = $plain;
				}
			}
		}
		$names = array();
		foreach ( $chunks as $chunk ) {
			if ( preg_match_all( '/\/T\s*\(((?:\\\\.|[^\\\\)])*)\)/s', $chunk, $mm ) ) {
				foreach ( $mm[1] as $raw ) {
					$names[] = self::pdf_string( $raw );
				}
			}
			if ( preg_match_all( '/\/T\s*<([0-9A-Fa-f\s]*)>/', $chunk, $mm ) ) {
				foreach ( $mm[1] as $hex ) {
					$names[] = self::utf16( (string) hex2bin( preg_replace( '/\s+/', '', strlen( $hex ) % 2 ? $hex . '0' : $hex ) ) );
				}
			}
		}
		$names = array_values( array_unique( array_filter( $names, 'strlen' ) ) );
		sort( $names );
		return $names;
	}

	/** Decode a PDF literal string's escapes. */
	private static function pdf_string( $raw ) {
		$out = preg_replace_callback(
			'/\\\\([nrtbf()\\\\]|[0-7]{1,3}|\r?\n)/',
			function ( $m ) {
				$map = array( 'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0c", '(' => '(', ')' => ')', '\\' => '\\' );
				if ( isset( $map[ $m[1] ] ) ) {
					return $map[ $m[1] ];
				}
				if ( ctype_digit( $m[1] ) ) {
					return chr( octdec( $m[1] ) & 0xFF );
				}
				return ''; // Line continuation.
			},
			$raw
		);
		return self::utf16( $out );
	}

	private static function utf16( $s ) {
		if ( 0 === strpos( $s, "\xFE\xFF" ) && function_exists( 'mb_convert_encoding' ) ) {
			return (string) mb_convert_encoding( substr( $s, 2 ), 'UTF-8', 'UTF-16BE' );
		}
		return $s;
	}

	// ------------------------------------------------------------------ admin actions

	/** Put the waiting version in use. The one it replaces is kept for "roll back". */
	public static function accept( $id ) {
		$all = self::state();
		if ( empty( $all[ $id ]['pending'] ) ) {
			return;
		}
		$s             = $all[ $id ];
		$s['previous'] = $s['active'] ?? null;
		$s['active']   = $s['pending'];
		unset( $s['pending'] );
		$all[ $id ] = $s;
		self::save_state( $all );
	}

	/** Keep the copy in use and don't alert about this version again. */
	public static function keep( $id ) {
		$all = self::state();
		if ( empty( $all[ $id ]['pending'] ) ) {
			return;
		}
		$s              = $all[ $id ];
		$s['ignored']   = array_slice( array_merge( array( $s['pending']['sha'] ), (array) ( $s['ignored'] ?? array() ) ), 0, self::KEEP_IGNORED );
		unset( $s['pending'] );
		$all[ $id ] = $s;
		self::save_state( $all );
	}

	/** Go back to the version in use before the last switch. */
	public static function rollback( $id ) {
		$all = self::state();
		if ( empty( $all[ $id ]['previous'] ) ) {
			return;
		}
		$s              = $all[ $id ];
		$current        = $s['active'] ?? null;
		$s['active']    = $s['previous'];
		$s['previous']  = $current;
		$all[ $id ]     = $s;
		self::save_state( $all );
	}

	/**
	 * Use an uploaded file (for agencies that block automated downloads).
	 *
	 * @return array|\WP_Error The new version.
	 */
	public static function upload( $id, $bytes ) {
		$version = self::store( $id, $bytes, 'upload' );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		$all = self::state();
		$s   = $all[ $id ] ?? array();
		unset( $s['pending'] );
		if ( ! empty( $s['active'] ) && $s['active']['sha'] !== $version['sha'] ) {
			$s['previous'] = $s['active'];
		}
		$s['active'] = $version;
		unset( $s['error'], $s['error_since'] );
		$all[ $id ] = $s;
		self::save_state( $all );
		return $version;
	}

	// ------------------------------------------------------------------ alerts

	private static function alert( array $news ) {
		$to = get_option( 'bizforms_admin_email', get_option( 'admin_email' ) );
		if ( ! is_email( $to ) ) {
			return;
		}
		$lines   = array( 'The weekly check of the blank official forms found something that needs a person:', '' );
		foreach ( $news as $line ) {
			$lines[] = '- ' . $line;
		}
		$lines[] = '';
		$lines[] = 'Review and decide on the Licencias screen: ' . admin_url( 'admin.php?page=' . Admin::SLUG . '#bizforms-forms' );
		$lines[] = '';
		$lines[] = 'Nothing switches by itself. Until someone decides, users keep getting the form version currently in use.';
		wp_mail( $to, '[Licencias de Negocio] Blank form update needs review', implode( "\n", $lines ) );
	}
}
