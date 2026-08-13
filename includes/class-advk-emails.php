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

		// Participant confirmation (sent as a styled HTML mail).
		if ( ! empty( $opts['email_enabled'] ) && is_email( $email ) ) {
			$subject = strtr( (string) $opts['email_subject'], $replace );
			$body    = strtr( (string) $opts['email_body'], $replace );

			$html = self::html_wrap( $subject, $body, $opts );
			wp_mail( $email, $subject, $html, self::mail_headers( $opts, true ) );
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
	 * @param bool  $html Whether the mail body is HTML.
	 * @return string[]
	 */
	public static function mail_headers( $opts, $html = false ) {
		$name = isset( $opts['email_from_name'] ) ? trim( (string) $opts['email_from_name'] ) : '';
		if ( '' === $name ) {
			$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		$from = isset( $opts['email_from_email'] ) ? $opts['email_from_email'] : '';
		if ( ! is_email( $from ) ) {
			$from = get_option( 'admin_email' );
		}
		$type    = $html ? 'text/html' : 'text/plain';
		$headers = array( 'Content-Type: ' . $type . '; charset=UTF-8' );
		if ( is_email( $from ) ) {
			$headers[] = sprintf( 'From: %s <%s>', $name, $from );
		}
		return $headers;
	}

	/**
	 * Accent colour for the e-mail header, derived from the active theme (or the
	 * custom accent when the custom palette is in use).
	 *
	 * @param array $opts Plugin options.
	 * @return string Hex colour.
	 */
	private static function brand_accent( $opts ) {
		$theme = isset( $opts['theme'] ) ? (string) $opts['theme'] : 'beere';
		if ( 'custom' === $theme ) {
			$hex = sanitize_hex_color( (string) ( $opts['custom_accent'] ?? '' ) );
			if ( $hex ) {
				return $hex;
			}
		}
		$map = array(
			'beere' => '#b4452e',
			'tanne' => '#2f6b4f',
			'amber' => '#b5701f',
		);
		return isset( $map[ $theme ] ) ? $map[ $theme ] : '#b4452e';
	}

	/**
	 * Wrap a plain-text mail body in a simple, mail-client-safe HTML shell
	 * (inline styles, table layout) branded with the site name and accent
	 * colour. The plain text is escaped and its line breaks are preserved.
	 *
	 * @param string $heading     Headline (usually the subject line).
	 * @param string $text        Plain-text body with {placeholders} already replaced.
	 * @param array  $opts        Plugin options.
	 * @param string $footer_html Optional trusted HTML appended in the footer (e.g. an unsubscribe link).
	 * @return string HTML document body.
	 */
	public static function html_wrap( $heading, $text, $opts, $footer_html = '' ) {
		$accent   = self::brand_accent( $opts );
		$sitename = esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$body     = wpautop( esc_html( (string) $text ) );
		$heading  = esc_html( (string) $heading );

		$footer = $sitename;
		if ( '' !== $footer_html ) {
			$footer .= '<br><span style="color:#b7ada2;">' . $footer_html . '</span>';
		}

		$html  = '<div style="margin:0;padding:24px 12px;background:#f4ede3;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;border-collapse:separate;">';
		$html .= '<tr><td style="background:' . esc_attr( $accent ) . ';border-radius:16px 16px 0 0;padding:22px 30px;color:#ffffff;font-size:17px;font-weight:700;letter-spacing:.2px;">' . $sitename . '</td></tr>';
		$html .= '<tr><td style="background:#ffffff;padding:30px;">';
		$html .= '<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:#2a211c;">' . $heading . '</h1>';
		$html .= '<div style="font-size:15px;line-height:1.65;color:#4a4038;">' . $body . '</div>';
		$html .= '</td></tr>';
		$html .= '<tr><td style="background:#ffffff;border-radius:0 0 16px 16px;padding:18px 30px;border-top:1px solid #eee6da;color:#9a8f85;font-size:12px;line-height:1.6;">' . $footer . '</td></tr>';
		$html .= '</table></div>';

		return $html;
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
