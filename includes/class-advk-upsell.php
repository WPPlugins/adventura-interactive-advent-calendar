<?php
/**
 * Tasteful "Go Pro" pointer shown in the free plugin. Adds a submenu under the
 * Adventura menu listing the Pro features and a link to buy/learn more. It is
 * hidden automatically once the Adventura Pro add-on is active.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Upsell {

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ), 30 );
	}

	/** The sales / info page. Override via the advk_pro_url filter if needed. */
	public static function url() {
		return apply_filters( 'advk_pro_url', 'https://dimendia.de/wordpress/adventura-adventskalender-pro/' );
	}

	public function menu() {
		// Hide the upsell when the Pro add-on is active (checked here so Pro is
		// already loaded, regardless of plugin load order).
		if ( defined( 'ADVK_PRO_VERSION' ) ) {
			return;
		}
		add_submenu_page(
			ADVK_Dashboard::SLUG,
			__( 'Adventura Pro', 'adventura-interactive-advent-calendar' ),
			'✨ ' . __( 'Pro', 'adventura-interactive-advent-calendar' ),
			'manage_options',
			'advk-pro-upsell',
			array( $this, 'render' )
		);
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$features = array(
			__( 'Eigene Felder im Teilnahmeformular (z. B. Wohnort, Telefon)', 'adventura-interactive-advent-calendar' ),
			__( 'Türchen-Grafik „vorher/nachher“ — ein zweites Bild nach dem Öffnen', 'adventura-interactive-advent-calendar' ),
			__( 'Mehrere Kalender gleichzeitig (kostenlos = 1 Kalender)', 'adventura-interactive-advent-calendar' ),
			__( 'Analytics-Dashboard & Excel-Export der Teilnahmen', 'adventura-interactive-advent-calendar' ),
			__( 'Eigenes CSS für den Kalender', 'adventura-interactive-advent-calendar' ),
			__( 'In Arbeit: Terminplanung pro Türchen, erweiterte Auslosung, weitere Themes', 'adventura-interactive-advent-calendar' ),
		);
		?>
		<div class="wrap advk-wrap advk-wrap--wide">
			<div class="advk-ph">
				<div>
					<div class="advk-ph-eyebrow"><?php esc_html_e( 'Upgrade', 'adventura-interactive-advent-calendar' ); ?></div>
					<h1 class="advk-ph-title"><?php esc_html_e( 'Adventura Pro', 'adventura-interactive-advent-calendar' ); ?></h1>
				</div>
			</div>
			<div class="advk-card" style="max-width:720px;padding:28px 30px;">
				<p style="font-size:16px;margin:0 0 18px;color:var(--advk-soft);"><?php esc_html_e( 'Hol mehr aus deinem Adventskalender heraus. Adventura Pro erweitert die kostenlose Version um:', 'adventura-interactive-advent-calendar' ); ?></p>
				<ul style="list-style:none;margin:0 0 24px;padding:0;display:flex;flex-direction:column;gap:12px;">
					<?php foreach ( $features as $f ) : ?>
						<li style="display:flex;gap:11px;align-items:flex-start;font-size:15px;color:var(--advk-ink);">
							<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#2f6b4c" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="flex:none;margin-top:1px;"><path d="M20 6 9 17l-5-5"/></svg>
							<span><?php echo esc_html( $f ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
				<a href="<?php echo esc_url( self::url() ); ?>" target="_blank" rel="noopener" class="button button-primary button-hero"><?php esc_html_e( 'Adventura Pro ansehen & kaufen', 'adventura-interactive-advent-calendar' ); ?></a>
				<p class="description" style="margin-top:16px;"><?php esc_html_e( 'Pro wird zusätzlich zur kostenlosen Version installiert und mit einem Lizenzschlüssel freigeschaltet.', 'adventura-interactive-advent-calendar' ); ?></p>
			</div>
		</div>
		<?php
	}
}
