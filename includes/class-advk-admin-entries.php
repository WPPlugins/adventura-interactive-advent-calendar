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
			array( 'page' => 'advk-entries', 'advk_day' => $day, 'paged' => $paged ),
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
	private function quiz_map() {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$map = array();
		foreach ( ADVK_Data::get_calendar() as $d ) {
			$map[ (int) $d['day'] ] = isset( $d['quiz'] ) ? (array) $d['quiz'] : array();
		}
		return $map;
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$opts = ADVK_Settings::get_options();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter via bookmarkable GET link; page is capability-guarded above.
		$day_filter = isset( $_GET['advk_day'] ) ? (int) $_GET['advk_day'] : 0;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination via GET; page is capability-guarded above.
		$paged    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$per_page = 25;
		$offset   = ( $paged - 1 ) * $per_page;

		$total   = ADVK_Entries::count( $day_filter );
		$entries = ADVK_Entries::query(
			array(
				'per_page' => $per_page,
				'offset'   => $offset,
				'day'      => $day_filter,
			)
		);
		$total_pages = max( 1, (int) ceil( $total / $per_page ) );
		$quiz_map    = $this->quiz_map();

		$export_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=advk_export&advk_day=' . $day_filter ),
			'advk_export'
		);
		?>
		<div class="wrap advk-wrap advk-wrap--wide">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Teilnahmen', 'adventura-interactive-advent-calendar' ); ?></h1>
			<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'CSV-Export', 'adventura-interactive-advent-calendar' ); ?></a>
			<hr class="wp-header-end" />

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice flag set by our own post-redirect; page is capability-guarded above.
			$notice = isset( $_GET['advk_notice'] ) ? sanitize_key( wp_unslash( $_GET['advk_notice'] ) ) : '';
			if ( 'deleted' === $notice ) :
				?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Teilnahme wurde gelöscht.', 'adventura-interactive-advent-calendar' ); ?></p></div>
			<?php elseif ( 'delete_failed' === $notice ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Teilnahme konnte nicht gelöscht werden.', 'adventura-interactive-advent-calendar' ); ?></p></div>
			<?php endif; ?>

			<form method="get" style="margin:12px 0;">
				<input type="hidden" name="page" value="advk-entries" />
				<label for="advk_day_filter"><?php esc_html_e( 'Türchen filtern:', 'adventura-interactive-advent-calendar' ); ?></label>
				<select id="advk_day_filter" name="advk_day">
					<option value="0"><?php esc_html_e( 'Alle', 'adventura-interactive-advent-calendar' ); ?></option>
					<?php for ( $i = 1; $i <= ADVK_Data::door_count(); $i++ ) : ?>
						<?php /* translators: %d: door day number (1–24). */ ?>
						<option value="<?php echo esc_attr( $i ); ?>" <?php selected( $day_filter, $i ); ?>><?php echo esc_html( sprintf( __( 'Tag %d', 'adventura-interactive-advent-calendar' ), $i ) ); ?></option>
					<?php endfor; ?>
				</select>
				<?php submit_button( __( 'Filtern', 'adventura-interactive-advent-calendar' ), 'secondary', '', false ); ?>
				<?php /* translators: %d: total number of submissions. */ ?>
				<span style="margin-left:10px;color:#646970;"><?php echo esc_html( sprintf( __( '%d Einsendungen', 'adventura-interactive-advent-calendar' ), $total ) ); ?></span>
			</form>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Datum', 'adventura-interactive-advent-calendar' ); ?></th>
						<th><?php esc_html_e( 'Tag', 'adventura-interactive-advent-calendar' ); ?></th>
						<th><?php esc_html_e( 'Name', 'adventura-interactive-advent-calendar' ); ?></th>
						<th><?php esc_html_e( 'E-Mail', 'adventura-interactive-advent-calendar' ); ?></th>
						<th><?php esc_html_e( 'Quiz-Ergebnis', 'adventura-interactive-advent-calendar' ); ?></th>
						<th><?php esc_html_e( 'Antworten', 'adventura-interactive-advent-calendar' ); ?></th>
						<th><?php esc_html_e( 'Social', 'adventura-interactive-advent-calendar' ); ?></th>
						<th><?php esc_html_e( 'Empfehlung', 'adventura-interactive-advent-calendar' ); ?></th>
						<th><?php esc_html_e( 'Los-Nr.', 'adventura-interactive-advent-calendar' ); ?></th>
						<th><?php esc_html_e( 'Gewinner', 'adventura-interactive-advent-calendar' ); ?></th>
						<th><?php esc_html_e( 'Spende (€)', 'adventura-interactive-advent-calendar' ); ?></th>
						<th><?php esc_html_e( 'Aktion', 'adventura-interactive-advent-calendar' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $entries ) ) : ?>
					<tr><td colspan="12"><?php esc_html_e( 'Noch keine Teilnahmen.', 'adventura-interactive-advent-calendar' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $entries as $e ) : ?>
						<?php
						$answers = json_decode( (string) $e->answers, true );
						$answers = is_array( $answers ) ? $answers : array();
						$social  = json_decode( (string) $e->social, true );
						$social  = is_array( $social ) ? $social : array();
						$quiz    = isset( $quiz_map[ (int) $e->day ] ) ? $quiz_map[ (int) $e->day ] : array();
						?>
						<tr>
							<td><?php echo esc_html( mysql2date( 'd.m.Y H:i', $e->created_at ) ); ?></td>
							<td><?php echo (int) $e->day; ?></td>
							<td><?php echo esc_html( trim( $e->first_name . ' ' . $e->last_name ) ); ?></td>
							<td><a href="mailto:<?php echo esc_attr( $e->email ); ?>"><?php echo esc_html( $e->email ); ?></a></td>
							<td>
								<?php $is_full = ( (int) $e->correct_count === (int) $e->total_questions && (int) $e->total_questions > 0 ); ?>
								<strong style="<?php echo esc_attr( $is_full ? 'color:#1a7f37' : '' ); ?>">
									<?php echo (int) $e->correct_count; ?>/<?php echo (int) $e->total_questions; ?>
								</strong>
							</td>
							<?php // render_answers() returns markup whose dynamic parts are already escaped. ?>
							<td><?php echo $this->render_answers( $quiz, $answers ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo esc_html( $social ? implode( ', ', $social ) : '—' ); ?></td>
							<td>
								<?php
								$ref_by  = isset( $e->referred_by ) ? (string) $e->referred_by : '';
								$my_code = isset( $e->ref_code ) ? (string) $e->ref_code : '';
								if ( '' !== $ref_by ) :
									$ref_name = ADVK_Entries::name_for_ref_code( $ref_by );
									?>
									<span class="advk-badge" style="background:#e7f0ff;color:#1e40af;" title="<?php echo esc_attr( $ref_by ); ?>">
										<?php
										/* translators: %s: name (or code) of the referrer. */
										echo esc_html( sprintf( __( 'über %s', 'adventura-interactive-advent-calendar' ), '' !== $ref_name ? $ref_name : $ref_by ) );
										?>
									</span>
								<?php endif; ?>
								<?php if ( '' !== $my_code ) : ?>
									<div style="font-size:11px;color:#666;margin-top:<?php echo '' !== $ref_by ? '4px' : '0'; ?>;">
										<code><?php echo esc_html( $my_code ); ?></code>
										<?php
										$inv = ADVK_Entries::referral_count( $my_code );
										/* translators: %d: number of people this participant referred. */
										echo ' · ' . esc_html( sprintf( _n( '%d Einladung', '%d Einladungen', $inv, 'adventura-interactive-advent-calendar' ), $inv ) );
										?>
									</div>
								<?php endif; ?>
								<?php if ( '' === $ref_by && '' === $my_code ) : ?>
									<span style="color:#9aa0a6;">—</span>
								<?php endif; ?>
							</td>
							<td><code><?php echo esc_html( $e->losnr ); ?></code></td>
							<td>
								<?php if ( (int) $e->is_winner === 1 ) : ?>
									<span class="advk-badge is-winner"><?php esc_html_e( 'Gewinner', 'adventura-interactive-advent-calendar' ); ?></span>
								<?php else : ?>
									<span style="color:#9aa0a6;">—</span>
								<?php endif; ?>
							</td>
							<td>
								<?php
								$donation   = ADVK_Entries::donation_for( (int) $e->id );
								$direct_min = (int) $opts['donation_direct_min'];
								?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:4px;align-items:center;margin:0;">
									<?php wp_nonce_field( 'advk_save_donation_' . (int) $e->id ); ?>
									<input type="hidden" name="action" value="advk_save_donation" />
									<input type="hidden" name="entry" value="<?php echo (int) $e->id; ?>" />
									<input type="hidden" name="advk_day" value="<?php echo (int) $day_filter; ?>" />
									<input type="hidden" name="paged" value="<?php echo (int) $paged; ?>" />
									<input type="number" name="amount" step="0.01" min="0" value="<?php echo $donation > 0 ? esc_attr( $donation ) : ''; ?>" style="width:74px;" />
									<button type="submit" class="button button-small">✓</button>
								</form>
								<?php if ( $donation > 0 ) : ?>
									<div style="margin-top:4px;">
										<?php if ( $direct_min > 0 && $donation >= $direct_min ) : ?>
											<span class="advk-badge is-winner"><?php esc_html_e( 'Direktgewinn', 'adventura-interactive-advent-calendar' ); ?></span>
										<?php else : ?>
											<span style="font-size:11px;color:#1a7f37;"><?php esc_html_e( '+ Zusatzlos', 'adventura-interactive-advent-calendar' ); ?></span>
										<?php endif; ?>
									</div>
								<?php endif; ?>
							</td>
							<td>
								<?php
								$delete_url = wp_nonce_url(
									add_query_arg(
										array(
											'action'   => 'advk_delete_entry',
											'entry'    => (int) $e->id,
											'advk_day' => $day_filter,
											'paged'    => $paged,
										),
										admin_url( 'admin-post.php' )
									),
									'advk_delete_entry_' . (int) $e->id
								);
								?>
								<a href="<?php echo esc_url( $delete_url ); ?>"
									class="advk-delete-entry"
									style="color:#b32d2e;"
									onclick="return confirm('<?php echo esc_js( __( 'Diese Teilnahme wirklich löschen? Das kann nicht rückgängig gemacht werden.', 'adventura-interactive-advent-calendar' ) ); ?>');">
									<?php esc_html_e( 'Löschen', 'adventura-interactive-advent-calendar' ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>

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

		$day_filter = isset( $_GET['advk_day'] ) ? (int) $_GET['advk_day'] : 0;
		$quiz_map   = $this->quiz_map();

		$entries = ADVK_Entries::query(
			array(
				'per_page' => 100000,
				'offset'   => 0,
				'day'      => $day_filter,
			)
		);

		$filename = 'adventura-teilnahmen' . ( $day_filter ? '-tag-' . $day_filter : '' ) . '-' . wp_date( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		// Build the CSV in memory (no direct filesystem handles) and stream it.
		// UTF-8 BOM so Excel reads umlauts correctly.
		$csv  = chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF );
		$csv .= $this->csv_row(
			array( 'Datum', 'Tag', 'Vorname', 'Nachname', 'E-Mail', 'Einwilligung', 'IP', 'Einwilligung Version', 'Spende (€)', 'Geworben von', 'Eigener Ref-Code', 'Einladungen', 'Los-Nr.', 'Richtig', 'Fragen gesamt', 'Gewinner', 'Antworten', 'Social' )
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
				)
			);
		}

		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download, not HTML; values are quote-escaped in csv_row().
		exit;
	}
}
