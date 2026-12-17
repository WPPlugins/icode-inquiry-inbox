<?php
/**
 * WordPress dashboard widget.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Admin;

use InquiryInbox\Capabilities;
use InquiryInbox\Plugin;
use InquiryInbox\Reports\ReportService;
use InquiryInbox\Rest\Formatter;
use InquiryInbox\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Today, this week, unanswered, median first response and the oldest waiting inquiries.
 */
final class DashboardWidget {

	/**
	 * Reports.
	 *
	 * @var ReportService
	 */
	private ReportService $reports;

	/**
	 * Constructor.
	 *
	 * @param ReportService $reports Reports.
	 */
	public function __construct( ReportService $reports ) {
		$this->reports = $reports;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'register' ) );
	}

	/**
	 * Registers the widget.
	 */
	public function register(): void {
		if ( current_user_can( Capabilities::VIEW ) ) {
			wp_add_dashboard_widget( 'inquiry_inbox_dashboard', __( 'Inquiries', 'icode-inquiry-inbox' ), array( $this, 'render' ) );
		}
	}

	/**
	 * Renders the widget.
	 */
	public function render(): void {
		$k       = $this->reports->kpis();
		$waiting = Plugin::instance()->inquiries()->query(
			array(
				'view'     => 'needs_reply',
				'per_page' => 5,
			)
		)['items'];
		$median  = null === $k['median_30d'] ? '–' : self::duration( (int) $k['median_30d'] );
		$tiles   = array(
			array( __( 'Today', 'icode-inquiry-inbox' ), number_format_i18n( (int) $k['today'] ) ),
			array( __( 'This week', 'icode-inquiry-inbox' ), number_format_i18n( (int) $k['this_week'] ) ),
			array( __( 'Unanswered', 'icode-inquiry-inbox' ), number_format_i18n( (int) $k['unanswered'] ) ),
			array( __( 'Median first response (30 days)', 'icode-inquiry-inbox' ), $median ),
		);
		?>
		<?php $this->health(); ?>
		<div class="iib-dw-tiles">
			<?php foreach ( $tiles as $tile ) : ?>
				<div class="iib-dw-tile"><span><?php echo esc_html( $tile[0] ); ?></span><strong><?php echo esc_html( $tile[1] ); ?></strong></div>
			<?php endforeach; ?>
		</div>
		<?php if ( $waiting ) : ?>
			<p><strong><?php esc_html_e( 'Waiting longest', 'icode-inquiry-inbox' ); ?></strong></p>
			<ul>
				<?php
				foreach ( $waiting as $row ) :
					$minutes = Formatter::waiting_minutes( $row );
					?>
					<li>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SLUG . '&view=needs_reply&inquiry=' . (int) $row['id'] ) ); ?>">
							<?php echo esc_html( '' !== $row['name'] ? $row['name'] : $row['email'] ); ?>
						</a>
						<span class="<?php echo $minutes > \InquiryInbox\Support\ReplyTargets::for_segment( (string) ( $row['segment'] ?? '' ) ) ? 'is-overdue' : ''; ?>"><?php echo esc_html( self::duration( $minutes ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p><?php esc_html_e( 'All caught up! Every inquiry has been answered.', 'icode-inquiry-inbox' ); ?></p>
		<?php endif; ?>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SLUG ) ); ?>"><?php esc_html_e( 'Open inbox', 'icode-inquiry-inbox' ); ?></a>
			<?php if ( isset( Menu::$hooks['reports'] ) ) : ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::REPORTS_SLUG ) ); ?>"><?php esc_html_e( 'Reports', 'icode-inquiry-inbox' ); ?></a>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Short health summary, only when something is wrong and only for people who manage settings.
	 */
	private function health(): void {
		if ( ! current_user_can( \InquiryInbox\Capabilities::SETTINGS ) ) {
			return;
		}
		$h = \InquiryInbox\Health\HealthService::summary();
		if ( ! $h['errors'] && ! $h['warnings'] ) {
			return;
		}
		$title = $h['errors']
			/* translators: %d: number of form plugins */
			? sprintf( _n( 'Error with %d form plugin', 'Errors with %d form plugins', $h['errors'], 'icode-inquiry-inbox' ), $h['errors'] )
			/* translators: %d: number of form plugins */
			: sprintf( _n( 'Warning for %d form plugin', 'Warnings for %d form plugins', $h['warnings'], 'icode-inquiry-inbox' ), $h['warnings'] );
		?>
		<div class="iib-dw-health <?php echo $h['errors'] ? 'is-error' : 'is-warning'; ?>" role="status">
			<p><strong><?php echo esc_html( $title ); ?></strong></p>
			<ul>
				<?php foreach ( array_slice( $h['lines'], 0, 3 ) as $line ) : ?>
					<li><?php echo esc_html( $line['text'] ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=inquiry-inbox-settings#forms' ) ); ?>"><?php esc_html_e( 'Open form plugins', 'icode-inquiry-inbox' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Minutes as "2 h 10 min".
	 *
	 * @param int $minutes Minutes.
	 */
	public static function duration( int $minutes ): string {
		if ( $minutes < 60 ) {
			/* translators: %d: minutes */
			return sprintf( __( '%d min', 'icode-inquiry-inbox' ), $minutes );
		}
		$h = intdiv( $minutes, 60 );
		if ( $h < 24 ) {
			/* translators: 1: hours, 2: minutes */
			return $minutes % 60 ? sprintf( __( '%1$d h %2$d min', 'icode-inquiry-inbox' ), $h, $minutes % 60 ) : sprintf( __( '%d h', 'icode-inquiry-inbox' ), $h );
		}
		/* translators: 1: days, 2: hours */
		return sprintf( __( '%1$d d %2$d h', 'icode-inquiry-inbox' ), intdiv( $h, 24 ), $h % 24 );
	}
}
