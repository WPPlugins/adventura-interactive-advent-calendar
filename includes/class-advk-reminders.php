<?php
/**
 * Daily reminder e-mails. Participants can opt in ("Erinnere mich") when they
 * take part. A once-daily WP-Cron job mails every subscriber that a new door is
 * open. Each mail carries a one-click unsubscribe link (token based).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Reminders {

	const STORE     = 'advk_reminder_subscribers';
	const CRON_HOOK = 'advk_daily_reminder';

	public function hooks() {
		add_action( 'advk_entry_created', array( $this, 'maybe_subscribe' ), 10, 5 );
		add_action( self::CRON_HOOK, array( $this, 'send_due_reminders' ) );
		add_action( 'init', array( $this, 'ensure_schedule' ) );
		add_action( 'init', array( $this, 'handle_unsubscribe' ) );
	}

	/* ---------------- scheduling ---------------- */

	public function ensure_schedule() {
		$opts = ADVK_Settings::get_options();
		if ( empty( $opts['reminder_enabled'] ) ) {
			// Feature off: make sure no orphan event lingers.
			$ts = wp_next_scheduled( self::CRON_HOOK );
			if ( $ts ) {
				wp_unschedule_event( $ts, self::CRON_HOOK );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			// First run tomorrow ~08:00 site time, then daily.
			$first = strtotime( 'tomorrow 08:00', current_time( 'timestamp' ) );
			wp_schedule_event( $first, 'daily', self::CRON_HOOK );
		}
	}

	public static function clear_schedule() {
		$ts = wp_next_scheduled( self::CRON_HOOK );
		if ( $ts ) {
			wp_unschedule_event( $ts, self::CRON_HOOK );
		}
	}

	/* ---------------- subscriber storage ---------------- */

	private function get_subscribers() {
		$list = get_option( self::STORE, array() );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * @param int    $id    Entry id.
	 * @param int    $day   Door day.
	 * @param string $email Participant e-mail.
	 * @param string $losnr Lot number.
	 * @param array  $extra first, last, newsletter, reminder, ref.
	 */
	public function maybe_subscribe( $id, $day, $email, $losnr, $extra = array() ) {
		if ( empty( $extra['reminder'] ) ) {
			return;
		}
		$opts = ADVK_Settings::get_options();
		if ( empty( $opts['reminder_enabled'] ) ) {
			return;
		}

		$key  = strtolower( $email );
		$list = $this->get_subscribers();
		if ( isset( $list[ $key ] ) ) {
			return; // Already subscribed.
		}

		$list[ $key ] = array(
			'email' => $email,
			'first' => isset( $extra['first'] ) ? (string) $extra['first'] : '',
			'token' => wp_generate_password( 20, false ),
			'added' => current_time( 'mysql' ),
		);
		update_option( self::STORE, $list, false );
	}

	/* ---------------- unsubscribe ---------------- */

	private function unsubscribe_url( $token ) {
		return add_query_arg(
			array(
				'advk_unsub' => 1,
				'token'      => rawurlencode( $token ),
			),
			home_url( '/' )
		);
	}

	public function handle_unsubscribe() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- One-click email unsubscribe; the per-subscriber token below is the authenticator (verified with hash_equals).
		if ( empty( $_GET['advk_unsub'] ) || empty( $_GET['token'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above; secret token verified via hash_equals().
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		$list  = $this->get_subscribers();
		$found = false;
		foreach ( $list as $key => $sub ) {
			if ( isset( $sub['token'] ) && hash_equals( (string) $sub['token'], $token ) ) {
				unset( $list[ $key ] );
				$found = true;
				break;
			}
		}
		if ( $found ) {
			update_option( self::STORE, $list, false );
		}

		wp_die(
			esc_html__( 'Du erhältst keine Erinnerungen mehr. Du kannst dieses Fenster schließen.', 'adventura-interactive-advent-calendar' ),
			esc_html__( 'Abgemeldet', 'adventura-interactive-advent-calendar' ),
			array( 'response' => 200 )
		);
	}

	/* ---------------- sending ---------------- */

	public function send_due_reminders() {
		$opts = ADVK_Settings::get_options();
		if ( empty( $opts['reminder_enabled'] ) ) {
			return;
		}

		$day = ADVK_Data::today_day();
		if ( $day < 1 || $day > 24 ) {
			return; // Outside the calendar window.
		}

		// Guard against duplicate sends on the same calendar day.
		$stamp = wp_date( 'Y-m-d' );
		if ( get_option( 'advk_reminder_last_sent' ) === $stamp ) {
			return;
		}
		update_option( 'advk_reminder_last_sent', $stamp, false );

		$list = $this->get_subscribers();
		if ( empty( $list ) ) {
			return;
		}

		// Resolve the prize for today's door for nicer copy.
		$prize = '';
		foreach ( ADVK_Data::get_calendar() as $d ) {
			if ( (int) $d['day'] === (int) $day ) {
				$prize = (string) $d['prize'];
				break;
			}
		}

		$sitename = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		$headers  = ADVK_Emails::mail_headers( $opts, true );
		$subject_tpl = isset( $opts['reminder_subject'] ) ? $opts['reminder_subject'] : '';
		$body_tpl    = isset( $opts['reminder_body'] ) ? $opts['reminder_body'] : '';

		foreach ( $list as $sub ) {
			$email = isset( $sub['email'] ) ? $sub['email'] : '';
			if ( ! is_email( $email ) ) {
				continue;
			}
			$repl = array(
				'{first}'    => isset( $sub['first'] ) ? $sub['first'] : '',
				'{day}'      => (string) $day,
				'{prize}'    => $prize,
				'{sitename}' => $sitename,
			);
			$subject = strtr( $subject_tpl, $repl );
			$body    = strtr( $body_tpl, $repl );

			$unsub  = '<a href="' . esc_url( $this->unsubscribe_url( $sub['token'] ) ) . '" style="color:#b7ada2;">'
				. esc_html__( 'Keine Erinnerungen mehr erhalten', 'adventura-interactive-advent-calendar' ) . '</a>';
			$html   = ADVK_Emails::html_wrap( $subject, $body, $opts, $unsub );

			wp_mail( $email, $subject, $html, $headers );
		}
	}
}
