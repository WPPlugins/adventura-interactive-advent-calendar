<?php
/**
 * Top-level "Adventskalender" admin menu + statistics dashboard.
 *
 * Registers the parent menu slug `advk-dashboard` that every other admin
 * screen (Türchen CPT, Teilnahmen, Auslosung, Einstellungen) hangs off of.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Dashboard {

	const SLUG = 'advk-dashboard';

	public function hooks() {
		// Priority 9 so the parent menu exists before the CPT (priority 10)
		// and the other submenu pages try to attach to it.
		add_action( 'admin_menu', array( $this, 'add_menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Fir-tree menu icon as a base64 SVG data URI (Dashicons has no tree glyph).
	 * The neutral grey matches the default admin colour scheme.
	 *
	 * @return string
	 */
	private function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="#a7aaad">'
			. '<path d="M10 1 L13.5 7 L11.8 7 L15 12 L13 12 L16.5 16.5 L3.5 16.5 L7 12 L5 12 L8.2 7 L6.5 7 Z"/>'
			. '<rect x="9" y="16.5" width="2" height="2.6"/>'
			. '</svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	public function add_menu() {
		add_menu_page(
			__( 'Adventura', 'adventura-interactive-advent-calendar' ),
			__( 'Adventura', 'adventura-interactive-advent-calendar' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' ),
			$this->menu_icon(),
			26
		);

		// Rename the auto-generated first submenu entry to "Übersicht".
		add_submenu_page(
			self::SLUG,
			__( 'Übersicht', 'adventura-interactive-advent-calendar' ),
			__( 'Übersicht', 'adventura-interactive-advent-calendar' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' )
		);
	}

	public function assets( $hook ) {
		// Load the admin stylesheet on every Adventskalender screen.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection for enqueueing assets; no state change.
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		if ( false !== strpos( (string) $hook, self::SLUG )
			|| false !== strpos( (string) $hook, 'advk-' )
			|| ADVK_Doors_CPT::POST_TYPE === $post_type ) {
			wp_enqueue_style( 'advk-admin', ADVK_URL . 'assets/css/admin.css', array(), ADVK_VERSION );
		}
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$stats   = ADVK_Entries::stats();
		$per_day = $stats['per_day'];
		$max     = max( 1, max( $per_day ) );

		$kpis = array(
			array(
				'value'  => number_format_i18n( $stats['total'] ),
				'label'  => __( 'Teilnahmen', 'adventura-interactive-advent-calendar' ),
				/* translators: %s: number of unique e-mail addresses. */
				'sub'    => sprintf( __( '%s eindeutige E-Mails', 'adventura-interactive-advent-calendar' ), number_format_i18n( $stats['unique_emails'] ) ),
				'accent' => '#b4452e',
				'icon'   => 'groups',
			),
			array(
				'value'  => number_format_i18n( $stats['full_correct'] ),
				'label'  => __( 'Alles richtig', 'adventura-interactive-advent-calendar' ),
				/* translators: %d: hit rate as a percentage value. */
				'sub'    => sprintf( __( 'Trefferquote %d%%', 'adventura-interactive-advent-calendar' ), $stats['hit_rate'] ),
				'accent' => '#2f6b4f',
				'icon'   => 'yes-alt',
			),
			array(
				'value'  => number_format_i18n( $stats['winners'] ),
				'label'  => __( 'Gewinner', 'adventura-interactive-advent-calendar' ),
				'sub'    => __( 'als Gewinner markiert', 'adventura-interactive-advent-calendar' ),
				'accent' => '#caa24a',
				'icon'   => 'awards',
			),
			array(
				'value'  => (string) ADVK_Data::today_day(),
				'label'  => __( 'Heutiges Türchen', 'adventura-interactive-advent-calendar' ),
				'sub'    => ADVK_Data::today_day() ? __( 'aktiv', 'adventura-interactive-advent-calendar' ) : __( 'außerhalb Dezember', 'adventura-interactive-advent-calendar' ),
				'accent' => '#3a6ea5',
				'icon'   => 'calendar-alt',
			),
		);
		?>
		<div class="wrap advk-wrap">
			<div class="advk-hero">
				<div class="advk-hero-icon"><span class="dashicons dashicons-calendar-alt"></span></div>
				<div class="advk-hero-text">
					<h1><?php esc_html_e( 'Adventura', 'adventura-interactive-advent-calendar' ); ?></h1>
					<p><?php esc_html_e( 'Übersicht, Auswertung & Auslosung deiner 24 Türchen.', 'adventura-interactive-advent-calendar' ); ?></p>
				</div>
				<div class="advk-hero-actions">
					<a class="advk-btn advk-btn-ghost" href="<?php echo esc_url( admin_url( 'admin.php?page=advk-settings' ) ); ?>"><span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'Einstellungen', 'adventura-interactive-advent-calendar' ); ?></a>
				</div>
			</div>

			<div class="advk-kpis">
				<?php foreach ( $kpis as $kpi ) : ?>
					<div class="advk-kpi" style="--advk-kpi-accent:<?php echo esc_attr( $kpi['accent'] ); ?>;">
						<span class="advk-kpi-icon dashicons dashicons-<?php echo esc_attr( $kpi['icon'] ); ?>"></span>
						<div class="advk-kpi-value"><?php echo esc_html( $kpi['value'] ); ?></div>
						<div class="advk-kpi-label"><?php echo esc_html( $kpi['label'] ); ?></div>
						<div class="advk-kpi-sub"><?php echo esc_html( $kpi['sub'] ); ?></div>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="advk-card">
				<h2><?php esc_html_e( 'Teilnahmen pro Türchen', 'adventura-interactive-advent-calendar' ); ?></h2>
				<div class="advk-chart">
					<?php for ( $d = 1; $d <= 24; $d++ ) : ?>
						<?php $count = (int) $per_day[ $d ]; ?>
						<?php /* translators: 1: door day number (1–24), 2: number of participations on that day. */ ?>
						<div class="advk-bar" title="<?php echo esc_attr( sprintf( __( 'Tag %1$d: %2$d Teilnahmen', 'adventura-interactive-advent-calendar' ), $d, $count ) ); ?>">
							<span class="advk-bar-count"><?php echo esc_html( $count ); ?></span>
							<span class="advk-bar-fill" data-count="<?php echo esc_attr( $count ); ?>" style="height:<?php echo esc_attr( round( ( $count / $max ) * 100 ) ); ?>%;"></span>
							<span class="advk-bar-day"><?php echo esc_html( $d ); ?></span>
						</div>
					<?php endfor; ?>
				</div>
				<p class="advk-chart-legend">
					<?php
					printf(
						/* translators: 1: total, 2: questions answered correct sum */
						esc_html__( 'Insgesamt %1$s Teilnahmen über alle Türchen.', 'adventura-interactive-advent-calendar' ),
						'<strong>' . esc_html( number_format_i18n( $stats['total'] ) ) . '</strong>'
					);
					?>
				</p>
			</div>

			<?php
			$ref_opts = ADVK_Settings::get_options();
			if ( ! empty( $ref_opts['referral_enabled'] ) ) :
				$top = ADVK_Entries::top_referrers( 10 );
				?>
				<div class="advk-card">
					<h2><?php esc_html_e( 'Top-Empfehlungen', 'adventura-interactive-advent-calendar' ); ?></h2>
					<?php if ( empty( $top ) ) : ?>
						<p><?php esc_html_e( 'Noch keine Empfehlungen. Sobald Teilnehmer ihren Einladungslink teilen, erscheinen sie hier.', 'adventura-interactive-advent-calendar' ); ?></p>
					<?php else : ?>
						<table class="wp-list-table widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Teilnehmer', 'adventura-interactive-advent-calendar' ); ?></th>
									<th><?php esc_html_e( 'E-Mail', 'adventura-interactive-advent-calendar' ); ?></th>
									<th><?php esc_html_e( 'Code', 'adventura-interactive-advent-calendar' ); ?></th>
									<th><?php esc_html_e( 'Empfehlungen', 'adventura-interactive-advent-calendar' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $top as $r ) : ?>
									<tr>
										<td><?php echo esc_html( trim( $r->first_name . ' ' . $r->last_name ) ); ?></td>
										<td><?php echo esc_html( $r->email ); ?></td>
										<td><code><?php echo esc_html( $r->code ); ?></code></td>
										<td><strong><?php echo esc_html( number_format_i18n( (int) $r->invites ) ); ?></strong></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="advk-card">
				<h2><?php esc_html_e( 'Schnellzugriff', 'adventura-interactive-advent-calendar' ); ?></h2>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=advk-entries' ) ); ?>"><?php esc_html_e( 'Teilnahmen ansehen', 'adventura-interactive-advent-calendar' ); ?></a>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=advk-winners' ) ); ?>"><?php esc_html_e( 'Gewinner auslosen', 'adventura-interactive-advent-calendar' ); ?></a>
					<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . ADVK_Doors_CPT::POST_TYPE ) ); ?>"><?php esc_html_e( 'Türchen bearbeiten', 'adventura-interactive-advent-calendar' ); ?></a>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=advk-settings' ) ); ?>"><?php esc_html_e( 'Einstellungen', 'adventura-interactive-advent-calendar' ); ?></a>
				</p>
			</div>
		</div>
		<?php
	}
}
