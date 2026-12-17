<?php
/**
 * Segment presets and storage.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Segmentation;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.I18n -- guest-facing preset texts are fixed per language on purpose (see class doc).

/**
 * Industry presets (Hotel, Generic business) and the editable inquiry_inbox_segments option.
 *
 * Guest-facing reply templates exist in German (Sie-form) and English, independent of the admin
 * UI language. They are plain strings, not gettext: in wp-admin __() follows the current user's
 * language, which must not decide what a guest receives. Segment names follow the site language.
 *
 * Matching (see RuleEngine) scores keywords in the message and answers highest, field names lower
 * and the form name only as a tie-breaker; "specific" segments get a bonus.
 *
 * Keyword syntax: plain word = whole word; "zimmer*" = word starts with; "*zimmer" = ends with;
 * "*zimmer*" = contains; phrases ("meeting room") allowed. Matching ignores case and umlauts.
 */
final class Presets {

	public const OPTION = 'inquiry_inbox_segments';

	/**
	 * Segments that always exist.
	 */
	public const SYSTEM = array( 'other', 'spam' );

	/**
	 * Guest languages with complete template sets.
	 */
	public const LANGUAGES = array( 'de_DE', 'en_US' );

	/**
	 * Segments that are "specific topics" by default: a keyword hit gives a bonus, so they beat
	 * general segments (a wedding inquiry that also mentions rooms is still a wedding).
	 */
	public const SPECIFIC_DEFAULT = array( 'job_application', 'complaint', 'wedding_event', 'group_mice' );

	/**
	 * Default colours of v0.2 per slug.
	 */
	private const LEGACY_COLORS = array(
		'job_application' => '#8c5e00',
		'complaint'       => '#d63638',
		'wedding_event'   => '#b32d92',
		'group_mice'      => '#6f42c1',
		'restaurant'      => '#00a32a',
		'room_booking'    => '#2271b1',
		'support'         => '#dba617',
		'sales'           => '#2271b1',
		'spam'            => '#a7aaad',
		'other'           => '#646970',
	);

	/**
	 * MD5 hashes of the unchanged v0.2 default template bodies (English and German). Such texts are
	 * replaced by the new per-language defaults; texts the hotel edited are kept.
	 */
	private const LEGACY_DEFAULT_BODIES = array(
		'af681c9f6796591fa847278981e374a6',
		'3a5fdfa64967f9a0419610d9a67f42f0',
		'7e28ab638643e85e682a87f60a610591',
		'9d789e056a14e36016a41032b63297b5',
		'4876a2ff8b08730862a3c3d3900d8a14',
		'c8275d1dc8d41e9b8f00ec75459359eb',
		'59d93cfc7a1626f3cb2ba4e5b973b7fe',
		'f1cf9e5e78e726a787c496e2868d35fe',
		'84bc5bdddff687dcdb6c3fe88dc27329',
		'87e6c4a868f421e9ffa220a132913e16',
		'e7428a12ffb72b46c9d29b2f6d12ed5c',
		'fbf14e78d06cd32b5858e8841fbd3cb1',
		'677edc199cbecab3cb3d6dcf89a53f61',
		'269871b3d7076953e447c85b0a454ac5',
		'670fab4fc5ed177f5d90b6c0717f9919',
		'1f4558370012f61bcbea256e56b8eab8',
		'f7e812a88b9b5da0338dbf1ea91ac8d1',
		'a276a060742e1678b59ada70837cb9b6',
		'fd8de85fe5632da7b3e3caa6f93a8433',
		'4d557bcc3103b62bf4c42a00c41bac95',
		'2e146fabfa367f5698621a000266ce4f',
		'3a00330f24080a63826780be83443947',
	);

	/**
	 * "de" for German sites (de_DE, de_AT, de_CH, de_DE_formal …), else "en".
	 */
	public static function site_lang(): string {
		return 0 === strpos( (string) get_locale(), 'de' ) ? 'de' : 'en';
	}

	/**
	 * Language of the person looking at the screen (admin language, else site language).
	 */
	public static function ui_lang(): string {
		return 0 === strpos( (string) determine_locale(), 'de' ) ? 'de' : 'en';
	}

	/**
	 * Whether a preset segment still carries one of its default names (in any language), i.e.
	 * the admin has not renamed it.
	 *
	 * @param string $slug  Slug.
	 * @param string $label Stored label.
	 */
	public static function is_default_label( string $slug, string $label ): bool {
		$defaults = self::default_labels()[ $slug ] ?? null;
		if ( ! $defaults ) {
			return false;
		}
		$norm = static fn( string $v ): string => strtolower( trim( preg_replace( '/\s*\/\s*/', '/', $v ) ) );
		foreach ( $defaults as $name ) {
			if ( $norm( $name ) === $norm( $label ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Name to show: the translated default unless the admin renamed the preset segment.
	 *
	 * @param string $slug  Slug.
	 * @param string $label Stored label.
	 */
	public static function display_label( string $slug, string $label ): string {
		if ( '' === $label || self::is_default_label( $slug, $label ) ) {
			return self::default_labels()[ $slug ][ self::ui_lang() ] ?? $label;
		}
		return $label;
	}

	/**
	 * Default segment names per language.
	 *
	 * @return array<string,array{de:string,en:string}>
	 */
	public static function default_labels(): array {
		return array_merge(
			Industries::segment_labels(),
			array(
				'room_booking'    => array(
					'de' => 'Zimmeranfrage',
					'en' => 'Room booking',
				),
				'wedding_event'   => array(
					'de' => 'Hochzeit/Feier',
					'en' => 'Wedding/Event',
				),
				'group_mice'      => array(
					'de' => 'Gruppe/Tagung',
					'en' => 'Group/MICE',
				),
				'restaurant'      => array(
					'de' => 'Restaurant/Tisch',
					'en' => 'Restaurant/Table',
				),
				'complaint'       => array(
					'de' => 'Beschwerde',
					'en' => 'Complaint',
				),
				'job_application' => array(
					'de' => 'Bewerbung',
					'en' => 'Job application',
				),
				'other'           => array(
					'de' => 'Sonstiges',
					'en' => 'Other',
				),
				'spam'            => array(
					'de' => 'Spam',
					'en' => 'Spam',
				),
				'support'         => array(
					'de' => 'Support',
					'en' => 'Support',
				),
				'sales'           => array(
					'de' => 'Verkaufsanfrage',
					'en' => 'Sales inquiry',
				),
			)
		);
	}

	/**
	 * Stored segments (falls back to the hotel preset). Older stored data is normalised on read.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, null );
		if ( ! is_array( $stored ) || ! $stored ) {
			return self::extended( self::for_industry( 'hotel' ) );
		}
		foreach ( $stored as &$seg ) {
			if ( ! is_array( $seg ) ) {
				continue;
			}
			$seg['label']  = self::display_label( (string) ( $seg['slug'] ?? '' ), (string) ( $seg['label'] ?? '' ) );
			$seg['hidden'] = ! empty( $seg['hidden'] );
			$seg['preset'] = isset( self::default_labels()[ $seg['slug'] ?? '' ] );
			if ( ! array_key_exists( 'specific', $seg ) ) {
				$seg['specific'] = in_array( $seg['slug'] ?? '', self::SPECIFIC_DEFAULT, true );
			}
			if ( ! isset( $seg['templates'] ) ) {
				$seg['templates'] = self::templates_from_legacy( $seg );
			}
			$seg['templates'] = self::refresh_untouched( (string) ( $seg['slug'] ?? '' ), (array) $seg['templates'] );
			// v0.2 default colours → the v0.3 palette (colours the hotel picked are kept).
			if ( isset( self::LEGACY_COLORS[ $seg['slug'] ?? '' ] ) && strtolower( (string) ( $seg['color'] ?? '' ) ) === self::LEGACY_COLORS[ $seg['slug'] ] ) {
				$preset       = self::default_segment( (string) $seg['slug'] );
				$seg['color'] = $preset ? $preset['color'] : $seg['color'];
			}
		}
		unset( $seg );
		return self::extended( $stored );
	}

	/**
	 * Segments with the values of extensions.
	 *
	 * @param array<int,array<string,mixed>> $segments Segments.
	 * @return array<int,array<string,mixed>>
	 */
	private static function extended( array $segments ): array {
		/**
		 * Filters the segments as Inquiry Inbox uses them (extensions add their own keys).
		 *
		 * @param array $segments Segments.
		 */
		return array_values( (array) apply_filters( 'inquiry_inbox_segments', $segments ) );
	}

	/**
	 * Sanitises and saves segments.
	 *
	 * @param array<int,array<string,mixed>> $segments Segments.
	 * @return array<int,array<string,mixed>>
	 */
	public static function save( array $segments ): array {
		$clean = self::sanitize( $segments );
		update_option( self::OPTION, $clean );
		\InquiryInbox\Support\ReplyTargets::flush();
		return $clean;
	}

	/**
	 * Slug → label map.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		$out = array();
		foreach ( self::get() as $s ) {
			$out[ $s['slug'] ] = $s['label'];
		}
		return $out;
	}

	/**
	 * Single segment by slug.
	 *
	 * @param string $slug Slug.
	 * @return array<string,mixed>|null
	 */
	public static function find( string $slug ): ?array {
		foreach ( self::get() as $s ) {
			if ( $s['slug'] === $slug ) {
				return $s;
			}
		}
		return null;
	}

	/**
	 * Sanitises a list of segments and guarantees the system segments exist.
	 *
	 * @param array<int,array<string,mixed>> $segments Raw segments.
	 * @return array<int,array<string,mixed>>
	 */
	public static function sanitize( array $segments ): array {
		$out   = array();
		$slugs = array();
		foreach ( $segments as $seg ) {
			if ( ! is_array( $seg ) ) {
				continue;
			}
			$label = sanitize_text_field( (string) ( $seg['label'] ?? '' ) );
			$slug  = sanitize_key( (string) ( $seg['slug'] ?? '' ) );
			if ( '' === $slug ) {
				$slug = sanitize_key( str_replace( '-', '_', sanitize_title( $label ) ) );
			}
			if ( '' === $slug || '' === $label || isset( $slugs[ $slug ] ) ) {
				continue;
			}
			$slugs[ $slug ] = true;

			$templates = isset( $seg['templates'] ) && is_array( $seg['templates'] ) ? $seg['templates'] : self::templates_from_legacy( $seg );
			$clean_tpl = array();
			foreach ( self::LANGUAGES as $lang ) {
				$clean_tpl[ $lang ] = array(
					'subject' => sanitize_text_field( (string) ( $templates[ $lang ]['subject'] ?? '' ) ),
					'body'    => sanitize_textarea_field( (string) ( $templates[ $lang ]['body'] ?? '' ) ),
				);
			}

			$color = sanitize_hex_color( (string) ( $seg['color'] ?? '' ) );
			$out[] = array(
				'slug'          => substr( $slug, 0, 64 ),
				'label'         => substr( $label, 0, 100 ),
				'color'         => $color ? $color : '#5B6474',
				'keywords'      => self::clean_list( $seg['keywords'] ?? array() ),
				'form_match'    => self::clean_list( $seg['form_match'] ?? array() ),
				'field_match'   => self::clean_list( $seg['field_match'] ?? array() ),
				'assignee_id'   => absint( $seg['assignee_id'] ?? 0 ),
				'specific'      => array_key_exists( 'specific', $seg ) ? ! empty( $seg['specific'] ) : in_array( $slug, self::SPECIFIC_DEFAULT, true ),
				'hidden'        => ! in_array( $slug, self::SYSTEM, true ) && ! empty( $seg['hidden'] ),
				'reply_minutes' => min( 10080, absint( $seg['reply_minutes'] ?? 0 ) ),
				'templates'     => $clean_tpl,
			);

			/**
			 * Filters one sanitised segment before it is saved (extensions keep their own keys).
			 *
			 * @param array $clean Sanitised segment.
			 * @param array $raw   Submitted segment.
			 */
			$out[ count( $out ) - 1 ] = (array) apply_filters( 'inquiry_inbox_sanitize_segment', $out[ count( $out ) - 1 ], $seg );
		}

		foreach ( self::SYSTEM as $system ) {
			if ( ! isset( $slugs[ $system ] ) ) {
				$out[] = self::system_segment( $system, self::site_lang() );
			}
		}
		return $out;
	}

	/**
	 * Segment preset for an industry.
	 *
	 * @param string      $industry "hotel" or "generic".
	 * @param string|null $lang     "de" or "en" for segment names (default: site language).
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_industry( string $industry, ?string $lang = null ): array {
		return self::for_industries( array( $industry ), $lang );
	}

	/**
	 * Segments of one or more industries (merged), plus Other and Spam.
	 *
	 * @param string[]    $industries Industry IDs (see Industries::IDS).
	 * @param string|null $lang       "de" or "en" for segment names (default: site language).
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_industries( array $industries, ?string $lang = null ): array {
		$lang       = $lang ?? self::site_lang();
		$industries = Industries::sanitize( $industries );
		$industries = $industries ? $industries : array( 'hotel' );
		$segments   = Industries::segments( $industries, $lang );
		$segments[] = self::system_segment( 'other', $lang );
		$segments[] = self::system_segment( 'spam', $lang );
		/**
		 * Filters a segment preset.
		 *
		 * @param array  $segments Segments.
		 * @param string $industry Industries, comma-separated.
		 */
		return self::sanitize( (array) apply_filters( 'inquiry_inbox_segment_preset', $segments, implode( ',', $industries ) ) );
	}

	/**
	 * Switches to a set of industries without losing anything: segments of the chosen
	 * industries are added (or shown again; your edits are kept), preset segments of industries
	 * no longer chosen are hidden – not deleted – so existing inquiries keep them. Own segments
	 * stay as they are. Returns what changed.
	 *
	 * @param string[] $industries Industry IDs.
	 * @return array{added:string[],shown:string[],hidden:string[]}
	 */
	public static function apply_industries( array $industries ): array {
		$industries = Industries::sanitize( $industries );
		$industries = $industries ? $industries : array( 'hotel' );
		$wanted     = array();
		foreach ( self::for_industries( $industries ) as $seg ) {
			$wanted[ $seg['slug'] ] = $seg;
		}
		$industry_slugs = array_keys( Industries::definitions( 'en' ) );
		$current        = self::get();
		$have           = array_column( $current, 'slug' );
		$changes        = array(
			'added'  => array(),
			'shown'  => array(),
			'hidden' => array(),
		);
		foreach ( $current as &$seg ) {
			$slug = (string) $seg['slug'];
			if ( in_array( $slug, self::SYSTEM, true ) ) {
				continue;
			}
			if ( isset( $wanted[ $slug ] ) ) {
				if ( ! empty( $seg['hidden'] ) ) {
					$seg['hidden']      = false;
					$changes['shown'][] = $slug;
				}
				if ( empty( $seg['reply_minutes'] ) && ! empty( $wanted[ $slug ]['reply_minutes'] ) ) {
					$seg['reply_minutes'] = $wanted[ $slug ]['reply_minutes'];
				}
			} elseif ( in_array( $slug, $industry_slugs, true ) && empty( $seg['hidden'] ) ) {
				$seg['hidden']       = true;
				$changes['hidden'][] = $slug;
			}
		}
		unset( $seg );
		// New segments go before the existing ones of the same industries, system segments last.
		$own    = array_values( array_filter( $current, static fn( $x ) => ! in_array( $x['slug'], self::SYSTEM, true ) ) );
		$system = array_values( array_filter( $current, static fn( $x ) => in_array( $x['slug'], self::SYSTEM, true ) ) );
		$new    = array();
		foreach ( $wanted as $slug => $seg ) {
			if ( ! in_array( $slug, $have, true ) && ! in_array( $slug, self::SYSTEM, true ) ) {
				$new[]              = $seg;
				$changes['added'][] = $slug;
			}
		}
		self::save( array_merge( $new, $own, $system ) );
		\InquiryInbox\Settings::update(
			array(
				'industries' => $industries,
				'industry'   => $industries[0],
			)
		);

		/**
		 * Fires after the segments were adjusted to the chosen industries.
		 *
		 * @param string[] $industries Industry IDs, main industry first.
		 */
		do_action( 'inquiry_inbox_industries_applied', $industries );
		return $changes;
	}

	/**
	 * The hotel and general segment definitions (shared by several industries).
	 *
	 * @param string $lang de|en.
	 * @param bool   $hotel_first Hotel wording for shared segments (complaint, job application).
	 * @return array<int,array<string,mixed>>
	 */
	public static function base_definitions( string $lang, bool $hotel_first = true ): array {
		$out = array();
		// Shared slugs (complaint, job application): the first set wins.
		$sets = $hotel_first ? array( self::hotel( $lang ), self::generic( $lang ) ) : array( self::generic( $lang ), self::hotel( $lang ) );
		foreach ( array_merge( ...$sets ) as $seg ) {
			if ( ! isset( $out[ $seg['slug'] ] ) ) {
				$out[ $seg['slug'] ] = $seg;
			}
		}
		return array_values( $out );
	}

	/**
	 * Default templates of a preset segment, per language.
	 *
	 * @param string $slug Segment slug.
	 * @return array<string,array{subject:string,body:string}>|null
	 */
	public static function default_templates( string $slug ): ?array {
		$seg = self::default_segment( $slug );
		return $seg ? $seg['templates'] : null;
	}

	/**
	 * The preset definition of a slug (English labels), or null.
	 *
	 * @param string $slug Slug.
	 * @return array<string,mixed>|null
	 */
	private static function default_segment( string $slug ): ?array {
		foreach ( array_merge( self::hotel( 'en' ), self::generic( 'en' ), array( self::system_segment( 'other', 'en' ), self::system_segment( 'spam', 'en' ) ) ) as $seg ) {
			if ( $seg['slug'] === $slug ) {
				return $seg;
			}
		}
		return null;
	}

	/**
	 * Converts a v0.1/v0.2 single "template" into per-language templates: the old text goes to the
	 * site language, the other language gets the preset text.
	 *
	 * @param array<string,mixed> $seg Segment.
	 * @return array<string,array{subject:string,body:string}>
	 */
	public static function templates_from_legacy( array $seg ): array {
		$defaults = self::default_templates( (string) ( $seg['slug'] ?? '' ) ) ?? array(
			'de_DE' => array(
				'subject' => '',
				'body'    => '',
			),
			'en_US' => array(
				'subject' => '',
				'body'    => '',
			),
		);
		if ( ! empty( $seg['template']['body'] ) && ! self::is_legacy_default( (string) $seg['template']['body'] ) ) {
			$site = 'de' === self::site_lang() ? 'de_DE' : 'en_US';
			// Old texts used {agent}/{site} in a hand-written signature; keep them as they are.
			$defaults[ $site ] = array(
				'subject' => (string) ( $seg['template']['subject'] ?? '' ),
				'body'    => (string) $seg['template']['body'],
			);
		}
		return $defaults;
	}

	/**
	 * Whether a template body is an unchanged v0.2 default.
	 *
	 * @param string $body Body.
	 */
	private static function is_legacy_default( string $body ): bool {
		return in_array( md5( trim( str_replace( "\r", '', $body ) ) ), self::LEGACY_DEFAULT_BODIES, true );
	}

	/**
	 * Replaces unchanged v0.2 default texts with the current defaults.
	 *
	 * @param string                                            $slug      Segment slug.
	 * @param array<string,array{subject?:string,body?:string}> $templates Templates per language.
	 * @return array<string,array{subject?:string,body?:string}>
	 */
	private static function refresh_untouched( string $slug, array $templates ): array {
		$defaults = null;
		foreach ( $templates as $lang => $tpl ) {
			if ( self::is_legacy_default( (string) ( $tpl['body'] ?? '' ) ) ) {
				$defaults = $defaults ?? self::default_templates( $slug );
				if ( isset( $defaults[ $lang ] ) ) {
					$templates[ $lang ] = $defaults[ $lang ];
				}
			}
		}
		return $templates;
	}

	/**
	 * Builds one preset segment.
	 *
	 * @param string                                 $slug        Slug.
	 * @param string                                 $lang        "de" or "en".
	 * @param string                                 $color       Colour.
	 * @param string[]                               $keywords    Keywords.
	 * @param string[]                               $form_match  Form name rules.
	 * @param string[]                               $field_match Field rules.
	 * @param array<string,array{0:string,1:string}> $tpl Subject/body per language (body without greeting and signature).
	 * @return array<string,mixed>
	 */
	public static function make( string $slug, string $lang, string $color, array $keywords, array $form_match, array $field_match, array $tpl ): array {
		$labels    = self::default_labels();
		$templates = array();
		foreach ( $tpl as $locale => $pair ) {
			$templates[ $locale ] = array(
				'subject' => $pair[0],
				'body'    => self::greeting( $locale ) . "\n\n" . str_replace( '\n', "\n", $pair[1] ) . "\n\n{signature}",
			);
		}
		return array(
			'slug'        => $slug,
			'label'       => $labels[ $slug ][ $lang ] ?? $slug,
			'color'       => $color,
			'keywords'    => $keywords,
			'form_match'  => $form_match,
			'field_match' => $field_match,
			'assignee_id' => 0,
			'specific'    => in_array( $slug, self::SPECIFIC_DEFAULT, true ),
			'templates'   => $templates,
		);
	}

	/**
	 * Hotel preset. Order = tie-break priority.
	 *
	 * @param string $lang "de" or "en".
	 * @return array<int,array<string,mixed>>
	 */
	private static function hotel( string $lang ): array {
		return array(
			self::make(
				'job_application',
				$lang,
				'#475467',
				array( 'bewerb*', 'lebenslauf', 'stelle*', 'stellenanzeige', 'ausbildung*', 'praktikum*', 'karriere', 'job', 'jobs', 'vacancy', 'vacancies', 'application', 'cv', 'resume', 'career*', 'internship' ),
				array( 'job*', 'karriere', 'bewerbung*', 'career*' ),
				array( 'lebenslauf', 'cv', 'resume', 'stelle' ),
				array(
					'de_DE' => array( 'Ihre Bewerbung', 'vielen Dank für Ihre Bewerbung und Ihr Interesse an einer Mitarbeit in unserem Team. Wir prüfen Ihre Unterlagen sorgfältig und melden uns in Kürze bei Ihnen.' ),
					'en_US' => array( 'Your application', 'Thank you for your application and your interest in joining our team. We will review your documents carefully and get back to you shortly.' ),
				)
			),
			self::make(
				'complaint',
				$lang,
				'#B42318',
				array( 'beschwerde*', 'reklamation*', 'unzufrieden', 'enttauscht', 'enttauschend', 'schmutzig', 'unfreundlich', 'erstattung', 'ruckerstattung', 'complaint*', 'complain', 'disappointed', 'disappointing', 'unacceptable', 'dirty', 'rude', 'refund', 'terrible', 'worst' ),
				array( 'feedback', 'beschwerde*' ),
				array(),
				array(
					'de_DE' => array( 'Ihr Feedback', 'vielen Dank, dass Sie sich die Zeit genommen haben, uns von Ihrem Aufenthalt zu berichten. Es tut uns aufrichtig leid, dass nicht alles Ihren Erwartungen entsprochen hat. Wir gehen der Sache nach und melden uns persönlich bei Ihnen.' ),
					'en_US' => array( 'Your feedback', 'Thank you for taking the time to tell us about your stay. We are truly sorry that not everything met your expectations. We are looking into this and will get back to you personally.' ),
				)
			),
			self::make(
				'wedding_event',
				$lang,
				'#5B3BA8',
				array( 'hochzeit*', 'heiraten', 'trauung', 'standesamt*', 'braut*', 'polterabend', 'geburtstag*', 'jubilaum', 'taufe', 'kommunion', 'konfirmation', 'firmung', 'familienfeier', 'feier', 'party', 'wedding*', 'marry', 'married', 'bride', 'groom', 'birthday', 'anniversary', 'christening', 'celebration', 'private event', 'event location' ),
				array( 'hochzeit*', 'wedding*', 'event*', 'feier*', 'veranstaltung*' ),
				array( 'anlass', 'occasion', 'event type', 'art der feier', 'hochzeitsdatum', 'wedding date' ),
				array(
					'de_DE' => array( 'Ihre Feier am {arrival}', 'vielen Dank, dass Sie unser Haus für Ihre Feier in Betracht ziehen. Sehr gerne richten wir Ihre Veranstaltung für {guests} Gäste am {arrival} aus. Wann passt Ihnen ein kurzes Telefonat, damit wir Ihre Wünsche im Detail besprechen können?' ),
					'en_US' => array( 'Your celebration on {arrival}', 'Thank you for considering us for your celebration. We would love to host your event for {guests} guests on {arrival}. When would suit you for a short call, so we can discuss your wishes in detail?' ),
				)
			),
			self::make(
				'group_mice',
				$lang,
				'#1F6B52',
				array( 'tagung*', 'seminar*', 'konferenz*', 'kongress', 'meeting*', 'workshop*', 'gruppe*', 'gruppenreise', 'reisegruppe', 'firmenfeier', 'firmenevent', 'weihnachtsfeier', 'incentive', 'mice', 'offsite', 'klausur*', 'teilnehmer', 'conference', 'group', 'groups', 'team event', 'delegates', 'participants', 'meeting room', 'breakout', 'company event', 'christmas party' ),
				array( 'tagung*', 'seminar*', 'meeting*', 'mice', 'group*', 'gruppe*', 'conference*' ),
				array( 'firma', 'company', 'unternehmen', 'teilnehmer', 'participants', 'raum', 'room setup', 'bestuhlung' ),
				array(
					'de_DE' => array( 'Ihre Gruppen- und Tagungsanfrage', 'vielen Dank für Ihre Anfrage für {guests} Teilnehmende vom {arrival} bis {departure}. Wir stellen Ihnen ein individuelles Angebot mit Zimmern, Tagungsräumen und Verpflegung zusammen und senden es Ihnen in Kürze zu.' ),
					'en_US' => array( 'Your group and meeting request', 'Thank you for your request for {guests} participants from {arrival} to {departure}. We are preparing a tailored offer including rooms, meeting space and catering and will send it to you shortly.' ),
				)
			),
			self::make(
				'restaurant',
				$lang,
				'#8A4B0C',
				array( 'tisch', 'tischreservierung', 'restaurant', 'abendessen', 'mittagessen', 'brunch', 'menu', 'speisekarte', 'dinner', 'lunch', 'table', 'reserve a table', 'book a table' ),
				array( 'restaurant*', 'tisch*', 'table*' ),
				array( 'uhrzeit', 'time', 'tisch', 'table' ),
				array(
					'de_DE' => array( 'Ihre Tischreservierung', 'vielen Dank für Ihre Reservierungsanfrage für {guests} Personen am {arrival}. Gerne bestätigen wir Ihnen Ihren Tisch und freuen uns auf Ihren Besuch.' ),
					'en_US' => array( 'Your table reservation', 'Thank you for your reservation request for {guests} people on {arrival}. We are happy to confirm your table and look forward to your visit.' ),
				)
			),
			self::make(
				'room_booking',
				$lang,
				'#1D5FD1',
				array( '*zimmer', 'zimmer*', 'ubernachtung*', 'nacht', 'nachte', 'aufenthalt', 'buchung', 'buchen', 'verfugbarkeit', 'verfugbar', 'suite', 'fruhstuck', 'halbpension', 'room', 'rooms', 'night', 'nights', 'stay', 'booking', 'book', 'availability', 'available', 'double room', 'single room', 'breakfast', 'half board', 'check in', 'check out' ),
				array( 'buchung*', 'booking*', 'zimmer*', 'room*' ),
				array( 'anreise', 'abreise', 'arrival', 'departure', 'check in', 'check out', 'zimmer*', 'room*', 'nachte', 'nights' ),
				array(
					'de_DE' => array( 'Ihr Aufenthalt vom {arrival} bis {departure}', 'vielen Dank für Ihre Anfrage für {guests} Personen vom {arrival} bis {departure}. Gerne bieten wir Ihnen Folgendes an:\n\n…\n\nWir freuen uns darauf, Sie bei uns begrüßen zu dürfen.' ),
					'en_US' => array( 'Your stay from {arrival} to {departure}', 'Thank you for your inquiry for {guests} guests from {arrival} to {departure}. We are happy to offer you the following:\n\n…\n\nWe look forward to welcoming you.' ),
				)
			),
		);
	}

	/**
	 * Generic business preset.
	 *
	 * @param string $lang "de" or "en".
	 * @return array<int,array<string,mixed>>
	 */
	private static function generic( string $lang ): array {
		return array(
			self::make(
				'job_application',
				$lang,
				'#475467',
				array( 'bewerb*', 'lebenslauf', 'stelle*', 'ausbildung*', 'praktikum*', 'karriere', 'job', 'jobs', 'vacancy', 'application', 'cv', 'resume', 'career*', 'internship' ),
				array( 'job*', 'karriere', 'bewerbung*', 'career*' ),
				array( 'lebenslauf', 'cv', 'resume' ),
				array(
					'de_DE' => array( 'Ihre Bewerbung', 'vielen Dank für Ihre Bewerbung und Ihr Interesse an einer Mitarbeit in unserem Team. Wir prüfen Ihre Unterlagen sorgfältig und melden uns in Kürze bei Ihnen.' ),
					'en_US' => array( 'Your application', 'Thank you for your application and your interest in joining our team. We will review your documents carefully and get back to you shortly.' ),
				)
			),
			self::make(
				'complaint',
				$lang,
				'#B42318',
				array( 'beschwerde*', 'reklamation*', 'unzufrieden', 'enttauscht', 'erstattung', 'complaint*', 'disappointed', 'unacceptable', 'refund' ),
				array( 'feedback', 'beschwerde*' ),
				array(),
				array(
					'de_DE' => array( 'Ihr Feedback', 'vielen Dank, dass Sie sich die Zeit genommen haben, uns Ihre Erfahrung zu schildern. Es tut uns aufrichtig leid, dass nicht alles Ihren Erwartungen entsprochen hat. Wir gehen der Sache nach und melden uns persönlich bei Ihnen.' ),
					'en_US' => array( 'Your feedback', 'Thank you for taking the time to tell us about your experience. We are truly sorry that not everything met your expectations. We are looking into this and will get back to you personally.' ),
				)
			),
			self::make(
				'support',
				$lang,
				'#8A4B0C',
				array( 'support', 'hilfe', 'problem*', 'fehler*', 'funktioniert nicht', 'defekt', 'help', 'issue', 'error', 'not working', 'broken' ),
				array( 'support*', 'hilfe', 'service*' ),
				array( 'kundennummer', 'customer number', 'order number', 'bestellnummer' ),
				array(
					'de_DE' => array( 'Ihre Support-Anfrage', 'vielen Dank für Ihre Nachricht. Wir kümmern uns um Ihr Anliegen und melden uns in Kürze bei Ihnen.' ),
					'en_US' => array( 'Your support request', 'Thank you for contacting us. We are looking into your request and will get back to you shortly.' ),
				)
			),
			self::make(
				'sales',
				$lang,
				'#1D5FD1',
				array( 'angebot*', 'preis*', 'kosten*', 'kaufen', 'bestellen', 'anfrage', 'termin', 'beratung', 'quote', 'price*', 'pricing', 'cost*', 'buy', 'purchase', 'offer', 'demo', 'consultation' ),
				array( 'angebot*', 'quote*', 'sales' ),
				array( 'firma', 'company', 'budget' ),
				array(
					'de_DE' => array( 'Ihre Anfrage', 'vielen Dank für Ihre Anfrage. Gerne erstellen wir Ihnen ein Angebot und melden uns in Kürze bei Ihnen.' ),
					'en_US' => array( 'Your inquiry', 'Thank you for your inquiry. We will prepare an offer for you and get back to you shortly.' ),
				)
			),
		);
	}

	/**
	 * The "other" and "spam" segments.
	 *
	 * @param string $slug "other" or "spam".
	 * @param string $lang "de" or "en".
	 * @return array<string,mixed>
	 */
	private static function system_segment( string $slug, string $lang = 'en' ): array {
		if ( 'spam' === $slug ) {
			$seg              = self::make( 'spam', $lang, '#8A2424', array(), array(), array(), array() );
			$seg['templates'] = array(
				'de_DE' => array(
					'subject' => '',
					'body'    => '',
				),
				'en_US' => array(
					'subject' => '',
					'body'    => '',
				),
			);
			return $seg;
		}
		return self::make(
			'other',
			$lang,
			'#5B6474',
			array(),
			array(),
			array(),
			array(
				'de_DE' => array( 'Ihre Anfrage', 'vielen Dank für Ihre Nachricht. Wir melden uns in Kürze bei Ihnen.' ),
				'en_US' => array( 'Your inquiry', 'Thank you for your message. We will get back to you shortly.' ),
			)
		);
	}

	/**
	 * Template greeting per guest language.
	 *
	 * @param string $locale de_DE or en_US.
	 */
	private static function greeting( string $locale ): string {
		return 'de_DE' === $locale ? 'Guten Tag {name},' : 'Dear {name},';
	}

	/**
	 * Cleans a keyword list (array or comma/newline separated string).
	 *
	 * @param mixed $items Input.
	 * @return string[]
	 */
	private static function clean_list( $items ): array {
		if ( is_string( $items ) ) {
			$items = preg_split( '/[,\n]+/', $items );
		}
		$out = array();
		foreach ( (array) $items as $item ) {
			$item = trim( mb_strtolower( sanitize_text_field( (string) $item ) ) );
			if ( '' !== $item ) {
				$out[] = substr( $item, 0, 100 );
			}
		}
		return array_values( array_unique( array_slice( $out, 0, 200 ) ) );
	}
}
