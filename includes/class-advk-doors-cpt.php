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
		<div class="advk-grid2">
			<div class="advk-field">
				<label class="advk-label" for="advk_day"><?php esc_html_e( 'Tag (1–24)', 'adventura-interactive-advent-calendar' ); ?></label>
				<input type="number" min="1" max="24" id="advk_day" name="advk_day" value="<?php echo esc_attr( $day ? $day : '' ); ?>" />
				<p class="description"><?php esc_html_e( 'Position des Türchens im Kalender.', 'adventura-interactive-advent-calendar' ); ?></p>
			</div>
			<div class="advk-field">
				<label class="advk-label" for="advk_value"><?php esc_html_e( 'Warenwert', 'adventura-interactive-advent-calendar' ); ?></label>
				<input type="text" id="advk_value" name="advk_value" value="<?php echo esc_attr( $value ); ?>" placeholder="z. B. ca. 75 €" />
			</div>
		</div>

		<p class="description" style="margin-top:-8px;margin-bottom:14px;">
			<?php esc_html_e( 'Der Sponsor-Name ist der Titel oben.', 'adventura-interactive-advent-calendar' ); ?>
		</p>

		<div class="advk-field">
			<label class="advk-label" for="advk_sponsor_text"><?php esc_html_e( 'Text über den Sponsor', 'adventura-interactive-advent-calendar' ); ?></label>
			<textarea id="advk_sponsor_text" name="advk_sponsor_text"><?php echo esc_textarea( $sponsor_text ); ?></textarea>
		</div>

		<div class="advk-grid2">
			<div class="advk-field advk-media-prev">
				<label class="advk-label"><?php esc_html_e( 'Sponsor-Logo', 'adventura-interactive-advent-calendar' ); ?></label>
				<input type="hidden" name="advk_logo_id" id="advk_logo_id" value="<?php echo esc_attr( $logo_id ); ?>" />
				<div id="advk_logo_prev"><?php if ( $logo_id ) { echo wp_get_attachment_image( $logo_id, 'medium' ); } ?></div>
				<button type="button" class="button advk-media-btn" data-target="advk_logo_id" data-prev="advk_logo_prev"><?php esc_html_e( 'Bild wählen', 'adventura-interactive-advent-calendar' ); ?></button>
				<button type="button" class="button-link advk-media-clear" data-target="advk_logo_id" data-prev="advk_logo_prev"><?php esc_html_e( 'Entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
			</div>
			<div class="advk-field advk-media-prev">
				<label class="advk-label"><?php esc_html_e( 'Gewinn-Grafik', 'adventura-interactive-advent-calendar' ); ?></label>
				<input type="hidden" name="advk_prize_image_id" id="advk_prize_image_id" value="<?php echo esc_attr( $prize_id ); ?>" />
				<div id="advk_prize_prev"><?php if ( $prize_id ) { echo wp_get_attachment_image( $prize_id, 'medium' ); } ?></div>
				<button type="button" class="button advk-media-btn" data-target="advk_prize_image_id" data-prev="advk_prize_prev"><?php esc_html_e( 'Bild wählen', 'adventura-interactive-advent-calendar' ); ?></button>
				<button type="button" class="button-link advk-media-clear" data-target="advk_prize_image_id" data-prev="advk_prize_prev"><?php esc_html_e( 'Entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
			</div>
		</div>

		<div class="advk-field advk-media-prev">
			<label class="advk-label"><?php esc_html_e( 'Eigene Türchen-Grafik (optional)', 'adventura-interactive-advent-calendar' ); ?></label>
			<input type="hidden" name="advk_door_image_id" id="advk_door_image_id" value="<?php echo esc_attr( $door_img_id ); ?>" />
			<div id="advk_door_image_prev"><?php if ( $door_img_id ) { echo wp_get_attachment_image( $door_img_id, 'medium' ); } ?></div>
			<button type="button" class="button advk-media-btn" data-target="advk_door_image_id" data-prev="advk_door_image_prev"><?php esc_html_e( 'Bild wählen', 'adventura-interactive-advent-calendar' ); ?></button>
			<button type="button" class="button-link advk-media-clear" data-target="advk_door_image_id" data-prev="advk_door_image_prev"><?php esc_html_e( 'Entfernen', 'adventura-interactive-advent-calendar' ); ?></button>
			<p class="description"><?php esc_html_e( 'Wird als geschlossenes Türchen (mit Tageszahl darüber) angezeigt — statt Kachel/Kreis/Geschenk. Am besten ein quadratisches Bild.', 'adventura-interactive-advent-calendar' ); ?></p>
		</div>

		<div class="advk-field">
			<label class="advk-label" for="advk_prize"><?php esc_html_e( 'Gewinn (Titel)', 'adventura-interactive-advent-calendar' ); ?></label>
			<input type="text" id="advk_prize" name="advk_prize" value="<?php echo esc_attr( $prize ); ?>" />
		</div>

		<div class="advk-field">
			<label class="advk-label" for="advk_prize_text"><?php esc_html_e( 'Text über den Gewinn', 'adventura-interactive-advent-calendar' ); ?></label>
			<textarea id="advk_prize_text" name="advk_prize_text"><?php echo esc_textarea( $prize_text ); ?></textarea>
		</div>

		<div class="advk-field">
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
		if ( $day >= 1 && $day <= 24 ) {
			update_post_meta( $post_id, '_advk_day', $day );
		}

		update_post_meta( $post_id, '_advk_sponsor_text', sanitize_textarea_field( wp_unslash( $_POST['advk_sponsor_text'] ?? '' ) ) );
		update_post_meta( $post_id, '_advk_prize', sanitize_text_field( wp_unslash( $_POST['advk_prize'] ?? '' ) ) );
		update_post_meta( $post_id, '_advk_prize_text', sanitize_textarea_field( wp_unslash( $_POST['advk_prize_text'] ?? '' ) ) );
		update_post_meta( $post_id, '_advk_value', sanitize_text_field( wp_unslash( $_POST['advk_value'] ?? '' ) ) );
		update_post_meta( $post_id, '_advk_logo_id', isset( $_POST['advk_logo_id'] ) ? (int) $_POST['advk_logo_id'] : 0 );
		update_post_meta( $post_id, '_advk_prize_image_id', isset( $_POST['advk_prize_image_id'] ) ? (int) $_POST['advk_prize_image_id'] : 0 );
		update_post_meta( $post_id, '_advk_door_image_id', isset( $_POST['advk_door_image_id'] ) ? (int) $_POST['advk_door_image_id'] : 0 );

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
