<?php
/**
 * WP-CLI commands: wp inquiry-inbox … (alias: wp iib …)
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Cli;

defined( 'ABSPATH' ) || exit;

/**
 * Inquiry Inbox tools.
 */
class Command {

	/**
	 * Creates or deletes fake demo inquiries (names at example.com, fictional phone numbers).
	 *
	 * ## OPTIONS
	 *
	 * [--count=<number>]
	 * : How many inquiries to create.
	 * ---
	 * default: 300
	 * ---
	 *
	 * [--months=<number>]
	 * : Spread them over this many months back from today.
	 * ---
	 * default: 18
	 * ---
	 *
	 * [--seed=<number>]
	 * : Same seed, same data (useful for screenshots).
	 *
	 * [--delete]
	 * : Delete all demo inquiries instead. Real inquiries are never touched.
	 *
	 * ## EXAMPLES
	 *
	 *     wp inquiry-inbox demo-data --count=300
	 *     wp inquiry-inbox demo-data --delete
	 *
	 * @subcommand demo-data
	 *
	 * @param array<int,string>    $args       Positional args.
	 * @param array<string,string> $assoc_args Options.
	 */
	public function demo_data( array $args, array $assoc_args ): void {
		if ( isset( $assoc_args['delete'] ) ) {
			$n = DemoData::delete();
			/* translators: %d: number of inquiries */
			\WP_CLI::success( sprintf( _n( 'Deleted %d demo inquiry.', 'Deleted %d demo inquiries.', $n, 'icode-inquiry-inbox' ), $n ) );
			return;
		}
		$count  = max( 1, min( 100000, (int) ( $assoc_args['count'] ?? 300 ) ) );
		$months = max( 1, min( 60, (int) ( $assoc_args['months'] ?? 18 ) ) );
		$seed   = (int) ( $assoc_args['seed'] ?? 0 );

		$bar = \WP_CLI\Utils\make_progress_bar( __( 'Creating demo inquiries', 'icode-inquiry-inbox' ), $count );
		$was = 0;
		$n   = DemoData::create(
			$count,
			$months,
			$seed,
			static function ( int $done ) use ( $bar, &$was ) {
				$bar->tick( $done - $was );
				$was = $done;
			}
		);
		$bar->finish();
		/* translators: 1: number of inquiries, 2: number of months */
		\WP_CLI::success( sprintf( __( 'Created %1$d demo inquiries over %2$d months. Remove them with: wp inquiry-inbox demo-data --delete', 'icode-inquiry-inbox' ), $n, $months ) );
	}

	/**
	 * Moves data of Inquiry Inbox 0.x to the 1.0 names and shows the update check.
	 *
	 * Runs by itself on the first load after the update; use this for many sites, a dry run or
	 * the status.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Only count what would move.
	 *
	 * [--status]
	 * : Show the last report and the update check.
	 *
	 * ## EXAMPLES
	 *
	 *     wp inquiry-inbox migrate --dry-run
	 *     wp inquiry-inbox migrate
	 *     wp inquiry-inbox migrate --status
	 *
	 * @param array<int,string>    $args       Positional args.
	 * @param array<string,string> $assoc_args Options.
	 */
	public function migrate( array $args, array $assoc_args ): void {
		unset( $args );
		if ( ! isset( $assoc_args['status'] ) ) {
			$dry    = isset( $assoc_args['dry-run'] );
			$needed = \InquiryInbox\Database\PrefixMigration::needed();
			if ( ! $needed ) {
				\WP_CLI::log( 'Nothing to move: no data under the 0.x prefix.' );
			} else {
				$r = \InquiryInbox\Database\PrefixMigration::run( $dry );
				\WP_CLI::log( ( $dry ? 'Dry run' : 'Moved' ) . ': ' . wp_json_encode( array_intersect_key( $r, array_flip( array( 'status', 'tables', 'options', 'user_meta', 'roles', 'cron' ) ) ) ) );
				if ( 'conflict' === ( $r['status'] ?? '' ) ) {
					\WP_CLI::warning( 'Some tables exist under both names; the old ones were kept. See the report.' );
				}
			}
		}
		$report = get_option( \InquiryInbox\Database\PrefixMigration::REPORT_OPTION );
		if ( is_array( $report ) ) {
			\WP_CLI::log( 'Last migration: ' . $report['at'] . ' UTC, status ' . $report['status'] . ', rows ' . wp_json_encode( $report['counts'] ?? array() ) );
		}
		foreach ( \InquiryInbox\Admin\MigrationScreen::steps() as $s ) {
			\WP_CLI::log( sprintf( '[%s] %s – %s', strtoupper( $s['state'] ), $s['title'], $s['text'] ) );
		}
		\WP_CLI::success( 'Done.' );
	}
}
