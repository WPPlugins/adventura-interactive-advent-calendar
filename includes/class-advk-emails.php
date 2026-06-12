<?php
/**
 * Confirmation e-mails. Hooks the `advk_entry_created` action and sends a
 * templated confirmation to the participant plus an optional admin notice.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Emails {

	public function hooks() {
		add_action( 'advk_entry_created', array( $this, 'on_entry_created' ), 10, 4 );
	}

	/**
	 * @param int    $id    Entry id.
	 * @param int    $day   Day.
	 * @param string $email Participant email.
	 * @param string $losnr Lot number.
	 */
	public function on_entry_created( $id, $day, $email, $losnr ) {
		$opts = ADVK_Settings::get_options();

		$entry = ADVK_Entries::get( $id );
		if ( ! $entry ) {
			return;
		}

		$prize    = $this->prize_for_day( (int) $day );
		$sitename = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$headers  = self::mail_headers( $opts );

		$replace = array(
			'{first}'    => $entry->first_name,
			'{last}'     => $entry->last_name,
			'{email}'    => $entry->email,
			'{day}'      => (int) $day,
			'{prize}'    => $prize,
			'{losnr}'    => $losnr,
			'{sitename}' => $sitename,
		);

		// Participant confirmation.
		if ( ! empty( $opts['email_enabled'] ) && is_email( $email ) ) {
			$subject = strtr( (string) $opts['email_subject'], $replace );
			$body    = strtr( (string) $opts['email_body'], $replace );

			wp_mail( $email, $subject, $body, $headers );
		}

		// Admin notification.
		if ( ! empty( $opts['admin_notify'] ) ) {
			$admin_email = is_email( $opts['admin_email'] ) ? $opts['admin_email'] : get_option( 'admin_email' );
			$subject     = sprintf(
				/* translators: %d: day number */
				__( 'Neue Adventskalender-Teilnahme (Türchen %d)', 'adventura-interactive-advent-calendar' ),
				(int) $day
			);
			$body = sprintf(
				/* translators: 1: name, 2: email, 3: day, 4: result, 5: los number */
				__( "Neue Teilnahme:\n\nName: %1\$s\nE-Mail: %2\$s\nTürchen: %3\$d\nErgebnis: %4\$s richtig\nLos-Nr.: %5\$s", 'adventura-interactive-advent-calendar' ),
				trim( $entry->first_name . ' ' . $entry->last_name ),
				$entry->email,
				(int) $day,
				(int) $entry->correct_count . '/' . (int) $entry->total_questions,
				$losnr
			);

			wp_mail( $admin_email, $subject, $body, $headers );
		}
	}

	/**
	 * Build wp_mail() headers with a custom From name/address so the plugin
	 * mails are not sent as "WordPress <wordpress@…>". Falls back to the site
	 * name and admin address when the settings are empty.
	 *
	 * @param array $opts Plugin options.
	 * @return string[]
	 */
	public static function mail_headers( $opts ) {
		$name = isset( $opts['email_from_name'] ) ? trim( (string) $opts['email_from_name'] ) : '';
		if ( '' === $name ) {
			$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		$from = isset( $opts['email_from_email'] ) ? $opts['email_from_email'] : '';
		if ( ! is_email( $from ) ) {
			$from = get_option( 'admin_email' );
		}
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( is_email( $from ) ) {
			$headers[] = sprintf( 'From: %s <%s>', $name, $from );
		}
		return $headers;
	}

	/**
	 * Prize title for a given day (from the authoritative calendar data).
	 *
	 * @param int $day Day.
	 * @return string
	 */
	private function prize_for_day( $day ) {
		foreach ( ADVK_Data::get_calendar() as $d ) {
			if ( (int) $d['day'] === $day ) {
				return isset( $d['prize'] ) ? (string) $d['prize'] : '';
			}
		}
		return '';
	}
}
