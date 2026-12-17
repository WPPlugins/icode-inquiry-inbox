<?php
/**
 * Industry presets: segments, inquiry fields, reply targets and wording per industry.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Segmentation;

use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Industries can be combined (e.g. Hotel + Eventlocation): their segments are merged, shared
 * segments (Bewerbung, Reklamation …) appear once. Switching an industry off later hides its
 * segments and switches its inquiry fields off – inquiries, values and own edits are kept.
 */
final class Industries {

	public const IDS = array( 'hotel', 'eventlocation', 'handwerk', 'makler', 'b2b', 'bildung', 'generic' );

	/**
	 * Industry definitions.
	 *
	 * Keys – segments: slugs in order · fields: field preset groups (CustomFields) · targets: reply target
	 * in minutes per segment · vocab: words used in the inbox, reports and exports.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all(): array {
		return array(
			'hotel'         => array(
				'label'    => __( 'Hotel', 'icode-inquiry-inbox' ),
				'desc'     => __( 'Room bookings, groups and meetings, celebrations, restaurant.', 'icode-inquiry-inbox' ),
				'segments' => array( 'job_application', 'complaint', 'wedding_event', 'group_mice', 'restaurant', 'room_booking' ),
				'fields'   => array( 'hotel' ),
				'targets'  => array(),
				'vocab'    => array(
					'won'   => __( 'Booked', 'icode-inquiry-inbox' ),
					'rate'  => __( 'Booking rate', 'icode-inquiry-inbox' ),
					'value' => __( 'Booked value', 'icode-inquiry-inbox' ),
					'date'  => __( 'Arrival / date', 'icode-inquiry-inbox' ),
				),
			),
			'eventlocation' => array(
				'label'    => __( 'Event venue', 'icode-inquiry-inbox' ),
				'desc'     => __( 'Weddings and private parties, corporate events, venue viewings.', 'icode-inquiry-inbox' ),
				'segments' => array( 'job_application', 'complaint', 'wedding_event', 'corporate_event', 'location_viewing' ),
				'fields'   => array( 'event' ),
				'targets'  => array( 'location_viewing' => 240 ),
				'vocab'    => array(
					'won'   => __( 'Booked', 'icode-inquiry-inbox' ),
					'rate'  => __( 'Booking rate', 'icode-inquiry-inbox' ),
					'value' => __( 'Booked value', 'icode-inquiry-inbox' ),
					'date'  => __( 'Event date', 'icode-inquiry-inbox' ),
				),
			),
			'handwerk'      => array(
				'label'    => __( 'Trades / installer', 'icode-inquiry-inbox' ),
				'desc'     => __( 'Quote requests, emergency service, maintenance, warranty claims.', 'icode-inquiry-inbox' ),
				'segments' => array( 'job_application', 'emergency', 'warranty_claim', 'maintenance', 'quote_request' ),
				'fields'   => array( 'handwerk' ),
				'targets'  => array(
					'emergency'      => 60,
					'warranty_claim' => 240,
					'quote_request'  => 480,
					'maintenance'    => 480,
				),
				'vocab'    => array(
					'won'   => __( 'Order placed', 'icode-inquiry-inbox' ),
					'rate'  => __( 'Order rate', 'icode-inquiry-inbox' ),
					'value' => __( 'Order value', 'icode-inquiry-inbox' ),
					'date'  => __( 'Preferred date', 'icode-inquiry-inbox' ),
				),
			),
			'makler'        => array(
				'label'    => __( 'Real estate agent', 'icode-inquiry-inbox' ),
				'desc'     => __( 'Purchase and rental interest, valuations, viewings. CSV and webhook ready for CRMs.', 'icode-inquiry-inbox' ),
				'segments' => array( 'valuation', 'viewing', 'buy_interest', 'rent_interest' ),
				'fields'   => array( 'makler' ),
				'targets'  => array(
					'valuation'     => 240,
					'viewing'       => 120,
					'buy_interest'  => 240,
					'rent_interest' => 240,
				),
				'vocab'    => array(
					'won'   => __( 'Deal closed', 'icode-inquiry-inbox' ),
					'rate'  => __( 'Closing rate', 'icode-inquiry-inbox' ),
					'value' => __( 'Commission', 'icode-inquiry-inbox' ),
					'date'  => __( 'Date', 'icode-inquiry-inbox' ),
				),
			),
			'b2b'           => array(
				'label'    => __( 'B2B / industry', 'icode-inquiry-inbox' ),
				'desc'     => __( 'Requests for quotes (RFQ), technical questions, dealer inquiries, complaints.', 'icode-inquiry-inbox' ),
				'segments' => array( 'warranty_claim', 'dealer_inquiry', 'technical_question', 'rfq' ),
				'fields'   => array( 'b2b' ),
				'targets'  => array(
					'rfq'                => 480,
					'technical_question' => 480,
					'dealer_inquiry'     => 1440,
					'warranty_claim'     => 240,
				),
				'vocab'    => array(
					'won'   => __( 'Order won', 'icode-inquiry-inbox' ),
					'rate'  => __( 'Win rate', 'icode-inquiry-inbox' ),
					'value' => __( 'Order value', 'icode-inquiry-inbox' ),
					'date'  => __( 'Delivery date', 'icode-inquiry-inbox' ),
				),
			),
			'bildung'       => array(
				'label'    => __( 'Education / courses', 'icode-inquiry-inbox' ),
				'desc'     => __( 'Course bookings, course advice, in-house training, cancellations.', 'icode-inquiry-inbox' ),
				'segments' => array( 'job_application', 'cancellation', 'inhouse_training', 'course_advice', 'course_booking' ),
				'fields'   => array( 'bildung' ),
				'targets'  => array(
					'course_booking' => 240,
					'cancellation'   => 480,
				),
				'vocab'    => array(
					'won'   => __( 'Enrolled', 'icode-inquiry-inbox' ),
					'rate'  => __( 'Enrolment rate', 'icode-inquiry-inbox' ),
					'value' => __( 'Course fees', 'icode-inquiry-inbox' ),
					'date'  => __( 'Course start', 'icode-inquiry-inbox' ),
				),
			),
			'generic'       => array(
				'label'    => __( 'General business', 'icode-inquiry-inbox' ),
				'desc'     => __( 'Sales inquiries, support, complaints, job applications.', 'icode-inquiry-inbox' ),
				'segments' => array( 'job_application', 'complaint', 'support', 'sales' ),
				'fields'   => array(),
				'targets'  => array(),
				'vocab'    => array(
					'won'   => __( 'Won', 'icode-inquiry-inbox' ),
					'rate'  => __( 'Win rate', 'icode-inquiry-inbox' ),
					'value' => __( 'Won value', 'icode-inquiry-inbox' ),
					'date'  => __( 'Date', 'icode-inquiry-inbox' ),
				),
			),
		);
	}

	/**
	 * Active industries (first = primary: its wording is used in the inbox and reports).
	 *
	 * @return string[]
	 */
	public static function active(): array {
		$list = Settings::get( 'industries' );
		$list = is_array( $list ) ? array_values( array_intersect( $list, self::IDS ) ) : array();
		if ( ! $list ) {
			$one  = (string) Settings::get( 'industry' );
			$list = array( in_array( $one, self::IDS, true ) ? $one : 'hotel' );
		}
		return $list;
	}

	/**
	 * Wording of the primary industry.
	 *
	 * @return array{won:string,rate:string,value:string,date:string}
	 */
	public static function vocab(): array {
		$all = self::all();
		return $all[ self::active()[0] ]['vocab'] ?? $all['hotel']['vocab'];
	}

	/**
	 * Segment names of an industry for choosers ("Quote request, Emergency service, …"), in the
	 * language of the person looking.
	 *
	 * @param string $id Industry.
	 */
	public static function summary( string $id ): string {
		$defs  = self::definitions( Presets::ui_lang() );
		$names = array();
		foreach ( array_reverse( (array) ( self::all()[ $id ]['segments'] ?? array() ) ) as $slug ) {
			if ( isset( $defs[ $slug ] ) ) {
				$names[] = (string) $defs[ $slug ]['label'];
			}
		}
		return implode( ', ', $names );
	}

	/**
	 * Industry list for the settings screen.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function choices(): array {
		$out = array();
		foreach ( self::all() as $id => $ind ) {
			$out[] = array(
				'id'       => $id,
				'label'    => $ind['label'],
				'desc'     => $ind['desc'],
				'segments' => self::summary( $id ),
				'targets'  => $ind['targets'],
			);
		}
		return $out;
	}

	/**
	 * Sanitises a list of industry IDs (order kept, duplicates removed).
	 *
	 * @param mixed $raw Raw list.
	 * @return string[]
	 */
	public static function sanitize( $raw ): array {
		$list = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		return array_values( array_unique( array_intersect( array_map( 'sanitize_key', $list ), self::IDS ) ) );
	}

	/**
	 * Segments of a set of industries, merged (shared segments once), with their reply targets.
	 *
	 * @param string[] $ids  Industries.
	 * @param string   $lang de|en for names.
	 * @return array<int,array<string,mixed>>
	 */
	public static function segments( array $ids, string $lang ): array {
		$hotel   = self::definitions( $lang, true );
		$generic = self::definitions( $lang, false );
		$out     = array();
		$targets = array();
		foreach ( $ids as $id ) {
			$ind = self::all()[ $id ] ?? null;
			if ( ! $ind ) {
				continue;
			}
			foreach ( $ind['targets'] as $slug => $min ) {
				$targets[ $slug ] = isset( $targets[ $slug ] ) ? min( $targets[ $slug ], $min ) : $min;
			}
			$defs = in_array( $id, array( 'hotel', 'eventlocation' ), true ) ? $hotel : $generic;
			foreach ( $ind['segments'] as $slug ) {
				if ( ! isset( $out[ $slug ] ) && isset( $defs[ $slug ] ) ) {
					$out[ $slug ] = $defs[ $slug ];
				}
			}
		}
		foreach ( $out as $slug => &$seg ) {
			$seg['reply_minutes'] = $targets[ $slug ] ?? 0;
		}
		unset( $seg );
		return array_values( $out );
	}

	/**
	 * Default names of the industry segments in both languages.
	 *
	 * @return array<string,array{de:string,en:string}>
	 */
	public static function segment_labels(): array {
		$n = static fn( $de, $en ) => array(
			'de' => $de,
			'en' => $en,
		);
		return array(
			'corporate_event'    => $n( 'Firmenevent', 'Corporate event' ),
			'location_viewing'   => $n( 'Besichtigung Location', 'Venue viewing' ),
			'quote_request'      => $n( 'Angebotsanfrage', 'Quote request' ),
			'emergency'          => $n( 'Notdienst', 'Emergency service' ),
			'maintenance'        => $n( 'Wartung/Service', 'Maintenance/Service' ),
			'warranty_claim'     => $n( 'Reklamation', 'Warranty claim' ),
			'buy_interest'       => $n( 'Kaufinteresse', 'Purchase interest' ),
			'rent_interest'      => $n( 'Mietinteresse', 'Rental interest' ),
			'valuation'          => $n( 'Bewertung/Verkauf', 'Valuation/Sale' ),
			'viewing'            => $n( 'Besichtigung', 'Viewing' ),
			'rfq'                => $n( 'Angebotsanfrage (RFQ)', 'Request for quote (RFQ)' ),
			'technical_question' => $n( 'Technische Frage', 'Technical question' ),
			'dealer_inquiry'     => $n( 'Händleranfrage', 'Dealer inquiry' ),
			'course_booking'     => $n( 'Kursanmeldung', 'Course booking' ),
			'course_advice'      => $n( 'Kursberatung', 'Course advice' ),
			'inhouse_training'   => $n( 'Firmenschulung', 'In-house training' ),
			'cancellation'       => $n( 'Stornierung/Umbuchung', 'Cancellation/Rebooking' ),
		);
	}

	/**
	 * Specific-topic segments of the industries (a keyword hit wins over general segments).
	 *
	 * @return string[]
	 */
	public static function specific(): array {
		return array( 'corporate_event', 'emergency', 'warranty_claim', 'valuation', 'dealer_inquiry', 'inhouse_training', 'cancellation', 'technical_question' );
	}

	/**
	 * All segment definitions by slug (hotel and generic ones from Presets, the rest here).
	 *
	 * @param string $lang de|en.
	 * @param bool   $hotel_first Hotel wording for shared segments (complaint, job application).
	 * @return array<string,array<string,mixed>>
	 */
	public static function definitions( string $lang, bool $hotel_first = true ): array {
		$out = array();
		foreach ( array_merge( Presets::base_definitions( $lang, $hotel_first ), self::own( $lang ) ) as $seg ) {
			$out[ $seg['slug'] ] = $seg;
		}
		return $out;
	}

	/**
	 * Segments added by the industry presets (German keywords first, then English).
	 *
	 * @param string $lang de|en.
	 * @return array<int,array<string,mixed>>
	 */
	private static function own( string $lang ): array {
		$m    = static fn( $slug, $color, $kw, $form, $field, $de, $en ) => Presets::make(
			$slug,
			$lang,
			$color,
			$kw,
			$form,
			$field,
			array(
				'de_DE' => $de,
				'en_US' => $en,
			)
		);
		$list = array(
			// Eventlocation.
			$m( 'corporate_event', '#1F6B52', array( 'firmenevent*', 'firmenfeier', 'firmenjubilaum', 'weihnachtsfeier', 'sommerfest', 'betriebsfeier', 'mitarbeiterfest', 'tagung*', 'konferenz*', 'seminar*', 'workshop*', 'produktprasentation', 'kick off', 'kickoff', 'incentive', 'company event', 'corporate event', 'christmas party', 'conference', 'product launch' ), array( 'firmen*', 'business*', 'corporate*', 'tagung*' ), array( 'firma', 'unternehmen', 'company', 'teilnehmer' ), array( 'Ihr Firmenevent am {arrival}', 'vielen Dank für Ihre Anfrage für Ihr Firmenevent mit {guests} Gästen am {arrival}. Wir stellen Ihnen ein Angebot mit Räumen, Technik und Catering zusammen und melden uns in Kürze. Gern zeigen wir Ihnen die Location auch vorab bei einem Termin vor Ort.' ), array( 'Your corporate event on {arrival}', 'Thank you for your request for a corporate event with {guests} guests on {arrival}. We are preparing an offer with rooms, technology and catering and will be in touch shortly. We would also be happy to show you the venue in advance.' ) ),
			$m( 'location_viewing', '#7A5AF8', array( 'besichtigung*', 'besichtigen', 'anschauen', 'vor ort', 'location ansehen', 'rundgang', 'termin vor ort', 'viewing', 'site visit', 'visit the venue', 'tour' ), array( 'besichtigung*', 'viewing*' ), array( 'besichtigungstermin', 'wunschtermin', 'viewing date' ), array( 'Ihre Besichtigung unserer Location', 'vielen Dank für Ihr Interesse an einer Besichtigung. Gern zeigen wir Ihnen unsere Räume persönlich. Passt Ihnen einer der folgenden Termine? Alternativ nennen Sie uns gern Ihren Wunschtermin.' ), array( 'Your viewing of our venue', 'Thank you for your interest in a viewing. We would be happy to show you around in person. Does one of the following dates suit you? Alternatively, just let us know your preferred date.' ) ),
			// Handwerk / Installateur.
			$m( 'quote_request', '#2E90FA', array( 'angebot*', 'kostenvoranschlag', 'kosten*', 'preis*', 'einbau*', 'installation', 'installier*', 'montage', 'erneuer*', 'austausch*', 'sanierung', 'badsanierung', 'neues bad', 'heizung*', 'warmepumpe', 'klimaanlage', 'photovoltaik', 'quote', 'estimate', 'installation', 'replace*' ), array( 'angebot*', 'kostenvoranschlag*', 'quote*' ), array( 'objektart', 'flache', 'wohnflache', 'plz', 'postleitzahl' ), array( 'Ihre Angebotsanfrage', 'vielen Dank für Ihre Anfrage. Damit wir Ihnen ein genaues Angebot erstellen können, schauen wir uns die Situation gern vor Ort an. Passt Ihnen ein Termin in den nächsten Tagen? Alternativ senden Sie uns gern ein paar Fotos.' ), array( 'Your quote request', 'Thank you for your request. To prepare an accurate quote, we would like to take a look on site. Would an appointment in the next few days suit you? Alternatively, feel free to send us a few photos.' ) ),
			$m( 'emergency', '#D92D20', array( 'notdienst', 'notfall', 'dringend', 'sofort', 'rohrbruch', 'wasserschaden', 'heizung ausgefallen', 'heizungsausfall', 'kein warmwasser', 'kein warmes wasser', 'verstopft', 'verstopfung', 'gasgeruch', 'stromausfall', 'uberschwemmung', 'emergency', 'urgent', 'burst pipe', 'leak', 'no heating', 'no hot water' ), array( 'notdienst*', 'notfall*', 'emergency*' ), array(), array( 'Ihr Notdienst-Auftrag', 'wir haben Ihre Nachricht erhalten und melden uns umgehend telefonisch bei Ihnen. Bitte halten Sie Ihre Telefonnummer {phone} erreichbar. Bei Gasgeruch verlassen Sie bitte sofort das Gebäude und rufen den Notruf des Gasversorgers an.' ), array( 'Your emergency request', 'We have received your message and will call you back right away. Please keep your phone {phone} at hand. If you smell gas, please leave the building immediately and call the gas supplier\'s emergency number.' ) ),
			$m( 'maintenance', '#16B364', array( 'wartung*', 'service', 'inspektion', 'jahreswartung', 'durchsicht', 'pruf*', 'reinigung', 'entkalk*', 'filterwechsel', 'wartungsvertrag', 'maintenance', 'servicing', 'inspection', 'annual service' ), array( 'wartung*', 'service*' ), array( 'gerat', 'gerätetyp', 'baujahr', 'hersteller' ), array( 'Ihr Wartungstermin', 'vielen Dank für Ihre Anfrage zur Wartung. Bitte nennen Sie uns kurz Hersteller und Baujahr Ihres Geräts, dann schlagen wir Ihnen einen Termin vor.' ), array( 'Your maintenance appointment', 'Thank you for your maintenance request. Please let us know the make and year of your appliance, and we will suggest an appointment.' ) ),
			$m( 'warranty_claim', '#B42318', array( 'reklamation*', 'mangel', 'mangelhaft', 'defekt', 'kaputt', 'garantie*', 'gewahrleistung', 'nachbesserung', 'funktioniert nicht', 'beschadigt', 'falsch geliefert', 'beschwerde*', 'complaint*', 'defective', 'warranty', 'broken', 'damaged', 'not working' ), array( 'reklamation*', 'service*', 'rma' ), array( 'auftragsnummer', 'rechnungsnummer', 'seriennummer', 'order number', 'serial number' ), array( 'Ihre Reklamation', 'vielen Dank für Ihre Nachricht. Es tut uns leid, dass nicht alles in Ordnung ist. Bitte senden Sie uns, falls noch nicht geschehen, Ihre Auftrags- oder Rechnungsnummer und ein Foto. Wir kümmern uns umgehend darum.' ), array( 'Your complaint', 'Thank you for your message. We are sorry that something is not right. If you have not done so yet, please send us your order or invoice number and a photo. We will take care of it right away.' ) ),
			// Immobilienmakler.
			$m( 'buy_interest', '#2E90FA', array( 'kaufen', 'kauf', 'kaufinteresse', 'kaufpreis', 'erwerben', 'eigentumswohnung', 'einfamilienhaus', 'grundstuck', 'expose', 'finanzierung', 'buy', 'purchase', 'for sale' ), array( 'kauf*', 'expose*' ), array( 'objekt id', 'objektnummer', 'finanzierung' ), array( 'Ihr Interesse an Objekt {objekt_id}', 'vielen Dank für Ihr Interesse an diesem Objekt. Gern senden wir Ihnen das ausführliche Exposé und vereinbaren einen Besichtigungstermin. Ist Ihre Finanzierung bereits geklärt?' ), array( 'Your interest in property {objekt_id}', 'Thank you for your interest in this property. We will gladly send you the detailed exposé and arrange a viewing. Is your financing already in place?' ) ),
			$m( 'rent_interest', '#0BA5EC', array( 'miete', 'mieten', 'mietwohnung', 'kaltmiete', 'warmmiete', 'nebenkosten', 'kaution', 'mieterselbstauskunft', 'einzug', 'rent', 'rental', 'tenant', 'lease' ), array( 'miet*', 'rent*' ), array( 'objekt id', 'objektnummer', 'einzugstermin' ), array( 'Ihre Anfrage zur Mietwohnung {objekt_id}', 'vielen Dank für Ihr Interesse an der Wohnung. Für die Besichtigung bitten wir Sie um eine kurze Selbstauskunft (Haushaltsgröße, Einzugstermin, Beruf). Danach melden wir uns mit Terminvorschlägen.' ), array( 'Your enquiry about the rental {objekt_id}', 'Thank you for your interest in the apartment. Before the viewing, please send us a short self-disclosure (household size, move-in date, occupation). We will then get back to you with dates.' ) ),
			$m( 'valuation', '#DC6803', array( 'bewertung', 'wertermittlung', 'verkehrswert', 'verkaufen', 'verkauf', 'immobilie verkaufen', 'haus verkaufen', 'wohnung verkaufen', 'marktwert', 'was ist mein haus wert', 'valuation', 'appraisal', 'sell my', 'selling' ), array( 'bewertung*', 'verkauf*', 'valuation*' ), array( 'baujahr', 'wohnflache', 'grundstucksflache' ), array( 'Ihre Immobilienbewertung', 'vielen Dank für Ihr Vertrauen. Gern bewerten wir Ihre Immobilie kostenlos und unverbindlich. Für eine genaue Einschätzung besichtigen wir das Objekt persönlich – wann passt es Ihnen?' ), array( 'Your property valuation', 'Thank you for your trust. We will gladly value your property free of charge and without obligation. For an accurate assessment we would like to see it in person – when would suit you?' ) ),
			$m( 'viewing', '#7A5AF8', array( 'besichtigung*', 'besichtigen', 'besichtigungstermin', 'anschauen', 'termin', 'open house', 'viewing', 'visit', 'appointment' ), array( 'besichtigung*', 'termin*', 'viewing*' ), array( 'wunschtermin', 'besichtigungstermin' ), array( 'Ihr Besichtigungstermin', 'vielen Dank für Ihre Anfrage. Gern bestätigen wir Ihnen einen Besichtigungstermin. Bitte bringen Sie einen Ausweis mit; bei Mietobjekten zusätzlich die Selbstauskunft.' ), array( 'Your viewing appointment', 'Thank you for your request. We will gladly confirm a viewing appointment. Please bring an ID; for rentals, also your self-disclosure.' ) ),
			// B2B / Industrie.
			$m( 'rfq', '#2E90FA', array( 'angebot*', 'preisanfrage', 'rfq', 'stuckzahl', 'menge', 'staffelpreis*', 'lieferzeit', 'liefertermin', 'bestell*', 'muster', 'prototyp', 'zeichnung', 'quote', 'quotation', 'request for quote', 'quantity', 'lead time', 'pricing' ), array( 'angebot*', 'rfq', 'preisanfrage*', 'quote*' ), array( 'menge', 'stuckzahl', 'produkt', 'artikel', 'liefertermin', 'firma', 'quantity', 'product' ), array( 'Ihre Angebotsanfrage {produkt}', 'vielen Dank für Ihre Anfrage zu {produkt} ({menge} Stück, Liefertermin {liefertermin}). Wir prüfen Verfügbarkeit und Konditionen und senden Ihnen unser Angebot innerhalb eines Werktags zu.' ), array( 'Your request for quote: {produkt}', 'Thank you for your request for {produkt} ({menge} pieces, delivery {liefertermin}). We are checking availability and terms and will send you our quote within one working day.' ) ),
			$m( 'technical_question', '#16B364', array( 'technisch*', 'datenblatt', 'spezifikation', 'abmessung*', 'toleranz', 'werkstoff', 'material', 'kompatib*', 'einbau', 'anleitung', 'handbuch', 'zertifikat', 'norm', 'cad', 'technical', 'datasheet', 'specification', 'dimensions', 'compatible', 'manual', 'certificate' ), array( 'technik*', 'support*', 'technical*' ), array( 'produkt', 'artikelnummer', 'seriennummer', 'product' ), array( 'Ihre technische Anfrage', 'vielen Dank für Ihre Frage. Unsere Anwendungstechnik prüft die Details und meldet sich mit einer fundierten Antwort bei Ihnen. Falls vorhanden, senden Sie uns gern Zeichnung oder Datenblatt.' ), array( 'Your technical question', 'Thank you for your question. Our application engineers are reviewing the details and will get back to you with a well-founded answer. If available, feel free to send us a drawing or data sheet.' ) ),
			$m( 'dealer_inquiry', '#9E77ED', array( 'handler*', 'wiederverkauf*', 'vertriebspartner*', 'distributor', 'reseller', 'partnerschaft', 'grosshandel', 'handlerkonditionen', 'handlerpreis*', 'vertrieb', 'dealer', 'distribution', 'wholesale', 'partner program' ), array( 'handler*', 'partner*', 'dealer*', 'reseller*' ), array( 'firma', 'umsatzsteuer', 'ust id', 'region', 'company' ), array( 'Ihre Händleranfrage', 'vielen Dank für Ihr Interesse an einer Zusammenarbeit. Gern senden wir Ihnen unsere Händlerkonditionen. Bitte nennen Sie uns kurz Ihr Vertriebsgebiet und die erwarteten Mengen.' ), array( 'Your dealer inquiry', 'Thank you for your interest in working with us. We will gladly send you our dealer terms. Please let us know your sales region and expected volumes.' ) ),
			// Bildung / Kurse.
			$m( 'course_booking', '#2E90FA', array( 'anmeld*', 'buchen', 'buchung', 'platz', 'teilnahme', 'kurs*', 'seminar*', 'lehrgang', 'workshop*', 'termin*', 'register', 'enrol*', 'sign up', 'book a place', 'course' ), array( 'anmeld*', 'buchung*', 'registr*' ), array( 'kurs', 'kursname', 'kursbeginn', 'teilnehmer' ), array( 'Ihre Anmeldung: {kurs}', 'vielen Dank für Ihre Anmeldung zum Kurs {kurs} ab {kursbeginn}. Wir prüfen die freien Plätze und senden Ihnen in Kürze die Bestätigung mit allen Details.' ), array( 'Your booking: {kurs}', 'Thank you for booking the course {kurs} starting {kursbeginn}. We are checking availability and will send you the confirmation with all details shortly.' ) ),
			$m( 'course_advice', '#16B364', array( 'beratung', 'welcher kurs', 'voraussetzung*', 'niveau', 'einstufung', 'vorkenntnisse', 'forderung', 'bildungsgutschein', 'bildungsurlaub', 'zertifikat', 'abschluss', 'advice', 'which course', 'requirements', 'level', 'funding' ), array( 'beratung*', 'info*', 'advice*' ), array( 'vorkenntnisse', 'niveau', 'ziel' ), array( 'Ihre Kursberatung', 'vielen Dank für Ihre Anfrage. Gern beraten wir Sie persönlich, welcher Kurs zu Ihren Zielen und Vorkenntnissen passt. Wann können wir Sie am besten telefonisch erreichen?' ), array( 'Your course advice', 'Thank you for your enquiry. We would be happy to advise you personally on which course suits your goals and prior knowledge. When is the best time to reach you by phone?' ) ),
			$m( 'inhouse_training', '#1F6B52', array( 'firmenschulung', 'inhouse', 'in house', 'mitarbeiterschulung', 'teamschulung', 'firmenkurs', 'schulung fur unser team', 'weiterbildung fur mitarbeiter', 'corporate training', 'team training', 'in-house training' ), array( 'firmen*', 'inhouse*', 'business*' ), array( 'firma', 'teilnehmer', 'unternehmen', 'company' ), array( 'Ihre Anfrage zur Firmenschulung', 'vielen Dank für Ihr Interesse an einer Schulung für Ihr Team. Gern erstellen wir Ihnen ein Angebot für {teilnehmende} Teilnehmende – bei Ihnen vor Ort oder bei uns. Welche Inhalte und Termine wünschen Sie sich?' ), array( 'Your in-house training request', 'Thank you for your interest in training for your team. We will gladly prepare an offer for {teilnehmende} participants – at your premises or ours. Which topics and dates do you have in mind?' ) ),
			$m( 'cancellation', '#B42318', array( 'storn*', 'absage*', 'abmeld*', 'umbuch*', 'verschieb*', 'ruckerstattung', 'kann nicht teilnehmen', 'krank', 'cancel*', 'withdraw*', 'reschedul*', 'refund' ), array( 'storn*', 'cancel*' ), array( 'buchungsnummer', 'rechnungsnummer', 'booking number' ), array( 'Ihre Stornierung/Umbuchung', 'vielen Dank für Ihre Nachricht. Wir haben Ihren Wunsch erhalten und prüfen die Möglichkeiten nach unseren Teilnahmebedingungen. Die Bestätigung erhalten Sie in Kürze.' ), array( 'Your cancellation/rebooking', 'Thank you for your message. We have received your request and are checking the options under our terms of participation. You will receive the confirmation shortly.' ) ),
		);
		foreach ( $list as &$seg ) {
			$seg['specific'] = in_array( $seg['slug'], self::specific(), true );
		}
		unset( $seg );
		return $list;
	}
}
