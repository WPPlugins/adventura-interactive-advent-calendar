<?php
/**
 * Default calendar dataset (ported from the design prototype's data.js) plus
 * helpers to read door content and compute the active day.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADVK_Data {

	/**
	 * Render-context calendar slug. Set while a specific calendar is being
	 * rendered/processed so that ADVK_Settings::get_options() (called in many
	 * places without a calendar argument) can resolve per-calendar overrides.
	 * '' = default calendar (global options).
	 *
	 * @var string
	 */
	private static $context_calendar = '';

	/**
	 * Set the render-context calendar. Pass '' to clear it.
	 *
	 * @param string $slug Calendar slug (normalized to a registered calendar).
	 */
	public static function set_context_calendar( $slug ) {
		self::$context_calendar = self::normalize_calendar( (string) $slug );
	}

	/**
	 * Current render-context calendar slug ('' = default).
	 *
	 * @return string
	 */
	public static function context_calendar() {
		return self::$context_calendar;
	}

	/**
	 * Festive filler questions used as the 2nd quiz question per door
	 * (cycled, matching the prototype's FESTLICH[i % len]).
	 *
	 * @return array
	 */
	public static function festive_questions() {
		return array(
			array(
				'q'       => 'In welchem Monat startet traditionell der Advent?',
				'options' => array( 'Oktober', 'November', 'Dezember', 'Januar' ),
				'correct' => 2,
			),
			array(
				'q'       => 'Wie viele Türchen hat ein klassischer Adventskalender?',
				'options' => array( '12', '24', '25', '31' ),
				'correct' => 1,
			),
			array(
				'q'       => 'Welches Gewürz darf in Lebkuchen nicht fehlen?',
				'options' => array( 'Kurkuma', 'Zimt', 'Paprika', 'Kreuzkümmel' ),
				'correct' => 1,
			),
			array(
				'q'       => 'Welche Farbe wird am häufigsten mit Weihnachten verbunden?',
				'options' => array( 'Türkis', 'Rot', 'Lila', 'Grau' ),
				'correct' => 1,
			),
		);
	}

	/**
	 * The 24 sponsor/prize/quiz records (without day index or filler question).
	 *
	 * @return array
	 */
	public static function raw_doors() {
		return array(
			array(
				'sponsor'     => 'Rösterei Nordlicht',
				'sponsorText' => 'Handgeröstete Spezialitätenkaffees aus fair gehandelten Bohnen — seit 2008 mitten in der Altstadt.',
				'prize'       => 'Kaffee-Genuss-Paket',
				'prizeText'   => 'Drei sortenreine Röstungen (750 g), eine handgefertigte Keramiktasse und ein Filter-Starterset.',
				'value'       => 'ca. 75 €',
				'q'           => array( 'q' => 'Womit handelt die Rösterei Nordlicht?', 'options' => array( 'Tee', 'Spezialitätenkaffee', 'Schokolade', 'Wein' ), 'correct' => 1 ),
				'social'      => array( 'instagram', 'facebook' ),
			),
			array(
				'sponsor'     => 'Buchhandlung Seitenwind',
				'sponsorText' => 'Die unabhängige Buchhandlung mit kuratierter Auswahl, Lesungen und einer gemütlichen Leseecke.',
				'prize'       => 'Büchergutschein über 100 €',
				'prizeText'   => 'Einlösbar auf das gesamte Sortiment — von Bestsellern bis zu seltenen Bildbänden.',
				'value'       => '100 €',
				'q'           => array( 'q' => 'Was bietet die Buchhandlung Seitenwind regelmäßig an?', 'options' => array( 'Konzerte', 'Lesungen', 'Kochkurse', 'Yoga' ), 'correct' => 1 ),
				'social'      => array( 'instagram', 'newsletter' ),
			),
			array(
				'sponsor'     => 'Wellness-Oase Aurelia',
				'sponsorText' => 'Ein Rückzugsort mit Sauna-Landschaft, Massagen und Ruheräumen mitten in der Stadt.',
				'prize'       => 'Spa-Tag für zwei Personen',
				'prizeText'   => 'Ganztägiger Zugang zur Sauna-Welt inklusive zweier 50-minütiger Aroma-Massagen.',
				'value'       => 'ca. 180 €',
				'q'           => array( 'q' => 'Was gehört zum Angebot der Wellness-Oase Aurelia?', 'options' => array( 'Sauna & Massagen', 'Autowäsche', 'Steuerberatung', 'Fahrradverleih' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'facebook' ),
			),
			array(
				'sponsor'     => 'Genussmanufaktur Tannhof',
				'sponsorText' => 'Regionale Feinkost aus eigener Herstellung: Aufstriche, Chutneys und Öle ohne Zusatzstoffe.',
				'prize'       => 'Großer Feinkostkorb',
				'prizeText'   => 'Eine Auswahl aus zwölf hauseigenen Spezialitäten, liebevoll in Holzwolle verpackt.',
				'value'       => 'ca. 90 €',
				'q'           => array( 'q' => 'Wie stellt die Genussmanufaktur Tannhof ihre Produkte her?', 'options' => array( 'Industriell', 'In eigener Herstellung', 'Import', 'Tiefkühl' ), 'correct' => 1 ),
				'social'      => array( 'instagram', 'newsletter' ),
			),
			array(
				'sponsor'     => 'Fahrradwerkstatt Pedalo',
				'sponsorText' => 'Meisterbetrieb für Reparatur, Wartung und Beratung rund ums Rad — auch für E-Bikes.',
				'prize'       => 'E-Bike-Service-Paket',
				'prizeText'   => 'Komplett-Check, Bremsen- und Schaltungseinstellung sowie eine Akku-Diagnose.',
				'value'       => 'ca. 120 €',
				'q'           => array( 'q' => 'Worauf ist die Fahrradwerkstatt Pedalo spezialisiert?', 'options' => array( 'Autos', 'Fahrräder & E-Bikes', 'Motorräder', 'Boote' ), 'correct' => 1 ),
				'social'      => array( 'facebook' ),
			),
			array(
				'sponsor'     => 'Teehaus Yuzu',
				'sponsorText' => 'Über 120 lose Tees aus aller Welt, dazu Zubehör und kleine Verkostungen am Wochenende.',
				'prize'       => 'Großes Tee-Probierset',
				'prizeText'   => 'Acht handverlesene Sorten in wiederverwendbaren Dosen plus ein Glas-Teebereiter.',
				'value'       => 'ca. 60 €',
				'q'           => array( 'q' => 'Was kann man im Teehaus Yuzu am Wochenende erleben?', 'options' => array( 'Verkostungen', 'Kinoabende', 'Flohmarkt', 'Tanzkurse' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'tiktok' ),
			),
			array(
				'sponsor'     => 'Schokoladerie Cacao Vera',
				'sponsorText' => 'Bean-to-Bar-Manufaktur mit eigener Conchierung — vom Edelkakao bis zur fertigen Praline.',
				'prize'       => 'Pralinen-Adventsbox',
				'prizeText'   => '24 von Hand gefüllte Pralinen in einer edlen Geschenkbox mit Goldprägung.',
				'value'       => 'ca. 45 €',
				'q'           => array( 'q' => 'Was bedeutet „Bean-to-Bar“?', 'options' => array( 'Vom Restaurant zur Bar', 'Von der Bohne zur Tafel', 'Eine Tanzform', 'Ein Cocktail' ), 'correct' => 1 ),
				'social'      => array( 'instagram', 'facebook', 'tiktok' ),
			),
			array(
				'sponsor'     => 'Fotostudio Lichtblick',
				'sponsorText' => 'Porträt-, Familien- und Businessfotografie mit natürlichem Licht und entspannter Atmosphäre.',
				'prize'       => 'Familien-Fotoshooting',
				'prizeText'   => 'Einstündiges Shooting inklusive Bildauswahl und zehn bearbeiteter Digitalbilder.',
				'value'       => 'ca. 150 €',
				'q'           => array( 'q' => 'Worauf legt das Fotostudio Lichtblick besonderen Wert?', 'options' => array( 'Blitzgewitter', 'Natürliches Licht', 'Schwarz-Weiß nur', 'Drohnen' ), 'correct' => 1 ),
				'social'      => array( 'instagram', 'facebook' ),
			),
			array(
				'sponsor'     => 'Restaurant Zum Goldenen Hirsch',
				'sponsorText' => 'Saisonale Küche mit regionalen Zutaten in historischem Ambiente seit drei Generationen.',
				'prize'       => 'Dinner für zwei Personen',
				'prizeText'   => 'Viergänge-Überraschungsmenü des Küchenchefs inklusive korrespondierender Getränke.',
				'value'       => 'ca. 160 €',
				'q'           => array( 'q' => 'Welche Küche bietet der Goldene Hirsch?', 'options' => array( 'Fast Food', 'Saisonal & regional', 'Nur Desserts', 'Frittiertes' ), 'correct' => 1 ),
				'social'      => array( 'instagram', 'facebook' ),
			),
			array(
				'sponsor'     => 'Sportstudio Vital',
				'sponsorText' => 'Modernes Trainingszentrum mit Kursen, Gerätepark und persönlicher Trainingsbetreuung.',
				'prize'       => '3-Monats-Mitgliedschaft',
				'prizeText'   => 'Voller Zugang zu allen Kursen und Geräten plus ein Personal-Training zum Start.',
				'value'       => 'ca. 200 €',
				'q'           => array( 'q' => 'Was bietet das Sportstudio Vital zum Einstieg?', 'options' => array( 'Eine Pizza', 'Ein Personal-Training', 'Ein Buch', 'Einen Kaffee' ), 'correct' => 1 ),
				'social'      => array( 'instagram', 'tiktok' ),
			),
			array(
				'sponsor'     => 'Weingut Sonnenhang',
				'sponsorText' => 'Familiengeführtes Weingut in Steillage mit naturnahem Anbau und prämierten Tropfen.',
				'prize'       => 'Wein-Selektion',
				'prizeText'   => 'Sechs Flaschen aus dem aktuellen Jahrgang, kuratiert vom Winzer persönlich.',
				'value'       => 'ca. 95 €',
				'q'           => array( 'q' => 'In welcher Lage wächst der Wein vom Sonnenhang?', 'options' => array( 'Steillage', 'Im Gewächshaus', 'Am Strand', 'Im Keller' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'newsletter' ),
			),
			array(
				'sponsor'     => 'Spielwaren Kunterbunt',
				'sponsorText' => 'Liebevoll sortiertes Spielwarengeschäft mit nachhaltigem Holzspielzeug und Gesellschaftsspielen.',
				'prize'       => 'Spielzeug-Gutschein über 80 €',
				'prizeText'   => 'Frei einlösbar — von Holzeisenbahnen bis zum Familien-Brettspiel des Jahres.',
				'value'       => '80 €',
				'q'           => array( 'q' => 'Worauf setzt Spielwaren Kunterbunt besonders?', 'options' => array( 'Plastikfiguren', 'Nachhaltiges Holzspielzeug', 'Elektronik', 'Kleidung' ), 'correct' => 1 ),
				'social'      => array( 'instagram', 'facebook', 'youtube' ),
			),
			array(
				'sponsor'     => 'Floristik Blütenzauber',
				'sponsorText' => 'Florales Handwerk für jeden Anlass — von der Tischdeko bis zum Brautstrauß.',
				'prize'       => 'Blumenabo für 3 Monate',
				'prizeText'   => 'Jede Woche ein frischer, saisonaler Strauß, direkt nach Hause geliefert.',
				'value'       => 'ca. 120 €',
				'q'           => array( 'q' => 'Was gestaltet Floristik Blütenzauber unter anderem?', 'options' => array( 'Brautsträuße', 'Computer', 'Schuhe', 'Möbel' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'facebook' ),
			),
			array(
				'sponsor'     => 'Kosmetik Reinhaut',
				'sponsorText' => 'Naturkosmetik-Studio mit Hautanalyse, Behandlungen und veganen Pflegeprodukten.',
				'prize'       => 'Pflege-Set',
				'prizeText'   => 'Reinigung, Serum und Feuchtigkeitscreme aus der hauseigenen Naturkosmetik-Linie.',
				'value'       => 'ca. 85 €',
				'q'           => array( 'q' => 'Welche Produkte bietet Kosmetik Reinhaut?', 'options' => array( 'Vegane Naturkosmetik', 'Autoteile', 'Tierfutter', 'Werkzeug' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'tiktok' ),
			),
			array(
				'sponsor'     => 'Möbelhaus Wohnglück',
				'sponsorText' => 'Einrichtungshaus mit Fokus auf langlebige Möbel, Wohnberatung und stilvolle Deko.',
				'prize'       => 'Deko-Gutschein über 100 €',
				'prizeText'   => 'Für alles aus der Wohnaccessoire-Abteilung — Kissen, Leuchten, Vasen und mehr.',
				'value'       => '100 €',
				'q'           => array( 'q' => 'Worauf legt Möbelhaus Wohnglück Wert?', 'options' => array( 'Wegwerfmöbel', 'Langlebige Möbel', 'Gebrauchtwagen', 'Lebensmittel' ), 'correct' => 1 ),
				'social'      => array( 'instagram', 'facebook' ),
			),
			array(
				'sponsor'     => 'Brauerei Hopfengold',
				'sponsorText' => 'Handwerksbrauerei mit Craft-Bieren nach dem Reinheitsgebot und offener Schaubrauerei.',
				'prize'       => 'Bier-Tasting für 4 Personen',
				'prizeText'   => 'Geführte Verkostung von sechs Spezialitäten inklusive Brauereiführung.',
				'value'       => 'ca. 110 €',
				'q'           => array( 'q' => 'Nach welchem Gebot braut Hopfengold?', 'options' => array( 'Reinheitsgebot', 'Schweigegebot', 'Tempolimit', 'Gebot der Stunde' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'facebook' ),
			),
			array(
				'sponsor'     => 'Optik Klarblick',
				'sponsorText' => 'Augenoptik mit moderner Sehanalyse, individueller Beratung und ausgewählten Fassungen.',
				'prize'       => 'Designer-Sonnenbrille',
				'prizeText'   => 'Eine Fassung nach Wahl aus der aktuellen Kollektion inklusive UV-Schutzgläsern.',
				'value'       => 'ca. 130 €',
				'q'           => array( 'q' => 'Was bietet Optik Klarblick an?', 'options' => array( 'Sehanalyse & Fassungen', 'Pizza', 'Reparatur von Uhren', 'Tauchkurse' ), 'correct' => 0 ),
				'social'      => array( 'instagram' ),
			),
			array(
				'sponsor'     => 'Bäckerei Korn & Co',
				'sponsorText' => 'Traditionsbäckerei mit langer Teigführung, Natursauerteig und täglich frischem Brot.',
				'prize'       => 'Brot-Abo für einen Monat',
				'prizeText'   => 'Jede Woche ein frisches Sauerteigbrot deiner Wahl zum Abholen in der Filiale.',
				'value'       => 'ca. 50 €',
				'q'           => array( 'q' => 'Womit arbeitet die Bäckerei Korn & Co?', 'options' => array( 'Backmischung', 'Natursauerteig', 'Fertigteig', 'Mikrowelle' ), 'correct' => 1 ),
				'social'      => array( 'instagram', 'facebook' ),
			),
			array(
				'sponsor'     => 'Reisebüro Fernweh',
				'sponsorText' => 'Persönliche Reiseberatung mit Herzblut — von der Städtereise bis zur Fernreise.',
				'prize'       => 'Wochenend-Reise-Gutschein',
				'prizeText'   => 'Gutschein über 250 € für eine Kurzreise nach Wahl aus dem Partnerkatalog.',
				'value'       => '250 €',
				'q'           => array( 'q' => 'Worauf ist das Reisebüro Fernweh spezialisiert?', 'options' => array( 'Reiseberatung', 'Autoreparatur', 'Möbel', 'Versicherungen' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'facebook', 'newsletter' ),
			),
			array(
				'sponsor'     => 'Musikhaus Klangwelt',
				'sponsorText' => 'Instrumente, Zubehör und HiFi — mit fachkundiger Beratung und eigener Werkstatt.',
				'prize'       => 'Bluetooth-Kopfhörer',
				'prizeText'   => 'Kabelloser Over-Ear-Kopfhörer mit aktiver Geräuschunterdrückung und langer Akkulaufzeit.',
				'value'       => 'ca. 180 €',
				'q'           => array( 'q' => 'Was findet man im Musikhaus Klangwelt?', 'options' => array( 'Instrumente & HiFi', 'Gartenmöbel', 'Lebensmittel', 'Kleidung' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'youtube', 'tiktok' ),
			),
			array(
				'sponsor'     => 'Gärtnerei Grünzeug',
				'sponsorText' => 'Stadtgärtnerei mit Zimmerpflanzen, Kräutern und torffreier, nachhaltiger Erde.',
				'prize'       => 'Pflanzen-Set',
				'prizeText'   => 'Drei pflegeleichte Zimmerpflanzen in handgetöpferten Übertöpfen plus Pflege-Set.',
				'value'       => 'ca. 70 €',
				'q'           => array( 'q' => 'Welche Erde verwendet die Gärtnerei Grünzeug?', 'options' => array( 'Torffreie Erde', 'Beton', 'Sand vom Strand', 'Styropor' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'tiktok' ),
			),
			array(
				'sponsor'     => 'Käserei Almgenuss',
				'sponsorText' => 'Handwerkskäserei mit Bergmilch von Weidetieren und langgereiften Spezialitäten.',
				'prize'       => 'Große Käse-Platte',
				'prizeText'   => 'Sieben gereifte Käsesorten mit Chutney, Nüssen und hausgemachtem Früchtebrot.',
				'value'       => 'ca. 80 €',
				'q'           => array( 'q' => 'Woher stammt die Milch der Käserei Almgenuss?', 'options' => array( 'Von Weidetieren', 'Aus dem Labor', 'Aus Pulver', 'Unbekannt' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'facebook' ),
			),
			array(
				'sponsor'     => 'Juwelier Sternenglanz',
				'sponsorText' => 'Meisteratelier für Schmuck und Uhren — mit eigener Goldschmiede und Anfertigung nach Wunsch.',
				'prize'       => 'Schmuck-Gutschein über 200 €',
				'prizeText'   => 'Einlösbar auf das gesamte Sortiment oder eine individuelle Anfertigung.',
				'value'       => '200 €',
				'q'           => array( 'q' => 'Was hat Juwelier Sternenglanz im Haus?', 'options' => array( 'Eine Goldschmiede', 'Eine Bäckerei', 'Ein Schwimmbad', 'Eine Tankstelle' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'facebook' ),
			),
			array(
				'sponsor'     => 'Hotel Bergkristall',
				'sponsorText' => 'Vier-Sterne-Wohlfühlhotel in den Bergen mit Panorama-Spa, Gourmetküche und Bergblick.',
				'prize'       => 'Hauptpreis: 2 Übernachtungen für 2 Personen',
				'prizeText'   => 'Zwei Nächte im Doppelzimmer mit Halbpension, Spa-Zugang und Begrüßungsüberraschung.',
				'value'       => 'ca. 600 €',
				'q'           => array( 'q' => 'Was bietet das Hotel Bergkristall seinen Gästen?', 'options' => array( 'Panorama-Spa', 'Go-Kart-Bahn', 'Kegelbahn', 'Autokino' ), 'correct' => 0 ),
				'social'      => array( 'instagram', 'facebook', 'youtube', 'newsletter' ),
			),
		);
	}

	/**
	 * Full default dataset with day index and the 2-question quiz assembled
	 * exactly like the prototype (sponsor question + cycled festive question).
	 *
	 * @return array
	 */
	/**
	 * Configured number of doors/items (1..31, default 24).
	 *
	 * @return int
	 */
	public static function door_count( $calendar = '' ) {
		// Per-calendar options (Adventura Pro may override the count per calendar);
		// identical to the global options for the default calendar.
		$opts  = ADVK_Settings::get_options( $calendar );
		$count = isset( $opts['door_count'] ) ? (int) $opts['door_count'] : 24;
		$count = max( 1, min( 31, $count ) );
		/**
		 * Number of doors for a calendar. Add-ons (Adventura Pro) may return a
		 * different count per calendar. Always clamped to 1..31 by the caller's
		 * use, so keep the return within that range.
		 *
		 * @param int    $count    Door count (1..31).
		 * @param string $calendar Calendar slug ('' = default calendar).
		 */
		$count = (int) apply_filters( 'advk_door_count', $count, (string) $calendar );
		return max( 1, min( 31, $count ) );
	}

	/**
	 * Total number of doors across ALL registered calendars. Used for admin
	 * summaries (e.g. the menu badge) where a single calendar's count would be
	 * misleading once more than one calendar exists.
	 *
	 * @return int Sum of door counts over every calendar.
	 */
	public static function door_count_total() {
		$total = 0;
		foreach ( self::calendars() as $c ) {
			$total += self::door_count( isset( $c['slug'] ) ? (string) $c['slug'] : '' );
		}
		return $total;
	}

	/**
	 * Registered calendars. The free plugin ships a single default calendar
	 * (slug ''); add-ons (Adventura Pro) add more via the `advk_calendars`
	 * filter. The default calendar is always present and listed first.
	 *
	 * @return array List of [ 'slug' => string, 'label' => string ].
	 */
	public static function calendars() {
		$default_label = __( 'Standard-Kalender', 'adventura-interactive-advent-calendar' );
		/**
		 * Filter the list of calendars. Each entry: [ 'slug' => string, 'label' => string ].
		 * The slug '' is reserved for the built-in default calendar.
		 *
		 * @param array $calendars Calendars.
		 */
		$raw  = apply_filters( 'advk_calendars', array( array( 'slug' => '', 'label' => $default_label ) ) );
		$out  = array();
		$seen = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				$slug = isset( $c['slug'] ) ? sanitize_title( (string) $c['slug'] ) : '';
				if ( isset( $seen[ $slug ] ) ) {
					continue;
				}
				$seen[ $slug ] = true;
				$label = ( isset( $c['label'] ) && '' !== trim( (string) $c['label'] ) )
					? (string) $c['label']
					: ( '' === $slug ? $default_label : $slug );
				$out[] = array( 'slug' => $slug, 'label' => $label );
			}
		}
		if ( ! isset( $seen[''] ) ) {
			array_unshift( $out, array( 'slug' => '', 'label' => $default_label ) );
		}
		return $out;
	}

	/**
	 * Whether a calendar slug is registered.
	 *
	 * @param string $slug Calendar slug.
	 * @return bool
	 */
	public static function calendar_exists( $slug ) {
		$slug = (string) $slug;
		foreach ( self::calendars() as $c ) {
			if ( $c['slug'] === $slug ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Human label for a calendar slug (the slug itself when unknown).
	 *
	 * @param string $slug Calendar slug.
	 * @return string
	 */
	public static function calendar_label( $slug ) {
		$slug = (string) $slug;
		foreach ( self::calendars() as $c ) {
			if ( $c['slug'] === $slug ) {
				return $c['label'];
			}
		}
		return $slug;
	}

	/** @return bool Whether more than the single default calendar is registered. */
	public static function has_multiple_calendars() {
		return count( self::calendars() ) > 1;
	}

	/**
	 * URL of the published page/post that embeds the calendar (shortcode or
	 * block). Used for "view calendar" / door "preview" links. Falls back to the
	 * site home. Result cached for an hour.
	 *
	 * @return string
	 */
	public static function calendar_page_url() {
		$cached = get_transient( 'advk_calendar_url' );
		if ( false !== $cached ) {
			return (string) $cached;
		}

		global $wpdb;
		$like1 = '%' . $wpdb->esc_like( '[advk_calendar' ) . '%';
		$like2 = '%' . $wpdb->esc_like( 'adventura/calendar' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off lookup, cached in a transient below.
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ( 'page', 'post' ) AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY post_date DESC LIMIT 1",
				$like1,
				$like2
			)
		);

		$url = $id ? (string) get_permalink( (int) $id ) : home_url( '/' );
		set_transient( 'advk_calendar_url', $url, HOUR_IN_SECONDS );
		return $url;
	}

	/**
	 * Render a calendar switcher (admin). Nothing is output when only the single
	 * default calendar exists, so the free plugin's admin stays unchanged. The
	 * selected slug is carried on the page URL as `cal`.
	 *
	 * @param string $current Currently selected calendar slug.
	 * @param string $page    Admin page slug the switcher reloads (e.g. advk-winners).
	 */
	public static function render_calendar_switcher( $current, $page ) {
		if ( ! self::has_multiple_calendars() ) {
			return;
		}
		$current = (string) $current;
		?>
		<form method="get" class="advk-calswitch">
			<input type="hidden" name="page" value="<?php echo esc_attr( $page ); ?>" />
			<span class="dashicons dashicons-calendar-alt"></span>
			<label for="advk-cal-switch"><?php esc_html_e( 'Kalender', 'adventura-interactive-advent-calendar' ); ?></label>
			<select id="advk-cal-switch" name="cal" onchange="this.form.submit()">
				<?php foreach ( self::calendars() as $c ) : ?>
					<option value="<?php echo esc_attr( $c['slug'] ); ?>" <?php selected( $current, $c['slug'] ); ?>><?php echo esc_html( $c['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</form>
		<?php
	}

	/**
	 * Normalise and validate a calendar slug against the registered calendars,
	 * falling back to the default calendar ('') when unknown.
	 *
	 * @param mixed $slug Raw slug.
	 * @return string
	 */
	public static function normalize_calendar( $slug ) {
		$slug = sanitize_title( (string) $slug );
		return self::calendar_exists( $slug ) ? $slug : '';
	}

	public static function default_calendar() {
		$raw      = self::raw_doors();
		$festive  = self::festive_questions();
		$calendar = array();
		$count    = self::door_count();
		$rawN     = count( $raw );

		for ( $i = 0; $i < $count; $i++ ) {
			$d = $raw[ $i % $rawN ]; // cycle the built-in content if count > built-ins
			$prizes = array(
				array(
					'title' => $d['prize'],
					'text'  => $d['prizeText'],
					'value' => $d['value'],
					'qty'   => 1,
					'image' => '',
				),
			);
			$calendar[] = array(
				'day'         => $i + 1,
				'sponsor'     => $d['sponsor'],
				'sponsorText' => $d['sponsorText'],
				'sponsorUrl'  => '',
				'prize'       => $d['prize'],
				'prizeText'   => $d['prizeText'],
				'value'       => $d['value'],
				'prizes'      => $prizes,
				'winnerCount' => 1,
				'prizeTotal'  => 1,
				'logo'        => '',
				'prizeImage'  => '',
				'image'       => '',
				'donateUrl'   => '',
				'donateText'  => '',
				'social'      => $d['social'],
				'socialUrls'  => array(),
				'quiz'        => array( $d['q'], $festive[ $i % count( $festive ) ] ),
			);
		}

		return $calendar;
	}

	/**
	 * Allowed social channel keys.
	 *
	 * @return array
	 */
	public static function social_keys() {
		return array( 'instagram', 'facebook', 'tiktok', 'youtube', 'linkedin', 'newsletter' );
	}

	/**
	 * Determine the active "today" day (1..24).
	 *
	 * Admin may override; otherwise it derives from the current date in
	 * December. Outside December (with no override) it returns 0 (none open).
	 *
	 * @return int
	 */
	public static function today_day( $calendar = '' ) {
		$calendar = (string) $calendar;
		$opts     = ADVK_Settings::get_options( $calendar );
		$count    = self::door_count( $calendar );
		$override = isset( $opts['today_override'] ) ? (int) $opts['today_override'] : 0;

		$result = 0;
		if ( $override >= 1 && $override <= $count ) {
			$result = $override;
		} else {
			$mode = isset( $opts['reveal_mode'] ) ? (string) $opts['reveal_mode'] : 'advent';

			// NOTE: use wp_date() WITHOUT a timestamp here. wp_date() already converts
			// the current time into the site timezone. Passing current_time('timestamp')
			// (which is itself already offset) would apply the timezone offset twice and
			// unlock doors an hour early in UTC+1 (23:00 instead of 00:00).
			if ( 'startdate' === $mode ) {
				// One item unlocks per day from the configured start date.
				$start = isset( $opts['start_date'] ) ? (string) $opts['start_date'] : '';
				if ( '' !== $start ) {
					$start_ts = strtotime( $start . ' 00:00:00' );
					$today_ts = strtotime( wp_date( 'Y-m-d' ) . ' 00:00:00' );
					if ( $start_ts && $today_ts >= $start_ts ) {
						$days   = (int) floor( ( $today_ts - $start_ts ) / DAY_IN_SECONDS ) + 1;
						// Clamp to one past the last door once the run is over: every
						// door stays revealed, but none counts as "today", so the
						// participation gate closes instead of leaving the last door open.
						$result = max( 0, min( $count + 1, $days ) );
					}
				}
			} else {
				// Advent mode: derive from the December date (in the site timezone).
				$month = (int) wp_date( 'n' );
				$day   = (int) wp_date( 'j' );
				if ( 12 === $month && $day >= 1 ) {
					// Clamp to one past the last door once the season is over
					// (e.g. Dec 25+ on a 24-door calendar): every door stays
					// revealed, but none counts as "today", so participation
					// closes instead of leaving the final door open all week.
					$result = min( $count + 1, $day );
				} else {
					// Outside December the season is over (or between yearly
					// runs): keep every door permanently revealed but accept no
					// participation (today sits one past the last door). On the
					// next 1 December this resets to the daily countdown by itself.
					$result = $count + 1;
				}
			}
		}

		/**
		 * The active "today" day for a calendar. Add-ons (Adventura Pro) may use
		 * a per-calendar start date / schedule.
		 *
		 * @param int    $result   Active day (0 = none open).
		 * @param string $calendar Calendar slug ('' = default calendar).
		 */
		return (int) apply_filters( 'advk_today_day', $result, $calendar );
	}

	/**
	 * Days (in addition to "today") that are still open for participation right
	 * now — e.g. doors that were unreachable during a hosting outage and should
	 * accept late entries. Empty by default; a companion plugin / add-on supplies
	 * the list through the `advk_late_open_days` filter. Returns only valid,
	 * already-opened past days so it can never unlock a future door.
	 *
	 * @param string $calendar Calendar slug ('' = default).
	 * @return int[] Sorted, unique day numbers (< today).
	 */
	public static function late_open_days( $calendar = '' ) {
		$calendar = (string) $calendar;
		$today    = self::today_day( $calendar );
		$count    = self::door_count( $calendar );

		/**
		 * Extra days that remain open for participation beyond their own day.
		 * Return an array of day numbers. The core keeps only valid past days.
		 *
		 * @param int[]  $days     Day numbers (default none).
		 * @param int    $today    The active "today" day.
		 * @param string $calendar Calendar slug ('' = default).
		 */
		$days = (array) apply_filters( 'advk_late_open_days', array(), $today, $calendar );

		$clean = array();
		foreach ( $days as $d ) {
			$d = (int) $d;
			// Only already-opened, valid doors — never today's (handled by the
			// normal gate) and never a future one.
			if ( $d >= 1 && $d <= $count && $d < $today ) {
				$clean[ $d ] = $d;
			}
		}
		ksort( $clean );
		return array_values( $clean );
	}

	/**
	 * Read the live calendar: published door CPT posts merged over the
	 * defaults, indexed by day. Falls back entirely to defaults if none exist.
	 *
	 * @return array Ordered list of door arrays (day 1..24).
	 */
	public static function get_calendar( $calendar = '' ) {
		$calendar = (string) $calendar;
		$by_day   = array();

		// The built-in demo doors belong to the default calendar only. Named
		// calendars (Adventura Pro) start empty and are filled from CPT doors.
		if ( '' === $calendar ) {
			foreach ( self::default_calendar() as $d ) {
				$by_day[ $d['day'] ] = $d;
			}
		}

		$count = self::door_count( $calendar );

		$posts = get_posts(
			array(
				'post_type'      => ADVK_Doors_CPT::POST_TYPE,
				'post_status'    => 'publish',
				'numberposts'    => -1,
				'meta_key'       => '_advk_day',
				'orderby'        => 'meta_value_num',
				'order'          => 'ASC',
			)
		);

		foreach ( $posts as $post ) {
			// A door belongs to the calendar stored in `_advk_calendar` (missing /
			// empty = the default calendar). Normalize so an orphaned slug (its
			// calendar was deleted) falls back to the default calendar here exactly
			// as it does in the admin — otherwise the door would vanish everywhere.
			$door_cal = self::normalize_calendar( (string) get_post_meta( $post->ID, '_advk_calendar', true ) );
			if ( $door_cal !== $calendar ) {
				continue;
			}
			$day = (int) get_post_meta( $post->ID, '_advk_day', true );
			if ( $day < 1 || $day > $count ) {
				continue;
			}
			$by_day[ $day ] = self::door_from_post( $post, $day );
		}

		// Only expose exactly the configured number of days (1..count).
		foreach ( array_keys( $by_day ) as $d ) {
			if ( $d < 1 || $d > $count ) {
				unset( $by_day[ $d ] );
			}
		}

		ksort( $by_day );
		return array_values( $by_day );
	}

	/**
	 * Build a door array from a CPT post + its meta.
	 *
	 * @param WP_Post $post Door post.
	 * @param int     $day  Day number.
	 * @return array
	 */
	public static function door_from_post( $post, $day ) {
		$quiz = get_post_meta( $post->ID, '_advk_quiz', true );
		if ( ! is_array( $quiz ) || empty( $quiz ) ) {
			$quiz = array();
		}

		$social = get_post_meta( $post->ID, '_advk_social', true );
		if ( ! is_array( $social ) ) {
			$social = array();
		}

		$social_urls = get_post_meta( $post->ID, '_advk_social_urls', true );
		if ( ! is_array( $social_urls ) ) {
			$social_urls = array();
		}

		$logo_id  = (int) get_post_meta( $post->ID, '_advk_logo_id', true );
		$prize_id = (int) get_post_meta( $post->ID, '_advk_prize_image_id', true );
		$door_id  = (int) get_post_meta( $post->ID, '_advk_door_image_id', true );

		$legacy_prize = (string) get_post_meta( $post->ID, '_advk_prize', true );
		$legacy_text  = (string) get_post_meta( $post->ID, '_advk_prize_text', true );
		$legacy_value = (string) get_post_meta( $post->ID, '_advk_value', true );

		$prizes = self::normalize_prizes(
			get_post_meta( $post->ID, '_advk_prizes', true ),
			array(
				'title'    => $legacy_prize,
				'text'     => $legacy_text,
				'value'    => $legacy_value,
				'image_id' => $prize_id,
			)
		);

		// Total number of prize items (sum of each prize's "Anzahl").
		$prize_total = 0;
		foreach ( $prizes as $p ) {
			$prize_total += isset( $p['qty'] ) ? max( 1, (int) $p['qty'] ) : 1;
		}
		// Number of winners is independent of the prize quantities (a sponsor may
		// give several prizes to a single winner). Defaults to one winner per item.
		$winner_count = (int) get_post_meta( $post->ID, '_advk_winner_count', true );
		if ( $winner_count < 1 ) {
			$winner_count = max( 1, $prize_total );
		}

		$first = isset( $prizes[0] ) ? $prizes[0] : array( 'title' => '', 'text' => '', 'value' => '', 'image' => '' );

		return array(
			'day'         => $day,
			'sponsor'     => get_the_title( $post ),
			'sponsorText' => (string) get_post_meta( $post->ID, '_advk_sponsor_text', true ),
			'sponsorUrl'  => (string) get_post_meta( $post->ID, '_advk_sponsor_url', true ),
			'prize'       => $first['title'],
			'prizeText'   => $first['text'],
			'value'       => $first['value'],
			'prizes'      => $prizes,
			'winnerCount' => $winner_count,
			'prizeTotal'  => $prize_total,
			'logo'        => $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '',
			'prizeImage'  => $first['image'],
			'image'       => $door_id ? (string) wp_get_attachment_image_url( $door_id, 'medium' ) : '',
			'donateUrl'   => (string) get_post_meta( $post->ID, '_advk_donate_url', true ),
			'donateText'  => (string) get_post_meta( $post->ID, '_advk_donate_text', true ),
			'social'      => array_values( array_intersect( $social, self::social_keys() ) ),
			'socialUrls'  => $social_urls,
			'quiz'        => $quiz,
		);
	}

	/**
	 * Normalise stored prize rows into a clean list of
	 * { title, text, value, image } (image resolved to a URL). Falls back to a
	 * single legacy prize (from the old single-prize meta) when no list exists,
	 * so doors created before multi-prize support keep working unchanged.
	 *
	 * @param mixed $stored Raw `_advk_prizes` meta (array of rows) or empty.
	 * @param array $legacy Legacy single-prize fallback (title/text/value/image_id).
	 * @return array List of prize dicts (always at least one entry).
	 */
	public static function normalize_prizes( $stored, $legacy = array() ) {
		$out = array();
		if ( is_array( $stored ) ) {
			foreach ( $stored as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$title = isset( $row['title'] ) ? (string) $row['title'] : '';
				$text  = isset( $row['text'] ) ? (string) $row['text'] : '';
				$value = isset( $row['value'] ) ? (string) $row['value'] : '';
				$img   = isset( $row['image_id'] ) ? (int) $row['image_id'] : 0;
				$qty   = isset( $row['qty'] ) ? max( 1, (int) $row['qty'] ) : 1;
				// Skip fully empty rows.
				if ( '' === $title && '' === $text && '' === $value && ! $img ) {
					continue;
				}
				$out[] = array(
					'title' => $title,
					'text'  => $text,
					'value' => $value,
					'qty'   => $qty,
					'image' => $img ? (string) wp_get_attachment_image_url( $img, 'large' ) : '',
				);
			}
		}

		if ( empty( $out ) ) {
			$img = isset( $legacy['image_id'] ) ? (int) $legacy['image_id'] : 0;
			$out[] = array(
				'title' => isset( $legacy['title'] ) ? (string) $legacy['title'] : '',
				'text'  => isset( $legacy['text'] ) ? (string) $legacy['text'] : '',
				'value' => isset( $legacy['value'] ) ? (string) $legacy['value'] : '',
				'qty'   => 1,
				'image' => $img ? (string) wp_get_attachment_image_url( $img, 'large' ) : '',
			);
		}

		return $out;
	}

	/**
	 * Seed the 24 default doors as CPT posts on activation (only if none exist).
	 */
	public static function seed_doors() {
		$existing = get_posts(
			array(
				'post_type'   => ADVK_Doors_CPT::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		if ( ! empty( $existing ) ) {
			return;
		}

		foreach ( self::default_calendar() as $door ) {
			$post_id = wp_insert_post(
				array(
					'post_type'   => ADVK_Doors_CPT::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => $door['sponsor'],
					'menu_order'  => $door['day'],
				)
			);
			if ( is_wp_error( $post_id ) || ! $post_id ) {
				continue;
			}
			update_post_meta( $post_id, '_advk_day', $door['day'] );
			update_post_meta( $post_id, '_advk_sponsor_text', $door['sponsorText'] );
			update_post_meta( $post_id, '_advk_prize', $door['prize'] );
			update_post_meta( $post_id, '_advk_prize_text', $door['prizeText'] );
			update_post_meta( $post_id, '_advk_value', $door['value'] );
			update_post_meta( $post_id, '_advk_social', $door['social'] );
			update_post_meta( $post_id, '_advk_quiz', $door['quiz'] );
		}
	}
}
