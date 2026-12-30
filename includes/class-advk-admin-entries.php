<?php
/**
 * Admin view of participation entries — the only place where quiz
 * correctness is revealed. Includes a day filter and CSV export.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Admin_Entries {

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_advk_export', array( $this, 'export_csv' ) );
		add_action( 'admin_post_advk_delete_entry', array( $this, 'delete_entry' ) );
		add_action( 'admin_post_advk_save_donation', array( $this, 'save_donation' ) );
		add_action( 'admin_post_advk_add_entry', array( $this, 'add_entry' ) );
		add_action( 'admin_post_advk_entry_toggle_winner', array( $this, 'toggle_winner' ) );
	}

	/**
	 * The calendar currently selected in the admin (from the request), validated
	 * against the registered calendars. '' = default calendar.
	 *
	 * @return string
	 */
	private function current_calendar() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- scoping filter only; each state-changing handler verifies its own nonce.
		$raw = isset( $_REQUEST['cal'] ) ? wp_unslash( $_REQUEST['cal'] ) : '';
		return ADVK_Data::normalize_calendar( $raw );
	}

	/**
	 * Manually mark/unmark an entry as a winner, right from the entries list
	 * (admin-post.php?action=advk_entry_toggle_winner). Redirects back to the
	 * entries page keeping the current day filter and page.
	 */
	public function toggle_winner() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'adventura-interactive-advent-calendar' ) );
		}
		$entry = isset( $_POST['entry'] ) ? (int) $_POST['entry'] : 0;
		check_admin_referer( 'advk_entry_toggle_winner_' . $entry );

		$flag      = ! empty( $_POST['flag'] ) ? 1 : 0;
		$entry_day = isset( $_POST['entry_day'] ) ? (int) $_POST['entry_day'] : 0;
		// Prize may be a single value (legacy) or several (checkbox list). Several
		// prizes are stored as one combined label, matching the automatic draw.
		$prize_raw = isset( $_POST['prize'] ) ? wp_unslash( $_POST['prize'] ) : '';
		if ( is_array( $prize_raw ) ) {
			$parts = array();
			foreach ( $prize_raw as $p ) {
				$p = sanitize_text_field( (string) $p );
				if ( '' !== $p ) {
					$parts[] = $p;
				}
			}
			$prize = implode( ', ', $parts );
		} else {
			$prize = sanitize_text_field( (string) $prize_raw );
		}
		if ( $entry ) {
			ADVK_Entries::set_winner( $entry, $flag );
			if ( $entry_day >= 1 && class_exists( 'ADVK_Winners' ) ) {
				if ( $flag ) {
					ADVK_Winners::set_prize_for_winner( $entry_day, $entry, $prize );
				} else {
					ADVK_Winners::clear_prize_for_winner( $entry_day, $entry );
				}
			}
		}

		$day   = isset( $_POST['advk_day'] ) ? (int) $_POST['advk_day'] : 0;
		$paged = isset( $_POST['paged'] ) ? max( 1, (int) $_POST['paged'] ) : 1;
		$url   = add_query_arg(
			array(
				'page'        => 'advk-entries',
				'cal'         => $this->current_calendar(),
				'advk_day'    => $day,
				'paged'       => $paged,
				'advk_notice' => $flag ? 'won' : 'unwon',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Manually create a participation entry from the admin
	 * (admin-post.php?action=advk_add_entry).
	 */
	public function add_entry() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'adventura-interactive-advent-calendar' ) );
		}
		check_admin_referer( 'advk_add_entry' );

		$opts  = ADVK_Settings::get_options();
		$cal   = $this->current_calendar();
		$day   = isset( $_POST['advk_new_day'] ) ? (int) $_POST['advk_new_day'] : 0;
		$first = sanitize_text_field( wp_unslash( $_POST['advk_new_first'] ?? '' ) );
		$last  = sanitize_text_field( wp_unslash( $_POST['advk_new_last'] ?? '' ) );
		$email = sanitize_email( wp_unslash( $_POST['advk_new_email'] ?? '' ) );
		$consent   = ! empty( $_POST['advk_new_consent'] );
		$send_mail = ! empty( $_POST['advk_new_sendmail'] );
		$amount    = isset( $_POST['advk_new_donation'] )
			? (float) str_replace( ',', '.', (string) wp_unslash( $_POST['advk_new_donation'] ) )
			: 0;

		$notice = 'added';
		if ( $day < 1 || $day > ADVK_Data::door_count( $cal ) || '' === $first || ! is_email( $email ) ) {
			$notice = 'add_error';
		} elseif ( ! empty( $opts['prevent_duplicates'] ) && ADVK_Entries::email_exists_for_day( $email, $day, $cal ) ) {
			$notice = 'add_dupe';
		}

		if ( 'added' === $notice ) {
			$losnr    = ADVK_Entries::generate_losnr( $day, $cal );
			$ref_code = ! empty( $opts['referral_enabled'] ) ? ADVK_Entries::generate_ref_code() : '';

			// Pro: collect the extra form fields, sanitised per declared type.
			$extra_defs = class_exists( 'ADVK_Shortcode' ) ? ADVK_Shortcode::extra_fields() : array();
			$extra_vals = array();
			if ( ! empty( $extra_defs ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field type below; nonce verified above.
				$raw = isset( $_POST['advk_extra'] ) ? (array) wp_unslash( $_POST['advk_extra'] ) : array();
				foreach ( $extra_defs as $xkey => $xdef ) {
					$val = isset( $raw[ $xkey ] ) ? $raw[ $xkey ] : '';
					switch ( $xdef['type'] ) {
						case 'checkbox':
							$val = ( $val && 'false' !== $val && '0' !== $val ) ? '1' : '';
							break;
						case 'email':
							$val = sanitize_email( (string) $val );
							break;
						case 'number':
							$val = is_numeric( $val ) ? (string) ( $val + 0 ) : '';
							break;
						case 'textarea':
							$val = sanitize_textarea_field( (string) $val );
							break;
						case 'select':
							$val = (string) $val;
							if ( ! empty( $xdef['options'] ) && ! in_array( $val, $xdef['options'], true ) ) {
								$val = '';
							}
							break;
						default:
							$val = sanitize_text_field( (string) $val );
					}
					if ( '' !== $val ) {
						$extra_vals[ $xkey ] = $val;
					}
				}
			}

			$id = ADVK_Entries::insert(
				array(
					'day'             => $day,
					'calendar'        => $cal,
					'first_name'      => $first,
					'last_name'       => $last,
					'email'           => $email,
					'consent'         => $consent,
					'losnr'           => $losnr,
					'answers'         => array(),
					'social'          => array(),
					'correct_count'   => 0,
					'total_questions' => 0,
					'ref_code'        => $ref_code,
					'referred_by'     => '',
					'ip'              => '',
					'consent_ref'     => __( 'Manuell im Admin angelegt', 'adventura-interactive-advent-calendar' ),
					'extra_fields'    => ! empty( $extra_vals ) ? wp_json_encode( $extra_vals ) : '',
				)
			);

			if ( $id ) {
				if ( $amount > 0 ) {
					ADVK_Entries::set_donation( $id, $amount );
				}
				if ( $send_mail ) {
					// Fire the standard hook so the participant confirmation (and any
					// admin notification) is sent. No newsletter/reminder opt-in here.
					$extra = array(
						'first'      => $first,
						'last'       => $last,
						'newsletter' => false,
						'reminder'   => false,
						'ref'        => '',
					);
					do_action( 'advk_entry_created', $id, $day, $email, $losnr, $extra );
				}
			} else {
				$notice = 'add_error';
			}
		}

		$url = add_query_arg(
			array(
				'page'        => 'advk-entries',
				'cal'         => $cal,
				'advk_day'    => ( 'added' === $notice ) ? $day : 0,
				'advk_notice' => $notice,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Record a donation amount for an entry (admin-post.php?action=advk_save_donation).
	 */
	public function save_donation() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'adventura-interactive-advent-calendar' ) );
		}
		$entry = isset( $_POST['entry'] ) ? (int) $_POST['entry'] : 0;
		check_admin_referer( 'advk_save_donation_' . $entry );

		$amount = isset( $_POST['amount'] ) ? (float) str_replace( ',', '.', (string) wp_unslash( $_POST['amount'] ) ) : 0;
		if ( $entry ) {
			ADVK_Entries::set_donation( $entry, $amount );
		}

		$day   = isset( $_POST['advk_day'] ) ? (int) $_POST['advk_day'] : 0;
		$paged = isset( $_POST['paged'] ) ? max( 1, (int) $_POST['paged'] ) : 1;
		$url   = add_query_arg(
			array( 'page' => 'advk-entries', 'cal' => $this->current_calendar(), 'advk_day' => $day, 'paged' => $paged ),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Handle deletion of a single entry (admin-post.php?action=advk_delete_entry).
	 */
	public function delete_entry() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'adventura-interactive-advent-calendar' ) );
		}
		$id = isset( $_GET['entry'] ) ? (int) $_GET['entry'] : 0;
		check_admin_referer( 'advk_delete_entry_' . $id );

		$deleted = $id > 0 ? ADVK_Entries::delete( $id ) : false;

		$redirect = add_query_arg(
			array(
				'page'        => 'advk-entries',
				'cal'         => $this->current_calendar(),
				'advk_day'    => isset( $_GET['advk_day'] ) ? (int) $_GET['advk_day'] : 0,
				'paged'       => isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1,
				'advk_notice' => $deleted ? 'deleted' : 'delete_failed',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	public function add_menu() {
		add_submenu_page(
			ADVK_Dashboard::SLUG,
			__( 'Teilnahmen', 'adventura-interactive-advent-calendar' ),
			__( 'Teilnahmen', 'adventura-interactive-advent-calendar' ),
			'manage_options',
			'advk-entries',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Map of day => quiz (with correct indices + option text). Cached per request.
	 *
	 * @return array
	 */
	private function quiz_map( $cal = '' ) {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$map = array();
		foreach ( ADVK_Data::get_calendar( $cal ) as $d ) {
			$map[ (int) $d['day'] ] = isset( $d['quiz'] ) ? (array) $d['quiz'] : array();
		}
		return $map;
	}

	/**
	 * Map of day => list of prize titles (for the manual winner prize picker).
	 * Cached per request.
	 *
	 * @return array
	 */
	private function prizes_map( $cal = '' ) {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$map = array();
		foreach ( ADVK_Data::get_calendar( $cal ) as $d ) {
			$titles = array();
			if ( ! empty( $d['prizes'] ) && is_array( $d['prizes'] ) ) {
				foreach ( $d['prizes'] as $p ) {
					$t = isset( $p['title'] ) ? trim( (string) $p['title'] ) : '';
					if ( '' !== $t ) {
						$titles[] = $t;
					}
				}
			}
			$map[ (int) $d['day'] ] = $titles;
		}
		return $map;
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$opts = ADVK_Settings::get_options();
		$cal        = $this->current_calendar();
		$door_count = ADVK_Data::door_count( $cal );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter via bookmarkable GET link; page is capability-guarded above.
		$day_filter = isset( $_GET['advk_day'] ) ? (int) $_GET['advk_day'] : 0;
		if ( $day_filter < 1 || $day_filter > $door_count ) {
			$day_filter = 0;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search via GET; page is capability-guarded above.
		$search = isset( $_GET['advk_s'] ) ? sanitize_text_field( wp_unslash( $_GET['advk_s'] ) ) : '';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination via GET; page is capability-guarded above.
		$paged    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$per_page = 25;
		$offset   = ( $paged - 1 ) * $per_page;

		$total   = ADVK_Entries::count( $day_filter, $cal, $search );
		$entries = ADVK_Entries::query(
			array(
				'per_page' => $per_page,
				'offset'   => $offset,
				'day'      => $day_filter,
				'calendar' => $cal,
				'search'   => $search,
			)
		);
		$total_pages = max( 1, (int) ceil( $total / $per_page ) );
		$quiz_map    = $this->quiz_map( $cal );
		$prizes_map  = $this->prizes_map( $cal );
		$cal_stats   = ADVK_Entries::stats( $cal );

		$export_url = wp_nonce_url(
			add_query_arg(
				array( 'cal' => $cal, 'advk_day' => $day_filter, 'advk_s' => $search ),
				admin_url( 'admin-post.php?action=advk_export' )
			),
			'advk_export'
		);
		?>
		<div class="wrap advk-wrap advk-wrap--wide">
			<div class="advk-ph">
				<div>
					<div class="advk-ph-eyebrow">
						<?php
						echo esc_html( sprintf(
							/* translators: 1: total entries, 2: unique e-mails. */
							__( '%1$s Teilnahmen · %2$s eindeutige E-Mails', 'adventura-interactive-advent-calendar' ),
							number_format_i18n( (int) $cal_stats['total'] ),
							number_format_i18n( (int) $cal_stats['unique_emails'] )
						) );
						?>
					</div>
					<h1><?php esc_html_e( 'Teilnahmen', 'adventura-interactive-advent-calendar' ); ?></h1>
				</div>
				<div class="advk-ph-actions">
					<a class="button" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'CSV-Export', 'adventura-interactive-advent-calendar' ); ?></a>
					<button type="button" class="button button-primary" id="advk-add-toggle"><?php esc_html_e( '+ Teilnehmer hinzufügen', 'adventura-interactive-advent-calendar' ); ?></button>
				</div>
			</div>

			<?php ADVK_Data::render_calendar_switcher( $cal, 'advk-entries' ); ?>

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice flag set by our own post-redirect; page is capability-guarded above.
			$notice = isset( $_GET['advk_notice'] ) ? sanitize_key( wp_unslash( $_GET['advk_notice'] ) ) : '';
			if ( 'deleted' === $notice ) :
				?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Teilnahme wurde gelöscht.', 'adventura-interactive-advent-calendar' ); ?></p></div>
			<?php elseif ( 'delete_failed' === $notice ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Teilnahme konnte nicht gelöscht werden.', 'adventura-interactive-advent-calendar' ); ?></p></div>
			<?php elseif ( 'added' === $notice ) : ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Teilnehmer wurde angelegt.', 'adventura-interactive-advent-calendar' ); ?></p></div>
				<?php elseif ( 'won' === $notice ) : ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Als Gewinner markiert.', 'adventura-interactive-advent-calendar' ); ?></p></div>
				<?php elseif ( 'unwon' === $notice ) : ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Gewinner-Markierung entfernt.', 'adventura-interactive-advent-calendar' ); ?></p></div>
				<?php elseif ( 'add_dupe' === $notice ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Für dieses Türchen existiert bereits eine Teilnahme mit dieser E-Mail-Adresse.', 'adventura-interactive-advent-calendar' ); ?></p></div>
				<?php elseif ( 'add_error' === $notice ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Teilnehmer konnte nicht angelegt werden. Bitte Tag, Vorname und eine gültige E-Mail-Adresse angeben.', 'adventura-interactive-advent-calendar' ); ?></p></div>
				<?php endif; ?>

			<details id="advk-add-entry" class="advk-panel advk-addpanel" style="margin:12px 0;padding:0 18px;" <?php echo in_array( $notice, array( 'add_error', 'add_dupe' ), true ) ? 'open' : ''; ?>>
				<summary style="cursor:pointer;padding:16px 0;font-weight:700;font-family:var(--advk-font-display);letter-spacing:-0.02em;"><?php esc_html_e( 'Teilnehmer manuell anlegen', 'adventura-interactive-advent-calendar' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="padding:4px 0 14px;">
					<?php wp_nonce_field( 'advk_add_entry' ); ?>
					<input type="hidden" name="action" value="advk_add_entry" />
					<input type="hidden" name="cal" value="<?php echo esc_attr( $cal ); ?>" />
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="advk_new_day"><?php esc_html_e( 'Türchen', 'adventura-interactive-advent-calendar' ); ?> <span style="color:#b32d2e">*</span></label></th>
							<td><select id="advk_new_day" name="advk_new_day" required>
								<?php for ( $i = 1; $i <= $door_count; $i++ ) : ?>
									<?php /* translators: %d: door day number. */ ?>
									<option value="<?php echo esc_attr( $i ); ?>" <?php selected( $day_filter > 0 ? $day_filter : 1, $i ); ?>><?php echo esc_html( sprintf( __( 'Tag %d', 'adventura-interactive-advent-calendar' ), $i ) ); ?></option>
								<?php endfor; ?>
							</select></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_new_first"><?php esc_html_e( 'Vorname', 'adventura-interactive-advent-calendar' ); ?> <span style="color:#b32d2e">*</span></label></th>
							<td><input type="text" id="advk_new_first" name="advk_new_first" class="regular-text" required /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_new_last"><?php esc_html_e( 'Nachname', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="text" id="advk_new_last" name="advk_new_last" class="regular-text" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_new_email"><?php esc_html_e( 'E-Mail', 'adventura-interactive-advent-calendar' ); ?> <span style="color:#b32d2e">*</span></label></th>
							<td><input type="email" id="advk_new_email" name="advk_new_email" class="regular-text" required /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_new_donation"><?php esc_html_e( 'Spende (€)', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="number" id="advk_new_donation" name="advk_new_donation" step="0.01" min="0" class="small-text" />
								<p class="description"><?php esc_html_e( 'Optional. Wird wie eine erfasste Spende behandelt (Zusatzlos bzw. Direktgewinn ab Schwellenwert).', 'adventura-interactive-advent-calendar' ); ?></p></td>
						</tr>
						<?php
						// Pro: extra participation-form fields (advk_extra_fields) become
						// fillable here too, so manual entries carry the same data.
						$extra_defs = class_exists( 'ADVK_Shortcode' ) ? ADVK_Shortcode::extra_fields() : array();
						foreach ( $extra_defs as $xkey => $xdef ) :
							$xtype  = isset( $xdef['type'] ) ? $xdef['type'] : 'text';
							$xlabel = isset( $xdef['label'] ) ? $xdef['label'] : $xkey;
							$xreq   = ! empty( $xdef['required'] );
							$xid    = 'advk_extra_' . sanitize_key( $xkey );
							$xname  = 'advk_extra[' . $xkey . ']';
							?>
							<tr>
								<th scope="row"><label for="<?php echo esc_attr( $xid ); ?>"><?php echo esc_html( $xlabel ); ?><?php if ( $xreq ) : ?> <span style="color:#b32d2e">*</span><?php endif; ?></label></th>
								<td>
									<?php if ( 'textarea' === $xtype ) : ?>
										<textarea id="<?php echo esc_attr( $xid ); ?>" name="<?php echo esc_attr( $xname ); ?>" class="regular-text" rows="3"></textarea>
									<?php elseif ( 'select' === $xtype ) : ?>
										<select id="<?php echo esc_attr( $xid ); ?>" name="<?php echo esc_attr( $xname ); ?>">
											<option value="">—</option>
											<?php foreach ( (array) ( $xdef['options'] ?? array() ) as $opt ) : ?>
												<option value="<?php echo esc_attr( $opt ); ?>"><?php echo esc_html( $opt ); ?></option>
											<?php endforeach; ?>
										</select>
									<?php elseif ( 'checkbox' === $xtype ) : ?>
										<label><input type="checkbox" id="<?php echo esc_attr( $xid ); ?>" name="<?php echo esc_attr( $xname ); ?>" value="1" /> <?php esc_html_e( 'Ja', 'adventura-interactive-advent-calendar' ); ?></label>
									<?php else :
										$xinput = in_array( $xtype, array( 'email', 'number', 'tel' ), true ) ? $xtype : 'text';
										?>
										<input type="<?php echo esc_attr( $xinput ); ?>" id="<?php echo esc_attr( $xid ); ?>" name="<?php echo esc_attr( $xname ); ?>" class="regular-text" />
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Optionen', 'adventura-interactive-advent-calendar' ); ?></th>
							<td>
								<label><input type="checkbox" name="advk_new_consent" value="1" checked /> <?php esc_html_e( 'Einwilligung liegt vor (Teilnahmebedingungen/Datenschutz)', 'adventura-interactive-advent-calendar' ); ?></label><br />
								<label><input type="checkbox" name="advk_new_sendmail" value="1" /> <?php esc_html_e( 'Bestätigungs-E-Mail an den Teilnehmer senden', 'adventura-interactive-advent-calendar' ); ?></label>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Teilnehmer anlegen', 'adventura-interactive-advent-calendar' ), 'primary', '', false ); ?>
				</form>
			</details>

			<form method="get" class="advk-filterbar">
				<input type="hidden" name="page" value="advk-entries" />
				<input type="hidden" name="cal" value="<?php echo esc_attr( $cal ); ?>" />
				<input type="search" name="advk_s" value="<?php echo esc_attr( $search ); ?>" class="advk-search" placeholder="<?php esc_attr_e( 'Name, E-Mail oder Los-Nr. suchen', 'adventura-interactive-advent-calendar' ); ?>" />
				<select name="advk_day" onchange="this.form.submit()">
					<option value="0"><?php esc_html_e( 'Alle Türchen', 'adventura-interactive-advent-calendar' ); ?></option>
					<?php for ( $i = 1; $i <= $door_count; $i++ ) : ?>
						<?php /* translators: %d: door day number. */ ?>
						<option value="<?php echo esc_attr( $i ); ?>" <?php selected( $day_filter, $i ); ?>><?php echo esc_html( sprintf( __( 'Türchen %d', 'adventura-interactive-advent-calendar' ), $i ) ); ?></option>
					<?php endfor; ?>
				</select>
			</form>

			<div class="advk-ptable">
				<div class="advk-phead">
					<span><?php esc_html_e( 'Teilnehmer', 'adventura-interactive-advent-calendar' ); ?></span>
					<span><?php esc_html_e( 'Türchen', 'adventura-interactive-advent-calendar' ); ?></span>
					<span><?php esc_html_e( 'Quiz', 'adventura-interactive-advent-calendar' ); ?></span>
					<span><?php esc_html_e( 'Quelle', 'adventura-interactive-advent-calendar' ); ?></span>
					<span><?php esc_html_e( 'Los-Nr.', 'adventura-interactive-advent-calendar' ); ?></span>
					<span class="advk-col-right"><?php esc_html_e( 'Status', 'adventura-interactive-advent-calendar' ); ?></span>
				</div>

				<?php if ( empty( $entries ) ) : ?>
					<div class="advk-prow-empty"><?php esc_html_e( 'Keine Teilnahmen gefunden.', 'adventura-interactive-advent-calendar' ); ?></div>
				<?php else : ?>
					<?php foreach ( $entries as $e ) : ?>
						<?php
						$answers    = json_decode( (string) $e->answers, true );
						$answers    = is_array( $answers ) ? $answers : array();
						$social     = json_decode( (string) $e->social, true );
						$social     = is_array( $social ) ? $social : array();
						$quiz       = isset( $quiz_map[ (int) $e->day ] ) ? $quiz_map[ (int) $e->day ] : array();
						$is_full    = ( (int) $e->correct_count === (int) $e->total_questions && (int) $e->total_questions > 0 );
						$fullname   = trim( $e->first_name . ' ' . $e->last_name );
						$initials   = strtoupper( mb_substr( (string) $e->first_name, 0, 1 ) . mb_substr( (string) $e->last_name, 0, 1 ) );
						$ref_by     = isset( $e->referred_by ) ? (string) $e->referred_by : '';
						$my_code    = isset( $e->ref_code ) ? (string) $e->ref_code : '';
						$ref_name   = '' !== $ref_by ? ADVK_Entries::name_for_ref_code( $ref_by ) : '';
						$quelle     = '' !== $ref_by ? __( 'Empfehlung', 'adventura-interactive-advent-calendar' ) : __( 'Direkt', 'adventura-interactive-advent-calendar' );
						$day_prizes = isset( $prizes_map[ (int) $e->day ] ) ? $prizes_map[ (int) $e->day ] : array();
						$assigned   = class_exists( 'ADVK_Winners' ) ? ADVK_Winners::prize_for_winner( (int) $e->day, (int) $e->id ) : '';
						$donation   = ADVK_Entries::donation_for( (int) $e->id );
						$direct_min = (int) $opts['donation_direct_min'];
						$did        = 'advk-detail-' . (int) $e->id;
						?>
						<div class="advk-prow" data-detail="<?php echo esc_attr( $did ); ?>" role="button" tabindex="0" aria-expanded="false">
							<div class="advk-pteiln">
								<span class="advk-avatar"><?php echo esc_html( $initials ); ?></span>
								<div class="advk-pteiln-txt">
									<b><?php echo esc_html( '' !== $fullname ? $fullname : '—' ); ?></b>
									<span><?php echo esc_html( $e->email ); ?> · <?php echo esc_html( mysql2date( 'd.m. H:i', $e->created_at ) ); ?></span>
								</div>
							</div>
							<div class="advk-ptag"><?php echo (int) $e->day; ?></div>
							<div>
								<span class="advk-pill <?php echo $is_full ? 'is-ok' : 'is-plan'; ?>">
									<?php echo (int) $e->correct_count; ?>/<?php echo (int) $e->total_questions; ?> <?php esc_html_e( 'richtig', 'adventura-interactive-advent-calendar' ); ?>
								</span>
							</div>
							<div class="advk-pquelle" title="<?php echo esc_attr( '' !== $ref_name ? $ref_name : $ref_by ); ?>"><?php echo esc_html( $quelle ); ?></div>
							<div class="advk-plos"><code><?php echo esc_html( $e->losnr ); ?></code></div>
							<div class="advk-pstatus">
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
									<?php wp_nonce_field( 'advk_entry_toggle_winner_' . (int) $e->id ); ?>
									<input type="hidden" name="action" value="advk_entry_toggle_winner" />
									<input type="hidden" name="cal" value="<?php echo esc_attr( $cal ); ?>" />
									<input type="hidden" name="entry" value="<?php echo (int) $e->id; ?>" />
									<input type="hidden" name="advk_day" value="<?php echo (int) $day_filter; ?>" />
									<input type="hidden" name="paged" value="<?php echo (int) $paged; ?>" />
									<input type="hidden" name="entry_day" value="<?php echo (int) $e->day; ?>" />
									<?php if ( (int) $e->is_winner === 1 ) : ?>
										<span class="advk-pill is-ac"><?php esc_html_e( 'Gewinner', 'adventura-interactive-advent-calendar' ); ?></span>
										<?php if ( '' !== $assigned ) : ?><span class="advk-pstatus-prize"><?php echo esc_html( $assigned ); ?></span><?php endif; ?>
										<input type="hidden" name="flag" value="0" />
										<button type="submit" class="advk-linkbtn"><?php esc_html_e( 'entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
									<?php else : ?>
										<input type="hidden" name="flag" value="1" />
										<?php if ( ! empty( $day_prizes ) ) : ?>
											<?php $only_one = ( count( $day_prizes ) === 1 ); ?>
											<span class="advk-prize-picks">
												<?php foreach ( $day_prizes as $pt ) : ?>
													<label class="advk-prize-pick">
														<input type="checkbox" name="prize[]" value="<?php echo esc_attr( $pt ); ?>"<?php echo $only_one ? ' checked' : ''; ?> />
														<span><?php echo esc_html( $pt ); ?></span>
													</label>
												<?php endforeach; ?>
											</span>
										<?php endif; ?>
										<button type="submit" class="button button-small"><?php esc_html_e( 'Als Gewinner', 'adventura-interactive-advent-calendar' ); ?></button>
									<?php endif; ?>
								</form>
							</div>
						</div>

						<div class="advk-pdetail" id="<?php echo esc_attr( $did ); ?>" hidden>
							<div class="advk-pdetail-grid">
								<div class="advk-pd-block">
									<span class="advk-pd-l"><?php esc_html_e( 'Weitere Felder', 'adventura-interactive-advent-calendar' ); ?></span>
									<div><?php echo $this->extra_summary_html( $e ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped, stacked markup built in the method. ?></div>
								</div>
								<div class="advk-pd-block">
									<span class="advk-pd-l"><?php esc_html_e( 'Antworten', 'adventura-interactive-advent-calendar' ); ?></span>
									<?php // render_answers() returns markup whose dynamic parts are already escaped. ?>
									<div><?php echo $this->render_answers( $quiz, $answers ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
								</div>
								<div class="advk-pd-block">
									<span class="advk-pd-l"><?php esc_html_e( 'Social', 'adventura-interactive-advent-calendar' ); ?></span>
									<div><?php echo esc_html( $social ? implode( ', ', $social ) : '—' ); ?></div>
								</div>
								<div class="advk-pd-block">
									<span class="advk-pd-l"><?php esc_html_e( 'Empfehlung', 'adventura-interactive-advent-calendar' ); ?></span>
									<div>
										<?php if ( '' !== $ref_by ) : ?>
											<?php /* translators: %s: referrer name or code. */ ?>
											<?php echo esc_html( sprintf( __( 'über %s', 'adventura-interactive-advent-calendar' ), '' !== $ref_name ? $ref_name : $ref_by ) ); ?><br />
										<?php endif; ?>
										<?php if ( '' !== $my_code ) : ?>
											<code><?php echo esc_html( $my_code ); ?></code>
											<?php $inv = ADVK_Entries::referral_count( $my_code ); ?>
											<?php /* translators: %d: number of invites. */ ?>
											· <?php echo esc_html( sprintf( _n( '%d Einladung', '%d Einladungen', $inv, 'adventura-interactive-advent-calendar' ), $inv ) ); ?>
										<?php elseif ( '' === $ref_by ) : ?>
											—
										<?php endif; ?>
									</div>
								</div>
								<div class="advk-pd-block">
									<span class="advk-pd-l"><?php esc_html_e( 'Spende (€)', 'adventura-interactive-advent-calendar' ); ?></span>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="advk-pd-donate">
										<?php wp_nonce_field( 'advk_save_donation_' . (int) $e->id ); ?>
										<input type="hidden" name="action" value="advk_save_donation" />
										<input type="hidden" name="cal" value="<?php echo esc_attr( $cal ); ?>" />
										<input type="hidden" name="entry" value="<?php echo (int) $e->id; ?>" />
										<input type="hidden" name="advk_day" value="<?php echo (int) $day_filter; ?>" />
										<input type="hidden" name="paged" value="<?php echo (int) $paged; ?>" />
										<input type="number" name="amount" step="0.01" min="0" value="<?php echo $donation > 0 ? esc_attr( $donation ) : ''; ?>" style="width:84px;" />
										<button type="submit" class="button button-small">✓</button>
										<?php if ( $donation > 0 ) : ?>
											<?php if ( $direct_min > 0 && $donation >= $direct_min ) : ?>
												<span class="advk-pill is-ac"><?php esc_html_e( 'Direktgewinn', 'adventura-interactive-advent-calendar' ); ?></span>
											<?php else : ?>
												<span class="advk-pill is-ok"><?php esc_html_e( '+ Zusatzlos', 'adventura-interactive-advent-calendar' ); ?></span>
											<?php endif; ?>
										<?php endif; ?>
									</form>
								</div>
								<div class="advk-pd-block advk-pd-danger">
									<span class="advk-pd-l"><?php esc_html_e( 'Aktion', 'adventura-interactive-advent-calendar' ); ?></span>
									<?php
									$delete_url = wp_nonce_url(
										add_query_arg(
											array( 'action' => 'advk_delete_entry', 'entry' => (int) $e->id, 'advk_day' => $day_filter, 'paged' => $paged, 'cal' => $cal ),
											admin_url( 'admin-post.php' )
										),
										'advk_delete_entry_' . (int) $e->id
									);
									?>
									<a href="<?php echo esc_url( $delete_url ); ?>" class="advk-del-link" onclick="return confirm('<?php echo esc_js( __( 'Diese Teilnahme wirklich löschen? Das kann nicht rückgängig gemacht werden.', 'adventura-interactive-advent-calendar' ) ); ?>');"><?php esc_html_e( 'Löschen', 'adventura-interactive-advent-calendar' ); ?></a>
								</div>
							</div>
						</div>
					<?php endforeach; ?>
					<div class="advk-prows-foot">
						<?php
						echo esc_html( sprintf(
							/* translators: 1: shown rows, 2: total entries. */
							__( '%1$s von %2$s Einträgen · neueste zuerst', 'adventura-interactive-advent-calendar' ),
							number_format_i18n( count( $entries ) ),
							number_format_i18n( (int) $cal_stats['total'] )
						) );
						?>
					</div>
				<?php endif; ?>
			</div>

			<script>
			( function () {
				var t = document.getElementById( 'advk-add-toggle' );
				var d = document.getElementById( 'advk-add-entry' );
				if ( t && d ) { t.addEventListener( 'click', function () { d.open = ! d.open; if ( d.open ) { d.scrollIntoView( { behavior: 'smooth', block: 'nearest' } ); } } ); }
				// Click a row (except on its form controls) to expand its details.
				function toggleRow( row ) {
					var el = document.getElementById( row.getAttribute( 'data-detail' ) );
					if ( ! el ) { return; }
					var open = el.hasAttribute( 'hidden' );
					if ( open ) { el.removeAttribute( 'hidden' ); } else { el.setAttribute( 'hidden', '' ); }
					row.classList.toggle( 'is-open', open );
					row.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				}
				document.querySelectorAll( '.advk-prow[data-detail]' ).forEach( function ( row ) {
					row.addEventListener( 'click', function ( ev ) {
						if ( ev.target.closest( 'form, a, button, select, input, textarea, label' ) ) { return; }
						toggleRow( row );
					} );
					row.addEventListener( 'keydown', function ( ev ) {
						if ( ev.key === 'Enter' || ev.key === ' ' ) {
							if ( ev.target.closest( 'form, a, button, select, input, textarea, label' ) ) { return; }
							ev.preventDefault();
							toggleRow( row );
						}
					} );
				} );
			} )();
			</script>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'current'   => $paged,
									'total'     => $total_pages,
									'prev_text' => '‹',
									'next_text' => '›',
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Compact summary of an entry's extra (Pro) form fields: "Label: value; …".
	 *
	 * @param object $e Entry row.
	 * @return string
	 */
	private function extra_summary( $e ) {
		$raw = isset( $e->extra_fields ) ? json_decode( (string) $e->extra_fields, true ) : array();
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			return '—';
		}
		$defs  = class_exists( 'ADVK_Shortcode' ) ? ADVK_Shortcode::extra_fields() : array();
		$parts = array();
		foreach ( $raw as $k => $v ) {
			$label = isset( $defs[ $k ]['label'] ) ? $defs[ $k ]['label'] : $k;
			if ( '1' === (string) $v ) { $v = __( 'ja', 'adventura-interactive-advent-calendar' ); }
			if ( '' === (string) $v ) { continue; }
			$parts[] = $label . ': ' . $v;
		}
		return empty( $parts ) ? '—' : implode( '; ', $parts );
	}

	/**
	 * Stacked, escaped HTML version of the extra fields for the detail panel
	 * (one "Label / value" per line) — nicer than the inline "Label: value; …".
	 *
	 * @param object $e Entry row.
	 * @return string Safe HTML.
	 */
	private function extra_summary_html( $e ) {
		$raw = isset( $e->extra_fields ) ? json_decode( (string) $e->extra_fields, true ) : array();
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			return '—';
		}
		$defs  = class_exists( 'ADVK_Shortcode' ) ? ADVK_Shortcode::extra_fields() : array();
		$lines = array();
		foreach ( $raw as $k => $v ) {
			$label = isset( $defs[ $k ]['label'] ) ? $defs[ $k ]['label'] : $k;
			if ( '1' === (string) $v ) { $v = __( 'ja', 'adventura-interactive-advent-calendar' ); }
			if ( '' === (string) $v ) { continue; }
			$lines[] = '<div class="advk-xf"><span class="advk-xf-l">' . esc_html( $label ) . '</span><span class="advk-xf-v">' . esc_html( $v ) . '</span></div>';
		}
		return empty( $lines ) ? '—' : '<div class="advk-xflist">' . implode( '', $lines ) . '</div>';
	}

	/**
	 * Render per-question answers with correctness marks (escaped HTML string).
	 *
	 * @param array $quiz    Door quiz (with correct + options).
	 * @param array $answers Map qIndex => selectedIndex.
	 * @return string
	 */
	private function render_answers( $quiz, $answers ) {
		if ( empty( $quiz ) ) {
			return '—';
		}
		$rows = array();
		foreach ( $quiz as $qi => $q ) {
			$sel     = isset( $answers[ $qi ] ) ? (int) $answers[ $qi ] : null;
			$options = isset( $q['options'] ) ? (array) $q['options'] : array();
			$correct = isset( $q['correct'] ) ? (int) $q['correct'] : -1;

			if ( null === $sel || ! isset( $options[ $sel ] ) ) {
				/* translators: %d: question number (1, 2, 3 …). */
				$rows[] = '<div>' . sprintf( esc_html__( 'F%d: keine Antwort', 'adventura-interactive-advent-calendar' ), $qi + 1 ) . '</div>';
				continue;
			}

			$is_right = ( $sel === $correct );
			$mark     = $is_right
				? '<span style="color:#1a7f37;font-weight:700">✓</span>'
				: '<span style="color:#b32d2e;font-weight:700">✗</span>';

			/* translators: %d: question number (1, 2, 3 …). */
			$label  = sprintf( esc_html__( 'F%d:', 'adventura-interactive-advent-calendar' ), $qi + 1 );
			$rows[] = '<div>' . $mark . ' ' . $label . ' ' . esc_html( $options[ $sel ] ) . '</div>';
		}
		return implode( '', $rows );
	}

	/**
	 * Build a single RFC-4180 CSV line (fields quoted, inner quotes doubled).
	 *
	 * @param array $fields Field values.
	 * @return string
	 */
	private function csv_row( $fields ) {
		$escaped = array();
		foreach ( $fields as $f ) {
			$escaped[] = '"' . str_replace( '"', '""', (string) $f ) . '"';
		}
		return implode( ',', $escaped ) . "\r\n";
	}

	public function export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'adventura-interactive-advent-calendar' ) );
		}
		check_admin_referer( 'advk_export' );

		$cal        = $this->current_calendar();
		$day_filter = isset( $_GET['advk_day'] ) ? (int) $_GET['advk_day'] : 0;
		$quiz_map   = $this->quiz_map( $cal );

		$entries = ADVK_Entries::query(
			array(
				'per_page' => 100000,
				'offset'   => 0,
				'day'      => $day_filter,
				'calendar' => $cal,
			)
		);

		$filename = 'adventura-teilnahmen' . ( '' !== $cal ? '-' . $cal : '' ) . ( $day_filter ? '-tag-' . $day_filter : '' ) . '-' . wp_date( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		// Build the CSV in memory (no direct filesystem handles) and stream it.
		// UTF-8 BOM so Excel reads umlauts correctly.
		$csv  = chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF );
		$csv .= $this->csv_row(
			array( 'Datum', 'Tag', 'Vorname', 'Nachname', 'E-Mail', 'Weitere Felder', 'Einwilligung', 'IP', 'Einwilligung Version', 'Spende (€)', 'Geworben von', 'Eigener Ref-Code', 'Einladungen', 'Los-Nr.', 'Richtig', 'Fragen gesamt', 'Gewinner', 'Antworten', 'Social', 'Newsletter', 'Erinnerung' )
		);

		foreach ( $entries as $e ) {
			$answers = json_decode( (string) $e->answers, true );
			$answers = is_array( $answers ) ? $answers : array();
			$social  = json_decode( (string) $e->social, true );
			$social  = is_array( $social ) ? $social : array();
			$quiz    = isset( $quiz_map[ (int) $e->day ] ) ? $quiz_map[ (int) $e->day ] : array();

			$answer_parts = array();
			foreach ( $quiz as $qi => $q ) {
				$sel     = isset( $answers[ $qi ] ) ? (int) $answers[ $qi ] : null;
				$options = isset( $q['options'] ) ? (array) $q['options'] : array();
				$correct = isset( $q['correct'] ) ? (int) $q['correct'] : -1;
				if ( null === $sel || ! isset( $options[ $sel ] ) ) {
					$answer_parts[] = 'F' . ( $qi + 1 ) . ': -';
					continue;
				}
				$answer_parts[] = 'F' . ( $qi + 1 ) . ': ' . $options[ $sel ] . ( $sel === $correct ? ' (richtig)' : ' (falsch)' );
			}

			$csv .= $this->csv_row(
				array(
					mysql2date( 'd.m.Y H:i', $e->created_at ),
					(int) $e->day,
					$e->first_name,
					$e->last_name,
					$e->email,
					$this->extra_summary( $e ),
					$e->consent ? 'ja' : 'nein',
					isset( $e->ip ) ? (string) $e->ip : '',
					isset( $e->consent_ref ) ? (string) $e->consent_ref : '',
					( ADVK_Entries::donation_for( (int) $e->id ) > 0 ) ? number_format_i18n( ADVK_Entries::donation_for( (int) $e->id ), 2 ) : '',
					isset( $e->referred_by ) ? (string) $e->referred_by : '',
					isset( $e->ref_code ) ? (string) $e->ref_code : '',
					isset( $e->ref_code ) && '' !== (string) $e->ref_code ? (int) ADVK_Entries::referral_count( $e->ref_code ) : 0,
					$e->losnr,
					(int) $e->correct_count,
					(int) $e->total_questions,
					( (int) $e->is_winner === 1 ) ? 'ja' : 'nein',
					implode( ' | ', $answer_parts ),
					implode( ', ', $social ),
					( isset( $e->newsletter ) && (int) $e->newsletter === 1 ) ? 'ja' : 'nein',
					( isset( $e->reminder ) && (int) $e->reminder === 1 ) ? 'ja' : 'nein',
				)
			);
		}

		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download, not HTML; values are quote-escaped in csv_row().
		exit;
	}
}
