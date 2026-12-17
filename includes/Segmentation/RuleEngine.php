<?php
/**
 * Rule-based segmentation by scoring.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Segmentation;

use InquiryInbox\Capture\FieldMapper;
use InquiryInbox\Capture\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Every segment gets a score; the highest wins, ties go to the segment higher in the list.
 *
 *   Keyword in the message              10 points per distinct matched word (max. 3 words)
 *   Keyword in a subject-like field      5 points ("Betreff", "Subject", "Thema", "Anliegen")
 *   Keyword in another answer            3 points (selects, other text fields)
 *   "specific topic" segment bonus      +30 if a keyword matched in the message or subject
 *   field name or label                  2 points per match (max. 2)
 *   form name                            1 point (tie-breaker only)
 *
 * What the guest wrote in the message beats everything else: a job application sent through
 * the form "Anfrage Zimmer" is a Job application. A segment needs at least MIN_SCORE points or a
 * matching form-name rule, otherwise the inquiry goes to "other". The reason names the field that matched; when the
 * winner found nothing in a non-empty message, the reason is marked "weak" (shown as uncertain).
 * Spam keywords are checked first.
 */
class RuleEngine {

	public const KEYWORD_POINTS = 10;
	public const KEYWORD_MAX    = 3;
	public const SPECIFIC_BONUS = 30;
	public const FIELD_POINTS   = 2;
	public const FIELD_MAX      = 2;
	public const FORM_POINTS    = 1;
	public const SUBJECT_POINTS = 5;
	public const ANSWER_POINTS  = 3;
	public const MIN_SCORE      = 3;

	/**
	 * Labels or keys of subject-like fields (normalised).
	 */
	private const SUBJECT_WORDS = array( 'subject', 'betreff', 'thema', 'anliegen', 'topic', 'regarding', 'worum geht es', 'art der anfrage', 'anfrageart' );

	/**
	 * Field types whose values are searched for keywords.
	 */
	private const TEXT_TYPES = array( 'text', 'textarea', 'select', 'radio', 'checkbox', 'name', 'hidden' );

	/**
	 * Compiled regex cache.
	 *
	 * @var array<string,string>
	 */
	private array $regex = array();

	/**
	 * Finds the segment for a submission.
	 *
	 * @param Submission          $s         Submission.
	 * @param array<string,mixed> $mapped    Mapped values (message, name, email).
	 * @param bool                $skip_spam Ignore the spam segment.
	 * @return array{slug:string,assignee_id:int,reason:array<string,mixed>}
	 */
	public function match( Submission $s, array $mapped, bool $skip_spam = false ): array {
		$segments = Presets::get();
		$message  = FieldMapper::normalize( (string) ( $mapped['message'] ?? '' ) );
		$answers  = $this->answers( $s, $mapped );
		$all_ans  = implode( ' | ', array_column( $answers, 'text' ) );
		$form     = FieldMapper::normalize( $s->form_name );
		$fields   = implode( ' | ', array_map( static fn( $f ) => FieldMapper::normalize( $f['key'] ) . ' ' . FieldMapper::normalize( $f['label'] ), $s->fields ) );

		// Spam keywords always win.
		if ( ! $skip_spam ) {
			foreach ( $segments as $seg ) {
				if ( 'spam' !== $seg['slug'] ) {
					continue;
				}
				$sources = array_merge(
					array(
						array(
							'where' => 'message',
							'label' => '',
							'text'  => $message,
						),
					),
					$answers
				);
				foreach ( $sources as $src ) {
					$hit = $this->first_hit( (array) $seg['keywords'], $src['text'] );
					if ( null !== $hit ) {
						return $this->result(
							$seg,
							100,
							array(
								array(
									'type'  => 'keyword',
									'value' => $hit,
									'where' => $src['where'],
									'field' => $src['label'],
								),
							),
							null
						);
					}
				}
			}
		}

		$scored = array();
		foreach ( $segments as $index => $seg ) {
			// System segments are fallbacks; hidden segments take no new inquiries.
			if ( in_array( $seg['slug'], Presets::SYSTEM, true ) || ! empty( $seg['hidden'] ) ) {
				continue;
			}
			$score   = 0;
			$matches = array();

			$keyword_hits = 0;
			$strong       = false;
			$seen_words   = array();
			foreach ( (array) $seg['keywords'] as $kw ) {
				if ( $keyword_hits >= self::KEYWORD_MAX ) {
					break;
				}
				$hit = null;
				if ( '' !== $message ) {
					$word = $this->matched_word( (string) $kw, $message );
					$hit  = null !== $word ? array( 'message', '', $word, self::KEYWORD_POINTS ) : null;
				}
				if ( null === $hit && '' !== $all_ans ) {
					foreach ( $answers as $a ) {
						$word = $this->matched_word( (string) $kw, $a['text'] );
						if ( null !== $word ) {
							$hit = array( $a['where'], $a['label'], $word, 'subject' === $a['where'] ? self::SUBJECT_POINTS : self::ANSWER_POINTS );
							break;
						}
					}
				}
				// "zimmer*" and "*zimmer" both match "zimmer": count each matched word once.
				if ( null !== $hit && ! isset( $seen_words[ $hit[2] ] ) ) {
					$seen_words[ $hit[2] ] = true;
					++$keyword_hits;
					$score    += $hit[3];
					$strong    = $strong || in_array( $hit[0], array( 'message', 'subject' ), true );
					$matches[] = array_filter(
						array(
							'type'   => 'keyword',
							'value'  => (string) $kw,
							'where'  => $hit[0],
							'field'  => $hit[1],
							'points' => $hit[3],
						)
					);
				}
			}
			if ( $strong && ! empty( $seg['specific'] ) ) {
				$score += self::SPECIFIC_BONUS;
			}

			$field_hits = 0;
			foreach ( (array) $seg['field_match'] as $kw ) {
				if ( $field_hits >= self::FIELD_MAX ) {
					break;
				}
				if ( '' !== $fields && null !== $this->first_hit( array( $kw ), $fields ) ) {
					++$field_hits;
					$matches[] = array(
						'type'  => 'field',
						'value' => (string) $kw,
					);
				}
			}
			$score += $field_hits * self::FIELD_POINTS;

			$form_hit = '' !== $form ? $this->first_hit( (array) $seg['form_match'], $form ) : null;
			if ( null !== $form_hit ) {
				$score    += self::FORM_POINTS;
				$matches[] = array(
					'type'  => 'form',
					'value' => $form_hit,
				);
			}

			// Form-name rules are set by the admin for dedicated forms, so they always qualify.
			if ( $score >= self::MIN_SCORE || null !== $form_hit ) {
				$scored[] = array(
					'seg'     => $seg,
					'score'   => $score,
					'index'   => $index,
					'matches' => $matches,
				);
			}
		}

		usort( $scored, static fn( $a, $b ) => 0 !== ( $b['score'] <=> $a['score'] ) ? $b['score'] <=> $a['score'] : $a['index'] <=> $b['index'] );

		if ( ! $scored ) {
			$other  = Presets::find( 'other' );
			$result = array(
				'slug'        => 'other',
				'assignee_id' => $other ? (int) $other['assignee_id'] : 0,
				'reason'      => array(
					'type'  => 'fallback',
					'score' => 0,
				),
			);
		} else {
			$runner = isset( $scored[1] ) ? array(
				'slug'  => $scored[1]['seg']['slug'],
				'label' => $scored[1]['seg']['label'],
				'score' => $scored[1]['score'],
			) : null;
			$result = $this->result( $scored[0]['seg'], $scored[0]['score'], $scored[0]['matches'], $runner );
			// Nothing in a real message supported the winner: keep it, but mark it as uncertain.
			$in_message = (bool) array_filter( $scored[0]['matches'], static fn( $m ) => 'message' === ( $m['where'] ?? '' ) );
			if ( ! $in_message && str_word_count( $message ) >= 2 ) {
				$result['reason']['weak'] = true;
			}
		}

		/**
		 * Filters the matched segment.
		 *
		 * @param array      $result {slug, assignee_id, reason}.
		 * @param Submission $s      Submission.
		 * @param array      $mapped Mapped values.
		 */
		return (array) apply_filters( 'inquiry_inbox_segment_match', $result, $s, $mapped );
	}

	/**
	 * Builds the result with a structured reason (shown in the activity log).
	 *
	 * @param array<string,mixed>      $seg     Segment.
	 * @param int                      $score   Score.
	 * @param array<int,array>         $matches Matches (strongest first).
	 * @param array<string,mixed>|null $runner  Second best.
	 * @return array{slug:string,assignee_id:int,reason:array<string,mixed>}
	 */
	private function result( array $seg, int $score, array $matches, ?array $runner ): array {
		$order = array(
			'keyword' => 0,
			'field'   => 1,
			'form'    => 2,
		);
		usort( $matches, static fn( $a, $b ) => 0 !== ( $order[ $a['type'] ] <=> $order[ $b['type'] ] ) ? $order[ $a['type'] ] <=> $order[ $b['type'] ] : ( $b['points'] ?? 0 ) <=> ( $a['points'] ?? 0 ) );
		return array(
			'slug'        => (string) $seg['slug'],
			'assignee_id' => (int) $seg['assignee_id'],
			'reason'      => array_filter(
				array(
					'type'    => $matches[0]['type'] ?? 'fallback',
					'value'   => $matches[0]['value'] ?? '',
					'where'   => $matches[0]['where'] ?? '',
					'field'   => $matches[0]['field'] ?? '',
					'score'   => $score,
					'matches' => array_slice( $matches, 0, 5 ),
					'runner'  => $runner,
				),
				static fn( $v ) => null !== $v && '' !== $v
			),
		);
	}

	/**
	 * Default assignee for a segment.
	 *
	 * @param string $slug Segment slug.
	 */
	public function assignee_for( string $slug ): int {
		$seg = Presets::find( $slug );
		return $seg ? (int) $seg['assignee_id'] : 0;
	}

	/**
	 * Normalised answers to text/choice fields (without message, name and email), one entry per
	 * field with its label, so a match can name the field. Subject-like fields come first.
	 *
	 * @param Submission          $s      Submission.
	 * @param array<string,mixed> $mapped Mapped values.
	 * @return array<int,array{where:string,label:string,text:string}>
	 */
	private function answers( Submission $s, array $mapped ): array {
		$skip  = array( (string) ( $mapped['email'] ?? '' ), (string) ( $mapped['name'] ?? '' ), (string) ( $mapped['message'] ?? '' ) );
		$parts = array();
		foreach ( $s->fields as $f ) {
			$value = is_scalar( $f['value'] ) ? (string) $f['value'] : '';
			if ( '' === trim( $value ) || ! in_array( $f['type'], self::TEXT_TYPES, true ) || in_array( $value, $skip, true ) ) {
				continue;
			}
			$label   = '' !== trim( (string) $f['label'] ) ? (string) $f['label'] : (string) $f['key'];
			$n       = FieldMapper::normalize( $label . ' ' . $f['key'] );
			$subject = (bool) array_filter( self::SUBJECT_WORDS, static fn( $w ) => false !== strpos( ' ' . $n . ' ', ' ' . $w . ' ' ) );
			$parts[] = array(
				'where' => $subject ? 'subject' : 'answers',
				'label' => wp_strip_all_tags( $label ),
				'text'  => FieldMapper::normalize( $value ),
			);
		}
		usort( $parts, static fn( $a, $b ) => ( 'subject' === $b['where'] ) <=> ( 'subject' === $a['where'] ) );
		return $parts;
	}

	/**
	 * First keyword that matches the subject, or null.
	 *
	 * @param string[] $keywords Keywords (with * wildcards).
	 * @param string   $subject  Normalised text.
	 */
	public function first_hit( array $keywords, string $subject ): ?string {
		foreach ( $keywords as $kw ) {
			$re = $this->compile( (string) $kw );
			if ( '' !== $re && preg_match( $re, $subject ) ) {
				return (string) $kw;
			}
		}
		return null;
	}

	/**
	 * The word a keyword matched in the subject, or null.
	 *
	 * @param string $kw      Keyword.
	 * @param string $subject Normalised text.
	 */
	private function matched_word( string $kw, string $subject ): ?string {
		$re = $this->compile( $kw );
		return '' !== $re && preg_match( $re, $subject, $m ) ? $m[0] : null;
	}

	/**
	 * Compiles "zimmer*" / "*zimmer" / "meeting room" into a word-boundary regex.
	 *
	 * @param string $kw Keyword.
	 */
	private function compile( string $kw ): string {
		if ( isset( $this->regex[ $kw ] ) ) {
			return $this->regex[ $kw ];
		}
		$lead  = '*' === substr( $kw, 0, 1 );
		$trail = '*' === substr( $kw, -1 );
		$core  = FieldMapper::normalize( trim( $kw, '*' ) );
		if ( '' === $core ) {
			$this->regex[ $kw ] = '';
			return '';
		}
		$pattern = str_replace( ' ', '\s+', preg_quote( $core, '/' ) );
		$re      = '/(?<![a-z0-9])' . ( $lead ? '[a-z0-9]*' : '' ) . $pattern . ( $trail ? '[a-z0-9]*' : '' ) . '(?![a-z0-9])/';

		$this->regex[ $kw ] = $re;
		return $re;
	}
}
