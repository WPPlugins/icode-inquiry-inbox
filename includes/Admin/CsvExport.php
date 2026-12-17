<?php
/**
 * CSV export of the current filtered view.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

use InquiryInbox\Adapters\AdapterRegistry;
use InquiryInbox\Attribution\ChannelClassifier;
use InquiryInbox\Capabilities;
use InquiryInbox\Notifications\Mailer;
use InquiryInbox\Repository\InquiryRepository;
use InquiryInbox\Rest\Formatter;
use InquiryInbox\Rest\InquiriesController;
use InquiryInbox\Segmentation\Presets;
use InquiryInbox\Status;
use InquiryInbox\Support\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * CSV download via admin-post.php?action=inquiry_inbox_export – UTF-8 with BOM, formula injection protection, streamed in batches.
 */
final class CsvExport {

	/**
	 * Inquiries.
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
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_post_inquiry_inbox_export', array( $this, 'handle' ) );
	}

	/**
	 * Delimiter: semicolon for locales that use a decimal comma (Excel default there), else comma.
	 */
	public static function delimiter(): string {
		$setting = (string) \InquiryInbox\Settings::get( 'csv_delimiter' );
		if ( ';' === $setting || ',' === $setting ) {
			$delimiter = $setting;
		} else {
			// Automatic: Excel in German-speaking countries (de_DE, de_AT, de_CH) and Croatia expects ";".
			$locale    = (string) get_locale();
			$delimiter = ( 0 === strpos( $locale, 'de' ) || 0 === strpos( $locale, 'hr' ) ) ? ';' : ',';
		}
		/**
		 * Filters the CSV delimiter.
		 *
		 * @param string $delimiter "," or ";".
		 */
		return (string) apply_filters( 'inquiry_inbox_csv_delimiter', $delimiter );
	}

	/**
	 * Neutralises spreadsheet formulas (=, +, -, @, tab, CR at the start).
	 *
	 * @param mixed $value Cell value.
	 */
	public static function safe_cell( $value ): string {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Streams the CSV.
	 */
	public function handle(): void {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			wp_die( esc_html__( 'You are not allowed to export inquiries.', 'icode-inquiry-inbox' ), 403 );
		}
		check_admin_referer( 'inquiry_inbox_export' );

		$params = array();
		foreach ( \InquiryInbox\Repository\InquiryQuery::PARAM_KEYS as $key ) {
			if ( isset( $_GET[ $key ] ) ) {
				$params[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
		// scope=all: everything that matches search and filters, independent of the tab (spam only if asked for).
		if ( isset( $_GET['scope'] ) && 'all' === $_GET['scope'] ) {
			$params['view'] = isset( $params['view'] ) && 'spam' === $params['view'] ? 'spam' : 'all';
		}
		// ids=1,2,3: exactly the selected inquiries.
		if ( ! empty( $_GET['ids'] ) ) {
			$params = array(
				'view' => 'all',
				'ids'  => array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['ids'] ) ) ) ),
			);
		}
		$args = InquiriesController::query_args( $params );

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
		$format = '' !== $format && has_action( 'inquiry_inbox_export_format_' . $format ) ? $format : '';
		header( 'Content-Disposition: attachment; filename="inquiries-' . ( '' !== $format ? $format . '-' : '' ) . wp_date( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

		if ( '' !== $format ) {
			/**
			 * Writes an export in an extension's format (e.g. "crm" of Inquiry Inbox Pro).
			 *
			 * @param resource $out  Output stream (BOM already written).
			 * @param array    $args Query args of the selected inquiries.
			 */
			do_action( 'inquiry_inbox_export_format_' . $format, $out, $args );
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			exit;
		}

		$d        = self::delimiter();
		$segments = Presets::labels();
		$channels = ChannelClassifier::labels();
		$statuses = Status::labels();

		/**
		 * Filters extra columns at the end of the CSV export (labels).
		 *
		 * @param string[] $columns Column labels.
		 */
		$extra = array_values( (array) apply_filters( 'inquiry_inbox_export_columns', array() ) );

		fputcsv(
			$out,
			array_merge(
				array(
					'ID',
					/* translators: %s: timezone, e.g. Europe/Berlin */
					sprintf( __( 'Received (%s)', 'icode-inquiry-inbox' ), Dates::tz_label() ),
					__( 'Status', 'icode-inquiry-inbox' ),
					__( 'Segment', 'icode-inquiry-inbox' ),
					__( 'Assigned to', 'icode-inquiry-inbox' ),
					__( 'Name', 'icode-inquiry-inbox' ),
					__( 'Email', 'icode-inquiry-inbox' ),
					__( 'Phone', 'icode-inquiry-inbox' ),
					__( 'Arrival / date', 'icode-inquiry-inbox' ),
					__( 'Departure', 'icode-inquiry-inbox' ),
					__( 'Guests', 'icode-inquiry-inbox' ),
					__( 'Message', 'icode-inquiry-inbox' ),
					__( 'Form', 'icode-inquiry-inbox' ),
					__( 'Form plugin', 'icode-inquiry-inbox' ),
					__( 'Channel (last touch)', 'icode-inquiry-inbox' ),
					__( 'Channel (first touch)', 'icode-inquiry-inbox' ),
					__( 'Campaign', 'icode-inquiry-inbox' ),
					'utm_source',
					'utm_medium',
					__( 'Referrer', 'icode-inquiry-inbox' ),
					__( 'Landing page', 'icode-inquiry-inbox' ),
					'gclid',
					/* translators: %s: timezone */
					sprintf( __( 'First reply (%s)', 'icode-inquiry-inbox' ), Dates::tz_label() ),
					__( 'Response time (minutes)', 'icode-inquiry-inbox' ),
					__( 'Value', 'icode-inquiry-inbox' ),
					__( 'Currency', 'icode-inquiry-inbox' ),
				),
				$extra
			),
			$d,
			'"',
			'\\'
		);

		$this->inquiries->each(
			$args,
			static function ( array $row ) use ( $out, $d, $segments, $channels, $statuses, $extra ) {
				$last  = json_decode( (string) $row['last_touch_json'], true );
				$last  = is_array( $last ) ? $last : array();
				$cells = array(
					$row['id'],
					Dates::csv( $row['created_at'] ),
					$statuses[ $row['status'] ] ?? $row['status'],
					$segments[ $row['segment'] ] ?? $row['segment'],
					Formatter::user_name( (int) $row['assignee_id'] ),
					$row['name'],
					$row['email'],
					$row['phone'],
					$row['arrival_date'],
					$row['departure_date'],
					$row['guests'],
					$row['message'],
					$row['form_name'],
					AdapterRegistry::label_for( (string) $row['form_plugin'] ),
					$channels[ $row['channel'] ] ?? $row['channel'],
					$channels[ $row['first_channel'] ] ?? $row['first_channel'],
					$row['campaign'],
					$last['utm_source'] ?? '',
					$last['utm_medium'] ?? '',
					$last['referrer'] ?? '',
					$row['landing_page'],
					$row['gclid'],
					Dates::csv( $row['first_reply_at'] ),
					$row['first_reply_at'] ? Formatter::waiting_minutes( $row ) : '',
					null !== $row['value'] ? number_format( (float) $row['value'], 2, ',' === $d ? '.' : ',', '' ) : '',
					$row['currency'],
				);
				if ( $extra ) {
					/**
					 * Filters the cells of the extra export columns for one inquiry.
					 *
					 * @param string[] $cells Cells, one per extra column.
					 * @param array    $row   Inquiry row.
					 */
					$more  = array_values( (array) apply_filters( 'inquiry_inbox_export_cells', array_fill( 0, count( $extra ), '' ), $row ) );
					$cells = array_merge( $cells, array_slice( array_pad( $more, count( $extra ), '' ), 0, count( $extra ) ) );
				}
				fputcsv( $out, array_map( array( self::class, 'safe_cell' ), $cells ), $d, '"', '\\' );
			}
		);

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
