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

	/**
	 * The page slugs that make up Adventura's own admin area. Used to apply the
	 * redesigned chrome/CSS to exactly these screens — and NOT to other plugins
	 * whose slug happens to start with "advk-" (e.g. the License Server "advk-ls").
	 *
	 * @return string[]
	 */
	public static function screens() {
		// Filterable so companion add-ons (e.g. a private donations page) can
		// register their own page as an Adventura screen and inherit the branded
		// chrome, fonts and inline admin CSS. Must return an array of page slugs.
		return (array) apply_filters( 'advk_admin_screens', array( 'advk-dashboard', 'advk-doors', 'advk-door-edit', 'advk-entries', 'advk-winners', 'advk-settings', 'advk-pro', 'advk-pro-upsell' ) );
	}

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
		// Also detect the door editor reliably — editing an existing door uses
		// post.php (no post_type in the URL), so fall back to the current screen.
		$screen         = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_door_screen = $screen && isset( $screen->post_type ) && ADVK_Doors_CPT::POST_TYPE === $screen->post_type;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// Only Adventura's own screens — NOT other "advk-*" plugins such as the
		// License Server ("advk-ls"), which must keep the default WP admin chrome.
		if ( in_array( $page, self::screens(), true )
			|| ADVK_Doors_CPT::POST_TYPE === $post_type
			|| $is_door_screen ) {
			// Print the admin stylesheet INLINE in the <head> instead of enqueuing
			// a file. This is bulletproof against caching / CSS-combine optimizer
			// plugins (WP Rocket, LiteSpeed, Autoptimize, …) that were serving a
			// stale admin.css and breaking the redesign. The file has no url()
			// references, so inlining is safe.
			add_action( 'admin_head', array( $this, 'print_inline_admin_css' ), 99 );
		}
	}

	/** Output the admin stylesheet inline (see assets()). */
	public function print_inline_admin_css() {
		$css_path = ADVK_DIR . 'assets/css/admin.css';
		if ( ! file_exists( $css_path ) ) {
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.EscapeOutput.OutputNotEscaped -- Reading and printing our own trusted CSS file (no user input, no url()).
		echo "\n<style id=\"advk-admin-inline\" data-no-optimize=\"1\" data-noptimize=\"1\">\n" . file_get_contents( $css_path ) . "\n</style>\n";
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$stats   = ADVK_Entries::stats();
		$per_day = $stats['per_day'];
		$max     = max( 1, max( $per_day ) );
		$count   = ADVK_Data::door_count();
		$today   = ADVK_Data::today_day();
		$opts    = ADVK_Settings::get_options();

		// Sponsor name per day (default calendar).
		$sponsor = array();
		foreach ( ADVK_Data::get_calendar() as $d ) {
			$sponsor[ (int) $d['day'] ] = (string) $d['sponsor'];
		}

		// Winners: which days are drawn + how many winners are not notified yet.
		$winner_days = array();
		$unnotified  = 0;
		$win_total   = 0;
		$winner_rows = ADVK_Entries::query( array( 'per_page' => 100000, 'offset' => 0, 'winners_only' => true ) );
		foreach ( $winner_rows as $w ) {
			$winner_days[ (int) $w->day ] = true;
			$win_total++;
			if ( class_exists( 'ADVK_Winners' ) && '' === ADVK_Winners::notified_at( (int) $w->id ) ) {
				$unnotified++;
			}
		}

		// "To-do" list from real state.
		$todos = array();
		if ( $today > 1 ) {
			for ( $d = min( $count, $today - 1 ); $d >= 1; $d-- ) {
				$c = isset( $per_day[ $d ] ) ? (int) $per_day[ $d ] : 0;
				if ( $c > 0 && empty( $winner_days[ $d ] ) ) {
					$todos[] = array(
						/* translators: %d: door day number. */
						'title' => sprintf( __( 'Türchen %d auslosen', 'adventura-interactive-advent-calendar' ), $d ),
						/* translators: %d: number of participations. */
						'sub'   => sprintf( __( '%d Teilnahmen · bereits geschlossen', 'adventura-interactive-advent-calendar' ), $c ),
						'cta'   => __( 'Jetzt ziehen', 'adventura-interactive-advent-calendar' ),
						'url'   => admin_url( 'admin.php?page=advk-winners' ),
					);
					break;
				}
			}
		}
		if ( $unnotified > 0 ) {
			$todos[] = array(
				/* translators: %d: number of winners not yet notified. */
				'title' => sprintf( _n( '%d Gewinner nicht benachrichtigt', '%d Gewinner nicht benachrichtigt', $unnotified, 'adventura-interactive-advent-calendar' ), $unnotified ),
				'sub'   => __( 'In der Auslosung benachrichtigen', 'adventura-interactive-advent-calendar' ),
				'cta'   => __( 'Öffnen', 'adventura-interactive-advent-calendar' ),
				'url'   => admin_url( 'admin.php?page=advk-winners' ),
			);
		}
		if ( empty( $opts['turnstile_enabled'] ) ) {
			$todos[] = array(
				'title' => __( 'Spam-Schutz erweitern', 'adventura-interactive-advent-calendar' ),
				'sub'   => __( 'Cloudflare Turnstile ist noch nicht aktiv', 'adventura-interactive-advent-calendar' ),
				'cta'   => __( 'Einrichten', 'adventura-interactive-advent-calendar' ),
				'url'   => admin_url( 'admin.php?page=advk-settings' ),
			);
		}

		$month_label = wp_date( 'F Y' );
		$today_sub   = $today && isset( $sponsor[ $today ] ) && '' !== $sponsor[ $today ]
			? $sponsor[ $today ]
			: ( $today ? __( 'aktiv', 'adventura-interactive-advent-calendar' ) : __( 'außerhalb des Zeitraums', 'adventura-interactive-advent-calendar' ) );
		?>
		<div class="wrap advk-wrap advk-wrap--wide">

			<div class="advk-ph">
				<div>
					<div class="advk-ph-eyebrow"><?php echo esc_html( trim( (string) $opts['title_line1'] . ' · ' . $month_label, ' ·' ) ); ?></div>
					<h1><?php esc_html_e( 'Übersicht', 'adventura-interactive-advent-calendar' ); ?></h1>
				</div>
				<div class="advk-ph-actions">
					<a class="button" href="<?php echo esc_url( ADVK_Data::calendar_page_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Kalender ansehen ↗', 'adventura-interactive-advent-calendar' ); ?></a>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=advk-winners' ) ); ?>"><?php esc_html_e( 'Gewinner ziehen', 'adventura-interactive-advent-calendar' ); ?></a>
				</div>
			</div>

			<div class="advk-stats">
				<div class="advk-stat">
					<span class="advk-stat-l"><?php esc_html_e( 'Teilnahmen', 'adventura-interactive-advent-calendar' ); ?></span>
					<span class="advk-stat-v"><?php echo esc_html( number_format_i18n( $stats['total'] ) ); ?></span>
					<?php /* translators: %s: number of unique e-mail addresses. */ ?>
					<span class="advk-stat-s"><?php echo esc_html( sprintf( __( '%s eindeutige E-Mails', 'adventura-interactive-advent-calendar' ), number_format_i18n( $stats['unique_emails'] ) ) ); ?></span>
				</div>
				<div class="advk-stat">
					<span class="advk-stat-l"><?php esc_html_e( 'Richtig beantwortet', 'adventura-interactive-advent-calendar' ); ?></span>
					<span class="advk-stat-v"><?php echo esc_html( $stats['hit_rate'] ); ?> %</span>
					<?php /* translators: 1: fully-correct entries, 2: total entries. */ ?>
					<span class="advk-stat-s"><?php echo esc_html( sprintf( __( '%1$s von %2$s voll richtig', 'adventura-interactive-advent-calendar' ), number_format_i18n( $stats['full_correct'] ), number_format_i18n( $stats['total'] ) ) ); ?></span>
				</div>
				<div class="advk-stat">
					<span class="advk-stat-l"><?php esc_html_e( 'Gewinner', 'adventura-interactive-advent-calendar' ); ?></span>
					<span class="advk-stat-v"><?php echo esc_html( number_format_i18n( $win_total ) ); ?></span>
					<span class="advk-stat-s"><?php echo esc_html( $unnotified > 0
						/* translators: %d: winners not yet notified. */
						? sprintf( __( '%d noch nicht benachrichtigt', 'adventura-interactive-advent-calendar' ), $unnotified )
						: __( 'alle benachrichtigt', 'adventura-interactive-advent-calendar' ) ); ?></span>
				</div>
				<div class="advk-stat">
					<span class="advk-stat-l"><?php esc_html_e( 'Heute', 'adventura-interactive-advent-calendar' ); ?></span>
					<?php /* translators: %s: door number. */ ?>
					<span class="advk-stat-v"><?php echo $today ? esc_html( sprintf( __( 'Nr. %s', 'adventura-interactive-advent-calendar' ), $today ) ) : '—'; ?></span>
					<span class="advk-stat-s"><?php echo esc_html( $today_sub ); ?></span>
				</div>
			</div>

			<div class="advk-cols">
				<?php if ( ADVK_Data::has_multiple_calendars() ) : ?>
					<div class="advk-panel">
						<div class="advk-panel-head">
							<h2><?php esc_html_e( 'Kalender', 'adventura-interactive-advent-calendar' ); ?></h2>
							<span class="advk-muted"><?php echo esc_html( sprintf(
								/* translators: %d: number of calendars. */
								_n( '%d Kalender', '%d Kalender', count( ADVK_Data::calendars() ), 'adventura-interactive-advent-calendar' ),
								count( ADVK_Data::calendars() )
							) ); ?></span>
						</div>
						<div class="advk-calcards">
							<?php foreach ( ADVK_Data::calendars() as $cal ) :
								$cslug  = isset( $cal['slug'] ) ? (string) $cal['slug'] : '';
								$clabel = isset( $cal['label'] ) ? (string) $cal['label'] : $cslug;
								$cdc    = ADVK_Data::door_count( $cslug );
								$ctoday = ADVK_Data::today_day( $cslug );
								$cpart  = class_exists( 'ADVK_Entries' ) ? (int) ADVK_Entries::stats( $cslug )['total'] : 0;
								if ( $ctoday <= 0 ) {
									$cstate = 'plan';
									$cbadge = __( 'noch nicht gestartet', 'adventura-interactive-advent-calendar' );
								} elseif ( $ctoday > $cdc ) {
									$cstate = 'done';
									$cbadge = __( 'beendet', 'adventura-interactive-advent-calendar' );
								} else {
									$cstate = 'live';
									/* translators: %d: door number open today. */
									$cbadge = sprintf( __( 'läuft · Türchen %d', 'adventura-interactive-advent-calendar' ), $ctoday );
								}
								$doors_url = add_query_arg(
									array_merge( array( 'page' => 'advk-doors' ), '' !== $cslug ? array( 'advk_cal' => $cslug ) : array() ),
									admin_url( 'admin.php' )
								);
								$set_url = '' === $cslug
									? admin_url( 'admin.php?page=advk-settings' )
									: (string) apply_filters( 'advk_calendar_settings_url', '', $cslug );
								?>
								<div class="advk-calcard">
									<div class="advk-calcard-top">
										<span class="advk-calcard-name"><?php echo esc_html( $clabel ); ?></span>
										<span class="advk-calcard-state is-<?php echo esc_attr( $cstate ); ?>"><?php echo esc_html( $cbadge ); ?></span>
									</div>
									<div class="advk-calcard-meta">
										<span><strong><?php echo esc_html( number_format_i18n( $cdc ) ); ?></strong> <?php esc_html_e( 'Türchen', 'adventura-interactive-advent-calendar' ); ?></span>
										<span><strong><?php echo esc_html( number_format_i18n( $cpart ) ); ?></strong> <?php esc_html_e( 'Teilnahmen', 'adventura-interactive-advent-calendar' ); ?></span>
									</div>
									<div class="advk-calcard-actions">
										<a class="button button-primary" href="<?php echo esc_url( $doors_url ); ?>"><?php esc_html_e( 'Türchen', 'adventura-interactive-advent-calendar' ); ?></a>
										<?php if ( '' !== $set_url ) : ?>
											<a class="button" href="<?php echo esc_url( $set_url ); ?>"><?php esc_html_e( 'Einstellungen', 'adventura-interactive-advent-calendar' ); ?></a>
										<?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				<?php else : ?>
					<div class="advk-panel">
						<div class="advk-panel-head">
							<h2><?php esc_html_e( 'Kalender', 'adventura-interactive-advent-calendar' ); ?></h2>
							<span class="advk-muted">
								<?php
								$open_n = max( 0, min( $count, $today ) - 1 );
								echo esc_html( sprintf(
									/* translators: 1: opened count, 2: planned count. */
									__( '%1$d geöffnet · %2$d geplant', 'adventura-interactive-advent-calendar' ),
									$open_n,
									max( 0, $count - $today )
								) );
								?>
							</span>
						</div>
						<div class="advk-doorgrid">
							<?php for ( $d = 1; $d <= $count; $d++ ) :
								$st  = ( $today && $d < $today ) ? 'open' : ( ( $today && $d === $today ) ? 'today' : 'plan' );
								$c   = isset( $per_day[ $d ] ) ? (int) $per_day[ $d ] : 0;
								$cls = 'advk-doortile' . ( 'today' === $st ? ' is-today' : ( 'plan' === $st ? ' is-plan' : '' ) );
								$sub = 'today' === $st ? __( 'heute', 'adventura-interactive-advent-calendar' ) : ( 'plan' === $st ? '' : (string) $c );
								?>
								<a class="<?php echo esc_attr( $cls ); ?>" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . ADVK_Doors_CPT::POST_TYPE ) ); ?>" title="<?php echo esc_attr( isset( $sponsor[ $d ] ) ? $sponsor[ $d ] : '' ); ?>">
									<span class="n"><?php echo esc_html( $d ); ?></span>
									<span class="s"><?php echo esc_html( $sub ); ?></span>
								</a>
							<?php endfor; ?>
						</div>
					</div>
				<?php endif; ?>

				<div class="advk-col">
					<div class="advk-panel">
						<h2><?php esc_html_e( 'Zu erledigen', 'adventura-interactive-advent-calendar' ); ?></h2>
						<?php if ( empty( $todos ) ) : ?>
							<p class="advk-muted" style="margin:0;"><?php esc_html_e( 'Alles erledigt. 🎄', 'adventura-interactive-advent-calendar' ); ?></p>
						<?php else : ?>
							<?php foreach ( $todos as $t ) : ?>
								<div class="advk-todo">
									<div class="advk-todo-txt">
										<b><?php echo esc_html( $t['title'] ); ?></b>
										<span><?php echo esc_html( $t['sub'] ); ?></span>
									</div>
									<a class="button" href="<?php echo esc_url( $t['url'] ); ?>"><?php echo esc_html( $t['cta'] ); ?></a>
								</div>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>

					<div class="advk-panel">
						<div class="advk-panel-head">
							<h2><?php esc_html_e( 'Teilnahmen pro Türchen', 'adventura-interactive-advent-calendar' ); ?></h2>
							<?php /* translators: %s: highest per-door participation count. */ ?>
							<span class="advk-muted"><?php echo esc_html( sprintf( __( 'max. %s', 'adventura-interactive-advent-calendar' ), number_format_i18n( $max ) ) ); ?></span>
						</div>
						<div class="advk-barchart">
							<?php for ( $d = 1; $d <= min( 24, $count ); $d++ ) :
								$c  = (int) $per_day[ $d ];
								$h  = $c > 0 ? max( 4, (int) round( $c / $max * 100 ) ) . '%' : '3px';
								$bc = ( $d === $today ) ? ' is-today' : ( 0 === $c ? ' is-empty' : '' );
								?>
								<?php /* translators: 1: day, 2: count. */ ?>
								<div class="bar<?php echo esc_attr( $bc ); ?>" style="height:<?php echo esc_attr( $h ); ?>" title="<?php echo esc_attr( sprintf( __( 'Tag %1$d: %2$d', 'adventura-interactive-advent-calendar' ), $d, $c ) ); ?>"></div>
							<?php endfor; ?>
						</div>
						<div class="advk-barchart-x"><span>1.</span><span><?php echo esc_html( (int) round( min( 24, $count ) / 2 ) ); ?>.</span><span><?php echo esc_html( min( 24, $count ) ); ?>.</span></div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
