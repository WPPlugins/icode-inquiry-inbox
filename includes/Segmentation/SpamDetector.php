<?php
/**
 * Spam heuristics.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Segmentation;

use InquiryInbox\Capture\FieldMapper;
use InquiryInbox\Capture\Submission;
use InquiryInbox\Repository\InquiryRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Simple point-based spam check. Score >= threshold (default 3) → spam.
 * Form plugins' own protection (Akismet, reCAPTCHA, Turnstile) runs before capture.
 */
class SpamDetector {

	/**
	 * Inquiries (duplicate check).
	 *
	 * @var InquiryRepository
	 */
	private InquiryRepository $inquiries;

	/**
	 * Constructor.
	 *
	 * @param InquiryRepository $inquiries Inquiries.
	 */
	public function __construct( InquiryRepository $inquiries ) {
		$this->inquiries = $inquiries;
	}

	/**
	 * Checks a submission.
	 *
	 * @param Submission          $s      Submission.
	 * @param array<string,mixed> $mapped Mapped values.
	 * @return array{is_spam:bool,score:int,reasons:string[]}
	 */
	public function check( Submission $s, array $mapped ): array {
		$score   = 0;
		$reasons = array();
		$message = (string) ( $mapped['message'] ?? '' );
		$name    = (string) ( $mapped['name'] ?? '' );
		$email   = (string) ( $mapped['email'] ?? '' );

		// 1. Honeypot-style fields that a human never fills in.
		foreach ( $s->fields as $f ) {
			$k = FieldMapper::normalize( $f['key'] . ' ' . $f['label'] );
			if ( preg_match( '/\b(honeypot|honey|hpot|hp|trap|leave (this )?(field )?(blank|empty)|nicht ausfullen|bitte leer lassen|fax only)\b/', $k ) ) {
				$score    += 5;
				$reasons[] = 'honeypot';
				break;
			}
		}

		// 2. Links.
		$links = preg_match_all( '#(https?://|www\.)#i', $message . ' ' . $name );
		if ( $links >= 3 ) {
			$score    += 3;
			$reasons[] = 'links:' . $links;
		} elseif ( $links >= 1 && mb_strlen( $message ) < 80 ) {
			$score    += 2;
			$reasons[] = 'short_with_link';
		}

		// 3. URL or markup in the name.
		if ( '' !== $name && ( preg_match( '#https?://|www\.|<a\s|\[url#i', $name ) || mb_strlen( $name ) > 80 ) ) {
			$score    += 3;
			$reasons[] = 'name';
		}

		// 4. BBCode / HTML links in message.
		if ( preg_match( '#\[url=|<a\s+href#i', $message ) ) {
			$score    += 2;
			$reasons[] = 'markup';
		}

		// 5. Spam keywords.
		$engine = new RuleEngine();
		$hits   = 0;
		foreach ( self::keywords() as $kw ) {
			if ( null !== $engine->first_hit( array( $kw ), FieldMapper::normalize( $message ) ) ) {
				++$hits;
			}
		}
		if ( $hits ) {
			$score    += min( 4, $hits * 2 );
			$reasons[] = 'keywords:' . $hits;
		}

		// 6. Same email and same message within 5 minutes (double submit or bot).
		if ( '' !== $email ) {
			$since = gmdate( 'Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS );
			foreach ( $this->inquiries->recent_by_email( $email, $since ) as $row ) {
				if ( trim( (string) $row['message'] ) === trim( $message ) ) {
					$score    += 5;
					$reasons[] = 'duplicate:#' . (int) $row['id'];
					break;
				}
			}
		}

		// 7. No way to reply.
		if ( '' === $email && '' === (string) ( $mapped['phone'] ?? '' ) ) {
			++$score;
			$reasons[] = 'no_contact';
		}

		/**
		 * Filters the spam score.
		 *
		 * @param int        $score   Score.
		 * @param Submission $s       Submission.
		 * @param array      $mapped  Mapped values.
		 * @param string[]   $reasons Reasons.
		 */
		$score = (int) apply_filters( 'inquiry_inbox_spam_score', $score, $s, $mapped, $reasons );

		/** Score at which a submission counts as spam. */
		$threshold = (int) apply_filters( 'inquiry_inbox_spam_threshold', 3 );

		return array(
			'is_spam' => $score >= $threshold,
			'score'   => $score,
			'reasons' => $score >= $threshold ? $reasons : array(),
		);
	}

	/**
	 * Spam keywords (wildcard syntax as in segments).
	 *
	 * @return string[]
	 */
	public static function keywords(): array {
		return (array) apply_filters(
			'inquiry_inbox_spam_keywords',
			array( 'seo', 'backlink*', 'guest post*', 'first page of google', 'rank your website', 'web design services', 'crypto*', 'bitcoin', 'forex', 'casino', 'viagra', 'cialis', 'porn*', 'xxx', 'loan', 'loans', 'payday', 'lead generation', 'increase your traffic', 'unsubscribe' )
		);
	}
}
