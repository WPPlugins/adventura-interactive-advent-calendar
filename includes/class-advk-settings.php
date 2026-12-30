<?php
/**
 * Plugin settings: appearance tweaks (theme/layout/door style/quiz mode),
 * custom colours, header texts, the "today" override, participation rules
 * and e-mail templates.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Settings {

	const OPTION = 'advk_settings';

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_advk_email_preview', array( $this, 'ajax_email_preview' ) );
	}

	/**
	 * Render a live e-mail preview from the (possibly unsaved) form values, so
	 * admins can check the design. Outputs a full HTML document for an iframe.
	 */
	public function ajax_email_preview() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		check_ajax_referer( 'advk_email_preview', 'nonce' );

		$opts = self::get_options();
		// Overlay the live form values that affect the design.
		$opts['email_logo_id']     = isset( $_POST['email_logo_id'] ) ? (int) $_POST['email_logo_id'] : 0;
		$opts['email_footer_text'] = isset( $_POST['email_footer_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['email_footer_text'] ) ) : '';
		$opts['theme']             = isset( $_POST['theme'] ) ? sanitize_text_field( wp_unslash( $_POST['theme'] ) ) : $opts['theme'];
		$hex                       = isset( $_POST['custom_accent'] ) ? sanitize_hex_color( wp_unslash( $_POST['custom_accent'] ) ) : '';
		if ( $hex ) {
			$opts['custom_accent'] = $hex;
		}

		$which   = isset( $_POST['which'] ) ? sanitize_key( wp_unslash( $_POST['which'] ) ) : 'confirm';
		$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
		$body    = isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '';

		$sitename = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$replace  = array(
			'{first}'    => 'Maria',
			'{last}'     => 'Muster',
			'{day}'      => 6,
			'{prize}'    => __( 'Wellness-Wochenende für 2', 'adventura-interactive-advent-calendar' ),
			'{losnr}'    => 'ADV-06-4821',
			'{sitename}' => $sitename,
		);
		$subject = strtr( $subject, $replace );
		$body    = strtr( $body, $replace );

		$footer_html = '';
		if ( 'reminder' === $which ) {
			$footer_html = '<a href="#" style="color:#a89f96;">' . esc_html__( 'Keine Erinnerungen mehr erhalten', 'adventura-interactive-advent-calendar' ) . '</a>';
		}

		$inner = ADVK_Emails::html_wrap( $subject, $body, $opts, $footer_html );

		header( 'Content-Type: text/html; charset=utf-8' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html_wrap() escapes its inputs; this is a full document for an iframe.
		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;">' . $inner . '</body></html>';
		wp_die();
	}

	/**
	 * Defaults — appearance matches the prototype's final defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Appearance.
			'theme'          => 'beere',
			'layout'         => 'grid',
			'door_style'     => 'classic',
			'grid_columns'   => 6,
			'calendar_width' => 'normal',
			'credit_badge'   => 0,
			'winners_full_name' => 0,
			'show_sponsor'   => 1,
			'show_prizes'    => 1,
			'social_enabled' => 1,
			'social_text'    => '',
			'social_skip_note' => '',
			'share_enabled'  => 1,
			'share_image_id' => 0,
			'share_image_url' => '',
			'quiz_mode'      => 'guided',
			// Effects.
			'celebrate_sound'  => 0,
			'celebrate_melody' => 'chime',
			// Custom colours (used when theme = custom).
			'custom_accent'  => '#b4452e',
			'custom_accent2' => '#2f6b4f',
			'custom_bg'      => '#f4ede3',
			'custom_ink'     => '#2a211c',
			// Calendar type: count, reveal logic and terminology (so the plugin
			// works beyond December — e.g. an Easter calendar with 10 "nests").
			'door_count'     => 24,
			'reveal_mode'    => 'advent', // advent = December date; startdate = 1/day from start_date.
			'start_date'     => '',
			'item_singular'  => 'Türchen',
			'item_plural'    => 'Türchen',
			'period_label'   => 'Dezember',
			'particles'      => 'none', // none | snow
			// Texts / flow.
			'today_override' => 12,
			'year'           => (int) wp_date( 'Y' ),
			'eyebrow'        => 'Adventura',
			'title_line1'    => '24 Türchen.',
			'title_line2'    => '24 Gewinne.',
			'subtitle'       => 'Jeden Tag ein neues Türchen mit einem Gewinn unserer Partner. Beantworte die Fragen und sichere dir die Teilnahme.',
			// Participation rules.
			'prevent_duplicates' => 1,
			// Consent links (privacy URL defaults to the site's WP privacy page).
			'privacy_url'        => get_privacy_policy_url(),
			'terms_url'          => '',
			// Spam / cheat protection.
			'spam_protection' => 1,
			'spam_min_seconds' => 3,
			'spam_rate_limit'  => 15,
			// Cloudflare Turnstile (optional, privacy-friendly captcha).
			'turnstile_enabled'    => 0,
			'turnstile_site_key'   => '',
			'turnstile_secret_key' => '',
			// E-mail.
			'email_logo_id'    => 0,
			'email_footer_text' => '',
			'email_enabled'  => 1,
			'email_from_name'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'email_from_email' => get_option( 'admin_email' ),
			'email_subject'  => 'Deine Teilnahme am Adventskalender (Türchen {day})',
			'email_body'     => "Hallo {first},\n\nvielen Dank für deine Teilnahme an Türchen {day} unseres Adventskalenders.\nDein Gewinn-Los: {prize}\n\nDeine Los-Nummer lautet: {losnr}\n\nWir drücken die Daumen!\n\nViele Grüße\n{sitename}",
			'admin_notify'   => 0,
			'admin_email'    => get_option( 'admin_email' ),
			// Newsletter.
			'newsletter_enabled'     => 0,
			'newsletter_provider'    => 'none',
			'newsletter_api_key'     => '',
			'newsletter_list_id'     => '',
			'newsletter_double_optin' => 1,
			'newsletter_label'       => 'Ja, ich möchte den Newsletter erhalten.',
			// Reminder.
			'reminder_enabled' => 0,
			'reminder_double_optin' => 1,
			'reminder_label'   => 'Erinnere mich täglich an ein neues Türchen.',
			'reminder_subject' => 'Türchen {day} ist offen! 🎁',
			'reminder_body'    => "Hallo {first},\n\nim Adventskalender von {sitename} ist Türchen {day} jetzt geöffnet.\nHeute wartet: {prize}\n\nViel Glück!\n{sitename}",
			// Referral.
			'referral_enabled' => 0,
			// Winners.
			'winner_correct_only' => 0,
			'winner_email_subject' => 'Glückwunsch! Du hast bei {sitename} gewonnen 🎉',
			'winner_email_body'    => "Hallo {first},\n\nherzlichen Glückwunsch — du hast bei unserem Adventskalender (Türchen {day}) gewonnen!\nDein Gewinn: {prize}\nDeine Los-Nummer: {losnr}\n\nWir melden uns in Kürze mit allen Details zur Übergabe.\n\nViele Grüße\n{sitename}",
			// Donations (manual). A donation grants an extra lot; a donation of at
			// least the threshold grants a guaranteed direct-win prize.
			'donation_direct_min'   => 50,
			'donation_direct_prize' => 'Überraschungspaket',
		);
	}

	/**
	 * Merged plugin options. Global by default; when a calendar slug is given
	 * (or a render context is set via ADVK_Data::set_context_calendar()), add-ons
	 * may override individual fields for that calendar through `advk_options`.
	 *
	 * @param string|null $calendar Calendar slug. null = use the render context
	 *                              (falls back to '' = default calendar = global).
	 * @return array
	 */
	public static function get_options( $calendar = null ) {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$opts = wp_parse_args( $saved, self::defaults() );

		if ( null === $calendar && class_exists( 'ADVK_Data' ) ) {
			$calendar = ADVK_Data::context_calendar();
		}
		$calendar = (string) $calendar;
		if ( '' === $calendar ) {
			// Default calendar = plain global options (no filter overhead, exact
			// backward compatibility for every existing call site).
			return $opts;
		}

		/**
		 * Per-calendar settings overrides (Adventura Pro). A calendar inherits the
		 * global options; the add-on merges only the fields that deviate. The
		 * default calendar ('') never reaches this filter.
		 *
		 * @param array  $opts     Global (merged) options.
		 * @param string $calendar Calendar slug.
		 */
		$merged = apply_filters( 'advk_options', $opts, $calendar );
		return is_array( $merged ) ? $merged : $opts;
	}

	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'advk-settings' ) ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		// Init the colour pickers and notify the live preview on every change.
		wp_add_inline_script(
			'wp-color-picker',
			'jQuery(function($){var fire=function(){document.dispatchEvent(new Event("advk:preview"));};$(".advk-color").wpColorPicker({change:function(){setTimeout(fire,30);},clear:fire});});'
		);
		wp_enqueue_style( 'advk-admin', ADVK_URL . 'assets/css/admin.css', array(), ADVK_VERSION );

		// Media picker for the share image (reuses the door editor's media JS).
		wp_enqueue_media();
		wp_enqueue_script( 'advk-admin-door', ADVK_URL . 'assets/js/admin-door.js', array( 'jquery' ), ADVK_VERSION, true );

		// Live preview.
		wp_enqueue_script( 'advk-admin-preview', ADVK_URL . 'assets/js/admin-preview.js', array( 'jquery', 'wp-color-picker' ), ADVK_VERSION, true );
		wp_localize_script( 'advk-admin-preview', 'ADVK_PREVIEW', array( 'option' => self::OPTION ) );

		// E-mail preview.
		wp_enqueue_script( 'advk-email-preview', ADVK_URL . 'assets/js/admin-email-preview.js', array(), ADVK_VERSION, true );
		wp_localize_script(
			'advk-email-preview',
			'ADVK_MAIL',
			array(
				'option'  => self::OPTION,
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'advk_email_preview' ),
			)
		);
	}

	public function add_menu() {
		add_submenu_page(
			'advk-dashboard',
			__( 'Einstellungen', 'adventura-interactive-advent-calendar' ),
			__( 'Einstellungen', 'adventura-interactive-advent-calendar' ),
			'manage_options',
			'advk-settings',
			array( $this, 'render_page' )
		);
	}

	public function register_settings() {
		register_setting( 'advk_settings_group', self::OPTION, array( $this, 'sanitize' ) );
	}

	public function sanitize( $input ) {
		$d   = self::defaults();
		$out = self::get_options();
		$input = is_array( $input ) ? $input : array();

		$themes            = array( 'beere', 'tanne', 'amber', 'winter', 'halloween', 'ostern', 'custom' );
		$out['theme']      = in_array( $input['theme'] ?? '', $themes, true ) ? $input['theme'] : $d['theme'];

		$count               = (int) ( $input['door_count'] ?? $d['door_count'] );
		$out['door_count']   = max( 1, min( 31, $count ) );

		$reveal_modes        = array( 'advent', 'startdate' );
		$out['reveal_mode']  = in_array( $input['reveal_mode'] ?? '', $reveal_modes, true ) ? $input['reveal_mode'] : $d['reveal_mode'];

		$start = sanitize_text_field( $input['start_date'] ?? '' );
		$out['start_date']   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ? $start : '';

		$out['item_singular'] = sanitize_text_field( $input['item_singular'] ?? $d['item_singular'] );
		if ( '' === $out['item_singular'] ) { $out['item_singular'] = $d['item_singular']; }
		$out['item_plural']   = sanitize_text_field( $input['item_plural'] ?? $d['item_plural'] );
		if ( '' === $out['item_plural'] ) { $out['item_plural'] = $d['item_plural']; }
		$out['period_label']  = sanitize_text_field( $input['period_label'] ?? $d['period_label'] );

		$particles           = array( 'none', 'snow' );
		$out['particles']    = in_array( $input['particles'] ?? '', $particles, true ) ? $input['particles'] : $d['particles'];

		$layouts           = array( 'grid', 'scene' );
		$out['layout']     = in_array( $input['layout'] ?? '', $layouts, true ) ? $input['layout'] : $d['layout'];

		$styles            = array( 'classic', 'ornament', 'gift', 'egg', 'pumpkin', 'star', 'heart' );
		$out['door_style'] = in_array( $input['door_style'] ?? '', $styles, true ) ? $input['door_style'] : $d['door_style'];

		$cols                = (int) ( $input['grid_columns'] ?? $d['grid_columns'] );
		$out['grid_columns'] = in_array( $cols, array( 3, 4, 5, 6, 8 ), true ) ? $cols : $d['grid_columns'];

		$widths                = array( 'compact', 'normal', 'wide', 'full' );
		$out['calendar_width'] = in_array( $input['calendar_width'] ?? '', $widths, true ) ? $input['calendar_width'] : $d['calendar_width'];

		$out['credit_badge'] = empty( $input['credit_badge'] ) ? 0 : 1;
		$out['winners_full_name'] = empty( $input['winners_full_name'] ) ? 0 : 1;
		$out['show_sponsor'] = empty( $input['show_sponsor'] ) ? 0 : 1;
		$out['show_prizes']  = empty( $input['show_prizes'] ) ? 0 : 1;
		$out['social_enabled']   = empty( $input['social_enabled'] ) ? 0 : 1;
		$out['social_text']      = sanitize_textarea_field( $input['social_text'] ?? '' );
		$out['social_skip_note'] = sanitize_text_field( $input['social_skip_note'] ?? '' );
		$out['share_enabled'] = empty( $input['share_enabled'] ) ? 0 : 1;
		$out['share_image_id'] = isset( $input['share_image_id'] ) ? (int) $input['share_image_id'] : 0;
		$out['share_image_url'] = isset( $input['share_image_url'] ) ? esc_url_raw( trim( (string) $input['share_image_url'] ) ) : '';

		$modes             = array( 'guided', 'single' );
		$out['quiz_mode']  = in_array( $input['quiz_mode'] ?? '', $modes, true ) ? $input['quiz_mode'] : $d['quiz_mode'];

		$out['celebrate_sound'] = empty( $input['celebrate_sound'] ) ? 0 : 1;

		$melodies                = array( 'chime', 'fanfare', 'bells', 'twinkle', 'arcade' );
		$out['celebrate_melody'] = in_array( $input['celebrate_melody'] ?? '', $melodies, true ) ? $input['celebrate_melody'] : $d['celebrate_melody'];

		foreach ( array( 'custom_accent', 'custom_accent2', 'custom_bg', 'custom_ink' ) as $ck ) {
			$hex = sanitize_hex_color( $input[ $ck ] ?? '' );
			$out[ $ck ] = $hex ? $hex : $d[ $ck ];
		}

		$override              = (int) ( $input['today_override'] ?? 0 );
		$out['today_override'] = ( $override >= 0 && $override <= $out['door_count'] ) ? $override : 0;

		$out['year']        = (int) ( $input['year'] ?? $d['year'] );
		$out['eyebrow']     = sanitize_text_field( $input['eyebrow'] ?? $d['eyebrow'] );
		$out['title_line1'] = sanitize_text_field( $input['title_line1'] ?? $d['title_line1'] );
		$out['title_line2'] = sanitize_text_field( $input['title_line2'] ?? $d['title_line2'] );
		$out['subtitle']    = sanitize_textarea_field( $input['subtitle'] ?? $d['subtitle'] );

		$out['prevent_duplicates']  = empty( $input['prevent_duplicates'] ) ? 0 : 1;
		$out['privacy_url'] = isset( $input['privacy_url'] ) ? esc_url_raw( trim( (string) $input['privacy_url'] ) ) : '';
		$out['terms_url']   = isset( $input['terms_url'] ) ? esc_url_raw( trim( (string) $input['terms_url'] ) ) : '';

		$out['spam_protection']  = empty( $input['spam_protection'] ) ? 0 : 1;
		$min_seconds             = (int) ( $input['spam_min_seconds'] ?? $d['spam_min_seconds'] );
		$out['spam_min_seconds'] = max( 0, min( 60, $min_seconds ) );
		$rate                    = (int) ( $input['spam_rate_limit'] ?? $d['spam_rate_limit'] );
		$out['spam_rate_limit']  = max( 0, min( 1000, $rate ) );

		$out['turnstile_enabled']    = empty( $input['turnstile_enabled'] ) ? 0 : 1;
		$out['turnstile_site_key']   = sanitize_text_field( $input['turnstile_site_key'] ?? '' );
		$out['turnstile_secret_key'] = sanitize_text_field( $input['turnstile_secret_key'] ?? '' );

		$out['email_logo_id']     = isset( $input['email_logo_id'] ) ? (int) $input['email_logo_id'] : 0;
		$out['email_footer_text'] = sanitize_textarea_field( $input['email_footer_text'] ?? '' );
		$out['email_enabled']    = empty( $input['email_enabled'] ) ? 0 : 1;
		$out['email_from_name']  = sanitize_text_field( $input['email_from_name'] ?? $d['email_from_name'] );
		if ( '' === $out['email_from_name'] ) {
			$out['email_from_name'] = $d['email_from_name'];
		}
		$from_email              = sanitize_email( $input['email_from_email'] ?? '' );
		$out['email_from_email'] = is_email( $from_email ) ? $from_email : $d['email_from_email'];
		$out['email_subject'] = sanitize_text_field( $input['email_subject'] ?? $d['email_subject'] );
		$out['email_body']    = sanitize_textarea_field( $input['email_body'] ?? $d['email_body'] );
		$out['admin_notify']  = empty( $input['admin_notify'] ) ? 0 : 1;
		$admin_email          = sanitize_email( $input['admin_email'] ?? '' );
		$out['admin_email']   = is_email( $admin_email ) ? $admin_email : $d['admin_email'];

		// Newsletter.
		$out['newsletter_enabled'] = empty( $input['newsletter_enabled'] ) ? 0 : 1;
		$providers                 = array( 'none', 'mailchimp', 'brevo', 'cleverreach' );
		$out['newsletter_provider'] = in_array( $input['newsletter_provider'] ?? '', $providers, true ) ? $input['newsletter_provider'] : 'none';
		$out['newsletter_api_key']  = sanitize_text_field( $input['newsletter_api_key'] ?? '' );
		$out['newsletter_list_id']  = sanitize_text_field( $input['newsletter_list_id'] ?? '' );
		$out['newsletter_double_optin'] = empty( $input['newsletter_double_optin'] ) ? 0 : 1;
		$out['newsletter_label']    = sanitize_text_field( $input['newsletter_label'] ?? $d['newsletter_label'] );

		// Reminder.
		$out['reminder_enabled'] = empty( $input['reminder_enabled'] ) ? 0 : 1;
		$out['reminder_double_optin'] = empty( $input['reminder_double_optin'] ) ? 0 : 1;
		$out['reminder_label']   = sanitize_text_field( $input['reminder_label'] ?? $d['reminder_label'] );
		$out['reminder_subject'] = sanitize_text_field( $input['reminder_subject'] ?? $d['reminder_subject'] );
		$out['reminder_body']    = sanitize_textarea_field( $input['reminder_body'] ?? $d['reminder_body'] );

		// Referral.
		$out['referral_enabled'] = empty( $input['referral_enabled'] ) ? 0 : 1;

		$out['winner_correct_only'] = empty( $input['winner_correct_only'] ) ? 0 : 1;
		$out['winner_email_subject'] = sanitize_text_field( $input['winner_email_subject'] ?? $d['winner_email_subject'] );
		$out['winner_email_body']    = sanitize_textarea_field( $input['winner_email_body'] ?? $d['winner_email_body'] );

		$dmin = (int) ( $input['donation_direct_min'] ?? $d['donation_direct_min'] );
		$out['donation_direct_min']   = max( 0, min( 100000, $dmin ) );
		$out['donation_direct_prize'] = sanitize_text_field( $input['donation_direct_prize'] ?? $d['donation_direct_prize'] );

		return $out;
	}

	private function name( $key ) {
		// Returns the raw field name; callers must escape for output (esc_attr).
		return self::OPTION . '[' . $key . ']';
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o = self::get_options();

		$theme_opts  = array( 'beere' => 'Beere', 'tanne' => 'Tanne', 'amber' => 'Amber', 'winter' => 'Winter', 'halloween' => 'Halloween', 'ostern' => 'Ostern', 'custom' => 'Eigene Farben' );
		$layout_opts = array( 'grid' => 'Raster', 'scene' => 'Versetzt (Szene)' );
		$door_opts   = array( 'classic' => 'Kachel', 'ornament' => 'Kreis', 'gift' => 'Geschenk', 'egg' => 'Ei', 'pumpkin' => 'Kürbis', 'star' => 'Stern', 'heart' => 'Herz' );
		$cols_opts   = array( 3 => '3 pro Reihe', 4 => '4 pro Reihe', 5 => '5 pro Reihe', 6 => '6 pro Reihe', 8 => '8 pro Reihe' );
		$width_opts  = array( 'compact' => 'Kompakt', 'normal' => 'Normal', 'wide' => 'Breit', 'full' => 'Volle Breite' );
		$quiz_opts   = array( 'guided' => 'Geführt (eine Frage pro Schritt)', 'single' => 'Eine Seite (alle Fragen)' );
		?>
		<div class="wrap advk-wrap advk-wrap--wide advk-settings">
			<div class="advk-ph">
				<div>
					<div class="advk-ph-eyebrow"><?php esc_html_e( 'Alle Optionen, nach Themen sortiert', 'adventura-interactive-advent-calendar' ); ?></div>
					<h1><?php esc_html_e( 'Einstellungen', 'adventura-interactive-advent-calendar' ); ?></h1>
				</div>
			</div>
			<form method="post" action="options.php" class="advk-settings-form">
				<?php settings_fields( 'advk_settings_group' ); ?>
				<div class="advk-set-layout">
					<?php $this->render_settings_nav(); ?>
					<div class="advk-set-body">

				<div class="advk-card advk-set-section" id="advk-sec-look" data-sec="look">
					<h2><?php esc_html_e( 'Darstellung', 'adventura-interactive-advent-calendar' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="advk_theme"><?php esc_html_e( 'Farb-Theme', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<select id="advk_theme" name="<?php echo esc_attr( $this->name( 'theme' ) ); ?>">
									<?php foreach ( $theme_opts as $k => $label ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $o['theme'], $k ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( '„Eigene Farben“ aktiviert die Farbwähler unten.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_layout"><?php esc_html_e( 'Kalender-Layout', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<select id="advk_layout" name="<?php echo esc_attr( $this->name( 'layout' ) ); ?>">
									<?php foreach ( $layout_opts as $k => $label ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $o['layout'], $k ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_door_style"><?php esc_html_e( 'Türchen-Stil', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<select id="advk_door_style" name="<?php echo esc_attr( $this->name( 'door_style' ) ); ?>">
									<?php foreach ( $door_opts as $k => $label ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $o['door_style'], $k ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_grid_columns"><?php esc_html_e( 'Türchen pro Reihe', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<select id="advk_grid_columns" name="<?php echo esc_attr( $this->name( 'grid_columns' ) ); ?>">
									<?php foreach ( $cols_opts as $k => $label ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( (int) $o['grid_columns'], $k ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Auf Mobilgeräten werden es automatisch weniger, damit die Türchen nicht zu klein werden.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_calendar_width"><?php esc_html_e( 'Kalenderbreite', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<select id="advk_calendar_width" name="<?php echo esc_attr( $this->name( 'calendar_width' ) ); ?>">
									<?php foreach ( $width_opts as $k => $label ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $o['calendar_width'], $k ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Wie breit der Kalender auf der Seite maximal dargestellt wird.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Plugin-Badge', 'adventura-interactive-advent-calendar' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'credit_badge' ) ); ?>" value="1" <?php checked( $o['credit_badge'], 1 ); ?> /> <?php esc_html_e( 'Kleinen Hinweis „Adventura Plugin by DIMENDIA“ unter dem Kalender anzeigen (verlinkt auf dimendia.de)', 'adventura-interactive-advent-calendar' ); ?></label>
								<p class="description"><?php esc_html_e( 'Optional. Standardmäßig aus, aber super hilfreich für den Entwickler dieses kostenlosen Plugins.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Türchen-Inhalt', 'adventura-interactive-advent-calendar' ); ?></th>
							<td>
								<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="<?php echo esc_attr( $this->name( 'show_sponsor' ) ); ?>" value="1" <?php checked( $o['show_sponsor'], 1 ); ?> /> <?php esc_html_e( 'Sponsoren anzeigen (Logo, „Präsentiert von …“ und Sponsor-Name)', 'adventura-interactive-advent-calendar' ); ?></label>
								<label style="display:block;"><input type="checkbox" name="<?php echo esc_attr( $this->name( 'show_prizes' ) ); ?>" value="1" <?php checked( $o['show_prizes'], 1 ); ?> /> <?php esc_html_e( 'Preise/Gewinne anzeigen (Gewinn-Schritt und „Heute zu gewinnen“)', 'adventura-interactive-advent-calendar' ); ?></label>
								<p class="description"><?php esc_html_e( 'Beides aus = reiner „Türchen + Text“-Modus: Das Türchen öffnet und zeigt nur den Text (ohne Sponsor-Branding und ohne Gewinn). Der Text kommt weiterhin aus dem Feld „Text über den Sponsor“ im Türchen.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Folge-Schritt (Social Media)', 'adventura-interactive-advent-calendar' ); ?></th>
							<td>
								<label style="display:block;margin-bottom:10px;"><input type="checkbox" name="<?php echo esc_attr( $this->name( 'social_enabled' ) ); ?>" value="1" <?php checked( $o['social_enabled'], 1 ); ?> /> <?php esc_html_e( 'Folge-Schritt anzeigen (Besucher können den Social-Media-Kanälen des Sponsors folgen)', 'adventura-interactive-advent-calendar' ); ?></label>
								<p style="margin:0 0 4px;"><label for="advk_social_text"><strong><?php esc_html_e( 'Einleitungstext', 'adventura-interactive-advent-calendar' ); ?></strong></label></p>
								<textarea id="advk_social_text" class="large-text" rows="2" name="<?php echo esc_attr( $this->name( 'social_text' ) ); ?>" placeholder="<?php echo esc_attr__( 'Bleib auf dem Laufenden — das Folgen ist freiwillig und keine Voraussetzung für die Teilnahme, aber erhöht die Gewinnchancen.', 'adventura-interactive-advent-calendar' ); ?>"><?php echo esc_textarea( $o['social_text'] ); ?></textarea>
								<p style="margin:10px 0 4px;"><label for="advk_social_skip"><strong><?php esc_html_e( 'Hinweis darunter', 'adventura-interactive-advent-calendar' ); ?></strong></label></p>
								<input type="text" id="advk_social_skip" class="large-text" name="<?php echo esc_attr( $this->name( 'social_skip_note' ) ); ?>" placeholder="<?php echo esc_attr__( 'Dieser Schritt ist optional, erhöht aber die Gewinnchancen.', 'adventura-interactive-advent-calendar' ); ?>" value="<?php echo esc_attr( $o['social_skip_note'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Leer lassen = Standardtext. Die Kanäle und Profil-Links legst du pro Türchen im Türchen-Editor fest.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Gewinner-Namen', 'adventura-interactive-advent-calendar' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'winners_full_name' ) ); ?>" value="1" <?php checked( $o['winners_full_name'], 1 ); ?> /> <?php esc_html_e( 'In der öffentlichen Gewinnerliste ([advk_winners]) den vollständigen Namen anzeigen', 'adventura-interactive-advent-calendar' ); ?></label>
								<p class="description"><?php esc_html_e( 'Standardmäßig aus: es wird nur „Vorname + erster Buchstabe des Nachnamens“ angezeigt (datensparsam, DSGVO-freundlich). Vollständige Namen nur mit Einwilligung der Teilnehmer veröffentlichen.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Teilen-Buttons', 'adventura-interactive-advent-calendar' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'share_enabled' ) ); ?>" value="1" <?php checked( $o['share_enabled'], 1 ); ?> /> <?php esc_html_e( 'Teilen-Buttons (WhatsApp, Facebook, X, E-Mail) unter dem Kalender anzeigen', 'adventura-interactive-advent-calendar' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Teilen-Bild (Social/OG)', 'adventura-interactive-advent-calendar' ); ?></th>
							<td class="advk-media-prev">
								<input type="hidden" id="advk_share_image_id" name="<?php echo esc_attr( $this->name( 'share_image_id' ) ); ?>" value="<?php echo esc_attr( $o['share_image_id'] ); ?>" />
								<div id="advk_share_image_prev"><?php if ( (int) $o['share_image_id'] ) { echo wp_get_attachment_image( (int) $o['share_image_id'], 'medium' ); } ?></div>
								<button type="button" class="button advk-media-btn" data-target="advk_share_image_id" data-prev="advk_share_image_prev"><?php esc_html_e( 'Bild wählen', 'adventura-interactive-advent-calendar' ); ?></button>
								<button type="button" class="button-link advk-media-clear" data-target="advk_share_image_id" data-prev="advk_share_image_prev"><?php esc_html_e( 'Entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
								<p class="description"><?php esc_html_e( 'Bild für die Vorschau beim Teilen (Facebook/WhatsApp/X). Leer = Website-Icon. Empfohlen: 1200×630 px.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_quiz_mode"><?php esc_html_e( 'Quiz-Modus', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<select id="advk_quiz_mode" name="<?php echo esc_attr( $this->name( 'quiz_mode' ) ); ?>">
									<?php foreach ( $quiz_opts as $k => $label ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $o['quiz_mode'], $k ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Effekte', 'adventura-interactive-advent-calendar' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'celebrate_sound' ) ); ?>" value="1" <?php checked( $o['celebrate_sound'], 1 ); ?> /> <?php esc_html_e( 'Sound beim Abschließen eines Türchens abspielen', 'adventura-interactive-advent-calendar' ); ?></label>
								<p class="description"><?php esc_html_e( 'Konfetti wird immer angezeigt (außer bei reduzierter Bewegung). Der Sound ist optional.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_celebrate_melody"><?php esc_html_e( 'Melodie', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<?php
								$melody_opts = array(
									'chime'   => __( 'Glöckchen (sanft)', 'adventura-interactive-advent-calendar' ),
									'fanfare' => __( 'Fanfare', 'adventura-interactive-advent-calendar' ),
									'bells'   => __( 'Glockenspiel', 'adventura-interactive-advent-calendar' ),
									'twinkle' => __( 'Sternenfunkeln', 'adventura-interactive-advent-calendar' ),
									'arcade'  => __( 'Arcade-Erfolg', 'adventura-interactive-advent-calendar' ),
								);
								?>
								<select id="advk_celebrate_melody" name="<?php echo esc_attr( $this->name( 'celebrate_melody' ) ); ?>">
									<?php foreach ( $melody_opts as $k => $label ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $o['celebrate_melody'], $k ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
								<button type="button" class="button" id="advk-melody-preview" style="margin-left:8px;">
									<span class="dashicons dashicons-controls-play" style="vertical-align:text-bottom;"></span>
									<?php esc_html_e( 'Vorhören', 'adventura-interactive-advent-calendar' ); ?>
								</button>
								<p class="description"><?php esc_html_e( 'Klicke „Vorhören“, um die gewählte Melodie direkt im Adminbereich zu testen.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-colors" data-sec="colors">
					<h2><?php esc_html_e( 'Eigene Farben', 'adventura-interactive-advent-calendar' ); ?></h2>
					<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Wirksam, wenn oben das Theme „Eigene Farben“ gewählt ist.', 'adventura-interactive-advent-calendar' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Akzentfarbe (Primär)', 'adventura-interactive-advent-calendar' ); ?></th>
							<td><input type="text" class="advk-color" name="<?php echo esc_attr( $this->name( 'custom_accent' ) ); ?>" value="<?php echo esc_attr( $o['custom_accent'] ); ?>" data-default-color="<?php echo esc_attr( self::defaults()['custom_accent'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Akzentfarbe (Sekundär)', 'adventura-interactive-advent-calendar' ); ?></th>
							<td><input type="text" class="advk-color" name="<?php echo esc_attr( $this->name( 'custom_accent2' ) ); ?>" value="<?php echo esc_attr( $o['custom_accent2'] ); ?>" data-default-color="<?php echo esc_attr( self::defaults()['custom_accent2'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Hintergrund', 'adventura-interactive-advent-calendar' ); ?></th>
							<td><input type="text" class="advk-color" name="<?php echo esc_attr( $this->name( 'custom_bg' ) ); ?>" value="<?php echo esc_attr( $o['custom_bg'] ); ?>" data-default-color="<?php echo esc_attr( self::defaults()['custom_bg'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Textfarbe', 'adventura-interactive-advent-calendar' ); ?></th>
							<td><input type="text" class="advk-color" name="<?php echo esc_attr( $this->name( 'custom_ink' ) ); ?>" value="<?php echo esc_attr( $o['custom_ink'] ); ?>" data-default-color="<?php echo esc_attr( self::defaults()['custom_ink'] ); ?>" /></td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-type" data-sec="type">
					<h2><?php esc_html_e( 'Kalender-Typ', 'adventura-interactive-advent-calendar' ); ?></h2>
					<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Für andere Anlässe (z. B. Ostern): Anzahl, Bezeichnung und Freischaltung anpassen.', 'adventura-interactive-advent-calendar' ); ?></p>
					<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="advk_door_count"><?php esc_html_e( 'Anzahl Felder', 'adventura-interactive-advent-calendar' ); ?></label></th>
						<td>
							<input type="number" min="1" max="31" id="advk_door_count" name="<?php echo esc_attr( $this->name( 'door_count' ) ); ?>" value="<?php echo esc_attr( $o['door_count'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Wie viele Felder der Kalender hat (1–31). Standard: 24.', 'adventura-interactive-advent-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="advk_reveal_mode"><?php esc_html_e( 'Freischalt-Modus', 'adventura-interactive-advent-calendar' ); ?></label></th>
						<td>
							<select id="advk_reveal_mode" name="<?php echo esc_attr( $this->name( 'reveal_mode' ) ); ?>">
								<option value="advent" <?php selected( $o['reveal_mode'], 'advent' ); ?>><?php esc_html_e( 'Adventskalender (Dezember-Datum)', 'adventura-interactive-advent-calendar' ); ?></option>
								<option value="startdate" <?php selected( $o['reveal_mode'], 'startdate' ); ?>><?php esc_html_e( 'Freies Startdatum (1 Feld/Tag)', 'adventura-interactive-advent-calendar' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( '„Freies Startdatum“ = saubere Einzel-Saison: Vor dem Startdatum sind alle Felder gesperrt (kein Vorab-Einblick), ab dem Startdatum täglich ein Feld, nach dem letzten Feld bleiben alle sichtbar – ohne weitere Teilnahme. Für die nächste Saison einfach ein neues Startdatum eintragen. „Adventskalender“ läuft automatisch jeden Dezember.', 'adventura-interactive-advent-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="advk_start_date"><?php esc_html_e( 'Startdatum', 'adventura-interactive-advent-calendar' ); ?></label></th>
						<td>
							<input type="date" id="advk_start_date" name="<?php echo esc_attr( $this->name( 'start_date' ) ); ?>" value="<?php echo esc_attr( $o['start_date'] ); ?>" />
							<?php if ( 'startdate' === $o['reveal_mode'] && '' === $o['start_date'] ) : ?>
								<p class="description" style="color:#b7313a;font-weight:600;"><?php esc_html_e( '⚠ Modus „Freies Startdatum“ ist aktiv, aber kein Startdatum gesetzt – aktuell sind alle Felder gesperrt. Bitte ein Startdatum eintragen.', 'adventura-interactive-advent-calendar' ); ?></p>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Nur für „Freies Startdatum“ – und dann Pflicht: Am Startdatum ist Feld 1 spielbar. Ohne Startdatum bleibt in diesem Modus alles gesperrt.', 'adventura-interactive-advent-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="advk_item_singular"><?php esc_html_e( 'Bezeichnung (Einzahl)', 'adventura-interactive-advent-calendar' ); ?></label></th>
						<td><input type="text" class="regular-text" id="advk_item_singular" name="<?php echo esc_attr( $this->name( 'item_singular' ) ); ?>" value="<?php echo esc_attr( $o['item_singular'] ); ?>" placeholder="Türchen" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="advk_item_plural"><?php esc_html_e( 'Bezeichnung (Mehrzahl)', 'adventura-interactive-advent-calendar' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="advk_item_plural" name="<?php echo esc_attr( $this->name( 'item_plural' ) ); ?>" value="<?php echo esc_attr( $o['item_plural'] ); ?>" placeholder="Türchen" />
							<p class="description"><?php esc_html_e( 'Wort für ein Feld, z. B. „Türchen“, „Osternest“, „Feld“. Ersetzt „Türchen“ im Frontend.', 'adventura-interactive-advent-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="advk_period_label"><?php esc_html_e( 'Zeitraum-Label', 'adventura-interactive-advent-calendar' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="advk_period_label" name="<?php echo esc_attr( $this->name( 'period_label' ) ); ?>" value="<?php echo esc_attr( $o['period_label'] ); ?>" placeholder="Dezember" />
							<p class="description"><?php esc_html_e( 'Wird im geöffneten Feld neben der Zahl gezeigt (Standard „Dezember“).', 'adventura-interactive-advent-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="advk_particles"><?php esc_html_e( 'Partikel-Effekt', 'adventura-interactive-advent-calendar' ); ?></label></th>
						<td>
							<select id="advk_particles" name="<?php echo esc_attr( $this->name( 'particles' ) ); ?>">
								<option value="none" <?php selected( $o['particles'], 'none' ); ?>><?php esc_html_e( 'Keiner', 'adventura-interactive-advent-calendar' ); ?></option>
								<option value="snow" <?php selected( $o['particles'], 'snow' ); ?>><?php esc_html_e( 'Schnee', 'adventura-interactive-advent-calendar' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Sanfter Schneefall über dem Kalender (respektiert „Bewegung reduzieren“).', 'adventura-interactive-advent-calendar' ); ?></p>
						</td>
					</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-texts" data-sec="texts">
					<h2><?php esc_html_e( 'Texte & Ablauf', 'adventura-interactive-advent-calendar' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="advk_year"><?php esc_html_e( 'Jahr', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="number" id="advk_year" name="<?php echo esc_attr( $this->name( 'year' ) ); ?>" value="<?php echo esc_attr( $o['year'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_eyebrow"><?php esc_html_e( 'Mini-Überschrift (über dem Titel)', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<input type="text" class="regular-text" id="advk_eyebrow" name="<?php echo esc_attr( $this->name( 'eyebrow' ) ); ?>" value="<?php echo esc_attr( $o['eyebrow'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Die kleine Zeile über den großen Überschriften (Standard: „Adventura“). Das Jahr wird automatisch dahinter angezeigt.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_title1"><?php esc_html_e( 'Überschrift Zeile 1', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="text" class="regular-text" id="advk_title1" name="<?php echo esc_attr( $this->name( 'title_line1' ) ); ?>" value="<?php echo esc_attr( $o['title_line1'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_title2"><?php esc_html_e( 'Überschrift Zeile 2 (Akzentfarbe)', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="text" class="regular-text" id="advk_title2" name="<?php echo esc_attr( $this->name( 'title_line2' ) ); ?>" value="<?php echo esc_attr( $o['title_line2'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_subtitle"><?php esc_html_e( 'Untertitel', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><textarea class="large-text" rows="3" id="advk_subtitle" name="<?php echo esc_attr( $this->name( 'subtitle' ) ); ?>"><?php echo esc_textarea( $o['subtitle'] ); ?></textarea></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_today"><?php esc_html_e( 'Heutiges Türchen erzwingen', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<input type="number" min="0" max="24" id="advk_today" name="<?php echo esc_attr( $this->name( 'today_override' ) ); ?>" value="<?php echo esc_attr( $o['today_override'] ); ?>" />
								<p class="description"><?php esc_html_e( '0 = automatisch nach Datum (im Dezember). 1–24 = festes Türchen, z. B. für Vorschau/Test.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-part" data-sec="part">
					<h2><?php esc_html_e( 'Teilnahme', 'adventura-interactive-advent-calendar' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Doppel-Teilnahme', 'adventura-interactive-advent-calendar' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'prevent_duplicates' ) ); ?>" value="1" <?php checked( $o['prevent_duplicates'], 1 ); ?> /> <?php esc_html_e( 'Pro E-Mail nur eine Teilnahme je Türchen erlauben', 'adventura-interactive-advent-calendar' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_privacy_url"><?php esc_html_e( 'Datenschutz-Link', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<input type="url" class="regular-text" id="advk_privacy_url" name="<?php echo esc_attr( $this->name( 'privacy_url' ) ); ?>" value="<?php echo esc_attr( $o['privacy_url'] ); ?>" placeholder="https://…" />
								<p class="description"><?php esc_html_e( 'Ziel der „Datenschutzerklärung“ im Einwilligungstext. Standard: in WordPress hinterlegte Datenschutzseite. Leer = kein Link.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_terms_url"><?php esc_html_e( 'Teilnahmebedingungen-Link', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<input type="url" class="regular-text" id="advk_terms_url" name="<?php echo esc_attr( $this->name( 'terms_url' ) ); ?>" value="<?php echo esc_attr( $o['terms_url'] ); ?>" placeholder="https://…" />
								<p class="description"><?php esc_html_e( 'Ziel der „Teilnahmebedingungen“ im Einwilligungstext. Leer = kein Link.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-spam" data-sec="spam">
					<h2><?php esc_html_e( 'Spam- & Cheat-Schutz', 'adventura-interactive-advent-calendar' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Schutz aktiv', 'adventura-interactive-advent-calendar' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'spam_protection' ) ); ?>" value="1" <?php checked( $o['spam_protection'], 1 ); ?> /> <?php esc_html_e( 'Honeypot-Feld und Zeit-Falle gegen Bots aktivieren', 'adventura-interactive-advent-calendar' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_spam_min"><?php esc_html_e( 'Mindest-Ausfüllzeit', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<input type="number" min="0" max="60" id="advk_spam_min" name="<?php echo esc_attr( $this->name( 'spam_min_seconds' ) ); ?>" value="<?php echo esc_attr( $o['spam_min_seconds'] ); ?>" /> <?php esc_html_e( 'Sekunden', 'adventura-interactive-advent-calendar' ); ?>
								<p class="description"><?php esc_html_e( 'Absenden schneller als diese Zeit wird als Bot abgewiesen. 0 = aus.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_spam_rate"><?php esc_html_e( 'Rate-Limit pro IP', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<input type="number" min="0" max="1000" id="advk_spam_rate" name="<?php echo esc_attr( $this->name( 'spam_rate_limit' ) ); ?>" value="<?php echo esc_attr( $o['spam_rate_limit'] ); ?>" /> <?php esc_html_e( 'Teilnahmen pro Stunde', 'adventura-interactive-advent-calendar' ); ?>
								<p class="description"><?php esc_html_e( 'Maximale Teilnahmen je IP-Adresse und Stunde. 0 = unbegrenzt.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-turnstile" data-sec="turnstile">
					<h2><?php esc_html_e( 'Cloudflare Turnstile', 'adventura-interactive-advent-calendar' ); ?></h2>
					<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Datenschutzfreundliche Bot-Prüfung (kein Google). Zusätzlich zu Honeypot/Zeitfalle. Keys kostenlos im Cloudflare-Dashboard unter „Turnstile“ erstellen.', 'adventura-interactive-advent-calendar' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Turnstile aktiv', 'adventura-interactive-advent-calendar' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'turnstile_enabled' ) ); ?>" value="1" <?php checked( $o['turnstile_enabled'], 1 ); ?> /> <?php esc_html_e( 'Turnstile-Widget im Teilnahmeformular anzeigen und Absendungen serverseitig prüfen', 'adventura-interactive-advent-calendar' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_turnstile_site_key"><?php esc_html_e( 'Site Key', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="text" class="regular-text" id="advk_turnstile_site_key" name="<?php echo esc_attr( $this->name( 'turnstile_site_key' ) ); ?>" value="<?php echo esc_attr( $o['turnstile_site_key'] ); ?>" autocomplete="off" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_turnstile_secret_key"><?php esc_html_e( 'Secret Key', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<input type="password" class="regular-text" id="advk_turnstile_secret_key" name="<?php echo esc_attr( $this->name( 'turnstile_secret_key' ) ); ?>" value="<?php echo esc_attr( $o['turnstile_secret_key'] ); ?>" autocomplete="off" />
								<p class="description"><?php esc_html_e( 'Der Secret Key bleibt auf dem Server und wird nur zur Prüfung an Cloudflare gesendet.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-maildesign" data-sec="maildesign">
					<h2><?php esc_html_e( 'E-Mail-Design', 'adventura-interactive-advent-calendar' ); ?></h2>
					<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Logo und Fußzeile für alle versendeten E-Mails (Bestätigung, Erinnerung, Gewinner).', 'adventura-interactive-advent-calendar' ); ?></p>
					<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'E-Mail-Logo', 'adventura-interactive-advent-calendar' ); ?></th>
						<td class="advk-media-prev">
							<input type="hidden" id="advk_email_logo_id" name="<?php echo esc_attr( $this->name( 'email_logo_id' ) ); ?>" value="<?php echo esc_attr( $o['email_logo_id'] ); ?>" />
							<div id="advk_email_logo_prev"><?php if ( (int) $o['email_logo_id'] ) { echo wp_get_attachment_image( (int) $o['email_logo_id'], 'medium' ); } ?></div>
							<button type="button" class="button advk-media-btn" data-target="advk_email_logo_id" data-prev="advk_email_logo_prev"><?php esc_html_e( 'Bild wählen', 'adventura-interactive-advent-calendar' ); ?></button>
							<button type="button" class="button-link advk-media-clear" data-target="advk_email_logo_id" data-prev="advk_email_logo_prev"><?php esc_html_e( 'Entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
							<p class="description"><?php esc_html_e( 'Oben in der Mail. Leer = Website-Name als Text. Empfohlen: Höhe ca. 100–110 px.', 'adventura-interactive-advent-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="advk_email_footer_text"><?php esc_html_e( 'Fußzeilen-Text', 'adventura-interactive-advent-calendar' ); ?></label></th>
						<td>
							<textarea id="advk_email_footer_text" name="<?php echo esc_attr( $this->name( 'email_footer_text' ) ); ?>" rows="4" class="large-text"><?php echo esc_textarea( $o['email_footer_text'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Z. B. Firmenname, Anschrift, Impressum-Hinweis. Erscheint unten in jeder E-Mail. Der Abmeldelink wird bei Erinnerungs-Mails automatisch ergänzt.', 'adventura-interactive-advent-calendar' ); ?></p>
						</td>
					</tr>
					</table>
					<p style="margin:6px 0 10px;">
						<label for="advk-mail-which" style="font-weight:600;"><?php esc_html_e( 'Vorschau', 'adventura-interactive-advent-calendar' ); ?>:</label> 
						<select id="advk-mail-which">
							<option value="confirm"><?php esc_html_e( 'Bestätigung', 'adventura-interactive-advent-calendar' ); ?></option>
							<option value="reminder"><?php esc_html_e( 'Erinnerung', 'adventura-interactive-advent-calendar' ); ?></option>
							<option value="winner"><?php esc_html_e( 'Gewinner', 'adventura-interactive-advent-calendar' ); ?></option>
						</select> 
						<button type="button" class="button" id="advk-mail-preview-btn"><?php esc_html_e( 'Vorschau anzeigen', 'adventura-interactive-advent-calendar' ); ?></button>
					</p>
					<iframe id="advk-mail-preview" title="<?php echo esc_attr__( 'E-Mail-Vorschau', 'adventura-interactive-advent-calendar' ); ?>" style="display:none;width:100%;max-width:640px;height:560px;border:1px solid #dcd6cc;border-radius:8px;background:#fff;"></iframe>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-confirm" data-sec="confirm">
					<h2><?php esc_html_e( 'E-Mail-Bestätigung', 'adventura-interactive-advent-calendar' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Bestätigung senden', 'adventura-interactive-advent-calendar' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'email_enabled' ) ); ?>" value="1" <?php checked( $o['email_enabled'], 1 ); ?> /> <?php esc_html_e( 'Teilnehmer nach Absenden per E-Mail bestätigen', 'adventura-interactive-advent-calendar' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_email_from_name"><?php esc_html_e( 'Absendername', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<input type="text" class="regular-text" id="advk_email_from_name" name="<?php echo esc_attr( $this->name( 'email_from_name' ) ); ?>" value="<?php echo esc_attr( $o['email_from_name'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Erscheint als Absender der Plugin-E-Mails (statt „WordPress“).', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_email_from_email"><?php esc_html_e( 'Absender-E-Mail', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<input type="email" class="regular-text" id="advk_email_from_email" name="<?php echo esc_attr( $this->name( 'email_from_email' ) ); ?>" value="<?php echo esc_attr( $o['email_from_email'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Am besten eine Adresse deiner Domain, damit Mails nicht im Spam landen.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_email_subject"><?php esc_html_e( 'Betreff', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="text" class="large-text" id="advk_email_subject" name="<?php echo esc_attr( $this->name( 'email_subject' ) ); ?>" value="<?php echo esc_attr( $o['email_subject'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_email_body"><?php esc_html_e( 'Text', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<textarea class="large-text" rows="9" id="advk_email_body" name="<?php echo esc_attr( $this->name( 'email_body' ) ); ?>"><?php echo esc_textarea( $o['email_body'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Platzhalter: {first} {last} {email} {day} {prize} {losnr} {sitename}', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Admin-Benachrichtigung', 'adventura-interactive-advent-calendar' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'admin_notify' ) ); ?>" value="1" <?php checked( $o['admin_notify'], 1 ); ?> /> <?php esc_html_e( 'Bei jeder Teilnahme eine Mail an die Admin-Adresse senden', 'adventura-interactive-advent-calendar' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_admin_email"><?php esc_html_e( 'Admin-Adresse', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="email" class="regular-text" id="advk_admin_email" name="<?php echo esc_attr( $this->name( 'admin_email' ) ); ?>" value="<?php echo esc_attr( $o['admin_email'] ); ?>" /></td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-news" data-sec="news">
					<h2><?php esc_html_e( 'Newsletter-Anbindung', 'adventura-interactive-advent-calendar' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Aktiv', 'adventura-interactive-advent-calendar' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'newsletter_enabled' ) ); ?>" value="1" <?php checked( $o['newsletter_enabled'], 1 ); ?> /> <?php esc_html_e( 'Opt-in im Teilnahmeformular anzeigen und Adressen an den Anbieter übergeben', 'adventura-interactive-advent-calendar' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_nl_provider"><?php esc_html_e( 'Anbieter', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<select id="advk_nl_provider" name="<?php echo esc_attr( $this->name( 'newsletter_provider' ) ); ?>">
									<?php
									$nl_providers = array(
										'none'        => __( '— keiner —', 'adventura-interactive-advent-calendar' ),
										'mailchimp'   => 'Mailchimp',
										'brevo'       => 'Brevo (Sendinblue)',
										'cleverreach' => 'CleverReach',
									);
									foreach ( $nl_providers as $k => $label ) :
										?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $o['newsletter_provider'], $k ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_nl_key"><?php esc_html_e( 'API-Schlüssel / Token', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="text" class="large-text" id="advk_nl_key" name="<?php echo esc_attr( $this->name( 'newsletter_api_key' ) ); ?>" value="<?php echo esc_attr( $o['newsletter_api_key'] ); ?>" autocomplete="off" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_nl_list"><?php esc_html_e( 'Listen-ID / Gruppen-ID', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="text" class="regular-text" id="advk_nl_list" name="<?php echo esc_attr( $this->name( 'newsletter_list_id' ) ); ?>" value="<?php echo esc_attr( $o['newsletter_list_id'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Double-Opt-in', 'adventura-interactive-advent-calendar' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'newsletter_double_optin' ) ); ?>" value="1" <?php checked( $o['newsletter_double_optin'], 1 ); ?> /> <?php esc_html_e( 'Bestätigungsmail durch den Anbieter senden lassen (empfohlen)', 'adventura-interactive-advent-calendar' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_nl_label"><?php esc_html_e( 'Text der Checkbox', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="text" class="large-text" id="advk_nl_label" name="<?php echo esc_attr( $this->name( 'newsletter_label' ) ); ?>" value="<?php echo esc_attr( $o['newsletter_label'] ); ?>" /></td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-remind" data-sec="remind">
					<h2><?php esc_html_e( 'Erinnerungs-E-Mail', 'adventura-interactive-advent-calendar' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Aktiv', 'adventura-interactive-advent-calendar' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'reminder_enabled' ) ); ?>" value="1" <?php checked( $o['reminder_enabled'], 1 ); ?> /> <?php esc_html_e( 'Opt-in anzeigen und täglich (per WP-Cron) an ein neues Türchen erinnern', 'adventura-interactive-advent-calendar' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Double-Opt-in', 'adventura-interactive-advent-calendar' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'reminder_double_optin' ) ); ?>" value="1" <?php checked( $o['reminder_double_optin'], 1 ); ?> /> <?php esc_html_e( 'Erst nach Klick auf einen Bestätigungslink in einer E-Mail Erinnerungen senden', 'adventura-interactive-advent-calendar' ); ?></label>
								<p class="description"><?php esc_html_e( 'Dringend empfohlen (DSGVO/UWG): ohne Bestätigung werden keine Erinnerungen versendet, und die Einwilligung ist nachweisbar. Nur deaktivieren, wenn du die Einwilligung anderweitig rechtssicher einholst.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_rem_label"><?php esc_html_e( 'Text der Checkbox', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="text" class="large-text" id="advk_rem_label" name="<?php echo esc_attr( $this->name( 'reminder_label' ) ); ?>" value="<?php echo esc_attr( $o['reminder_label'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_rem_subject"><?php esc_html_e( 'Betreff', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="text" class="large-text" id="advk_rem_subject" name="<?php echo esc_attr( $this->name( 'reminder_subject' ) ); ?>" value="<?php echo esc_attr( $o['reminder_subject'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_rem_body"><?php esc_html_e( 'Text', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<textarea class="large-text" rows="7" id="advk_rem_body" name="<?php echo esc_attr( $this->name( 'reminder_body' ) ); ?>"><?php echo esc_textarea( $o['reminder_body'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Platzhalter: {first} {day} {prize} {sitename}. Ein Abmelde-Link wird automatisch angehängt.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-ref" data-sec="ref">
					<h2><?php esc_html_e( 'Einladen & Empfehlen', 'adventura-interactive-advent-calendar' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Referral aktiv', 'adventura-interactive-advent-calendar' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'referral_enabled' ) ); ?>" value="1" <?php checked( $o['referral_enabled'], 1 ); ?> /> <?php esc_html_e( 'Teilnehmern nach dem Mitmachen einen persönlichen Einladungslink anzeigen', 'adventura-interactive-advent-calendar' ); ?></label>
								<p class="description"><?php esc_html_e( 'Eingeladene Freunde zählen als Empfehlungen und erscheinen in der Auswertung.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-donate" data-sec="donate">
					<h2><?php esc_html_e( 'Spenden / Extra-Chancen', 'adventura-interactive-advent-calendar' ); ?></h2>
					<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Den Spenden-Link je Türchen legst du beim Türchen-Bearbeiten fest. Spenden werden manuell erfasst: unter „Teilnahmen“ trägst du je Teilnehmer den Betrag ein. Jede Spende ergibt ein Zusatzlos (doppelte Chance); ab dem Direktgewinn-Betrag gibt es einen garantierten Gewinn.', 'adventura-interactive-advent-calendar' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="advk_donation_direct_min"><?php esc_html_e( 'Direktgewinn ab (€)', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<input type="number" min="0" max="100000" id="advk_donation_direct_min" name="<?php echo esc_attr( $this->name( 'donation_direct_min' ) ); ?>" value="<?php echo esc_attr( $o['donation_direct_min'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Ab diesem Spendenbetrag erhält der Teilnehmer garantiert den Direktgewinn.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_donation_direct_prize"><?php esc_html_e( 'Direktgewinn-Bezeichnung', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<input type="text" class="regular-text" id="advk_donation_direct_prize" name="<?php echo esc_attr( $this->name( 'donation_direct_prize' ) ); ?>" value="<?php echo esc_attr( $o['donation_direct_prize'] ); ?>" />
							</td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-drawset" data-sec="drawset">
					<h2><?php esc_html_e( 'Auslosung', 'adventura-interactive-advent-calendar' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Standard-Pool', 'adventura-interactive-advent-calendar' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $this->name( 'winner_correct_only' ) ); ?>" value="1" <?php checked( $o['winner_correct_only'], 1 ); ?> /> <?php esc_html_e( 'Standardmäßig nur aus Teilnehmern mit allen richtigen Antworten ziehen', 'adventura-interactive-advent-calendar' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_winner_email_subject"><?php esc_html_e( 'Gewinner-Mail: Betreff', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td><input type="text" class="large-text" id="advk_winner_email_subject" name="<?php echo esc_attr( $this->name( 'winner_email_subject' ) ); ?>" value="<?php echo esc_attr( $o['winner_email_subject'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="advk_winner_email_body"><?php esc_html_e( 'Gewinner-Mail: Text', 'adventura-interactive-advent-calendar' ); ?></label></th>
							<td>
								<textarea id="advk_winner_email_body" name="<?php echo esc_attr( $this->name( 'winner_email_body' ) ); ?>" rows="8" class="large-text"><?php echo esc_textarea( $o['winner_email_body'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Platzhalter: {first}, {last}, {day}, {prize}, {losnr}, {sitename}. Wird als gestaltete HTML-Mail versendet, wenn du in der Auslosung „Gewinner benachrichtigen“ klickst.', 'adventura-interactive-advent-calendar' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="advk-card advk-set-section" id="advk-sec-embed" data-sec="embed">
				<h2><?php esc_html_e( 'Verwendung', 'adventura-interactive-advent-calendar' ); ?></h2>

				<h3 style="margin-top:0;"><?php esc_html_e( 'Kalender einbinden', 'adventura-interactive-advent-calendar' ); ?></h3>
				<p><?php esc_html_e( 'Füge den Kalender mit folgendem Shortcode in eine Seite ein:', 'adventura-interactive-advent-calendar' ); ?></p>
				<p><code>[advk_calendar]</code></p>
				<p><?php esc_html_e( 'Optionale Attribute überschreiben die Einstellungen pro Seite, z. B.:', 'adventura-interactive-advent-calendar' ); ?></p>
				<p><code>[advk_calendar theme="tanne" layout="scene" door_style="ornament" quiz_mode="single"]</code></p>
				<p class="description">
					<?php esc_html_e( 'Attribute:', 'adventura-interactive-advent-calendar' ); ?>
					<code>theme</code> (beere, tanne, amber, winter, halloween, ostern, custom),
					<code>layout</code> (grid, scene), <code>door_style</code> (classic, ornament, gift, egg, pumpkin, star, heart),
					<code>quiz_mode</code> (guided, single).
				</p>
				<p class="description"><?php esc_html_e( 'Alternativ steht der Gutenberg-Block „Adventura" zur Verfügung.', 'adventura-interactive-advent-calendar' ); ?></p>

				<hr style="margin:16px 0;" />

				<h3><?php esc_html_e( 'Gewinner anzeigen', 'adventura-interactive-advent-calendar' ); ?></h3>
				<p><?php esc_html_e( 'Öffentliche, datensparsame Gewinnerliste (Türchen, Vorname + erster Buchstabe des Nachnamens, Preis):', 'adventura-interactive-advent-calendar' ); ?></p>
				<p><code>[advk_winners]</code></p>
				<p><?php esc_html_e( 'Optional nur ein Türchen oder eine begrenzte Anzahl anzeigen:', 'adventura-interactive-advent-calendar' ); ?></p>
				<p><code>[advk_winners day="3" limit="10"]</code></p>
				<p class="description">
					<?php esc_html_e( 'Attribute:', 'adventura-interactive-advent-calendar' ); ?>
					<code>day</code> <?php esc_html_e( '(0 = alle Tage)', 'adventura-interactive-advent-calendar' ); ?>,
					<code>limit</code> <?php esc_html_e( '(0 = ohne Begrenzung)', 'adventura-interactive-advent-calendar' ); ?>.
					<?php esc_html_e( 'Es werden nur ausgeloste bzw. manuell markierte Gewinner angezeigt.', 'adventura-interactive-advent-calendar' ); ?>
				</p>
			</div>
			<div class="advk-card advk-set-section advk-preview-card" id="advk-sec-vorschau" data-sec="vorschau">
					<h2><?php esc_html_e( 'Live-Vorschau', 'adventura-interactive-advent-calendar' ); ?></h2>
					<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Aktualisiert sich sofort bei Änderungen an Theme, Farben, Layout und Texten. Speichern nicht vergessen.', 'adventura-interactive-advent-calendar' ); ?></p>
					<div id="advk-preview" class="advk-preview"></div>
				</div>
							</div><!-- .advk-set-body -->
				</div><!-- .advk-set-layout -->
				<div class="advk-savebar">
					<span class="advk-savebar-msg"><?php esc_html_e( 'Alle Änderungen gespeichert', 'adventura-interactive-advent-calendar' ); ?></span>
					<button type="submit" class="button button-primary advk-savebar-btn"><?php esc_html_e( 'Speichern', 'adventura-interactive-advent-calendar' ); ?></button>
				</div>
			</form>
			<script>
			( function () {
				var sections = document.querySelectorAll( '.advk-set-section' );
				var items = document.querySelectorAll( '.advk-set-navitem' );
				function show( id ) {
					sections.forEach( function ( s ) { s.style.display = ( s.getAttribute( 'data-sec' ) === id ) ? '' : 'none'; } );
					items.forEach( function ( b ) { b.classList.toggle( 'is-active', b.getAttribute( 'data-go' ) === id ); } );
				}
				document.querySelectorAll( '.advk-set-nav' ).forEach( function ( nav ) {
					nav.addEventListener( 'click', function ( e ) { var b = e.target.closest( '.advk-set-navitem' ); if ( ! b ) { return; } show( b.getAttribute( 'data-go' ) ); } );
				} );
				show( 'look' );
				var form = document.querySelector( '.advk-settings-form' );
				var msg = document.querySelector( '.advk-savebar-msg' );
				function dirty() { if ( msg ) { msg.textContent = <?php echo wp_json_encode( __( 'Ungespeicherte Änderungen', 'adventura-interactive-advent-calendar' ) ); ?>; msg.classList.add( 'is-dirty' ); } }
				if ( form ) { form.addEventListener( 'input', dirty ); form.addEventListener( 'change', dirty ); }
			} )();
			</script>
		</div>
		<?php
	}

	/** Grouped section navigation for the redesigned settings page. */
	private function render_settings_nav() {
		$groups = array(
			__( 'Kalender', 'adventura-interactive-advent-calendar' ) => array(
				'look'     => __( 'Darstellung', 'adventura-interactive-advent-calendar' ),
				'colors'   => __( 'Eigene Farben', 'adventura-interactive-advent-calendar' ),
				'type'     => __( 'Kalender-Typ', 'adventura-interactive-advent-calendar' ),
				'texts'    => __( 'Texte & Ablauf', 'adventura-interactive-advent-calendar' ),
				'vorschau' => __( 'Live-Vorschau', 'adventura-interactive-advent-calendar' ),
			),
			__( 'Teilnahme', 'adventura-interactive-advent-calendar' ) => array(
				'part'      => __( 'Teilnahme', 'adventura-interactive-advent-calendar' ),
				'spam'      => __( 'Spam-Schutz', 'adventura-interactive-advent-calendar' ),
				'turnstile' => __( 'Turnstile', 'adventura-interactive-advent-calendar' ),
			),
			__( 'E-Mails', 'adventura-interactive-advent-calendar' ) => array(
				'maildesign' => __( 'E-Mail-Design', 'adventura-interactive-advent-calendar' ),
				'confirm'    => __( 'Bestätigung', 'adventura-interactive-advent-calendar' ),
				'news'       => __( 'Newsletter', 'adventura-interactive-advent-calendar' ),
				'remind'     => __( 'Erinnerung', 'adventura-interactive-advent-calendar' ),
			),
			__( 'Aktionen', 'adventura-interactive-advent-calendar' ) => array(
				'ref'     => __( 'Empfehlungen', 'adventura-interactive-advent-calendar' ),
				'donate'  => __( 'Spenden', 'adventura-interactive-advent-calendar' ),
				'drawset' => __( 'Auslosung', 'adventura-interactive-advent-calendar' ),
			),
			__( 'Einbinden', 'adventura-interactive-advent-calendar' ) => array(
				'embed' => __( 'Shortcodes', 'adventura-interactive-advent-calendar' ),
			),
		);
		echo '<nav class="advk-set-nav">';
		foreach ( $groups as $gtitle => $items ) {
			echo '<div class="advk-set-navgroup">';
			echo '<span class="advk-set-navtitle">' . esc_html( $gtitle ) . '</span>';
			foreach ( $items as $id => $label ) {
				printf( '<button type="button" class="advk-set-navitem" data-go="%s">%s</button>', esc_attr( $id ), esc_html( $label ) );
			}
			echo '</div>';
		}
		echo '</nav>';
	}
}
