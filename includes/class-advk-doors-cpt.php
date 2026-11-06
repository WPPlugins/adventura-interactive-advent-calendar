<?php
/**
 * "Türchen" custom post type and its content meta box.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Doors_CPT {

	const POST_TYPE = 'advk_door';

	public function hooks() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );

		// Admin list table: show the day column.
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
		add_filter( 'manage_edit-' . self::POST_TYPE . '_sortable_columns', array( $this, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( $this, 'order_by_day' ) );
	}

	public static function register_post_type() {
		$labels = array(
			'name'               => __( 'Türchen', 'adventura-interactive-advent-calendar' ),
			'singular_name'      => __( 'Türchen', 'adventura-interactive-advent-calendar' ),
			'menu_name'          => __( 'Adventura', 'adventura-interactive-advent-calendar' ),
			'add_new'            => __( 'Türchen hinzufügen', 'adventura-interactive-advent-calendar' ),
			'add_new_item'       => __( 'Neues Türchen', 'adventura-interactive-advent-calendar' ),
			'edit_item'          => __( 'Türchen bearbeiten', 'adventura-interactive-advent-calendar' ),
			'new_item'           => __( 'Neues Türchen', 'adventura-interactive-advent-calendar' ),
			'view_item'          => __( 'Türchen ansehen', 'adventura-interactive-advent-calendar' ),
			'search_items'       => __( 'Türchen suchen', 'adventura-interactive-advent-calendar' ),
			'not_found'          => __( 'Keine Türchen gefunden', 'adventura-interactive-advent-calendar' ),
			'all_items'          => __( 'Alle Türchen', 'adventura-interactive-advent-calendar' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => $labels,
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => 'advk-dashboard',
				'supports'     => array( 'title' ),
				'has_archive'  => false,
				'rewrite'      => false,
			)
		);
	}

	public function admin_assets( $hook ) {
		global $post_type;
		if ( self::POST_TYPE === $post_type && in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_media();
			wp_enqueue_style(
				'advk-admin-door',
				ADVK_URL . 'assets/css/admin-door.css',
				array(),
				ADVK_VERSION
			);
			wp_enqueue_script(
				'advk-admin-door',
				ADVK_URL . 'assets/js/admin-door.js',
				array( 'jquery' ),
				ADVK_VERSION,
				true
			);
		}
	}

	public function add_meta_boxes() {
		add_meta_box(
			'advk_door_content',
			__( 'Türchen-Inhalt', 'adventura-interactive-advent-calendar' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	public function render_meta_box( $post ) {
		wp_nonce_field( 'advk_save_door', 'advk_door_nonce' );

		// Global display settings decide which editor sections are relevant.
		$gopts          = ADVK_Settings::get_options();
		$show_sponsor   = ! empty( $gopts['show_sponsor'] );
		$show_prizes    = ! empty( $gopts['show_prizes'] );
		$social_enabled = ! empty( $gopts['social_enabled'] );
		$hide_sponsor   = $show_sponsor ? '' : ' style="display:none"';
		$hide_prizes    = $show_prizes ? '' : ' style="display:none"';
		$hide_social    = ( $show_sponsor && $social_enabled ) ? '' : ' style="display:none"';

		$day          = (int) get_post_meta( $post->ID, '_advk_day', true );
		$sponsor_text = (string) get_post_meta( $post->ID, '_advk_sponsor_text', true );
		$prize        = (string) get_post_meta( $post->ID, '_advk_prize', true );
		$prize_text   = (string) get_post_meta( $post->ID, '_advk_prize_text', true );
		$value        = (string) get_post_meta( $post->ID, '_advk_value', true );
		$social       = get_post_meta( $post->ID, '_advk_social', true );
		$social       = is_array( $social ) ? $social : array();
		$social_urls  = get_post_meta( $post->ID, '_advk_social_urls', true );
		$social_urls  = is_array( $social_urls ) ? $social_urls : array();
		$quiz         = get_post_meta( $post->ID, '_advk_quiz', true );
		$quiz         = is_array( $quiz ) ? $quiz : array();
		$logo_id      = (int) get_post_meta( $post->ID, '_advk_logo_id', true );
		$prize_id     = (int) get_post_meta( $post->ID, '_advk_prize_image_id', true );
		$door_img_id  = (int) get_post_meta( $post->ID, '_advk_door_image_id', true );

		// Prize rows (multi-prize). Fall back to the legacy single prize so doors
		// created before multi-prize support show their prize as the first row.
		$prizes_raw = get_post_meta( $post->ID, '_advk_prizes', true );
		if ( ! is_array( $prizes_raw ) || empty( $prizes_raw ) ) {
			$prizes_raw = array(
				array( 'title' => $prize, 'text' => $prize_text, 'value' => $value, 'image_id' => $prize_id ),
			);
		}
		$prizes_raw = array_values( $prizes_raw );

		// Total number of prize items (sum of per-prize "Anzahl") — for the hint.
		$prize_total = 0;
		foreach ( $prizes_raw as $r ) {
			$prize_total += ( is_array( $r ) && isset( $r['qty'] ) ) ? max( 1, (int) $r['qty'] ) : 1;
		}
		// Number of winners is independent of the prize quantities: a sponsor can
		// give 4 prizes to ONE winner (a bundle) or to four winners. Default to one
		// winner per prize item when nothing was set yet.
		$winner_count = (int) get_post_meta( $post->ID, '_advk_winner_count', true );
		if ( $winner_count < 1 ) {
			$winner_count = max( 1, $prize_total );
		}

		$donate_url  = (string) get_post_meta( $post->ID, '_advk_donate_url', true );
		$donate_text = (string) get_post_meta( $post->ID, '_advk_donate_text', true );

		// Ensure we always render exactly 2 question rows.
		for ( $i = 0; $i < 2; $i++ ) {
			if ( ! isset( $quiz[ $i ] ) || ! is_array( $quiz[ $i ] ) ) {
				$quiz[ $i ] = array( 'q' => '', 'options' => array( '', '', '', '' ), 'correct' => 0 );
			}
			$quiz[ $i ]['options'] = array_pad( (array) $quiz[ $i ]['options'], 4, '' );
		}

		$social_labels = array(
			'instagram'  => 'Instagram',
			'facebook'   => 'Facebook',
			'tiktok'     => 'TikTok',
			'youtube'    => 'YouTube',
			'linkedin'   => 'LinkedIn',
			'newsletter' => 'Newsletter',
		);
		?>
		<?php if ( ! $show_sponsor || ! $show_prizes ) : ?>
			<div class="notice notice-info inline" style="margin:0 0 14px;"><p><?php esc_html_e( 'Hinweis: In den Einstellungen sind Sponsoren und/oder Preise ausgeblendet („Türchen + Text“-Modus). Nicht benötigte Felder sind hier daher ausgeblendet – unter Adventura → Einstellungen änderbar.', 'adventura-interactive-advent-calendar' ); ?></p></div>
		<?php endif; ?>
		<div class="advk-grid2">
			<div class="advk-field">
				<label class="advk-label" for="advk_day"><?php esc_html_e( 'Tag (1–24)', 'adventura-interactive-advent-calendar' ); ?></label>
				<input type="number" min="1" max="24" id="advk_day" name="advk_day" value="<?php echo esc_attr( $day ? $day : '' ); ?>" />
				<p class="description"><?php esc_html_e( 'Position des Türchens im Kalender.', 'adventura-interactive-advent-calendar' ); ?></p>
			</div>
			<div class="advk-field"<?php echo $hide_prizes; ?>>
				<label class="advk-label" for="advk_winner_count"><?php esc_html_e( 'Anzahl Gewinner', 'adventura-interactive-advent-calendar' ); ?></label>
				<input type="number" min="1" max="100000" id="advk_winner_count" name="advk_winner_count" value="<?php echo esc_attr( $winner_count ); ?>" />
				<p class="description">
					<?php esc_html_e( 'Wie viele Personen gezogen werden. Unabhängig von der Anzahl der Preise: Alle Preise unten werden auf die Gewinner verteilt – bei 1 Gewinner bekommt diese Person alle, bei „Preise = Gewinner“ bekommt jede/r einen.', 'adventura-interactive-advent-calendar' ); ?>
					<br /><em><?php esc_html_e( 'Preise insgesamt (Summe der Anzahl):', 'adventura-interactive-advent-calendar' ); ?> <span id="advk-prize-total"><?php echo esc_html( $prize_total ); ?></span></em>
				</p>
			</div>
		</div>

		<?php if ( $show_sponsor ) : ?>
		<p class="description" style="margin-top:-8px;margin-bottom:14px;">
			<?php esc_html_e( 'Der Sponsor-Name ist der Titel oben.', 'adventura-interactive-advent-calendar' ); ?>
		</p>
		<?php endif; ?>

		<div class="advk-field">
			<label class="advk-label" for="advk_sponsor_text"><?php echo $show_sponsor ? esc_html__( 'Text über den Sponsor', 'adventura-interactive-advent-calendar' ) : esc_html__( 'Text (wird im Türchen angezeigt)', 'adventura-interactive-advent-calendar' ); ?></label>
			<textarea id="advk_sponsor_text" name="advk_sponsor_text"><?php echo esc_textarea( $sponsor_text ); ?></textarea>
				<button type="button" class="button advk-insert-img"><?php esc_html_e( 'Bild einfügen', 'adventura-interactive-advent-calendar' ); ?></button> <p class="description"><?php echo esc_html__( 'HTML erlaubt: Leerzeilen werden zu Absätzen; Formatierungen wie Fett, Kursiv, Links, Listen und Bilder sind möglich. Eingefügte Bilder sind im Kalender per Klick vergrößerbar.', 'adventura-interactive-advent-calendar' ); ?></p>
		</div>

		<div class="advk-field"<?php echo $hide_sponsor; ?>>
			<label class="advk-label" for="advk_sponsor_url"><?php esc_html_e( 'Sponsor-Website (Link)', 'adventura-interactive-advent-calendar' ); ?></label>
			<input type="url" id="advk_sponsor_url" name="advk_sponsor_url" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_advk_sponsor_url', true ) ); ?>" placeholder="https://…" />
			<p class="description"><?php esc_html_e( 'Optional. Ist ein Link gesetzt, öffnet ein Klick auf das Sponsor-Logo diese Seite in einem neuen Tab.', 'adventura-interactive-advent-calendar' ); ?></p>
		</div>

		<div class="advk-field advk-media-prev"<?php echo $hide_sponsor; ?>>
			<label class="advk-label"><?php esc_html_e( 'Sponsor-Logo', 'adventura-interactive-advent-calendar' ); ?></label>
			<input type="hidden" name="advk_logo_id" id="advk_logo_id" value="<?php echo esc_attr( $logo_id ); ?>" />
			<div id="advk_logo_prev"><?php if ( $logo_id ) { echo wp_get_attachment_image( $logo_id, 'medium' ); } ?></div>
			<button type="button" class="button advk-media-btn" data-target="advk_logo_id" data-prev="advk_logo_prev"><?php esc_html_e( 'Bild wählen', 'adventura-interactive-advent-calendar' ); ?></button>
			<button type="button" class="button-link advk-media-clear" data-target="advk_logo_id" data-prev="advk_logo_prev"><?php esc_html_e( 'Entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
		</div>

		<div class="advk-grid2">
			<div class="advk-field advk-media-prev">
				<label class="advk-label"><?php esc_html_e( 'Eigene Türchen-Grafik (optional)', 'adventura-interactive-advent-calendar' ); ?></label>
				<input type="hidden" name="advk_door_image_id" id="advk_door_image_id" value="<?php echo esc_attr( $door_img_id ); ?>" />
				<div id="advk_door_image_prev"><?php if ( $door_img_id ) { echo wp_get_attachment_image( $door_img_id, 'medium' ); } ?></div>
				<button type="button" class="button advk-media-btn" data-target="advk_door_image_id" data-prev="advk_door_image_prev"><?php esc_html_e( 'Bild wählen', 'adventura-interactive-advent-calendar' ); ?></button>
				<button type="button" class="button-link advk-media-clear" data-target="advk_door_image_id" data-prev="advk_door_image_prev"><?php esc_html_e( 'Entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
				<p class="description"><?php esc_html_e( 'Wird als geschlossenes Türchen (mit Tageszahl darüber) angezeigt — statt Kachel/Kreis/Geschenk. Am besten ein quadratisches Bild.', 'adventura-interactive-advent-calendar' ); ?></p>
			</div>
			<?php
			/**
			 * Extension point right next to the door graphic — add-ons (Adventura
			 * Pro) render a related field here (e.g. the "after opening" image) so
			 * it sits beside the door graphic instead of at the end of the editor.
			 *
			 * @param WP_Post $post        The door post.
			 * @param int     $door_img_id Current door-graphic attachment id.
			 */
			do_action( 'advk_door_after_door_image', $post, $door_img_id );
			?>
		</div>

		<div class="advk-prizes-section"<?php echo $hide_prizes; ?>>
		<h3><?php esc_html_e( 'Preise', 'adventura-interactive-advent-calendar' ); ?></h3>
		<p class="description" style="margin-bottom:12px;">
			<?php esc_html_e( 'Ein oder mehrere Preise für dieses Türchen. Bei der Auslosung werden sie auf die gezogenen Gewinner verteilt.', 'adventura-interactive-advent-calendar' ); ?>
		</p>

		<div id="advk-prizes" class="advk-prizes">
			<?php foreach ( array_values( $prizes_raw ) as $pi => $p ) : ?>
				<?php echo self::prize_row_html( $pi, $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- prize_row_html() escapes every field. ?>
			<?php endforeach; ?>
		</div>
		<button type="button" class="button" id="advk-add-prize"><?php esc_html_e( '+ Preis hinzufügen', 'adventura-interactive-advent-calendar' ); ?></button>
		<script type="text/html" id="advk-prize-tpl"><?php echo self::prize_row_html( '__i__', array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- prize_row_html() escapes every field. ?></script>
		</div><!-- .advk-prizes-section -->

		<h3><?php esc_html_e( 'Spenden-Button (optional)', 'adventura-interactive-advent-calendar' ); ?></h3>
		<div class="advk-field">
			<label class="advk-label" for="advk_donate_url"><?php esc_html_e( 'Spenden-Link (PayPal)', 'adventura-interactive-advent-calendar' ); ?></label>
			<input type="url" id="advk_donate_url" name="advk_donate_url" value="<?php echo esc_attr( $donate_url ); ?>" placeholder="https://www.paypal.com/donate/… oder https://paypal.me/…" />
			<p class="description"><?php esc_html_e( 'Leer lassen = kein Spenden-Button. Spenden werden manuell unter „Teilnahmen“ erfasst (Zusatzlos / Direktgewinn).', 'adventura-interactive-advent-calendar' ); ?></p>
		</div>
		<div class="advk-field">
			<label class="advk-label" for="advk_donate_text"><?php esc_html_e( 'Text am Spenden-Button', 'adventura-interactive-advent-calendar' ); ?></label>
			<textarea id="advk_donate_text" name="advk_donate_text" placeholder="<?php esc_attr_e( 'z. B. Spende für die Kinderkrebsstiftung — jede Spende = ein Zusatzlos, ab 50 € ein Überraschungspaket.', 'adventura-interactive-advent-calendar' ); ?>"><?php echo esc_textarea( $donate_text ); ?></textarea>
				<button type="button" class="button advk-insert-img"><?php esc_html_e( 'Bild einfügen', 'adventura-interactive-advent-calendar' ); ?></button> <p class="description"><?php echo esc_html__( 'HTML erlaubt: Leerzeilen werden zu Absätzen; Formatierungen wie Fett, Kursiv, Links, Listen und Bilder sind möglich. Eingefügte Bilder sind im Kalender per Klick vergrößerbar.', 'adventura-interactive-advent-calendar' ); ?></p>
		</div>

		<div class="advk-field"<?php echo $hide_social; ?>>
			<label class="advk-label"><?php esc_html_e( 'Social-Media-Kanäle (optionaler Schritt)', 'adventura-interactive-advent-calendar' ); ?></label>
			<p class="description" style="margin:0 0 10px;"><?php esc_html_e( 'Kanal anhaken, der beim „Folge …“-Schritt erscheinen soll, und den Link zum Profil eintragen. Der Folgen-Button öffnet den Link in einem neuen Tab.', 'adventura-interactive-advent-calendar' ); ?></p>
			<?php
			$social_ph = array(
				'instagram'  => 'https://instagram.com/dein-profil',
				'facebook'   => 'https://facebook.com/deine-seite',
				'tiktok'     => 'https://tiktok.com/@dein-profil',
				'youtube'    => 'https://youtube.com/@dein-kanal',
				'linkedin'   => 'https://linkedin.com/company/dein-unternehmen',
				'newsletter' => 'https://… (Anmeldeseite)',
			);
			?>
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
		</div>

		<h3><?php esc_html_e( 'Quizfragen', 'adventura-interactive-advent-calendar' ); ?></h3>
		<p class="description" style="margin-bottom:12px;">
			<?php esc_html_e( 'Die markierte richtige Antwort wird Teilnehmern nicht angezeigt — sie dient nur der Auswertung im Admin.', 'adventura-interactive-advent-calendar' ); ?>
		</p>

		<?php foreach ( $quiz as $qi => $q ) : ?>
			<div class="advk-q">
				<?php /* translators: %d: question number (1, 2, 3 …). */ ?>
				<h4><?php echo esc_html( sprintf( __( 'Frage %d', 'adventura-interactive-advent-calendar' ), $qi + 1 ) ); ?></h4>
				<div class="advk-field">
					<input type="text" name="advk_quiz[<?php echo esc_attr( $qi ); ?>][q]" value="<?php echo esc_attr( $q['q'] ); ?>" placeholder="<?php esc_attr_e( 'Fragetext', 'adventura-interactive-advent-calendar' ); ?>" />
				</div>
				<?php foreach ( $q['options'] as $oi => $opt ) : ?>
					<div class="advk-opt-row">
						<label class="advk-correct">
							<input type="radio" name="advk_quiz[<?php echo esc_attr( $qi ); ?>][correct]" value="<?php echo esc_attr( $oi ); ?>" <?php checked( (int) $q['correct'], $oi ); ?> />
							<?php echo esc_html( chr( 65 + $oi ) ); ?>
						</label>
						<?php /* translators: %s: answer option letter (A, B, C …). */ ?>
						<input type="text" name="advk_quiz[<?php echo esc_attr( $qi ); ?>][options][<?php echo esc_attr( $oi ); ?>]" value="<?php echo esc_attr( $opt ); ?>" placeholder="<?php echo esc_attr( sprintf( __( 'Antwort %s', 'adventura-interactive-advent-calendar' ), chr( 65 + $oi ) ) ); ?>" />
					</div>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Wähle links die richtige Antwort. Leere Antwortfelder werden ausgeblendet.', 'adventura-interactive-advent-calendar' ); ?></p>
			</div>
		<?php endforeach; ?>
		<?php
		/**
		 * Extension point: add-ons (e.g. Adventura Pro) can render extra fields
		 * at the end of the door editor meta box.
		 *
		 * @param WP_Post $post The door post being edited.
		 */
		do_action( 'advk_door_meta_box_after', $post );
	}

	/**
	 * Render a single prize editor row. Used both for existing rows and (with
	 * $i = '__i__') as the JS template for adding new rows. Every field value is
	 * escaped here, so callers can echo the result directly.
	 *
	 * @param int|string $i Row index (or the '__i__' template placeholder).
	 * @param array      $p Prize row (title/text/value/image_id).
	 * @return string HTML.
	 */
	public static function prize_row_html( $i, $p ) {
		$title = isset( $p['title'] ) ? (string) $p['title'] : '';
		$text  = isset( $p['text'] ) ? (string) $p['text'] : '';
		$value = isset( $p['value'] ) ? (string) $p['value'] : '';
		$img   = isset( $p['image_id'] ) ? (int) $p['image_id'] : 0;
		$qty   = isset( $p['qty'] ) ? max( 1, (int) $p['qty'] ) : 1;

		$idx     = esc_attr( (string) $i );
		$name    = 'advk_prizes[' . $idx . ']';
		$img_id  = 'advk_prize_img_' . $idx;
		$prev_id = 'advk_prize_prev_' . $idx;

		ob_start();
		?>
		<div class="advk-prize" data-idx="<?php echo $idx; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_attr'd above. ?>">
			<div class="advk-prize-head">
				<strong><?php esc_html_e( 'Preis', 'adventura-interactive-advent-calendar' ); ?> <span class="advk-prize-n"></span></strong>
				<label class="advk-prize-qty" style="margin-left:auto;display:inline-flex;align-items:center;gap:6px;font-weight:600;">
					<?php esc_html_e( 'Anzahl', 'adventura-interactive-advent-calendar' ); ?>
					<input type="number" min="1" max="1000" class="advk-qty-input" name="<?php echo esc_attr( $name ); ?>[qty]" value="<?php echo esc_attr( $qty ); ?>" style="width:70px;" />
				</label>
				<button type="button" class="button-link advk-prize-remove" style="margin-left:12px;"><?php esc_html_e( 'Preis entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
			</div>
			<div class="advk-field">
				<label class="advk-label"><?php esc_html_e( 'Gewinn (Titel)', 'adventura-interactive-advent-calendar' ); ?></label>
				<input type="text" name="<?php echo esc_attr( $name ); ?>[title]" value="<?php echo esc_attr( $title ); ?>" />
			</div>
			<div class="advk-field">
				<label class="advk-label"><?php esc_html_e( 'Text über den Gewinn', 'adventura-interactive-advent-calendar' ); ?></label>
				<textarea name="<?php echo esc_attr( $name ); ?>[text]"><?php echo esc_textarea( $text ); ?></textarea>
					<button type="button" class="button advk-insert-img"><?php esc_html_e( 'Bild einfügen', 'adventura-interactive-advent-calendar' ); ?></button> <p class="description"><?php echo esc_html__( 'HTML erlaubt: Leerzeilen werden zu Absätzen; Formatierungen wie Fett, Kursiv, Links, Listen und Bilder sind möglich. Eingefügte Bilder sind im Kalender per Klick vergrößerbar.', 'adventura-interactive-advent-calendar' ); ?></p>
			</div>
			<div class="advk-grid2">
				<div class="advk-field">
					<label class="advk-label"><?php esc_html_e( 'Warenwert', 'adventura-interactive-advent-calendar' ); ?></label>
					<input type="text" name="<?php echo esc_attr( $name ); ?>[value]" value="<?php echo esc_attr( $value ); ?>" placeholder="z. B. ca. 75 €" />
				</div>
				<div class="advk-field advk-media-prev">
					<label class="advk-label"><?php esc_html_e( 'Gewinn-Grafik', 'adventura-interactive-advent-calendar' ); ?></label>
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>[image_id]" id="<?php echo esc_attr( $img_id ); ?>" value="<?php echo esc_attr( $img ); ?>" />
					<div id="<?php echo esc_attr( $prev_id ); ?>"><?php if ( $img ) { echo wp_get_attachment_image( $img, 'medium' ); } ?></div>
					<button type="button" class="button advk-media-btn" data-target="<?php echo esc_attr( $img_id ); ?>" data-prev="<?php echo esc_attr( $prev_id ); ?>"><?php esc_html_e( 'Bild wählen', 'adventura-interactive-advent-calendar' ); ?></button>
					<button type="button" class="button-link advk-media-clear" data-target="<?php echo esc_attr( $img_id ); ?>" data-prev="<?php echo esc_attr( $prev_id ); ?>"><?php esc_html_e( 'Entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	public function save( $post_id, $post ) {
		if ( ! isset( $_POST['advk_door_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['advk_door_nonce'] ), 'advk_save_door' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$day = isset( $_POST['advk_day'] ) ? (int) $_POST['advk_day'] : 0;
		if ( $day >= 1 && $day <= ADVK_Data::door_count() ) {
			update_post_meta( $post_id, '_advk_day', $day );
		}

		update_post_meta( $post_id, '_advk_sponsor_text', wp_kses_post( wp_unslash( $_POST['advk_sponsor_text'] ?? '' ) ) );
		update_post_meta( $post_id, '_advk_sponsor_url', esc_url_raw( wp_unslash( $_POST['advk_sponsor_url'] ?? '' ) ) );
		// Prizes (multi-prize). Sanitize every field; drop fully-empty rows.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized in the loop below.
		$prizes_in  = isset( $_POST['advk_prizes'] ) ? (array) wp_unslash( $_POST['advk_prizes'] ) : array();
		$prizes_out = array();
		foreach ( $prizes_in as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = sanitize_text_field( $row['title'] ?? '' );
			$text  = wp_kses_post( $row['text'] ?? '' );
			$value = sanitize_text_field( $row['value'] ?? '' );
			$imgid = isset( $row['image_id'] ) ? (int) $row['image_id'] : 0;
			$qty   = isset( $row['qty'] ) ? min( 1000, max( 1, (int) $row['qty'] ) ) : 1;
			if ( '' === $title && '' === $text && '' === $value && ! $imgid ) {
				continue;
			}
			$prizes_out[] = array( 'title' => $title, 'text' => $text, 'value' => $value, 'qty' => $qty, 'image_id' => $imgid );
		}
		update_post_meta( $post_id, '_advk_prizes', $prizes_out );

		// Number of winners (independent of prize quantities). Default to one
		// winner per prize item (sum of quantities) when left empty.
		$prize_total = 0;
		foreach ( $prizes_out as $pr ) {
			$prize_total += isset( $pr['qty'] ) ? max( 1, (int) $pr['qty'] ) : 1;
		}
		$winner_count = isset( $_POST['advk_winner_count'] ) ? (int) $_POST['advk_winner_count'] : 0;
		if ( $winner_count < 1 ) {
			$winner_count = max( 1, $prize_total );
		}
		update_post_meta( $post_id, '_advk_winner_count', min( 100000, $winner_count ) );

		// Mirror the first prize into the legacy single-prize meta for compat.
		$first = isset( $prizes_out[0] ) ? $prizes_out[0] : array( 'title' => '', 'text' => '', 'value' => '', 'image_id' => 0 );
		update_post_meta( $post_id, '_advk_prize', $first['title'] );
		update_post_meta( $post_id, '_advk_prize_text', $first['text'] );
		update_post_meta( $post_id, '_advk_value', $first['value'] );
		update_post_meta( $post_id, '_advk_prize_image_id', (int) $first['image_id'] );
		update_post_meta( $post_id, '_advk_logo_id', isset( $_POST['advk_logo_id'] ) ? (int) $_POST['advk_logo_id'] : 0 );
		update_post_meta( $post_id, '_advk_door_image_id', isset( $_POST['advk_door_image_id'] ) ? (int) $_POST['advk_door_image_id'] : 0 );
		update_post_meta( $post_id, '_advk_donate_url', esc_url_raw( wp_unslash( $_POST['advk_donate_url'] ?? '' ) ) );
		update_post_meta( $post_id, '_advk_donate_text', wp_kses_post( wp_unslash( $_POST['advk_donate_text'] ?? '' ) ) );

		// Social channels.
		$allowed = ADVK_Data::social_keys();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each element is run through sanitize_key() on the next line.
		$social  = isset( $_POST['advk_social'] ) ? (array) wp_unslash( $_POST['advk_social'] ) : array();
		$social  = array_values( array_intersect( array_map( 'sanitize_key', $social ), $allowed ) );
		update_post_meta( $post_id, '_advk_social', $social );

		// Social channel URLs (one per allowed key; only valid URLs are kept).
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is run through esc_url_raw() in the loop below.
		$social_url_in = isset( $_POST['advk_social_url'] ) ? (array) wp_unslash( $_POST['advk_social_url'] ) : array();
		$social_urls   = array();
		foreach ( $allowed as $skey ) {
			$raw = isset( $social_url_in[ $skey ] ) ? trim( (string) $social_url_in[ $skey ] ) : '';
			if ( '' !== $raw ) {
				$social_urls[ $skey ] = esc_url_raw( $raw );
			}
		}
		update_post_meta( $post_id, '_advk_social_urls', $social_urls );

		// Quiz.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every field is run through sanitize_text_field() in the loop below.
		$quiz_in  = isset( $_POST['advk_quiz'] ) ? (array) wp_unslash( $_POST['advk_quiz'] ) : array();
		$quiz_out = array();
		foreach ( $quiz_in as $q ) {
			$text = sanitize_text_field( $q['q'] ?? '' );
			$opts = array();
			foreach ( (array) ( $q['options'] ?? array() ) as $opt ) {
				$opt = sanitize_text_field( $opt );
				if ( '' !== $opt ) {
					$opts[] = $opt;
				}
			}
			if ( '' === $text || count( $opts ) < 2 ) {
				continue;
			}
			$correct = isset( $q['correct'] ) ? (int) $q['correct'] : 0;
			if ( $correct < 0 || $correct >= count( $opts ) ) {
				$correct = 0;
			}
			$quiz_out[] = array(
				'q'       => $text,
				'options' => $opts,
				'correct' => $correct,
			);
		}
		update_post_meta( $post_id, '_advk_quiz', $quiz_out );

		/**
		 * Extension point: add-ons can persist their own door meta here. Fires
		 * after the door nonce/capability checks and the core meta have been saved.
		 *
		 * @param int $post_id The door post id.
		 */
		do_action( 'advk_door_save', $post_id );
	}

	public function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( 'title' === $key ) {
				$new['advk_day'] = __( 'Tag', 'adventura-interactive-advent-calendar' );
			}
			$new[ $key ] = $label;
		}
		return $new;
	}

	public function column_content( $column, $post_id ) {
		if ( 'advk_day' === $column ) {
			$day = (int) get_post_meta( $post_id, '_advk_day', true );
			echo $day ? esc_html( $day ) : '—';
		}
	}

	public function sortable_columns( $columns ) {
		$columns['advk_day'] = 'advk_day';
		return $columns;
	}

	public function order_by_day( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( $query->get( 'post_type' ) !== self::POST_TYPE ) {
			return;
		}
		$orderby = $query->get( 'orderby' );
		if ( '' === $orderby || 'advk_day' === $orderby ) {
			$query->set( 'meta_key', '_advk_day' );
			$query->set( 'orderby', 'meta_value_num' );
			if ( '' === $query->get( 'order' ) ) {
				$query->set( 'order', 'ASC' );
			}
		}
	}
}
