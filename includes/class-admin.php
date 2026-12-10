<?php
namespace BizForms;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens: data packs (upload, verification warnings), settings, counts.
 * PDF field mapping comes in a later step.
 */
class Admin {

	const SLUG       = 'bizforms';
	const CAP        = 'manage_options';
	const STALE_DAYS = 183; // About 6 months.

	const FORM_MESSAGES = array(
		'checked'    => 'Blank forms checked.',
		'accepted'   => 'The new version is now in use.',
		'kept'       => 'Kept the current version. You will not be alerted about that file again.',
		'rolledback' => 'Went back to the previous version.',
		'formupload' => 'Uploaded form is now in use.',
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_bizforms_upload_pack', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_bizforms_delete_pack', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_bizforms_settings', array( __CLASS__, 'handle_settings' ) );
		add_action( 'admin_post_bizforms_form', array( __CLASS__, 'handle_form' ) );
		add_action( 'admin_notices', array( __CLASS__, 'stale_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'forms_notice' ) );
	}

	/** Site-wide notice while a form update waits for a decision or a download fails. */
	public static function forms_notice() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$ids = Templates::attention();
		if ( ! $ids ) {
			return;
		}
		$filings = Templates::filings();
		$names   = array_map(
			function ( $id ) use ( $filings ) {
				return $filings[ $id ]['name'] ?? $id;
			},
			$ids
		);
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html( 'Licencias de Negocio: blank form update needs review: ' . implode( ', ', $names ) . '.' ),
			esc_url( admin_url( 'admin.php?page=' . self::SLUG . '#bizforms-forms' ) ),
			esc_html( 'Review' )
		);
	}

	/** The "Blank official forms" section. */
	private static function render_forms() {
		$filings = Templates::filings();
		$state   = Templates::state();
		$next    = wp_next_scheduled( Templates::HOOK );
		$date    = function ( $ts ) {
			return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ts ) : '—';
		};
		$post    = esc_url( admin_url( 'admin-post.php' ) );
		$button  = function ( $id, $do, $label, $class = 'button', $confirm = '' ) use ( $post ) {
			?>
			<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?>" style="display:inline-block;margin:2px 4px 2px 0"<?php echo $confirm ? ' onsubmit="return confirm(\'' . esc_js( $confirm ) . '\');"' : ''; ?>>
				<?php wp_nonce_field( 'bizforms_form' ); ?>
				<input type="hidden" name="action" value="bizforms_form">
				<input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>">
				<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
				<button class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
			</form>
			<?php
		};
		?>
		<h2 id="bizforms-forms">Blank official forms</h2>
		<p>The plugin downloads each blank form from the agency once a week. If an agency changes a form, the new file waits here and you get an email; users keep getting the version in use until someone switches. Next check: <?php echo esc_html( $date( $next ) ); ?>.</p>
		<?php $button( '', 'check', 'Check all forms now' ); ?>
		<table class="widefat striped" style="max-width:1100px;margin-top:8px">
			<thead><tr><th>Form</th><th>In use</th><th>Waiting for a decision</th><th>Manual upload</th></tr></thead>
			<tbody>
			<?php foreach ( $filings as $id => $f ) : ?>
				<?php
				$s       = $state[ $id ] ?? array();
				$active  = $s['active'] ?? null;
				$pending = $s['pending'] ?? null;
				?>
				<tr>
					<td>
						<strong><?php echo esc_html( $f['state'] . ' · ' . $f['name'] ); ?></strong><br>
						<code><?php echo esc_html( $id ); ?></code>
						<?php echo $f['revision'] ? '<br>Mapped to rev. ' . esc_html( $f['revision'] ) : ''; ?>
						<br>
						<?php if ( $f['source_url'] ) : ?>
							<a href="<?php echo esc_url( $f['source_url'] ); ?>" target="_blank" rel="noopener noreferrer">Blank form at the agency</a>
						<?php else : ?>
							<em>No download address: upload by hand.</em>
						<?php endif; ?>
						<?php if ( $f['page'] ) : ?>
							· <a href="<?php echo esc_url( $f['page'] ); ?>" target="_blank" rel="noopener noreferrer">Agency page</a>
						<?php endif; ?>
						<br><small>Last checked: <?php echo esc_html( $date( $s['checked_at'] ?? 0 ) ); ?></small>
						<?php if ( ! empty( $s['error'] ) ) : ?>
							<p style="color:#b32d2e;margin:4px 0 0"><strong>Download problem</strong> since <?php echo esc_html( $date( $s['error_since'] ?? 0 ) ); ?>: <?php echo esc_html( $s['error'] ); ?>. <?php echo $active ? 'Users still get the copy in use.' : 'Upload the blank form by hand to make it available.'; ?></p>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $active ) : ?>
							<a href="<?php echo esc_url( Templates::url( $id ) ); ?>" target="_blank" rel="noopener">View PDF</a><br>
							<small><?php echo esc_html( ( 'upload' === $active['how'] ? 'Uploaded ' : 'Downloaded ' ) . $date( $active['at'] ) ); ?></small>
							<?php self::render_missing( Templates::missing_fields( $id, $active ) ); ?>
							<?php if ( ! empty( $s['previous'] ) ) : ?>
								<br><?php $button( $id, 'rollback', 'Roll back to previous', 'button-link', 'Go back to the version used before the last switch?' ); ?>
							<?php endif; ?>
						<?php else : ?>
							<strong style="color:#b32d2e">None yet.</strong> Users see "form not available".
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $pending ) : ?>
							<?php $missing = Templates::missing_fields( $id, $pending ); ?>
							<a href="<?php echo esc_url( Templates::file_url( $pending['file'] ) ); ?>" target="_blank" rel="noopener">View new PDF</a><br>
							<small>Found <?php echo esc_html( $date( $pending['at'] ) ); ?></small>
							<p style="margin:4px 0">
								<?php
								if ( $missing ) {
									echo '<strong style="color:#b32d2e">Fields changed.</strong> The field list must be updated before switching.';
								} elseif ( ! empty( $pending['same_fields'] ) ) {
									echo '<strong>Same fields.</strong> Probably a re-published file; compare the printed text, then switch.';
								} elseif ( $active ) {
									echo '<strong>Fields added or removed</strong>, but every field the plugin fills is still there. Check a test fill, then switch.';
								} else {
									echo 'First download.';
								}
								?>
							</p>
							<?php self::render_missing( $missing ); ?>
							<?php $button( $id, 'accept', 'Use the new version', 'button button-primary', $missing ? 'Some fields the plugin fills are missing from this file, so those answers would not appear on the form. Switch anyway?' : '' ); ?>
							<?php if ( $active ) : ?>
								<?php $button( $id, 'keep', 'Keep the current version' ); ?>
							<?php endif; ?>
						<?php else : ?>
							—
						<?php endif; ?>
					</td>
					<td>
						<form method="post" enctype="multipart/form-data" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?>">
							<?php wp_nonce_field( 'bizforms_form' ); ?>
							<input type="hidden" name="action" value="bizforms_form">
							<input type="hidden" name="do" value="upload">
							<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
							<input type="file" name="pdf" accept=".pdf,application/pdf" required style="max-width:200px">
							<button class="button">Upload and use</button>
						</form>
						<small>For agencies that block automated downloads.</small>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private static function render_missing( array $missing ) {
		if ( ! $missing ) {
			return;
		}
		echo '<details style="margin:4px 0"><summary style="color:#b32d2e">' . esc_html( count( $missing ) . ' field(s) the plugin fills are not in this file' ) . '</summary><ul style="list-style:disc;margin-left:2em">';
		foreach ( array_slice( $missing, 0, 50 ) as $name ) {
			echo '<li><code>' . esc_html( $name ) . '</code></li>';
		}
		echo '</ul></details>';
	}

	public static function handle_form() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'bizforms_form' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';

		if ( 'check' === $do ) {
			Templates::check_all();
			self::back( 'checked' );
		}
		if ( ! isset( Templates::filings()[ $id ] ) ) {
			self::back();
		}
		switch ( $do ) {
			case 'accept':
				Templates::accept( $id );
				self::back( 'accepted' );
				break;
			case 'keep':
				Templates::keep( $id );
				self::back( 'kept' );
				break;
			case 'rollback':
				Templates::rollback( $id );
				self::back( 'rolledback' );
				break;
			case 'upload':
				$file  = $_FILES['pdf'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$error = '';
				if ( ! $file || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
					$error = 'No file was received.';
				} elseif ( (int) $file['size'] > Templates::MAX_BYTES ) {
					$error = 'The file is larger than 15 MB.';
				} else {
					$result = Templates::upload( $id, (string) file_get_contents( $file['tmp_name'] ) );
					if ( is_wp_error( $result ) ) {
						$error = 'Upload failed: ' . $result->get_error_message() . '.';
					}
				}
				if ( $error ) {
					set_transient( 'bizforms_upload_errors_' . get_current_user_id(), array( $error ), 5 * MINUTE_IN_SECONDS );
					self::back();
				}
				self::back( 'formupload' );
				break;
		}
		self::back();
	}

	public static function menu() {
		add_menu_page( 'Licencias de Negocio', 'Licencias', self::CAP, self::SLUG, array( __CLASS__, 'page' ), 'dashicons-clipboard', 58 );
	}

	/** Site-wide warning when any pack has not been verified in 6 months. */
	public static function stale_notice() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		foreach ( Packs::all_codes() as $state ) {
			$pack = Packs::get( $state );
			$days = $pack ? Packs::days_since_verified( $pack ) : null;
			if ( null === $days || $days > self::STALE_DAYS ) {
				printf(
					'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
					esc_html( sprintf( 'Licencias de Negocio: the %s data pack has not been verified against the agencies in over 6 months.', $state ) ),
					esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ),
					esc_html( 'Review packs' )
				);
			}
		}
	}

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'biz-forms' ) );
		}
		$errors = get_transient( 'bizforms_upload_errors_' . get_current_user_id() );
		delete_transient( 'bizforms_upload_errors_' . get_current_user_id() );
		$msg = isset( $_GET['bizforms_msg'] ) ? sanitize_key( wp_unslash( $_GET['bizforms_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="wrap">
			<h1>Licencias de Negocio</h1>

			<?php if ( 'uploaded' === $msg ) : ?>
				<div class="notice notice-success"><p>Data pack uploaded.</p></div>
			<?php elseif ( 'deleted' === $msg ) : ?>
				<div class="notice notice-success"><p>Uploaded pack removed.</p></div>
			<?php elseif ( 'saved' === $msg ) : ?>
				<div class="notice notice-success"><p>Settings saved.</p></div>
			<?php elseif ( isset( self::FORM_MESSAGES[ $msg ] ) ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( self::FORM_MESSAGES[ $msg ] ); ?></p></div>
			<?php endif; ?>

			<?php if ( $errors ) : ?>
				<div class="notice notice-error">
					<p><strong>Nothing was saved. Please fix:</strong></p>
					<ul style="list-style:disc;margin-left:2em">
						<?php foreach ( (array) $errors as $error ) : ?>
							<li><?php echo esc_html( $error ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<h2>Data packs</h2>
			<table class="widefat striped" style="max-width:900px">
				<thead><tr><th>State</th><th>Source</th><th>Filings</th><th>Last verified</th><th></th></tr></thead>
				<tbody>
				<?php foreach ( Packs::all_codes() as $state ) : ?>
					<?php
					$pack   = Packs::get( $state );
					$source = Packs::source( $state );
					$days   = $pack ? Packs::days_since_verified( $pack ) : null;
					$stale  = null === $days || $days > self::STALE_DAYS;
					?>
					<tr>
						<td><strong><?php echo esc_html( $state ); ?></strong></td>
						<td><?php echo esc_html( 'uploaded' === $source ? 'Uploaded' : 'Bundled with plugin' ); ?></td>
						<td><?php echo esc_html( (string) count( (array) ( $pack['filings'] ?? array() ) ) ); ?></td>
						<td>
							<?php echo esc_html( $pack['last_verified'] ?? '—' ); ?>
							<?php if ( $stale ) : ?>
								<span style="color:#b32d2e;font-weight:600"> — over 6 months, review needed</span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( 'uploaded' === $source ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Remove the uploaded pack? The bundled one, if any, will be used instead.');">
									<?php wp_nonce_field( 'bizforms_delete_pack' ); ?>
									<input type="hidden" name="action" value="bizforms_delete_pack">
									<input type="hidden" name="state" value="<?php echo esc_attr( $state ); ?>">
									<button class="button-link-delete button-link">Remove upload</button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h3>Upload a data pack</h3>
			<p>One JSON file per state. It replaces any earlier upload for the same state. Packs are checked for structure and for forbidden words before they are saved.</p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'bizforms_upload_pack' ); ?>
				<input type="hidden" name="action" value="bizforms_upload_pack">
				<input type="file" name="pack" accept=".json,application/json" required>
				<?php submit_button( 'Upload and check', 'primary', 'submit', false ); ?>
			</form>

			<?php self::render_forms(); ?>

			<h2>Settings</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'bizforms_settings' ); ?>
				<input type="hidden" name="action" value="bizforms_settings">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bizforms_daily_limit">Documents per user per day</label></th>
						<td><input type="number" min="1" max="500" id="bizforms_daily_limit" name="daily_limit" value="<?php echo esc_attr( (string) get_option( 'bizforms_daily_limit', 20 ) ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="bizforms_signup_url">Signup page URL</label></th>
						<td><input type="url" class="regular-text" id="bizforms_signup_url" name="signup_url" value="<?php echo esc_attr( (string) get_option( 'bizforms_signup_url', '' ) ); ?>">
						<p class="description">Shown to logged-out visitors. Leave empty to use the WordPress registration page.</p></td>
					</tr>
					<tr>
						<th scope="row"><label for="bizforms_admin_email">Email for problem reports and form-change alerts</label></th>
						<td><input type="email" class="regular-text" id="bizforms_admin_email" name="admin_email" value="<?php echo esc_attr( (string) get_option( 'bizforms_admin_email', get_option( 'admin_email' ) ) ); ?>"></td>
					</tr>
				</table>
				<?php submit_button( 'Save settings' ); ?>
			</form>

			<h2>Usage (counts only, last 30 days)</h2>
			<?php self::render_stats(); ?>
		</div>
		<?php
	}

	private static function render_stats() {
		$stats  = (array) get_option( 'bizforms_stats', array() );
		$cutoff = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		$totals = array();
		foreach ( $stats as $day => $filings ) {
			if ( $day < $cutoff ) {
				continue;
			}
			foreach ( (array) $filings as $filing => $events ) {
				foreach ( (array) $events as $event => $count ) {
					$totals[ $filing ][ $event ] = ( $totals[ $filing ][ $event ] ?? 0 ) + (int) $count;
				}
			}
		}
		if ( ! $totals ) {
			echo '<p>No activity yet.</p>';
			return;
		}
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Filing</th><th>Event</th><th>Count</th></tr></thead><tbody>';
		foreach ( $totals as $filing => $events ) {
			ksort( $events );
			foreach ( $events as $event => $count ) {
				printf( '<tr><td>%s</td><td>%s</td><td>%d</td></tr>', esc_html( $filing ), esc_html( $event ), (int) $count );
			}
		}
		echo '</tbody></table>';
	}

	private static function back( $msg = '' ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		if ( $msg ) {
			$url = add_query_arg( 'bizforms_msg', $msg, $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	public static function handle_upload() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'bizforms_upload_pack' );

		$file   = $_FILES['pack'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$errors = array();
		if ( ! $file || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$errors[] = 'No file was received.';
		} elseif ( ! preg_match( '/\.json$/i', (string) $file['name'] ) ) {
			$errors[] = 'The file must end in .json.';
		} elseif ( (int) $file['size'] > Packs::MAX_BYTES ) {
			$errors[] = 'The file is larger than 1 MB.';
		} else {
			$result = Packs::save_upload( (string) file_get_contents( $file['tmp_name'] ) );
			$errors = $result['errors'];
		}

		if ( $errors ) {
			set_transient( 'bizforms_upload_errors_' . get_current_user_id(), array_slice( $errors, 0, 100 ), 5 * MINUTE_IN_SECONDS );
			self::back();
		}
		self::back( 'uploaded' );
	}

	public static function handle_delete() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'bizforms_delete_pack' );
		$state = isset( $_POST['state'] ) ? strtoupper( sanitize_key( wp_unslash( $_POST['state'] ) ) ) : '';
		if ( preg_match( '/^[A-Z]{2}$/', $state ) ) {
			Packs::delete_upload( $state );
		}
		self::back( 'deleted' );
	}


	public static function handle_settings() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'bizforms_settings' );
		$limit = isset( $_POST['daily_limit'] ) ? absint( $_POST['daily_limit'] ) : 20;
		update_option( 'bizforms_daily_limit', max( 1, min( 500, $limit ) ) );
		update_option( 'bizforms_signup_url', isset( $_POST['signup_url'] ) ? esc_url_raw( wp_unslash( $_POST['signup_url'] ) ) : '' );
		$email = isset( $_POST['admin_email'] ) ? sanitize_email( wp_unslash( $_POST['admin_email'] ) ) : '';
		update_option( 'bizforms_admin_email', is_email( $email ) ? $email : get_option( 'admin_email' ) );
		self::back( 'saved' );
	}
}
