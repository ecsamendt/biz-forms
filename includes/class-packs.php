<?php
namespace BizForms;

defined( 'ABSPATH' ) || exit;

/**
 * State data packs: one JSON document per state.
 *
 * An admin-uploaded pack (stored in the option "bizforms_pack_{STATE}") wins over
 * the pack bundled in data/packs/{state}.json. Bundled packs are for development
 * and as a starting point; production content is uploaded so it can change
 * without a plugin release.
 */
class Packs {

	const MAX_BYTES = 1048576; // 1 MB.

	/** pdf: fill an official PDF. portal / mail: copy sheet for a website or a paper form. info: explanation only. */
	const METHODS = array( 'pdf', 'portal', 'mail', 'info' );

	const FIELD_TYPES = array( 'text', 'textarea', 'choice', 'select', 'date', 'ssn', 'itin', 'ein', 'phone', 'zip', 'state', 'email', 'number', 'checkbox' );

	/**
	 * Words that may not appear anywhere in a pack. In much of Latin America a
	 * "notario" is a lawyer, so these imply legal service or a promised outcome.
	 * Matched on whole words, ignoring case and accents, with gender/plural forms.
	 */
	const FORBIDDEN = array(
		'notario'      => '/\bnotari[oa]s?\b/u',
		'abogado'      => '/\babogad[oa]s?\b/u',
		'asesor legal' => '/\basesor(?:a|es|as)?\s+legal(?:es)?\b/u',
		'garantizado'  => '/\bgarantizad[oa]s?\b/u',
		'aprobado'     => '/\baprobad[oa]s?\b/u',
	);

	/** The federal pack's code. Its filings and intake apply in every state. */
	const FEDERAL = 'US';

	/** States that have a pack available (uploaded or bundled). Excludes the federal pack. */
	public static function available_states() {
		return array_values( array_diff( self::all_codes(), array( self::FEDERAL ) ) );
	}

	/**
	 * A state's pack with the federal pack merged in: federal intake questions
	 * are added after the state's (unless the state defines the same id), and
	 * federal filings are added unless the state overrides the same filing id.
	 */
	public static function merged( $state ) {
		$pack = self::get( $state );
		if ( ! $pack || self::FEDERAL === strtoupper( (string) $state ) ) {
			return $pack;
		}
		$federal = self::get( self::FEDERAL );
		if ( ! $federal ) {
			return $pack;
		}
		foreach ( array( 'intake', 'filings' ) as $list ) {
			$have = array_column( (array) ( $pack[ $list ] ?? array() ), 'id' );
			foreach ( (array) ( $federal[ $list ] ?? array() ) as $item ) {
				if ( isset( $item['id'] ) && ! in_array( $item['id'], $have, true ) ) {
					$item['federal']  = true;
					$pack[ $list ][]  = $item;
				}
			}
		}
		return $pack;
	}

	/** Every pack code, federal included. */
	public static function all_codes() {
		$states = array();
		foreach ( glob( BIZFORMS_DIR . 'data/packs/*.json' ) ?: array() as $file ) {
			$states[] = strtoupper( basename( $file, '.json' ) );
		}
		foreach ( (array) get_option( 'bizforms_pack_index', array() ) as $state ) {
			$states[] = $state;
		}
		$states = array_values( array_unique( $states ) );
		sort( $states );
		return $states;
	}

	/**
	 * Load a pack as an array, or null.
	 *
	 * @param string $state Two-letter state code.
	 */
	public static function get( $state ) {
		$state = strtoupper( (string) $state );
		if ( ! preg_match( '/^[A-Z]{2}$/', $state ) ) {
			return null;
		}
		$stored = get_option( 'bizforms_pack_' . $state );
		if ( is_array( $stored ) ) {
			return $stored;
		}
		$file = BIZFORMS_DIR . 'data/packs/' . strtolower( $state ) . '.json';
		if ( is_readable( $file ) ) {
			$pack = json_decode( (string) file_get_contents( $file ), true );
			return is_array( $pack ) ? $pack : null;
		}
		return null;
	}

	/**
	 * Blank official PDFs are downloaded from the agencies by Templates, not
	 * bundled with the plugin. Map: filing id => URL of the copy in use.
	 */
	public static function template_urls() {
		return Templates::urls();
	}

	/**
	 * Filings may share questions: "fields_from": "fbn" copies the pack's
	 * field_sets.fbn in front of the filing's own fields.
	 */
	public static function expand( array $pack ) {
		$sets = (array) ( $pack['field_sets'] ?? array() );
		foreach ( (array) ( $pack['filings'] ?? array() ) as $i => $f ) {
			if ( empty( $f['fields_from'] ) ) {
				continue;
			}
			$fields = array();
			foreach ( (array) $f['fields_from'] as $name ) {
				if ( isset( $sets[ $name ] ) && is_array( $sets[ $name ] ) ) {
					$fields = array_merge( $fields, $sets[ $name ] );
				}
			}
			$pack['filings'][ $i ]['fields'] = array_merge( $fields, (array) ( $f['fields'] ?? array() ) );
		}
		unset( $pack['field_sets'] );
		return $pack;
	}

	/** The pack as sent to the browser: shared fields expanded, each PDF filing's template URL added. */
	public static function for_browser( array $pack ) {
		$pack = self::expand( $pack );
		$urls = self::template_urls();
		foreach ( (array) ( $pack['filings'] ?? array() ) as $i => $f ) {
			if ( 'pdf' === ( $f['method'] ?? '' ) && ! empty( $urls[ $f['id'] ] ) ) {
				$pack['filings'][ $i ]['template_url'] = esc_url_raw( $urls[ $f['id'] ] );
			}
		}
		return $pack;
	}

	/** Where a state's pack comes from: 'uploaded', 'bundled' or null. */
	public static function source( $state ) {
		if ( is_array( get_option( 'bizforms_pack_' . $state ) ) ) {
			return 'uploaded';
		}
		return is_readable( BIZFORMS_DIR . 'data/packs/' . strtolower( $state ) . '.json' ) ? 'bundled' : null;
	}

	/**
	 * Validate and store an uploaded pack.
	 *
	 * @param string $json Raw file contents.
	 * @return array{ok:bool,errors:string[],state?:string}
	 */
	public static function save_upload( $json ) {
		$result = self::validate_json( $json );
		if ( ! $result['ok'] ) {
			return $result;
		}
		$pack  = $result['pack'];
		$state = $pack['state'];
		update_option( 'bizforms_pack_' . $state, $pack, false );
		$index   = (array) get_option( 'bizforms_pack_index', array() );
		$index[] = $state;
		update_option( 'bizforms_pack_index', array_values( array_unique( $index ) ), false );
		return array( 'ok' => true, 'errors' => array(), 'state' => $state );
	}

	/** Remove an uploaded pack (the bundled one, if any, takes over again). */
	public static function delete_upload( $state ) {
		delete_option( 'bizforms_pack_' . $state );
		$index = array_diff( (array) get_option( 'bizforms_pack_index', array() ), array( $state ) );
		update_option( 'bizforms_pack_index', array_values( $index ), false );
	}

	/**
	 * @param string $json Raw JSON.
	 * @return array{ok:bool,errors:string[],pack?:array}
	 */
	public static function validate_json( $json ) {
		if ( strlen( $json ) > self::MAX_BYTES ) {
			return array( 'ok' => false, 'errors' => array( 'File is larger than 1 MB.' ) );
		}
		$pack = json_decode( $json, true );
		if ( ! is_array( $pack ) ) {
			return array( 'ok' => false, 'errors' => array( 'Not valid JSON: ' . json_last_error_msg() ) );
		}
		$errors = array_merge( self::validate_structure( $pack ), self::find_forbidden_words( $pack ) );
		return array( 'ok' => empty( $errors ), 'errors' => $errors, 'pack' => $pack );
	}

	/** Structural checks. Returns a list of error messages. */
	public static function validate_structure( array $pack ) {
		$e = array();
		foreach ( (array) ( $pack['filings'] ?? array() ) as $i => $f ) {
			foreach ( (array) ( $f['fields_from'] ?? array() ) as $name ) {
				if ( ! isset( $pack['field_sets'][ $name ] ) ) {
					$e[] = "filings[$i]: \"fields_from\" names a field set that does not exist: \"$name\".";
				}
			}
		}
		$pack = self::expand( $pack );

		if ( empty( $pack['state'] ) || ! is_string( $pack['state'] ) || ! preg_match( '/^[A-Z]{2}$/', $pack['state'] ) ) {
			$e[] = '"state" must be a two-letter code such as "CA".';
		}
		if ( empty( $pack['last_verified'] ) || ! self::is_date( $pack['last_verified'] ) ) {
			$e[] = '"last_verified" must be a date in YYYY-MM-DD format.';
		}
		if ( isset( $pack['intake'] ) && ! is_array( $pack['intake'] ) ) {
			$e[] = '"intake" must be a list of questions.';
		}
		foreach ( (array) ( $pack['intake'] ?? array() ) as $i => $q ) {
			$where = "intake[$i]";
			if ( empty( $q['id'] ) || ! self::is_id( $q['id'] ) ) {
				$e[] = "$where: \"id\" is missing or not lowercase letters, digits, - or _.";
			}
			$e = array_merge( $e, self::require_bilingual( $q, 'label', $where ) );
			if ( isset( $q['when'] ) && ( ! is_array( $q['when'] ) || ! $q['when'] || array_keys( $q['when'] ) === range( 0, count( $q['when'] ) - 1 ) ) ) {
				$e[] = "$where: \"when\" must be an object of earlier answers, such as { \"industry\": [\"food\"] }.";
			}
			if ( isset( $q['when_any'] ) ) {
				$any_ok = is_array( $q['when_any'] ) && $q['when_any'] && array_keys( $q['when_any'] ) === range( 0, count( $q['when_any'] ) - 1 );
				foreach ( $any_ok ? $q['when_any'] : array() as $cond ) {
					if ( ! is_array( $cond ) || ! $cond || array_keys( $cond ) === range( 0, count( $cond ) - 1 ) ) {
						$any_ok = false;
					}
				}
				if ( ! $any_ok ) {
					$e[] = "$where: \"when_any\" must be a list of objects of earlier answers; the question is asked when any one matches.";
				}
			}
			if ( empty( $q['options'] ) || ! is_array( $q['options'] ) ) {
				$e[] = "$where: \"options\" must be a non-empty list.";
			}
		}

		$e = array_merge( $e, self::validate_jurisdictions( $pack['jurisdictions'] ?? null ) );

		if ( empty( $pack['filings'] ) || ! is_array( $pack['filings'] ) ) {
			$e[] = '"filings" must be a non-empty list.';
			return $e;
		}
		$seen = array();
		foreach ( $pack['filings'] as $i => $f ) {
			$where = "filings[$i]";
			if ( empty( $f['id'] ) || ! self::is_id( $f['id'] ) ) {
				$e[] = "$where: \"id\" is missing or invalid.";
			} elseif ( isset( $seen[ $f['id'] ] ) ) {
				$e[] = "$where: duplicate id \"{$f['id']}\".";
			} else {
				$seen[ $f['id'] ] = true;
				$where           .= " ({$f['id']})";
			}
			$e = array_merge( $e, self::require_bilingual( $f, 'name', $where ), self::require_bilingual( $f, 'agency', $where ) );
			if ( empty( $f['method'] ) || ! in_array( $f['method'], self::METHODS, true ) ) {
				$e[] = "$where: \"method\" must be one of: " . implode( ', ', self::METHODS ) . '.';
			}
			if ( isset( $f['url'] ) && ! wp_http_validate_url( $f['url'] ) ) {
				$e[] = "$where: \"url\" is not a valid http(s) URL.";
			}
			if ( isset( $f['source_url'] ) && ( ! wp_http_validate_url( $f['source_url'] ) || 0 !== stripos( $f['source_url'], 'https://' ) ) ) {
				$e[] = "$where: \"source_url\" must be an https:// link to the blank PDF.";
			}
			if ( isset( $f['form_revision'] ) && ! is_string( $f['form_revision'] ) ) {
				$e[] = "$where: \"form_revision\" must be text.";
			}
			$field_ids = array();
			foreach ( (array) ( $f['fields'] ?? array() ) as $j => $field ) {
				$fw = "$where.fields[$j]";
				if ( empty( $field['id'] ) || ! self::is_id( $field['id'] ) ) {
					$e[] = "$fw: \"id\" is missing or invalid.";
				} elseif ( isset( $field_ids[ $field['id'] ] ) ) {
					$e[] = "$fw: duplicate field id \"{$field['id']}\".";
				} else {
					$field_ids[ $field['id'] ] = true;
				}
				if ( empty( $field['type'] ) || ! in_array( $field['type'], self::FIELD_TYPES, true ) ) {
					$e[] = "$fw: \"type\" must be one of: " . implode( ', ', self::FIELD_TYPES ) . '.';
				}
				$e = array_merge( $e, self::require_bilingual( $field, 'label', $fw ), self::require_bilingual( $field, 'brief', $fw ) );
			}
		}
		return $e;
	}

	/**
	 * jurisdictions: { counties: [ { id, name, consolidated_city?, offices?, cities?: [ { id, name, offices? } ] } ] }
	 * offices: { filingId: { name: {es,en} | "text", url, note?: {es,en} } }
	 */
	private static function validate_jurisdictions( $j ) {
		if ( null === $j ) {
			return array();
		}
		if ( ! is_array( $j ) || ( isset( $j['counties'] ) && ! is_array( $j['counties'] ) ) ) {
			return array( '"jurisdictions.counties" must be a list.' );
		}
		$e    = array();
		$seen = array();
		foreach ( (array) ( $j['counties'] ?? array() ) as $i => $county ) {
			$where = "jurisdictions.counties[$i]";
			if ( empty( $county['id'] ) || ! self::is_id( $county['id'] ) ) {
				$e[] = "$where: \"id\" is missing or invalid.";
				continue;
			}
			if ( isset( $seen[ $county['id'] ] ) ) {
				$e[] = "$where: duplicate county id \"{$county['id']}\".";
			}
			$seen[ $county['id'] ] = true;
			$where                .= " ({$county['id']})";
			$e                     = array_merge( $e, self::validate_place( $county, $where ) );

			$city_ids = array();
			foreach ( (array) ( $county['cities'] ?? array() ) as $k => $city ) {
				$cw = "$where.cities[$k]";
				if ( empty( $city['id'] ) || ! self::is_id( $city['id'] ) || 'other' === $city['id'] ) {
					$e[] = "$cw: \"id\" is missing or invalid (\"other\" is reserved).";
					continue;
				}
				if ( isset( $city_ids[ $city['id'] ] ) ) {
					$e[] = "$cw: duplicate city id \"{$city['id']}\".";
				}
				$city_ids[ $city['id'] ] = true;
				$e                       = array_merge( $e, self::validate_place( $city, $cw ) );
			}
		}
		return $e;
	}

	/** A county or city: a name, and optional offices with valid links. */
	private static function validate_place( $place, $where ) {
		$e    = array();
		$name = $place['name'] ?? null;
		if ( ! ( is_string( $name ) && '' !== $name ) && ! ( is_array( $name ) && ! empty( $name['es'] ) && ! empty( $name['en'] ) ) ) {
			$e[] = "$where: \"name\" must be text or have both \"es\" and \"en\".";
		}
		foreach ( (array) ( $place['offices'] ?? array() ) as $filing => $office ) {
			if ( empty( $office['name'] ) ) {
				$e[] = "$where.offices.$filing: \"name\" is missing.";
			}
			if ( isset( $office['url'] ) && ( ! wp_http_validate_url( $office['url'] ) || 0 !== stripos( $office['url'], 'https://' ) ) ) {
				$e[] = "$where.offices.$filing: \"url\" must be an https:// link.";
			}
			if ( isset( $office['note'] ) && ! ( is_array( $office['note'] ) && ! empty( $office['note']['es'] ) && ! empty( $office['note']['en'] ) ) ) {
				$e[] = "$where.offices.$filing: \"note\" must have both \"es\" and \"en\".";
			}
		}
		return $e;
	}

	/**
	 * Scan every string (and key) in the pack for forbidden words.
	 * Returns one error per hit with its location.
	 */
	public static function find_forbidden_words( $data, $path = '' ) {
		$errors = array();
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $value ) {
				$child = '' === $path ? (string) $key : ( is_int( $key ) ? "{$path}[$key]" : "$path.$key" );
				if ( is_string( $key ) ) {
					$errors = array_merge( $errors, self::check_text( $key, $child . ' (key)' ) );
				}
				$errors = array_merge( $errors, self::find_forbidden_words( $value, $child ) );
			}
		} elseif ( is_string( $data ) ) {
			$errors = self::check_text( $data, $path );
		}
		return $errors;
	}

	private static function check_text( $text, $where ) {
		$plain  = self::fold( $text );
		$errors = array();
		foreach ( self::FORBIDDEN as $word => $pattern ) {
			if ( preg_match( $pattern, $plain ) ) {
				$errors[] = "$where: contains the forbidden word \"$word\".";
			}
		}
		return $errors;
	}

	/** Lowercase and strip accents so "Notário" and "NOTARIO" both match. */
	private static function fold( $text ) {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		return remove_accents( $text );
	}

	private static function require_bilingual( $obj, $key, $where ) {
		if ( empty( $obj[ $key ]['es'] ) || ! is_string( $obj[ $key ]['es'] ) || empty( $obj[ $key ]['en'] ) || ! is_string( $obj[ $key ]['en'] ) ) {
			return array( "$where: \"$key\" needs both \"es\" and \"en\" text." );
		}
		return array();
	}

	private static function is_id( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^[a-z0-9][a-z0-9_-]*$/', $id );
	}

	private static function is_date( $date ) {
		if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}
		list( $y, $m, $d ) = array_map( 'intval', explode( '-', $date ) );
		return checkdate( $m, $d, $y );
	}

	/** Days since the pack was last checked against the agencies, or null. */
	public static function days_since_verified( array $pack ) {
		if ( empty( $pack['last_verified'] ) || ! self::is_date( $pack['last_verified'] ) ) {
			return null;
		}
		$then = new \DateTimeImmutable( $pack['last_verified'], wp_timezone() );
		$now  = new \DateTimeImmutable( 'now', wp_timezone() );
		return (int) $then->diff( $now )->format( '%r%a' );
	}
}
