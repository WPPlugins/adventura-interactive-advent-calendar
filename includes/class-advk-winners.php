<?php
/**
 * Winner drawing admin page: draw a random winner per day (optionally only
 * among fully-correct entries), toggle/clear winner flags, list winners and
 * export them as CSV.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Winners {

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_advk_draw_winner', array( $this, 'handle_draw' ) );
		add_action( 'admin_post_advk_toggle_winner', array( $this, 'handle_toggle' ) );
		add_action( 'admin_post_advk_clear_winners', array( $this, 'handle_clear' ) );
		add_action( 'admin_post_advk_export_winners', array( $this, 'export_csv' ) );
	}

	public function add_menu() {
		add_submenu_page(
			ADVK_Dashboard::SLUG,
			__( 'Auslosung', 'adventura-interactive-advent-calendar' ),
			__( 'Auslosung', 'adventura-interactive-advent-calendar' ),
			'manage_options',
			'advk-winners',
			array( $this, 'render_page' )
		);
	}

	private function redirect_back( $notice = '' ) {
		$url = admin_url( 'admin.php?page=advk-winners' );
		if ( $notice ) {
			$url = add_query_arg( 'advk_notice', rawurlencode( $notice ), $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	public function handle_draw() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'adventura-interactive-advent-calendar' ) );
		}
		check_admin_referer( 'advk_draw_winner' );

		$day          = isset( $_POST['day'] ) ? (int) $_POST['day'] : 0;
		$correct_only = ! empty( $_POST['correct_only'] );

		if ( $day < 1 || $day > 24 ) {
			$this->redirect_back( __( 'Bitte ein Türchen wählen.', 'adventura-interactive-advent-calendar' ) );
		}

		$winner = ADVK_Entries::draw_winner( $day, $correct_only );
		if ( ! $winner ) {
			/* translators: %d: door day number (1–24). */
			$this->redirect_back( sprintf( __( 'Keine passenden Teilnahmen für Tag %d.', 'adventura-interactive-advent-calendar' ), $day ) );
		}

		$this->redirect_back(
			sprintf(
				/* translators: 1: name, 2: day, 3: los number */
				__( 'Gewinner für Tag %2$d: %1$s (%3$s)', 'adventura-interactive-advent-calendar' ),
				trim( $winner->first_name . ' ' . $winner->last_name ),
				$day,
				$winner->losnr
			)
		);
	}

	public function handle_toggle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'adventura-interactive-advent-calendar' ) );
		}
		check_admin_referer( 'advk_toggle_winner' );

		$id   = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$flag = ! empty( $_POST['flag'] ) ? 1 : 0;
		if ( $id ) {
			ADVK_Entries::set_winner( $id, $flag );
		}
		$this->redirect_back( $flag ? __( 'Als Gewinner markiert.', 'adventura-interactive-advent-calendar' ) : __( 'Gewinner-Markierung entfernt.', 'adventura-interactive-advent-calendar' ) );
	}

	public function handle_clear() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'adventura-interactive-advent-calendar' ) );
		}
		check_admin_referer( 'advk_clear_winners' );

		$day = isset( $_POST['day'] ) ? (int) $_POST['day'] : 0;
		ADVK_Entries::clear_winners( $day );
		$this->redirect_back(
			$day
				/* translators: %d: door day number (1–24). */
				? sprintf( __( 'Gewinner für Tag %d zurückgesetzt.', 'adventura-interactive-advent-calendar' ), $day )
				: __( 'Alle Gewinner zurückgesetzt.', 'adventura-interactive-advent-calendar' )
		);
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$opts         = ADVK_Settings::get_options();
		$correct_only = (int) $opts['winner_correct_only'];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter via bookmarkable GET link; page is capability-guarded above.
		$day_filter   = isset( $_GET['advk_day'] ) ? (int) $_GET['advk_day'] : 0;

		$winners = ADVK_Entries::query(
			array(
				'per_page'     => 1000,
				'offset'       => 0,
				'day'          => $day_filter,
				'winners_only' => true,
				'orderby'      => 'day',
				'order'        => 'ASC',
			)
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice flag set by our own post-redirect; page is capability-guarded above.
		$notice = isset( $_GET['advk_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['advk_notice'] ) ) : '';

		$export_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=advk_export_winners' ),
			'advk_export_winners'
		);
		?>
		<div class="wrap advk-wrap">
			<h1><span class="dashicons dashicons-awards"></span> <?php esc_html_e( 'Gewinner-Auslosung', 'adventura-interactive-advent-calendar' ); ?></h1>

			<?php if ( $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>

			<div class="advk-card">
				<h2><?php esc_html_e( 'Gewinner ziehen', 'adventura-interactive-advent-calendar' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'advk_draw_winner' ); ?>
					<input type="hidden" name="action" value="advk_draw_winner" />
					<div class="advk-winner-row">
						<label for="advk_draw_day"><?php esc_html_e( 'Türchen:', 'adventura-interactive-advent-calendar' ); ?></label>
						<select id="advk_draw_day" name="day">
							<?php for ( $i = 1; $i <= 24; $i++ ) : ?>
								<?php /* translators: %d: door day number (1–24). */ ?>
								<option value="<?php echo esc_attr( $i ); ?>"><?php echo esc_html( sprintf( __( 'Tag %d', 'adventura-interactive-advent-calendar' ), $i ) ); ?></option>
							<?php endfor; ?>
						</select>
						<label><input type="checkbox" name="correct_only" value="1" <?php checked( $correct_only, 1 ); ?> /> <?php esc_html_e( 'Nur Teilnehmer mit allen richtigen Antworten', 'adventura-interactive-advent-calendar' ); ?></label>
						<?php submit_button( __( 'Zufällig ziehen', 'adventura-interactive-advent-calendar' ), 'primary', '', false ); ?>
					</div>
				</form>
			</div>

			<div class="advk-card">
				<h2><?php esc_html_e( 'Gewinnerliste', 'adventura-interactive-advent-calendar' ); ?></h2>

				<form method="get" style="margin:0 0 14px;">
					<input type="hidden" name="page" value="advk-winners" />
					<label for="advk_day_filter"><?php esc_html_e( 'Türchen filtern:', 'adventura-interactive-advent-calendar' ); ?></label>
					<select id="advk_day_filter" name="advk_day" onchange="this.form.submit()">
						<option value="0"><?php esc_html_e( 'Alle', 'adventura-interactive-advent-calendar' ); ?></option>
						<?php for ( $i = 1; $i <= 24; $i++ ) : ?>
							<?php /* translators: %d: door day number (1–24). */ ?>
							<option value="<?php echo esc_attr( $i ); ?>" <?php selected( $day_filter, $i ); ?>><?php echo esc_html( sprintf( __( 'Tag %d', 'adventura-interactive-advent-calendar' ), $i ) ); ?></option>
						<?php endfor; ?>
					</select>
					<a href="<?php echo esc_url( $export_url ); ?>" class="button" style="margin-left:8px;"><?php esc_html_e( 'CSV-Export', 'adventura-interactive-advent-calendar' ); ?></a>
				</form>

				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Tag', 'adventura-interactive-advent-calendar' ); ?></th>
							<th><?php esc_html_e( 'Name', 'adventura-interactive-advent-calendar' ); ?></th>
							<th><?php esc_html_e( 'E-Mail', 'adventura-interactive-advent-calendar' ); ?></th>
							<th><?php esc_html_e( 'Ergebnis', 'adventura-interactive-advent-calendar' ); ?></th>
							<th><?php esc_html_e( 'Los-Nr.', 'adventura-interactive-advent-calendar' ); ?></th>
							<th><?php esc_html_e( 'Aktion', 'adventura-interactive-advent-calendar' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $winners ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'Noch keine Gewinner gezogen.', 'adventura-interactive-advent-calendar' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $winners as $w ) : ?>
							<tr>
								<td><?php echo (int) $w->day; ?></td>
								<td><?php echo esc_html( trim( $w->first_name . ' ' . $w->last_name ) ); ?></td>
								<td><a href="mailto:<?php echo esc_attr( $w->email ); ?>"><?php echo esc_html( $w->email ); ?></a></td>
								<td><?php echo (int) $w->correct_count; ?>/<?php echo (int) $w->total_questions; ?></td>
								<td><code><?php echo esc_html( $w->losnr ); ?></code></td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
										<?php wp_nonce_field( 'advk_toggle_winner' ); ?>
										<input type="hidden" name="action" value="advk_toggle_winner" />
										<input type="hidden" name="id" value="<?php echo (int) $w->id; ?>" />
										<input type="hidden" name="flag" value="0" />
										<button type="submit" class="button-link delete"><?php esc_html_e( 'Entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:14px;" onsubmit="return confirm('<?php echo esc_js( __( 'Wirklich alle Gewinner-Markierungen zurücksetzen?', 'adventura-interactive-advent-calendar' ) ); ?>');">
					<?php wp_nonce_field( 'advk_clear_winners' ); ?>
					<input type="hidden" name="action" value="advk_clear_winners" />
					<input type="hidden" name="day" value="<?php echo (int) $day_filter; ?>" />
					<button type="submit" class="button button-secondary">
						<?php
						echo $day_filter
							/* translators: %d: door day number (1–24). */
							? esc_html( sprintf( __( 'Gewinner für Tag %d zurücksetzen', 'adventura-interactive-advent-calendar' ), $day_filter ) )
							: esc_html__( 'Alle Gewinner zurücksetzen', 'adventura-interactive-advent-calendar' );
						?>
					</button>
				</form>
			</div>
		</div>
		<?php
	}

	public function export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'adventura-interactive-advent-calendar' ) );
		}
		check_admin_referer( 'advk_export_winners' );

		$winners = ADVK_Entries::query(
			array(
				'per_page'     => 100000,
				'offset'       => 0,
				'winners_only' => true,
				'orderby'      => 'day',
				'order'        => 'ASC',
			)
		);

		$filename = 'adventura-gewinner-' . wp_date( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		// Build the CSV in memory (no direct filesystem handles) and stream it.
		$csv  = chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF );
		$csv .= $this->csv_row( array( 'Tag', 'Vorname', 'Nachname', 'E-Mail', 'Los-Nr.', 'Richtig', 'Fragen gesamt', 'Datum' ) );

		foreach ( $winners as $w ) {
			$csv .= $this->csv_row(
				array(
					(int) $w->day,
					$w->first_name,
					$w->last_name,
					$w->email,
					$w->losnr,
					(int) $w->correct_count,
					(int) $w->total_questions,
					mysql2date( 'd.m.Y H:i', $w->created_at ),
				)
			);
		}

		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download, not HTML; values are quote-escaped in csv_row().
		exit;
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
}
