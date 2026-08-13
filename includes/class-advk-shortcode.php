<?php
/**
 * [advk_calendar] shortcode: renders the calendar container and enqueues
 * the frontend assets + localized data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Shortcode {

	private $needs_assets = false;

	public function hooks() {
		add_shortcode( 'advk_calendar', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	public function register_assets() {
		// Fonts are bundled locally (no Google CDN request) for DSGVO /
		// WordPress.org compliance.
		wp_register_style( 'advk-fonts', ADVK_URL . 'assets/css/fonts.css', array(), ADVK_VERSION );
		wp_register_style( 'advk-frontend', ADVK_URL . 'assets/css/adventura.css', array( 'advk-fonts' ), ADVK_VERSION );
		wp_register_script( 'advk-frontend', ADVK_URL . 'assets/js/adventura.js', array(), ADVK_VERSION, true );
	}

	/**
	 * Build the inline CSS-variable overrides for the "custom" theme.
	 *
	 * @param array $opts Plugin options.
	 * @return string Inline CSS (without the surrounding selector).
	 */
	private function custom_css_vars( $opts ) {
		$map = array(
			'--bg'       => $opts['custom_bg'],
			'--bg-2'     => $opts['custom_bg'],
			'--ink'      => $opts['custom_ink'],
			'--accent'   => $opts['custom_accent'],
			'--accent-2' => $opts['custom_accent2'],
		);
		$parts = array();
		foreach ( $map as $var => $val ) {
			$hex = sanitize_hex_color( (string) $val );
			if ( $hex ) {
				$parts[] = $var . ':' . $hex;
			}
		}
		return implode( ';', $parts );
	}

	/**
	 * Layout CSS custom properties (columns per row + calendar max-width) that
	 * apply to every theme, not just the custom palette. Rendered inline on the
	 * .advk-app wrapper so the frontend CSS can pick them up.
	 *
	 * @param array $opts Plugin options.
	 * @return string Inline CSS (without the surrounding selector).
	 */
	private function layout_css_vars( $opts ) {
		$cols = (int) ( $opts['grid_columns'] ?? 6 );
		if ( ! in_array( $cols, array( 3, 4, 6, 8 ), true ) ) {
			$cols = 6;
		}
		// Fewer columns on small screens so tiles never get too tiny.
		$cols_m = min( $cols, 4 );

		$widths = array(
			'compact' => '820px',
			'normal'  => '1060px',
			'wide'    => '1320px',
			'full'    => 'none',
		);
		$wkey = isset( $opts['calendar_width'] ) ? (string) $opts['calendar_width'] : 'normal';
		$max  = isset( $widths[ $wkey ] ) ? $widths[ $wkey ] : $widths['normal'];

		return '--advk-cols:' . $cols . ';--advk-cols-m:' . $cols_m . ';--advk-shell-max:' . $max;
	}

	/**
	 * Strip the hidden `correct` index from quiz data before it reaches the
	 * browser — participants never see which answer is right.
	 *
	 * @param array $doors Calendar doors.
	 * @return array
	 */
	private function public_doors( $doors ) {
		$out = array();
		foreach ( $doors as $d ) {
			$quiz = array();
			foreach ( (array) $d['quiz'] as $q ) {
				$quiz[] = array(
					'q'       => $q['q'],
					'options' => array_values( $q['options'] ),
				);
			}
			// Only expose URLs for channels actually offered on this door.
			$offered     = array_values( $d['social'] );
			$social_urls = array();
			$all_urls    = isset( $d['socialUrls'] ) && is_array( $d['socialUrls'] ) ? $d['socialUrls'] : array();
			foreach ( $offered as $skey ) {
				if ( ! empty( $all_urls[ $skey ] ) ) {
					$social_urls[ $skey ] = esc_url_raw( $all_urls[ $skey ] );
				}
			}

			$out[] = array(
				'day'         => (int) $d['day'],
				'sponsor'     => $d['sponsor'],
				'sponsorText' => $d['sponsorText'],
				'prize'       => $d['prize'],
				'prizeText'   => $d['prizeText'],
				'value'       => $d['value'],
				'logo'        => $d['logo'],
				'prizeImage'  => $d['prizeImage'],
				'image'       => isset( $d['image'] ) ? $d['image'] : '',
				'social'      => $offered,
				'socialUrls'  => $social_urls,
				'quiz'        => $quiz,
			);
		}
		return $out;
	}

	public function render( $atts ) {
		$opts = ADVK_Settings::get_options();

		$atts = shortcode_atts(
			array(
				'theme'      => $opts['theme'],
				'layout'     => $opts['layout'],
				'door_style' => $opts['door_style'],
				'quiz_mode'  => $opts['quiz_mode'],
			),
			$atts,
			'advk_calendar'
		);

		// Validate attribute overrides against known values.
		$theme      = in_array( $atts['theme'], array( 'beere', 'tanne', 'amber', 'custom' ), true ) ? $atts['theme'] : $opts['theme'];
		$layout     = in_array( $atts['layout'], array( 'grid', 'scene' ), true ) ? $atts['layout'] : $opts['layout'];
		$door_style = in_array( $atts['door_style'], array( 'classic', 'ornament', 'gift' ), true ) ? $atts['door_style'] : $opts['door_style'];
		$quiz_mode  = in_array( $atts['quiz_mode'], array( 'guided', 'single' ), true ) ? $atts['quiz_mode'] : $opts['quiz_mode'];

		$doors = ADVK_Data::get_calendar();

		$data = array(
			'doors'   => $this->public_doors( $doors ),
			'today'   => ADVK_Data::today_day(),
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'advk_submit' ),
			'settings' => array(
				'layout'    => $layout,
				'doorStyle' => $door_style,
				'quizMode'  => $quiz_mode,
				'year'      => (int) $opts['year'],
				'eyebrow'   => ( isset( $opts['eyebrow'] ) && '' !== trim( (string) $opts['eyebrow'] ) ) ? $opts['eyebrow'] : 'Adventura',
				'title1'    => $opts['title_line1'],
				'title2'    => $opts['title_line2'],
				'subtitle'  => $opts['subtitle'],
				'sound'     => ! empty( $opts['celebrate_sound'] ),
				'melody'    => isset( $opts['celebrate_melody'] ) ? $opts['celebrate_melody'] : 'chime',
				'newsletter' => ! empty( $opts['newsletter_enabled'] ) ? array(
					'label' => $opts['newsletter_label'],
				) : false,
				'reminder'  => ! empty( $opts['reminder_enabled'] ) ? array(
					'label' => $opts['reminder_label'],
				) : false,
				'referral'  => ! empty( $opts['referral_enabled'] ),
				'credit'    => ! empty( $opts['credit_badge'] ),
			),
			'i18n'     => self::ui_strings(),
		);

		wp_enqueue_style( 'advk-frontend' );
		wp_enqueue_script( 'advk-frontend' );
		wp_localize_script( 'advk-frontend', 'ADVK_DATA', $data );

		$vars = $this->layout_css_vars( $opts );
		if ( 'custom' === $theme ) {
			$color_vars = $this->custom_css_vars( $opts );
			if ( '' !== $color_vars ) {
				$vars .= ';' . $color_vars;
			}
		}
		$style_attr = '' !== $vars ? ' style="' . esc_attr( $vars ) . '"' : '';

		$html  = '<div class="advk-app" data-theme="' . esc_attr( $theme ) . '"' . $style_attr . '>';
		$html .= '<div class="backdrop"></div>';
		$html .= '<div class="advk-root"></div>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * All user-facing strings rendered by the frontend JavaScript. Passed to
	 * the script via wp_localize_script so they are translatable (Loco /
	 * .po-.mo) just like the PHP strings. Placeholders use printf-style
	 * tokens (%s, %1$s …) that the JS `fmt()` helper fills in.
	 *
	 * @return array
	 */
	public static function ui_strings() {
		$opts        = ADVK_Settings::get_options();
		$privacy_url = isset( $opts['privacy_url'] ) ? (string) $opts['privacy_url'] : '';
		$terms_url   = isset( $opts['terms_url'] ) ? (string) $opts['terms_url'] : '';

		$terms_open = '' !== $terms_url
			? '<a href="' . esc_url( $terms_url ) . '" target="_blank" rel="noopener nofollow">'
			: '<a href="#" onclick="return false">';
		$privacy_open = '' !== $privacy_url
			? '<a href="' . esc_url( $privacy_url ) . '" target="_blank" rel="noopener nofollow">'
			: '<a href="#" onclick="return false">';

		/* translators: 1: opening <a> tag for terms, 2: closing </a>, 3: opening <a> tag for privacy, 4: closing </a>. */
		$consent_tpl = __( 'Ich akzeptiere die %1$sTeilnahmebedingungen%2$s und die %3$sDatenschutzerklärung%4$s. Meine Daten werden ausschließlich zur Gewinnabwicklung verwendet.', 'adventura-interactive-advent-calendar' );

		return array(
			// Calendar header / progress.
			/* translators: %s: total number of doors (e.g. 24). */
			'playedSuffix'    => __( ' von %s Türchen gespielt', 'adventura-interactive-advent-calendar' ),
			/* translators: %s: number of consecutive days played. */
			'streak'          => __( '🔥 Serie: %s', 'adventura-interactive-advent-calendar' ),
			'allDone'         => __( 'Stark! Du hast alle Türchen gespielt.', 'adventura-interactive-advent-calendar' ),
			'countdownLabel'  => __( 'Nächstes Türchen in ', 'adventura-interactive-advent-calendar' ),
			/* translators: %s: door number (1–24). */
			'doorOpenAria'    => __( 'Türchen %s öffnen', 'adventura-interactive-advent-calendar' ),
			/* translators: %s: door number (1–24). */
			'doorLockedAria'  => __( 'Türchen %s — noch geschlossen', 'adventura-interactive-advent-calendar' ),
			'today'           => __( 'Heute', 'adventura-interactive-advent-calendar' ),
			'december'        => __( 'Dezember', 'adventura-interactive-advent-calendar' ),

			// Validation / errors.
			'errFirst'        => __( 'Bitte Vornamen angeben.', 'adventura-interactive-advent-calendar' ),
			'errLast'         => __( 'Bitte Nachnamen angeben.', 'adventura-interactive-advent-calendar' ),
			'errEmail'        => __( 'Bitte gültige E-Mail angeben.', 'adventura-interactive-advent-calendar' ),
			'errConsent'      => __( 'Bitte Datenschutz bestätigen.', 'adventura-interactive-advent-calendar' ),
			'errGeneric'      => __( 'Es ist ein Fehler aufgetreten. Bitte versuche es erneut.', 'adventura-interactive-advent-calendar' ),
			'errNetwork'      => __( 'Verbindungsfehler. Bitte versuche es erneut.', 'adventura-interactive-advent-calendar' ),

			// Quiz.
			/* translators: 1: current question number, 2: total questions. */
			'qCount'          => __( 'Frage %1$s von %2$s', 'adventura-interactive-advent-calendar' ),
			'quizEyebrow'     => __( 'Mitmachen', 'adventura-interactive-advent-calendar' ),
			'quizTitle'       => __( 'Quizfrage', 'adventura-interactive-advent-calendar' ),
			'quizHint'        => __( 'Wähle deine Antwort und tippe auf „Weiter“.', 'adventura-interactive-advent-calendar' ),
			'quizAllTitle'    => __( 'Beantworte alle Fragen', 'adventura-interactive-advent-calendar' ),
			'quizAllHint'     => __( 'Wähle bei jeder Frage eine Antwort.', 'adventura-interactive-advent-calendar' ),

			// Sponsor.
			'sponsorEyebrow'  => __( 'Heutiger Partner', 'adventura-interactive-advent-calendar' ),
			'sponsorTitle'    => __( 'Präsentiert von …', 'adventura-interactive-advent-calendar' ),
			/* translators: %s: sponsor name. */
			'logoAlt'         => __( 'Logo · %s', 'adventura-interactive-advent-calendar' ),
			'teaserLabel'     => __( 'Heute zu gewinnen', 'adventura-interactive-advent-calendar' ),

			// Prize.
			'prizeEyebrow'    => __( 'Der Gewinn', 'adventura-interactive-advent-calendar' ),
			/* translators: %s: prize name. */
			'prizePhotoAlt'   => __( 'Gewinn-Foto · %s', 'adventura-interactive-advent-calendar' ),
			/* translators: %s: monetary value of the prize. */
			'prizeValue'      => __( 'Warenwert %s', 'adventura-interactive-advent-calendar' ),

			// Social.
			'socialEyebrow'   => __( 'Optionaler Schritt', 'adventura-interactive-advent-calendar' ),
			/* translators: %s: sponsor name. */
			'socialTitle'     => __( 'Folge %s', 'adventura-interactive-advent-calendar' ),
			'socialText'      => __( 'Bleib auf dem Laufenden — das Folgen ist freiwillig und keine Voraussetzung für die Teilnahme.', 'adventura-interactive-advent-calendar' ),
			'socialOpen'      => __( 'Profil öffnen ↗', 'adventura-interactive-advent-calendar' ),
			'socialNow'       => __( 'Du folgst jetzt', 'adventura-interactive-advent-calendar' ),
			'socialFollowing' => __( 'Folge ich ✓', 'adventura-interactive-advent-calendar' ),
			'socialFollow'    => __( 'Folgen', 'adventura-interactive-advent-calendar' ),
			'socialSkipNote'  => __( 'Du kannst diesen Schritt einfach überspringen.', 'adventura-interactive-advent-calendar' ),

			// Form.
			'formEyebrow'     => __( 'Letzter Schritt', 'adventura-interactive-advent-calendar' ),
			'formTitle'       => __( 'Deine Teilnahme', 'adventura-interactive-advent-calendar' ),
			'formText'        => __( 'Damit wir dich im Gewinnfall benachrichtigen können.', 'adventura-interactive-advent-calendar' ),
			'labelFirst'      => __( 'Vorname', 'adventura-interactive-advent-calendar' ),
			'labelLast'       => __( 'Nachname', 'adventura-interactive-advent-calendar' ),
			'labelEmail'      => __( 'E-Mail-Adresse', 'adventura-interactive-advent-calendar' ),
			'phFirst'         => __( 'Maria', 'adventura-interactive-advent-calendar' ),
			'phLast'          => __( 'Muster', 'adventura-interactive-advent-calendar' ),
			'phEmail'         => __( 'maria@beispiel.de', 'adventura-interactive-advent-calendar' ),
			'hpLabel'         => __( 'Bitte dieses Feld leer lassen', 'adventura-interactive-advent-calendar' ),
			'consentHtml'     => sprintf( $consent_tpl, $terms_open, '</a>', $privacy_open, '</a>' ),
			'nlFallback'      => __( 'Newsletter abonnieren.', 'adventura-interactive-advent-calendar' ),
			'remFallback'     => __( 'Erinnere mich an neue Türchen.', 'adventura-interactive-advent-calendar' ),

			// Done / referral.
			'doneTitle'       => __( 'Du bist dabei!', 'adventura-interactive-advent-calendar' ),
			/* translators: 1: door number, 2: prize name (already wrapped in bold). */
			'doneText'        => __( 'Vielen Dank für deine Teilnahme an Türchen %1$s. Wir drücken die Daumen für den %2$s.', 'adventura-interactive-advent-calendar' ),
			'losnrLabel'      => __( 'Deine Los-Nummer', 'adventura-interactive-advent-calendar' ),
			/* translators: %s: e-mail address the confirmation was sent to. */
			'confirmSent'     => __( 'Eine Bestätigung haben wir an %s gesendet.', 'adventura-interactive-advent-calendar' ),
			'yourEmail'       => __( 'deine E-Mail', 'adventura-interactive-advent-calendar' ),
			'copy'            => __( 'Kopieren', 'adventura-interactive-advent-calendar' ),
			'copied'          => __( 'Kopiert ✓', 'adventura-interactive-advent-calendar' ),
			'inviteTitle'     => __( 'Freunde einladen', 'adventura-interactive-advent-calendar' ),
			'inviteText'      => __( 'Teile deinen persönlichen Link — jede Teilnahme über deinen Link zählt als Empfehlung.', 'adventura-interactive-advent-calendar' ),

			// Footer / navigation.
			'toCalendar'      => __( 'Zum Kalender', 'adventura-interactive-advent-calendar' ),
			'back'            => __( 'Zurück', 'adventura-interactive-advent-calendar' ),
			'skip'            => __( 'Überspringen', 'adventura-interactive-advent-calendar' ),
			'sending'         => __( 'Senden …', 'adventura-interactive-advent-calendar' ),
			'participate'     => __( 'Jetzt teilnehmen', 'adventura-interactive-advent-calendar' ),
			'next'            => __( 'Weiter', 'adventura-interactive-advent-calendar' ),
			'close'           => __( 'Schließen', 'adventura-interactive-advent-calendar' ),
		);
	}
}
