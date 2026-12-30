<?php
/**
 * Custom "Türchen bearbeiten / Neues Türchen" editor (redesign). Replaces the
 * native CPT post editor with a panelled layout (main content + sidebar with
 * publication status and a section jump nav), matching the Mitternacht design.
 *
 * It reuses the field names and the proven save logic of ADVK_Doors_CPT: the
 * form carries the CPT's own nonce, and saving simply wp_update_post()s the door
 * so the `save_post_advk_door` handler persists every meta (incl. Pro add-ons).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Door_Editor {

	const SLUG = 'advk-door-edit';

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 11 );
		add_action( 'admin_head', array( $this, 'hide_menu_css' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_advk_save_door', array( $this, 'handle_save' ) );

		// Route the native CPT screens to the redesigned pages so the old WP UI
		// never shows (incl. the left-menu "Alle Türchen" entry and direct links).
		add_action( 'load-edit.php', array( $this, 'redirect_cpt_list' ) );
		add_action( 'load-post.php', array( $this, 'redirect_cpt_edit' ) );
		add_action( 'load-post-new.php', array( $this, 'redirect_cpt_new' ) );
	}

	/** "Alle Türchen" (edit.php) → the redesigned Türchen overview. */
	public function redirect_cpt_list() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen routing.
		$pt = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		if ( ADVK_Doors_CPT::POST_TYPE === $pt ) {
			wp_safe_redirect( admin_url( 'admin.php?page=advk-doors' ) );
			exit;
		}
	}

	/** Native door editor (post.php?action=edit) → the redesigned editor. */
	public function redirect_cpt_edit() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen routing.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'edit' !== $action ) {
			return; // let trash/untrash/etc. pass through to core.
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen routing.
		$pid = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		if ( $pid && ADVK_Doors_CPT::POST_TYPE === get_post_type( $pid ) ) {
			wp_safe_redirect( self::edit_url( $pid ) );
			exit;
		}
	}

	/** Native "Neues Türchen" (post-new.php) → the redesigned editor. */
	public function redirect_cpt_new() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen routing.
		$pt = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		if ( ADVK_Doors_CPT::POST_TYPE === $pt ) {
			wp_safe_redirect( self::edit_url( 0 ) );
			exit;
		}
	}

	public function add_menu() {
		add_submenu_page(
			ADVK_Dashboard::SLUG,
			__( 'Türchen bearbeiten', 'adventura-interactive-advent-calendar' ),
			__( 'Türchen bearbeiten', 'adventura-interactive-advent-calendar' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' )
		);
	}

	public function hide_menu_css() {
		echo '<style>#adminmenu li:has(> a[href="admin.php?page=' . esc_attr( self::SLUG ) . '"]){display:none;}'
			. '#adminmenu a[href="admin.php?page=' . esc_attr( self::SLUG ) . '"]{display:none;}</style>';
	}

	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'advk-admin-door', ADVK_URL . 'assets/css/admin-door.css', array(), ADVK_VERSION );
		wp_enqueue_script( 'advk-admin-door', ADVK_URL . 'assets/js/admin-door.js', array( 'jquery' ), ADVK_VERSION, true );
	}

	/** Edit URL for a door id (0 = new). */
	public static function edit_url( $id = 0, $cal = '', $new_day = 0 ) {
		$args = array( 'page' => self::SLUG );
		if ( $id ) {
			$args['door'] = (int) $id;
		}
		// Calendar context (Adventura Pro): keeps the editor — and a NEW door's
		// calendar selector / day — tied to the calendar the admin is managing,
		// so a new Türchen lands in the right calendar instead of the default.
		if ( '' !== (string) $cal ) {
			$args['advk_cal'] = (string) $cal;
		}
		if ( ! $id && $new_day >= 1 ) {
			$args['new_day'] = (int) $new_day;
		}
		return admin_url( 'admin.php?' . http_build_query( $args ) );
	}

	/**
	 * Lowest day (1..count) that has no door yet in the given calendar. Used to
	 * pre-fill a new door's day so it does not collide with an existing one of the
	 * same calendar. Returns 1 when the calendar is already full.
	 *
	 * @param string $calendar Calendar slug ('' = default).
	 * @return int
	 */
	private static function first_free_day( $calendar ) {
		if ( ! class_exists( 'ADVK_Data' ) ) {
			return 1;
		}
		$calendar = (string) $calendar;
		$count    = ADVK_Data::door_count( $calendar );
		$used     = array();
		$ids      = get_posts(
			array(
				'post_type'   => ADVK_Doors_CPT::POST_TYPE,
				'post_status' => array( 'publish', 'draft', 'pending', 'future' ),
				'numberposts' => -1,
				'meta_key'    => '_advk_day', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small admin data set.
				'fields'      => 'ids',
			)
		);
		foreach ( $ids as $pid ) {
			$dcal = ADVK_Data::normalize_calendar( (string) get_post_meta( $pid, '_advk_calendar', true ) );
			if ( $dcal !== $calendar ) {
				continue;
			}
			$used[ (int) get_post_meta( $pid, '_advk_day', true ) ] = true;
		}
		for ( $d = 1; $d <= $count; $d++ ) {
			if ( empty( $used[ $d ] ) ) {
				return $d;
			}
		}
		return 1;
	}

	/* ---------------- save ---------------- */

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'adventura-interactive-advent-calendar' ) );
		}
		check_admin_referer( 'advk_door_editor' );

		$id   = isset( $_POST['door_id'] ) ? (int) $_POST['door_id'] : 0;
		$name = sanitize_text_field( wp_unslash( $_POST['advk_sponsor_name'] ?? '' ) );
		if ( '' === $name ) {
			$name = __( 'Türchen', 'adventura-interactive-advent-calendar' );
		}

		$args = array(
			'post_type'   => ADVK_Doors_CPT::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => $name,
		);
		if ( $id ) {
			$args['ID'] = $id;
			wp_update_post( $args ); // triggers save_post_advk_door → saves all meta from $_POST.
		} else {
			$id = (int) wp_insert_post( $args ); // same hook fires → meta saved.
		}

		// Return to the list filtered to the calendar the door ACTUALLY landed in
		// (Adventura Pro persists the assignment via the save_post hook above, so
		// the meta is already up to date here). This keeps the just-saved door
		// visible even if the admin changed its calendar in the editor.
		$cal      = class_exists( 'ADVK_Data' )
			? ADVK_Data::normalize_calendar( (string) get_post_meta( $id, '_advk_calendar', true ) )
			: '';
		$redirect = array( 'page' => self::SLUG, 'door' => $id, 'saved' => 1 );
		if ( '' !== $cal ) {
			$redirect['advk_cal'] = $cal;
		}
		$url = add_query_arg( $redirect, admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/* ---------------- render ---------------- */

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only id from a link; capability-guarded above.
		$id   = isset( $_GET['door'] ) ? (int) $_GET['door'] : 0;
		$post = $id ? get_post( $id ) : null;
		if ( $id && ( ! $post || ADVK_Doors_CPT::POST_TYPE !== $post->post_type ) ) {
			$id   = 0;
			$post = null;
		}
		$is_new = ! $id;
		// A lightweight post-like object for the extension hooks (Pro).
		$hook_post = $post ? $post : (object) array( 'ID' => 0 );

		// Calendar context (Adventura Pro). For an existing door, follow the door's
		// own calendar so the editor shows the right list on "back". For a new door,
		// take the calendar the admin was managing (passed via the link).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only context from a link; capability-guarded above.
		$req_cal = isset( $_GET['advk_cal'] ) ? sanitize_title( wp_unslash( $_GET['advk_cal'] ) ) : '';
		if ( $post && class_exists( 'ADVK_Data' ) ) {
			$sel_cal = ADVK_Data::normalize_calendar( (string) get_post_meta( $id, '_advk_calendar', true ) );
		} else {
			$sel_cal = class_exists( 'ADVK_Data' ) ? ADVK_Data::normalize_calendar( $req_cal ) : '';
		}

		$gopts          = ADVK_Settings::get_options();
		$show_sponsor   = ! empty( $gopts['show_sponsor'] );
		$show_prizes    = ! empty( $gopts['show_prizes'] );
		$social_enabled = ! empty( $gopts['social_enabled'] );
		// Options for THIS door's calendar (Adventura Pro) — drives the status badge,
		// date label and year so they match the calendar the door belongs to.
		$copts          = ADVK_Settings::get_options( $sel_cal );

		// Load current values.
		$name         = $post ? get_the_title( $post ) : '';
		if ( $post ) {
			$day = (int) get_post_meta( $id, '_advk_day', true );
		} else {
			// New door: use the requested day (clicked slot), else the first day in
			// THIS calendar that has no door yet — so a new Türchen never silently
			// collides with an existing day of the same calendar.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only default from a link; capability-guarded above.
			$req_day = isset( $_GET['new_day'] ) ? (int) $_GET['new_day'] : 0;
			$day     = ( $req_day >= 1 ) ? $req_day : self::first_free_day( $sel_cal );
		}
		$sponsor_text = $post ? (string) get_post_meta( $id, '_advk_sponsor_text', true ) : '';
		$sponsor_url  = $post ? (string) get_post_meta( $id, '_advk_sponsor_url', true ) : '';
		$logo_id      = $post ? (int) get_post_meta( $id, '_advk_logo_id', true ) : 0;
		$door_img_id  = $post ? (int) get_post_meta( $id, '_advk_door_image_id', true ) : 0;
		$donate_url   = $post ? (string) get_post_meta( $id, '_advk_donate_url', true ) : '';
		$donate_text  = $post ? (string) get_post_meta( $id, '_advk_donate_text', true ) : '';

		$social      = $post ? (array) get_post_meta( $id, '_advk_social', true ) : array();
		$social      = array_filter( $social );
		$social_urls = $post ? (array) get_post_meta( $id, '_advk_social_urls', true ) : array();
		$social_urls = is_array( $social_urls ) ? $social_urls : array();

		$prizes_raw = $post ? get_post_meta( $id, '_advk_prizes', true ) : array();
		if ( ! is_array( $prizes_raw ) || empty( $prizes_raw ) ) {
			$prizes_raw = array( array( 'title' => '', 'text' => '', 'value' => '', 'image_id' => 0, 'qty' => 1 ) );
		}
		$prizes_raw  = array_values( $prizes_raw );
		$prize_total = 0;
		foreach ( $prizes_raw as $r ) {
			$prize_total += ( is_array( $r ) && isset( $r['qty'] ) ) ? max( 1, (int) $r['qty'] ) : 1;
		}
		$winner_count = $post ? (int) get_post_meta( $id, '_advk_winner_count', true ) : 0;
		if ( $winner_count < 1 ) {
			$winner_count = max( 1, $prize_total );
		}

		$quiz = $post ? get_post_meta( $id, '_advk_quiz', true ) : array();
		$quiz = is_array( $quiz ) ? $quiz : array();
		for ( $i = 0; $i < 2; $i++ ) {
			if ( ! isset( $quiz[ $i ] ) || ! is_array( $quiz[ $i ] ) ) {
				$quiz[ $i ] = array( 'q' => '', 'options' => array( '', '', '', '' ), 'correct' => 0 );
			}
			$quiz[ $i ]['options'] = array_pad( (array) $quiz[ $i ]['options'], 4, '' );
		}

		$social_labels = array(
			'instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok',
			'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'newsletter' => 'Newsletter',
		);
		$social_ph = array(
			'instagram'  => 'https://instagram.com/dein-profil',
			'facebook'   => 'https://facebook.com/deine-seite',
			'tiktok'     => 'https://tiktok.com/@dein-profil',
			'youtube'    => 'https://youtube.com/@dein-kanal',
			'linkedin'   => 'https://linkedin.com/company/dein-unternehmen',
			'newsletter' => 'https://… (Anmeldeseite)',
		);

		// Publication status (scoped to this door's calendar).
		$today  = ADVK_Data::today_day( $sel_cal );
		$status = ( $day && $today && $day < $today ) ? 'open' : ( ( $day && $today && $day === $today ) ? 'today' : 'plan' );
		$status_labels = array(
			'open'  => array( __( 'Geöffnet', 'adventura-interactive-advent-calendar' ), 'is-ok' ),
			'today' => array( __( 'Heute', 'adventura-interactive-advent-calendar' ), 'is-today' ),
			'plan'  => array( __( 'Geplant', 'adventura-interactive-advent-calendar' ), 'is-plan' ),
		);
		$mode     = isset( $copts['reveal_mode'] ) ? (string) $copts['reveal_mode'] : 'advent';
		$year     = isset( $copts['year'] ) ? (int) $copts['year'] : (int) wp_date( 'Y' );
		$opens_at = $day
			? ( 'advent' === $mode
				/* translators: 1: day, 2: year. */
				? sprintf( __( '%1$d. Dez. %2$d, 00:00', 'adventura-interactive-advent-calendar' ), $day, $year )
				/* translators: %d: day number. */
				: sprintf( __( 'Tag %d', 'adventura-interactive-advent-calendar' ), $day ) )
			: '—';
		$modified = $post ? mysql2date( 'd.m.Y, H:i', $post->post_modified ) : __( 'noch nicht gespeichert', 'adventura-interactive-advent-calendar' );

		$n_prizes = 0;
		foreach ( $prizes_raw as $r ) {
			if ( is_array( $r ) && ( '' !== trim( (string) ( $r['title'] ?? '' ) ) || ! empty( $r['image_id'] ) ) ) {
				$n_prizes++;
			}
		}
		$n_quiz = 0;
		foreach ( $quiz as $q ) {
			if ( '' !== trim( (string) $q['q'] ) ) {
				$n_quiz++;
			}
		}
		$n_social = count( $social );

		$saved       = isset( $_GET['saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag after our own redirect.
		$preview_url = ADVK_Data::calendar_page_url();
		$list_url    = '' !== $sel_cal
			? add_query_arg( array( 'page' => 'advk-doors', 'advk_cal' => $sel_cal ), admin_url( 'admin.php' ) )
			: admin_url( 'admin.php?page=advk-doors' );
		?>
		<div class="wrap advk-wrap advk-wrap--wide advk-editor">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="advk-editor-form">
				<?php
				wp_nonce_field( 'advk_door_editor' );
				// The CPT's own nonce so save_post_advk_door persists the meta.
				wp_nonce_field( 'advk_save_door', 'advk_door_nonce' );
				?>
				<input type="hidden" name="action" value="advk_save_door" />
				<input type="hidden" name="door_id" value="<?php echo (int) $id; ?>" />

				<div class="advk-editor-head">
					<div>
						<a class="advk-editor-back" href="<?php echo esc_url( $list_url ); ?>">← <?php esc_html_e( 'Alle Türchen', 'adventura-interactive-advent-calendar' ); ?></a>
						<h1>
							<?php
							echo $is_new
								? esc_html__( 'Neues Türchen', 'adventura-interactive-advent-calendar' )
								/* translators: %d: door day number. */
								: esc_html( $day ? sprintf( __( 'Türchen %d bearbeiten', 'adventura-interactive-advent-calendar' ), $day ) : __( 'Türchen bearbeiten', 'adventura-interactive-advent-calendar' ) );
							?>
						</h1>
					</div>
					<a class="button" href="<?php echo esc_url( $preview_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Vorschau', 'adventura-interactive-advent-calendar' ); ?></a>
				</div>

				<?php if ( $saved ) : ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Türchen gespeichert.', 'adventura-interactive-advent-calendar' ); ?></p></div>
				<?php endif; ?>

				<div class="advk-editor-grid">
					<div class="advk-editor-main">

						<!-- Grunddaten -->
						<section class="advk-panel" id="grunddaten">
							<h2><?php esc_html_e( 'Grunddaten', 'adventura-interactive-advent-calendar' ); ?></h2>
							<?php if ( $show_sponsor ) : ?>
							<div class="advk-field">
								<label class="advk-label" for="advk_sponsor_name"><?php esc_html_e( 'Sponsor-Name', 'adventura-interactive-advent-calendar' ); ?></label>
								<input type="text" id="advk_sponsor_name" name="advk_sponsor_name" value="<?php echo esc_attr( $name ); ?>" placeholder="<?php esc_attr_e( 'z. B. Rösterei Nordlicht', 'adventura-interactive-advent-calendar' ); ?>" />
								<p class="description"><?php esc_html_e( 'Erscheint als Titel des Türchens.', 'adventura-interactive-advent-calendar' ); ?></p>
							</div>
							<?php else : ?>
								<input type="hidden" name="advk_sponsor_name" value="<?php echo esc_attr( $name ); ?>" />
							<?php endif; ?>
							<div class="advk-grid2">
								<div class="advk-field">
									<label class="advk-label" for="advk_day"><?php esc_html_e( 'Tag', 'adventura-interactive-advent-calendar' ); ?></label>
									<input type="number" min="1" max="24" id="advk_day" name="advk_day" value="<?php echo esc_attr( $day ? $day : '' ); ?>" />
									<p class="description"><?php esc_html_e( 'Position im Kalender (1–24).', 'adventura-interactive-advent-calendar' ); ?></p>
								</div>
								<div class="advk-field"<?php echo $show_prizes ? '' : ' style="display:none"'; ?>>
									<label class="advk-label" for="advk_winner_count"><?php esc_html_e( 'Anzahl Gewinner', 'adventura-interactive-advent-calendar' ); ?></label>
									<div class="advk-stepper">
										<button type="button" class="advk-step-dn" aria-label="−">−</button>
										<input type="number" min="1" max="100000" id="advk_winner_count" name="advk_winner_count" value="<?php echo esc_attr( $winner_count ); ?>" />
										<button type="button" class="advk-step-up" aria-label="+">+</button>
									</div>
									<p class="description">
										<?php esc_html_e( 'Wie viele Personen gezogen werden — unabhängig von der Anzahl der Preise.', 'adventura-interactive-advent-calendar' ); ?>
										<br /><em><?php esc_html_e( 'Preise insgesamt:', 'adventura-interactive-advent-calendar' ); ?> <span id="advk-prize-total"><?php echo esc_html( $prize_total ); ?></span></em>
									</p>
								</div>
							</div>
						</section>

						<!-- Sponsor -->
						<?php if ( $show_sponsor ) : ?>
						<section class="advk-panel" id="sponsor">
							<h2><?php esc_html_e( 'Sponsor', 'adventura-interactive-advent-calendar' ); ?></h2>
							<div class="advk-field">
								<label class="advk-label" for="advk_sponsor_text"><?php esc_html_e( 'Text über den Sponsor', 'adventura-interactive-advent-calendar' ); ?></label>
								<?php self::rt_toolbar(); ?>
								<textarea id="advk_sponsor_text" name="advk_sponsor_text" class="advk-rt-area"><?php echo esc_textarea( $sponsor_text ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Leerzeilen werden zu Absätzen. Eingefügte Bilder lassen sich im Kalender per Klick vergrößern.', 'adventura-interactive-advent-calendar' ); ?></p>
							</div>
							<div class="advk-field">
								<label class="advk-label" for="advk_sponsor_url"><?php esc_html_e( 'Website', 'adventura-interactive-advent-calendar' ); ?></label>
								<input type="url" id="advk_sponsor_url" name="advk_sponsor_url" value="<?php echo esc_attr( $sponsor_url ); ?>" placeholder="https://…" />
								<p class="description"><?php esc_html_e( 'Optional. Ein Klick auf das Logo öffnet diese Seite.', 'adventura-interactive-advent-calendar' ); ?></p>
							</div>
							<?php $has_after = has_action( 'advk_door_after_door_image' ); ?>
							<?php if ( $has_after ) : ?>
								<?php // Pro "after opening" graphic active: Logo on its own line, then the two door graphics side by side. ?>
								<?php self::media_field( __( 'Logo', 'adventura-interactive-advent-calendar' ), 'advk_logo_id', 'advk_logo_id', $logo_id, __( 'PNG oder SVG, transparenter Hintergrund.', 'adventura-interactive-advent-calendar' ) ); ?>
								<div class="advk-grid2 advk-mediagrid">
									<?php self::media_field( __( 'Eigene Türchen-Grafik', 'adventura-interactive-advent-calendar' ), 'advk_door_image_id', 'advk_door_image_id', $door_img_id, __( 'Ersetzt Kachel, Kreis oder Geschenk. Am besten quadratisch.', 'adventura-interactive-advent-calendar' ) ); ?>
									<?php do_action( 'advk_door_after_door_image', $hook_post, $door_img_id ); ?>
								</div>
							<?php else : ?>
								<div class="advk-grid2 advk-mediagrid">
									<?php self::media_field( __( 'Logo', 'adventura-interactive-advent-calendar' ), 'advk_logo_id', 'advk_logo_id', $logo_id, __( 'PNG oder SVG, transparenter Hintergrund.', 'adventura-interactive-advent-calendar' ) ); ?>
									<?php self::media_field( __( 'Eigene Türchen-Grafik', 'adventura-interactive-advent-calendar' ), 'advk_door_image_id', 'advk_door_image_id', $door_img_id, __( 'Ersetzt Kachel, Kreis oder Geschenk. Am besten quadratisch.', 'adventura-interactive-advent-calendar' ) ); ?>
								</div>
							<?php endif; ?>
						</section>
						<?php else : ?>
							<input type="hidden" name="advk_sponsor_url" value="<?php echo esc_attr( $sponsor_url ); ?>" />
							<input type="hidden" name="advk_logo_id" value="<?php echo esc_attr( $logo_id ); ?>" />
							<section class="advk-panel" id="sponsor">
								<h2><?php esc_html_e( 'Text', 'adventura-interactive-advent-calendar' ); ?></h2>
								<div class="advk-field">
									<label class="advk-label" for="advk_sponsor_text"><?php esc_html_e( 'Text (wird im Türchen angezeigt)', 'adventura-interactive-advent-calendar' ); ?></label>
									<?php self::rt_toolbar(); ?>
									<textarea id="advk_sponsor_text" name="advk_sponsor_text" class="advk-rt-area"><?php echo esc_textarea( $sponsor_text ); ?></textarea>
								</div>
								<?php if ( has_action( 'advk_door_after_door_image' ) ) : ?>
									<div class="advk-grid2 advk-mediagrid">
										<?php self::media_field( __( 'Eigene Türchen-Grafik', 'adventura-interactive-advent-calendar' ), 'advk_door_image_id', 'advk_door_image_id', $door_img_id, __( 'Ersetzt Kachel, Kreis oder Geschenk. Am besten quadratisch.', 'adventura-interactive-advent-calendar' ) ); ?>
										<?php do_action( 'advk_door_after_door_image', $hook_post, $door_img_id ); ?>
									</div>
								<?php else : ?>
									<?php self::media_field( __( 'Eigene Türchen-Grafik', 'adventura-interactive-advent-calendar' ), 'advk_door_image_id', 'advk_door_image_id', $door_img_id, __( 'Ersetzt Kachel, Kreis oder Geschenk. Am besten quadratisch.', 'adventura-interactive-advent-calendar' ) ); ?>
								<?php endif; ?>
							</section>
						<?php endif; ?>

						<!-- Preise -->
						<?php if ( $show_prizes ) : ?>
						<section class="advk-panel" id="preise">
							<h2><?php esc_html_e( 'Preise', 'adventura-interactive-advent-calendar' ); ?></h2>
							<p class="description" style="margin-top:-6px;"><?php esc_html_e( 'Ein oder mehrere Preise. Bei der Auslosung werden sie auf die Gewinner verteilt.', 'adventura-interactive-advent-calendar' ); ?></p>
							<div id="advk-prizes" class="advk-prizes">
								<?php foreach ( $prizes_raw as $pi => $p ) : ?>
									<?php echo ADVK_Doors_CPT::prize_row_html( $pi, $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- prize_row_html() escapes every field. ?>
								<?php endforeach; ?>
							</div>
							<button type="button" class="button advk-add-btn" id="advk-add-prize"><?php esc_html_e( '+ Preis hinzufügen', 'adventura-interactive-advent-calendar' ); ?></button>
							<script type="text/html" id="advk-prize-tpl"><?php echo ADVK_Doors_CPT::prize_row_html( '__i__', array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in prize_row_html(). ?></script>
						</section>
						<?php endif; ?>

						<!-- Quizfragen -->
						<section class="advk-panel" id="quiz">
							<h2><?php esc_html_e( 'Quizfragen', 'adventura-interactive-advent-calendar' ); ?></h2>
							<p class="description" style="margin-top:-6px;"><?php esc_html_e( 'Die markierte richtige Antwort sehen Teilnehmer nicht — sie dient nur der Auswertung.', 'adventura-interactive-advent-calendar' ); ?></p>
							<div id="advk-quiz" class="advk-quiz">
								<?php foreach ( $quiz as $qi => $q ) : ?>
									<?php echo self::quiz_row( $qi, $q ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- quiz_row() escapes every field. ?>
								<?php endforeach; ?>
							</div>
							<button type="button" class="button advk-add-btn" id="advk-add-question"><?php esc_html_e( '+ Frage hinzufügen', 'adventura-interactive-advent-calendar' ); ?></button>
							<script type="text/html" id="advk-quiz-tpl"><?php echo self::quiz_row( '__q__', array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in quiz_row(). ?></script>
						</section>

						<!-- Spenden -->
						<?php $donate_on = ( '' !== trim( $donate_url ) || '' !== trim( $donate_text ) ); ?>
						<section class="advk-panel" id="spenden">
							<div class="advk-panel-head">
								<h2><?php esc_html_e( 'Spenden-Button', 'adventura-interactive-advent-calendar' ); ?></h2>
								<label class="advk-toggle">
									<input type="checkbox" id="advk-donate-toggle" <?php checked( $donate_on ); ?> />
									<span class="advk-toggle-track"><span class="advk-toggle-knob"></span></span>
								</label>
							</div>
							<p class="description" style="margin-top:-6px;"><?php esc_html_e( 'Spenden erfasst du manuell unter Teilnahmen (Zusatzlos / Direktgewinn).', 'adventura-interactive-advent-calendar' ); ?></p>
							<div class="advk-donate-fields" id="advk-donate-fields"<?php echo $donate_on ? '' : ' style="display:none"'; ?>>
								<div class="advk-field">
									<label class="advk-label" for="advk_donate_url"><?php esc_html_e( 'Spenden-Link (PayPal)', 'adventura-interactive-advent-calendar' ); ?></label>
									<input type="url" id="advk_donate_url" name="advk_donate_url" value="<?php echo esc_attr( $donate_url ); ?>" placeholder="https://www.paypal.com/donate/…"<?php echo $donate_on ? '' : ' disabled'; ?> />
								</div>
								<div class="advk-field">
									<label class="advk-label" for="advk_donate_text"><?php esc_html_e( 'Text am Button', 'adventura-interactive-advent-calendar' ); ?></label>
									<?php self::rt_toolbar(); ?>
									<textarea id="advk_donate_text" name="advk_donate_text" class="advk-rt-area" placeholder="<?php esc_attr_e( 'z. B. Spende für die Kinderkrebsstiftung – jede Spende = ein Zusatzlos, ab 50 € ein Überraschungspaket.', 'adventura-interactive-advent-calendar' ); ?>"<?php echo $donate_on ? '' : ' disabled'; ?>><?php echo esc_textarea( $donate_text ); ?></textarea>
								</div>
							</div>
						</section>

						<!-- Social -->
						<?php if ( $show_sponsor && $social_enabled ) : ?>
						<section class="advk-panel" id="social">
							<h2><?php esc_html_e( 'Social Media', 'adventura-interactive-advent-calendar' ); ?></h2>
							<p class="description" style="margin-top:-6px;"><?php esc_html_e( 'Kanal anhaken und Profil-Link eintragen.', 'adventura-interactive-advent-calendar' ); ?></p>
							<div class="advk-social-list">
								<?php foreach ( $social_labels as $key => $label ) : ?>
									<div class="advk-social-row">
										<label class="advk-social-check">
											<input type="checkbox" name="advk_social[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $social, true ) ); ?> />
											<?php echo esc_html( $label ); ?>
										</label>
										<input type="url" class="advk-social-url" name="advk_social_url[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( isset( $social_urls[ $key ] ) ? $social_urls[ $key ] : '' ); ?>" placeholder="<?php echo esc_attr( $social_ph[ $key ] ); ?>" />
									</div>
								<?php endforeach; ?>
							</div>
						</section>
						<?php endif; ?>

						<?php
						/** Pro extension point (e.g. the calendar selector). */
						do_action( 'advk_door_meta_box_after', $hook_post );
						?>
					</div><!-- .advk-editor-main -->

					<aside class="advk-editor-side">
						<div class="advk-panel advk-pub">
							<div class="advk-panel-head">
								<h2><?php esc_html_e( 'Veröffentlichung', 'adventura-interactive-advent-calendar' ); ?></h2>
								<?php list( $sl, $sc ) = $status_labels[ $status ]; ?>
								<span class="advk-pill <?php echo esc_attr( $sc ); ?>"><?php echo esc_html( $sl ); ?></span>
							</div>
							<div class="advk-pub-rows">
								<div><span><?php esc_html_e( 'Sichtbarkeit', 'adventura-interactive-advent-calendar' ); ?></span><b><?php esc_html_e( 'Öffentlich', 'adventura-interactive-advent-calendar' ); ?></b></div>
								<div><span><?php esc_html_e( 'Öffnet', 'adventura-interactive-advent-calendar' ); ?></span><b><?php echo esc_html( $opens_at ); ?></b></div>
								<div><span><?php esc_html_e( 'Zuletzt gespeichert', 'adventura-interactive-advent-calendar' ); ?></span><b><?php echo esc_html( $modified ); ?></b></div>
							</div>
							<button type="submit" class="button button-primary advk-save-btn"><?php echo $is_new ? esc_html__( 'Türchen anlegen', 'adventura-interactive-advent-calendar' ) : esc_html__( 'Speichern', 'adventura-interactive-advent-calendar' ); ?></button>
							<?php if ( $post ) : ?>
								<a class="advk-trash" href="<?php echo esc_url( get_delete_post_link( $id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Dieses Türchen in den Papierkorb verschieben?', 'adventura-interactive-advent-calendar' ) ); ?>');"><?php esc_html_e( 'In den Papierkorb', 'adventura-interactive-advent-calendar' ); ?></a>
							<?php endif; ?>
						</div>

						<div class="advk-panel advk-sections">
							<span class="advk-sections-title"><?php esc_html_e( 'Abschnitte', 'adventura-interactive-advent-calendar' ); ?></span>
							<a href="#grunddaten"><?php esc_html_e( 'Grunddaten', 'adventura-interactive-advent-calendar' ); ?></a>
							<?php if ( $show_sponsor ) : ?><a href="#sponsor"><?php esc_html_e( 'Sponsor', 'adventura-interactive-advent-calendar' ); ?></a><?php endif; ?>
							<?php if ( $show_prizes ) : ?><a href="#preise"><?php esc_html_e( 'Preise', 'adventura-interactive-advent-calendar' ); ?> <span class="advk-sec-n"><?php echo (int) $n_prizes; ?></span></a><?php endif; ?>
							<a href="#quiz"><?php esc_html_e( 'Quizfragen', 'adventura-interactive-advent-calendar' ); ?> <span class="advk-sec-n"><?php echo (int) $n_quiz; ?></span></a>
							<a href="#spenden"><?php esc_html_e( 'Spenden-Button', 'adventura-interactive-advent-calendar' ); ?> <span class="advk-sec-n advk-sec-muted"><?php echo $donate_url ? esc_html__( 'an', 'adventura-interactive-advent-calendar' ) : esc_html__( 'aus', 'adventura-interactive-advent-calendar' ); ?></span></a>
							<?php if ( $show_sponsor && $social_enabled ) : ?><a href="#social"><?php esc_html_e( 'Social Media', 'adventura-interactive-advent-calendar' ); ?> <span class="advk-sec-n"><?php echo (int) $n_social; ?></span></a><?php endif; ?>
						</div>
					</aside>
				</div>
			</form>
		</div>

		<script>
		( function () {
			// Winner-count stepper.
			document.querySelectorAll( '.advk-stepper' ).forEach( function ( s ) {
				var inp = s.querySelector( 'input' );
				s.querySelector( '.advk-step-dn' ).addEventListener( 'click', function () { inp.value = Math.max( 1, ( parseInt( inp.value, 10 ) || 1 ) - 1 ); } );
				s.querySelector( '.advk-step-up' ).addEventListener( 'click', function () { inp.value = ( parseInt( inp.value, 10 ) || 0 ) + 1; } );
			} );
			// Lightweight rich-text toolbar: wrap the textarea selection in HTML tags.
			function wrap( ta, before, after ) {
				var s = ta.selectionStart, e = ta.selectionEnd, v = ta.value;
				var sel = v.slice( s, e );
				ta.value = v.slice( 0, s ) + before + sel + after + v.slice( e );
				ta.focus();
				ta.selectionStart = s + before.length;
				ta.selectionEnd = e + before.length;
			}
			document.querySelectorAll( '.advk-rt' ).forEach( function ( bar ) {
				var ta = bar.parentNode.querySelector( '.advk-rt-area' );
				if ( ! ta ) { return; }
				bar.addEventListener( 'click', function ( ev ) {
					var b = ev.target.closest( '[data-rt]' );
					if ( ! b ) { return; }
					ev.preventDefault();
					var t = b.getAttribute( 'data-rt' );
					if ( t === 'b' ) { wrap( ta, '<strong>', '</strong>' ); }
					else if ( t === 'i' ) { wrap( ta, '<em>', '</em>' ); }
					else if ( t === 'ul' ) { wrap( ta, '<ul>\n<li>', '</li>\n</ul>' ); }
					else if ( t === 'a' ) {
						var url = window.prompt( 'Link-URL (https://…)', 'https://' );
						if ( url ) { wrap( ta, '<a href="' + url + '">', '</a>' ); }
					}
				} );
			} );

			// Dynamic quiz questions (+ Frage hinzufügen / entfernen).
			var quiz = document.getElementById( 'advk-quiz' );
			function renumberQuestions() {
				if ( ! quiz ) { return; }
				quiz.querySelectorAll( '.advk-q' ).forEach( function ( q, i ) {
					var n = q.querySelector( '.advk-q-n' );
					if ( n ) { n.textContent = i + 1; }
				} );
			}
			var qUid = 0;
			var addQ = document.getElementById( 'advk-add-question' );
			if ( addQ ) {
				addQ.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					var tpl = ( document.getElementById( 'advk-quiz-tpl' ) || {} ).innerHTML || '';
					qUid++;
					var div = document.createElement( 'div' );
					div.innerHTML = tpl.replace( /__q__/g, 'new' + qUid );
					quiz.appendChild( div.firstElementChild );
					renumberQuestions();
				} );
			}
			quiz && quiz.addEventListener( 'click', function ( e ) {
				var b = e.target.closest( '.advk-q-remove' );
				if ( ! b ) { return; }
				e.preventDefault();
				var rows = quiz.querySelectorAll( '.advk-q' );
				if ( rows.length <= 1 ) { return; }
				b.closest( '.advk-q' ).remove();
				renumberQuestions();
			} );
			renumberQuestions();

			// Donation toggle: show/hide + enable/disable the fields.
			var dt = document.getElementById( 'advk-donate-toggle' );
			var df = document.getElementById( 'advk-donate-fields' );
			if ( dt && df ) {
				dt.addEventListener( 'change', function () {
					var on = dt.checked;
					df.style.display = on ? '' : 'none';
					df.querySelectorAll( 'input, textarea' ).forEach( function ( el ) { el.disabled = ! on; } );
				} );
			}
		} )();
		</script>
		<?php
	}

	/**
	 * A media field with a square preview box + controls + hint, matching the
	 * design (preview left, "Bild wählen"/"Entfernen" + hint right).
	 *
	 * @param string $label    Field label.
	 * @param string $name     Input name attribute.
	 * @param string $id       Hidden input id (prev id is $id . '_prev').
	 * @param int    $image_id Current attachment id.
	 * @param string $hint     Description under the controls.
	 */
	public static function media_field( $label, $name, $id, $image_id, $hint = '' ) {
		$prev = $id . '_prev';
		?>
		<div class="advk-field advk-mediafield">
			<label class="advk-label"><?php echo esc_html( $label ); ?></label>
			<div class="advk-media-row">
				<div class="advk-media-box" id="<?php echo esc_attr( $prev ); ?>"><?php if ( $image_id ) { echo wp_get_attachment_image( (int) $image_id, 'medium' ); } ?></div>
				<div class="advk-media-ctrl">
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( (int) $image_id ); ?>" />
					<div class="advk-media-btns">
						<button type="button" class="button advk-media-btn" data-target="<?php echo esc_attr( $id ); ?>" data-prev="<?php echo esc_attr( $prev ); ?>"><?php esc_html_e( 'Bild wählen', 'adventura-interactive-advent-calendar' ); ?></button>
						<button type="button" class="button-link advk-media-clear" data-target="<?php echo esc_attr( $id ); ?>" data-prev="<?php echo esc_attr( $prev ); ?>"><?php esc_html_e( 'Entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
					</div>
					<?php if ( '' !== $hint ) : ?><p class="description"><?php echo esc_html( $hint ); ?></p><?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/** One quiz question block (also used as the JS template with $qi = '__q__'). */
	public static function quiz_row( $qi, $q ) {
		$q       = is_array( $q ) ? $q : array();
		$text    = isset( $q['q'] ) ? (string) $q['q'] : '';
		$options = isset( $q['options'] ) ? array_pad( (array) $q['options'], 4, '' ) : array( '', '', '', '' );
		$correct = isset( $q['correct'] ) ? (int) $q['correct'] : 0;
		$idx     = esc_attr( (string) $qi );
		ob_start();
		?>
		<div class="advk-q">
			<div class="advk-q-head">
				<h4><?php esc_html_e( 'Frage', 'adventura-interactive-advent-calendar' ); ?> <span class="advk-q-n"></span></h4>
				<button type="button" class="button-link advk-q-remove"><?php esc_html_e( 'Frage entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
			</div>
			<div class="advk-field">
				<input type="text" name="advk_quiz[<?php echo $idx; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr'd above. ?>][q]" value="<?php echo esc_attr( $text ); ?>" placeholder="<?php esc_attr_e( 'Fragetext', 'adventura-interactive-advent-calendar' ); ?>" />
			</div>
			<?php foreach ( $options as $oi => $opt ) : ?>
				<div class="advk-opt-row">
					<label class="advk-correct">
						<input type="radio" name="advk_quiz[<?php echo $idx; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>][correct]" value="<?php echo esc_attr( $oi ); ?>" <?php checked( $correct, $oi ); ?> />
						<?php echo esc_html( chr( 65 + $oi ) ); ?>
					</label>
					<?php /* translators: %s: option letter. */ ?>
					<input type="text" name="advk_quiz[<?php echo $idx; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>][options][<?php echo esc_attr( $oi ); ?>]" value="<?php echo esc_attr( $opt ); ?>" placeholder="<?php echo esc_attr( sprintf( __( 'Antwort %s', 'adventura-interactive-advent-calendar' ), chr( 65 + $oi ) ) ); ?>" />
				</div>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Links die richtige Antwort markieren (grün). Leere Antwortfelder werden ausgeblendet.', 'adventura-interactive-advent-calendar' ); ?></p>
		</div>
		<?php
		return ob_get_clean();
	}

	/** Minimal rich-text toolbar (bold / italic / link / list / image). */
	private static function rt_toolbar() {
		?>
		<div class="advk-rt">
			<button type="button" data-rt="b" class="advk-rt-b" title="<?php esc_attr_e( 'Fett', 'adventura-interactive-advent-calendar' ); ?>"><strong>B</strong></button>
			<button type="button" data-rt="i" title="<?php esc_attr_e( 'Kursiv', 'adventura-interactive-advent-calendar' ); ?>"><em>I</em></button>
			<button type="button" data-rt="a" title="<?php esc_attr_e( 'Link', 'adventura-interactive-advent-calendar' ); ?>"><?php esc_html_e( 'Link', 'adventura-interactive-advent-calendar' ); ?></button>
			<button type="button" data-rt="ul" title="<?php esc_attr_e( 'Liste', 'adventura-interactive-advent-calendar' ); ?>"><?php esc_html_e( 'Liste', 'adventura-interactive-advent-calendar' ); ?></button>
			<button type="button" class="button-link advk-insert-img advk-rt-img" title="<?php esc_attr_e( 'Bild', 'adventura-interactive-advent-calendar' ); ?>"><?php esc_html_e( 'Bild', 'adventura-interactive-advent-calendar' ); ?></button>
		</div>
		<?php
	}
}
