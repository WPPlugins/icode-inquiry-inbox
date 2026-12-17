<?php
/**
 * Channel classification.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Attribution;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a touch (UTM params, click IDs, referrer) into a channel. Every list and the
 * ordered rule set are filterable.
 */
class ChannelClassifier {

	public const PAID_SEARCH    = 'paid_search';
	public const PAID_SOCIAL    = 'paid_social';
	public const ORGANIC_SEARCH = 'organic_search';
	public const ORGANIC_SOCIAL = 'organic_social';
	public const EMAIL          = 'email';
	public const REFERRAL       = 'referral';
	public const OTHER          = 'other';
	public const DIRECT         = 'direct';
	public const UNKNOWN        = 'unknown';

	/**
	 * Channel labels.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		return array(
			self::PAID_SEARCH    => __( 'Paid search', 'icode-inquiry-inbox' ),
			self::PAID_SOCIAL    => __( 'Paid social', 'icode-inquiry-inbox' ),
			self::ORGANIC_SEARCH => __( 'Organic search', 'icode-inquiry-inbox' ),
			self::ORGANIC_SOCIAL => __( 'Organic social', 'icode-inquiry-inbox' ),
			self::EMAIL          => __( 'Email', 'icode-inquiry-inbox' ),
			self::REFERRAL       => __( 'Referral', 'icode-inquiry-inbox' ),
			self::OTHER          => __( 'Other campaign', 'icode-inquiry-inbox' ),
			self::DIRECT         => __( 'Direct', 'icode-inquiry-inbox' ),
			self::UNKNOWN        => __( 'No data', 'icode-inquiry-inbox' ),
			'phone'              => __( 'Phone', 'icode-inquiry-inbox' ),
			'walk_in'            => __( 'Walk-in', 'icode-inquiry-inbox' ),
			'direct_email'       => __( 'Email to the hotel', 'icode-inquiry-inbox' ),
			'offline'            => __( 'Other (offline)', 'icode-inquiry-inbox' ),
		);
	}

	/**
	 * Classifies a touch. Null (no cookie at all, e.g. no consent or script blocked) → "unknown".
	 *
	 * @param array<string,mixed>|null $touch Expanded touch from CookieReader.
	 */
	public function classify( ?array $touch ): string {
		if ( null === $touch ) {
			return self::UNKNOWN;
		}

		$ctx = $this->context( $touch );

		$channel = self::DIRECT;
		foreach ( $this->rules() as $rule ) {
			if ( isset( $rule['channel'], $rule['test'] ) && is_callable( $rule['test'] ) && call_user_func( $rule['test'], $ctx, $touch ) ) {
				$channel = (string) $rule['channel'];
				break;
			}
		}

		/**
		 * Filters the final channel.
		 *
		 * @param string $channel Channel slug.
		 * @param array  $touch   Touch.
		 * @param array  $ctx     Derived context (source, medium, ref_host, flags).
		 */
		return sanitize_key( (string) apply_filters( 'inquiry_inbox_channel', $channel, $touch, $ctx ) );
	}

	/**
	 * Ordered rules: first match wins. If none matches, the channel is "direct".
	 *
	 * @return array<int,array{channel:string,test:callable}>
	 */
	public function rules(): array {
		$rules = array(
			array(
				'channel' => self::PAID_SEARCH,
				'test'    => static fn( $c ) => $c['google_click'] || $c['ms_click'],
			),
			array(
				'channel' => self::PAID_SOCIAL,
				'test'    => static fn( $c ) => $c['fb_click'] || ( $c['paid_medium'] && ( $c['social_source'] || $c['social_ref'] ) ),
			),
			array(
				'channel' => self::PAID_SEARCH,
				'test'    => static fn( $c ) => $c['paid_medium'],
			),
			array(
				'channel' => self::EMAIL,
				'test'    => static fn( $c ) => $c['email_medium'] || $c['webmail_ref'],
			),
			array(
				'channel' => self::ORGANIC_SEARCH,
				'test'    => static fn( $c ) => $c['search_ref'] || 'organic' === $c['medium'],
			),
			array(
				'channel' => self::ORGANIC_SOCIAL,
				'test'    => static fn( $c ) => $c['social_ref'] || $c['social_medium'] || ( '' === $c['medium'] && $c['social_source'] ),
			),
			array(
				'channel' => self::REFERRAL,
				'test'    => static fn( $c ) => '' !== $c['ref_host'] || 'referral' === $c['medium'],
			),
			array(
				'channel' => self::OTHER,
				'test'    => static fn( $c ) => $c['tagged'],
			),
		);

		/**
		 * Filters the ordered channel rules. Each test receives ($ctx, $touch) and returns bool.
		 * Example: array_unshift( $rules, array( 'channel' => 'ota', 'test' => fn( $c ) => 'booking.com' === $c['ref_host'] ) ).
		 *
		 * @param array<int,array{channel:string,test:callable}> $rules Rules.
		 */
		return array_values( (array) apply_filters( 'inquiry_inbox_channel_rules', $rules ) );
	}

	/**
	 * Derived flags used by the rules.
	 *
	 * @param array<string,mixed> $t Touch.
	 * @return array<string,mixed>
	 */
	public function context( array $t ): array {
		$source   = strtolower( (string) ( $t['utm_source'] ?? '' ) );
		$medium   = strtolower( (string) ( $t['utm_medium'] ?? '' ) );
		$ref_host = '';
		if ( ! empty( $t['referrer'] ) ) {
			$ref_host = strtolower( (string) wp_parse_url( (string) $t['referrer'], PHP_URL_HOST ) );
			$ref_host = (string) preg_replace( '/^www\./', '', $ref_host );
		}

		$paid_mediums   = (array) apply_filters( 'inquiry_inbox_paid_mediums', array( 'cpc', 'ppc', 'paid', 'paidsearch', 'paid_search', 'paid-search', 'sem', 'paid_social', 'paidsocial', 'paid-social', 'social_paid', 'cpm', 'display' ) );
		$email_mediums  = (array) apply_filters( 'inquiry_inbox_email_mediums', array( 'email', 'e-mail', 'e_mail', 'newsletter', 'mail', 'mailing' ) );
		$social_mediums = array( 'social', 'social-media', 'social_media', 'sm', 'organic_social', 'social-network' );

		return array(
			'source'        => $source,
			'medium'        => $medium,
			'ref_host'      => $ref_host,
			'tagged'        => '' !== $source || '' !== $medium || ! empty( $t['utm_campaign'] ),
			'google_click'  => ! empty( $t['gclid'] ) || ! empty( $t['gbraid'] ) || ! empty( $t['wbraid'] ),
			'ms_click'      => ! empty( $t['msclkid'] ),
			'fb_click'      => ! empty( $t['fbclid'] ),
			'paid_medium'   => in_array( $medium, $paid_mediums, true ),
			'email_medium'  => in_array( $medium, $email_mediums, true ),
			'social_medium' => in_array( $medium, $social_mediums, true ),
			'social_source' => '' !== $source && self::host_in_list( $source, self::social_networks(), true ),
			'social_ref'    => '' !== $ref_host && self::host_in_list( $ref_host, self::social_networks() ),
			'search_ref'    => '' !== $ref_host && self::host_in_list( $ref_host, self::search_engines() ) && ! self::host_in_list( $ref_host, self::webmail_hosts() ),
			'webmail_ref'   => '' !== $ref_host && self::host_in_list( $ref_host, self::webmail_hosts() ),
		);
	}

	/**
	 * Search engine hosts ("google." matches any TLD).
	 *
	 * @return string[]
	 */
	public static function search_engines(): array {
		return (array) apply_filters(
			'inquiry_inbox_search_engines',
			array( 'google.', 'bing.com', 'duckduckgo.com', 'ecosia.org', 'yahoo.', 'search.yahoo.com', 'yandex.', 'baidu.com', 'startpage.com', 'qwant.com', 'search.brave.com', 'suche.t-online.de', 'suche.web.de', 'suche.gmx.net', 'ask.com' )
		);
	}

	/**
	 * Social network hosts / sources.
	 *
	 * @return string[]
	 */
	public static function social_networks(): array {
		return (array) apply_filters(
			'inquiry_inbox_social_networks',
			array( 'facebook.com', 'fb.com', 'facebook', 'fb', 'meta', 'instagram.com', 'instagram', 'ig', 'linkedin.com', 'lnkd.in', 'linkedin', 'tiktok.com', 'tiktok', 't.co', 'twitter.com', 'x.com', 'twitter', 'pinterest.', 'pinterest', 'youtube.com', 'youtube', 'reddit.com', 'threads.net', 'xing.com', 'xing' )
		);
	}

	/**
	 * Webmail hosts (count as Email).
	 *
	 * @return string[]
	 */
	public static function webmail_hosts(): array {
		return (array) apply_filters( 'inquiry_inbox_webmail_hosts', array( 'mail.google.com', 'outlook.live.com', 'outlook.office.com', 'outlook.office365.com', 'mail.yahoo.com', 'navigator.web.de', 'navigator.gmx.net', 'email.t-online.de', 'mail.proton.me' ) );
	}

	/**
	 * Whether a host matches an entry. Entries ending in "." match any TLD ("google." ⇒ google.de).
	 *
	 * @param string   $host   Host or source.
	 * @param string[] $entries Entries.
	 * @param bool     $exact_words Also accept plain words (for utm_source values like "facebook").
	 */
	public static function host_in_list( string $host, array $entries, bool $exact_words = false ): bool {
		foreach ( $entries as $entry ) {
			$entry = strtolower( (string) $entry );
			if ( '' === $entry ) {
				continue;
			}
			if ( $host === $entry ) {
				return true;
			}
			if ( '.' === substr( $entry, -1 ) ) {
				// "google." matches google.de, www.google.co.uk, news.google.com.
				if ( preg_match( '/(^|\.)' . preg_quote( $entry, '/' ) . '[a-z.]+$/', $host ) ) {
					return true;
				}
				continue;
			}
			if ( false !== strpos( $entry, '.' ) && substr( $host, -strlen( $entry ) - 1 ) === '.' . $entry ) {
				return true;
			}
			if ( $exact_words && false === strpos( $entry, '.' ) && $host === $entry ) {
				return true;
			}
		}
		return false;
	}
}
