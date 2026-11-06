<?php
/**
 * "Türchen" overview page (redesign). A custom grid/list of door cards with
 * status filters and a grid/list toggle, matching the Mitternacht design. The
 * actual add/edit still uses the native CPT editor (restyled via admin.css).
 *
 * Registered as a hidden admin page (advk-doors); the plugin's own navigation
 * links to it. The native "Alle Türchen" CPT list stays available too.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Doors_Admin {

	const SLUG = 'advk-doors';

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 11 );
		// Visually hide the sidebar entry via CSS (not remove_submenu_page, which
		// would break WP's capability check and cause "not allowed to access this
		// page"). The page stays fully registered and reachable by URL.
		add_action( 'admin_head', array( $this, 'hide_menu_css' ) );
	}

	public function add_menu() {
		add_submenu_page(
			ADVK_Dashboard::SLUG,
			__( 'Türchen', 'adventura-interactive-advent-calendar' ),
			__( 'Türchen', 'adventura-interactive-advent-calendar' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' )
		);
	}

	public function hide_menu_css() {
		echo '<style>#adminmenu li:has(> a[href="admin.php?page=' . esc_attr( self::SLUG ) . '"]){display:none;}'
			. '#adminmenu a[href="admin.php?page=' . esc_attr( self::SLUG ) . '"]{display:none;}</style>';
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$count = ADVK_Data::door_count();
		$today = ADVK_Data::today_day();
		$opts  = ADVK_Settings::get_options();
		$mode  = isset( $opts['reveal_mode'] ) ? (string) $opts['reveal_mode'] : 'advent';

		// Published / editable door posts, indexed by day.
		$post_by_day = array();
		$posts       = get_posts(
			array(
				'post_type'   => ADVK_Doors_CPT::POST_TYPE,
				'post_status' => array( 'publish', 'draft', 'pending', 'future' ),
				'numberposts' => -1,
				'meta_key'    => '_advk_day', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small admin data set.
			)
		);
		foreach ( $posts as $p ) {
			$d = (int) get_post_meta( $p->ID, '_advk_day', true );
			if ( $d >= 1 && $d <= $count && ! isset( $post_by_day[ $d ] ) ) {
				$post_by_day[ $d ] = $p;
			}
		}

		// Fallback sponsor names (default calendar) + participation counts.
		$name_by_day = array();
		foreach ( ADVK_Data::get_calendar() as $cd ) {
			$name_by_day[ (int) $cd['day'] ] = (string) $cd['sponsor'];
		}
		$stats   = ADVK_Entries::stats();
		$per_day = $stats['per_day'];

		// Build the door items.
		$items   = array();
		$n_open  = 0;
		$n_today = 0;
		$n_plan  = 0;
		for ( $d = 1; $d <= $count; $d++ ) {
			$status = ( $today && $d < $today ) ? 'open' : ( ( $today && $d === $today ) ? 'today' : 'plan' );
			if ( 'open' === $status ) {
				$n_open++;
			} elseif ( 'today' === $status ) {
				$n_today++;
			} else {
				$n_plan++;
			}
			$post  = isset( $post_by_day[ $d ] ) ? $post_by_day[ $d ] : null;
			$name  = $post ? get_the_title( $post ) : ( isset( $name_by_day[ $d ] ) ? $name_by_day[ $d ] : '' );
			$count_n = ( $d >= 1 && $d <= 24 ) ? (int) $per_day[ $d ] : 0;
			$edit  = $post ? ADVK_Door_Editor::edit_url( (int) $post->ID ) : ADVK_Door_Editor::edit_url( 0 );
			$items[] = array(
				'day'    => $d,
				'status' => $status,
				'name'   => $name,
				'date'   => ( 'advent' === $mode )
					/* translators: %d: day number. */
					? sprintf( __( '%d. Dez.', 'adventura-interactive-advent-calendar' ), $d )
					/* translators: %d: day number. */
					: sprintf( __( 'Tag %d', 'adventura-interactive-advent-calendar' ), $d ),
				'countLabel' => ( 'plan' === $status )
					? __( 'noch geschlossen', 'adventura-interactive-advent-calendar' )
					/* translators: %d: number of participations. */
					: sprintf( _n( '%d Teilnahme', '%d Teilnahmen', $count_n, 'adventura-interactive-advent-calendar' ), $count_n ),
				'edit'   => $edit,
			);
		}

		$status_meta = array(
			'open'  => array( __( 'Geöffnet', 'adventura-interactive-advent-calendar' ), 'is-ok' ),
			'today' => array( __( 'Heute', 'adventura-interactive-advent-calendar' ), 'is-today' ),
			'plan'  => array( __( 'Geplant', 'adventura-interactive-advent-calendar' ), 'is-plan' ),
		);

		$new_url     = ADVK_Door_Editor::edit_url( 0 );
		$preview_url = ADVK_Data::calendar_page_url();
		?>
		<div class="wrap advk-wrap advk-wrap--wide">

			<div class="advk-ph">
				<div>
					<?php /* translators: 1: door count, 2: partner count. */ ?>
					<div class="advk-ph-eyebrow"><?php echo esc_html( sprintf( __( '%1$d Türchen · %2$d Partner', 'adventura-interactive-advent-calendar' ), $count, count( $post_by_day ) ? count( $post_by_day ) : $count ) ); ?></div>
					<h1><?php esc_html_e( 'Türchen', 'adventura-interactive-advent-calendar' ); ?></h1>
				</div>
				<div class="advk-ph-actions">
					<a class="button button-primary" href="<?php echo esc_url( $new_url ); ?>"><?php esc_html_e( '+ Neues Türchen', 'adventura-interactive-advent-calendar' ); ?></a>
				</div>
			</div>

			<div class="advk-doorbar">
				<div class="advk-filters" id="advk-door-filters">
					<button type="button" class="advk-filter is-active" data-filter="all"><?php esc_html_e( 'Alle', 'adventura-interactive-advent-calendar' ); ?> <span class="c"><?php echo (int) $count; ?></span></button>
					<button type="button" class="advk-filter" data-filter="open"><?php esc_html_e( 'Geöffnet', 'adventura-interactive-advent-calendar' ); ?> <span class="c"><?php echo (int) $n_open; ?></span></button>
					<button type="button" class="advk-filter" data-filter="today"><?php esc_html_e( 'Heute', 'adventura-interactive-advent-calendar' ); ?> <span class="c"><?php echo (int) $n_today; ?></span></button>
					<button type="button" class="advk-filter" data-filter="plan"><?php esc_html_e( 'Geplant', 'adventura-interactive-advent-calendar' ); ?> <span class="c"><?php echo (int) $n_plan; ?></span></button>
				</div>
				<div class="advk-viewtoggle" id="advk-door-views">
					<button type="button" class="is-active" data-view="grid"><?php esc_html_e( 'Raster', 'adventura-interactive-advent-calendar' ); ?></button>
					<button type="button" data-view="list"><?php esc_html_e( 'Liste', 'adventura-interactive-advent-calendar' ); ?></button>
				</div>
			</div>

			<div class="advk-doorcards" id="advk-doorcards" data-view="grid">
				<?php foreach ( $items as $it ) :
					list( $st_label, $st_class ) = $status_meta[ $it['status'] ];
					?>
					<div class="advk-doorcard" data-status="<?php echo esc_attr( $it['status'] ); ?>">
						<div class="advk-doorcard-top">
							<span class="advk-doorcard-num"><?php echo (int) $it['day']; ?></span>
							<span class="advk-pill <?php echo esc_attr( $st_class ); ?>"><?php echo esc_html( $st_label ); ?></span>
						</div>
						<div class="advk-doorcard-body">
							<b><?php echo esc_html( '' !== $it['name'] ? $it['name'] : sprintf( /* translators: %d: day. */ __( 'Türchen %d', 'adventura-interactive-advent-calendar' ), $it['day'] ) ); ?></b>
							<span><?php echo esc_html( $it['date'] . ' · ' . $it['countLabel'] ); ?></span>
						</div>
						<span class="advk-pill advk-rowstatus <?php echo esc_attr( $st_class ); ?>"><?php echo esc_html( $st_label ); ?></span>
						<div class="advk-doorcard-foot">
							<a class="button" href="<?php echo esc_url( $it['edit'] ); ?>"><?php esc_html_e( 'Bearbeiten', 'adventura-interactive-advent-calendar' ); ?></a>
							<a class="button" href="<?php echo esc_url( $preview_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Vorschau', 'adventura-interactive-advent-calendar' ); ?></a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>

		<script>
		( function () {
			var cards = document.getElementById( 'advk-doorcards' );
			var filters = document.getElementById( 'advk-door-filters' );
			var views = document.getElementById( 'advk-door-views' );
			if ( ! cards ) { return; }
			filters && filters.addEventListener( 'click', function ( e ) {
				var b = e.target.closest( '.advk-filter' );
				if ( ! b ) { return; }
				filters.querySelectorAll( '.advk-filter' ).forEach( function ( x ) { x.classList.remove( 'is-active' ); } );
				b.classList.add( 'is-active' );
				var f = b.getAttribute( 'data-filter' );
				cards.querySelectorAll( '.advk-doorcard' ).forEach( function ( c ) {
					c.style.display = ( f === 'all' || c.getAttribute( 'data-status' ) === f ) ? '' : 'none';
				} );
			} );
			views && views.addEventListener( 'click', function ( e ) {
				var b = e.target.closest( 'button' );
				if ( ! b ) { return; }
				views.querySelectorAll( 'button' ).forEach( function ( x ) { x.classList.remove( 'is-active' ); } );
				b.classList.add( 'is-active' );
				var v = b.getAttribute( 'data-view' );
				cards.classList.toggle( 'is-list', v === 'list' );
			} );
		} )();
		</script>
		<?php
	}
}
