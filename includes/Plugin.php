<?php
/**
 * Main plugin class: wires all modules together.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox;

use InquiryInbox\Adapters\AdapterRegistry;
use InquiryInbox\Admin\Assets;
use InquiryInbox\Admin\CsvExport;
use InquiryInbox\Admin\DashboardWidget;
use InquiryInbox\Admin\FormEmailControl;
use InquiryInbox\Admin\Menu;
use InquiryInbox\Admin\SetupScreen;
use InquiryInbox\Admin\UserCleanup;
use InquiryInbox\Attribution\ChannelClassifier;
use InquiryInbox\Attribution\CookieReader;
use InquiryInbox\Attribution\TrackingScript;
use InquiryInbox\Capture\InquiryService;
use InquiryInbox\Database\Migrator;
use InquiryInbox\Notifications\NewInquiryNotifier;
use InquiryInbox\Notifications\ReplyService;
use InquiryInbox\Privacy\PersonalData;
use InquiryInbox\Privacy\Retention;
use InquiryInbox\Reports\ReportService;
use InquiryInbox\Repository\EventRepository;
use InquiryInbox\Repository\InquiryRepository;
use InquiryInbox\Rest\InquiriesController;
use InquiryInbox\Rest\SettingsController;
use InquiryInbox\Rest\ViewsController;
use InquiryInbox\Segmentation\RuleEngine;
use InquiryInbox\Segmentation\SpamDetector;

defined( 'ABSPATH' ) || exit;

/**
 * Singleton entry point. Services are created lazily.
 */
final class Plugin {

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Lazily created services.
	 *
	 * @var array<string,object>
	 */
	private array $services = array();

	/**
	 * Singleton accessor.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers all hooks.
	 */
	public function boot(): void {
		Migrator::maybe_upgrade();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'inquiry-inbox', Cli\Command::class );
			\WP_CLI::add_command( 'iib', Cli\Command::class ); // Short alias, as before 1.0.
		}

		( new Capabilities() )->register_hooks();
		( new AdapterRegistry( $this->inquiry_service() ) )->register_hooks();
		( new \InquiryInbox\Capture\EmailCapture( $this->inquiry_service() ) )->register_hooks();
		( new \InquiryInbox\Health\HealthService() )->register_hooks();
		add_action( 'inquiry_inbox_health_daily', array( \InquiryInbox\Capture\CaptureLog::class, 'cleanup' ) );
		\InquiryInbox\Connect\Api::register_hooks();
		( new TrackingScript() )->register_hooks();
		( new NewInquiryNotifier( $this->events() ) )->register_hooks();
		( new Retention( $this->inquiries(), $this->events() ) )->register_hooks();
		( new PersonalData( $this->inquiries(), $this->events() ) )->register_hooks();
		( new UserCleanup( $this->inquiries(), $this->events() ) )->register_hooks();
		( new FormEmailControl() )->register_hooks();

		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		if ( is_admin() ) {
			( new Menu( $this->inquiries() ) )->register_hooks();
			\InquiryInbox\Admin\DemoMode::register_hooks();
			\InquiryInbox\Admin\MigrationScreen::register_hooks();
			( new Assets() )->register_hooks();
			( new SetupScreen() )->register_hooks();
			( new DashboardWidget( $this->reports() ) )->register_hooks();
			( new CsvExport( $this->inquiries() ) )->register_hooks();
		}

		/**
		 * Fires after Inquiry Inbox registered its hooks. Add-ons hook in here.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'inquiry_inbox_loaded', $this );
	}

	/**
	 * Registers REST controllers.
	 */
	public function register_rest_routes(): void {
		( new InquiriesController( $this->inquiries(), $this->events(), $this->reply_service() ) )->register_routes();
		( new SettingsController() )->register_routes();
		( new ViewsController() )->register_routes();
	}

	/**
	 * Inquiry repository.
	 */
	public function inquiries(): InquiryRepository {
		return $this->service( 'inquiries', static fn() => new InquiryRepository() );
	}

	/**
	 * Event repository.
	 */
	public function events(): EventRepository {
		return $this->service( 'events', static fn() => new EventRepository() );
	}

	/**
	 * Capture pipeline.
	 */
	public function inquiry_service(): InquiryService {
		return $this->service(
			'inquiry_service',
			fn() => new InquiryService(
				$this->inquiries(),
				$this->events(),
				new RuleEngine(),
				new SpamDetector( $this->inquiries() ),
				new CookieReader(),
				new ChannelClassifier()
			)
		);
	}

	/**
	 * Reply sender.
	 */
	public function reply_service(): ReplyService {
		return $this->service( 'reply_service', fn() => new ReplyService( $this->inquiries(), $this->events() ) );
	}

	/**
	 * Reports.
	 */
	public function reports(): ReportService {
		return $this->service( 'reports', static fn() => new ReportService() );
	}

	/**
	 * Returns a cached service, creating it on first use.
	 *
	 * @param string   $key     Service key.
	 * @param callable $factory Factory.
	 * @return mixed
	 */
	private function service( string $key, callable $factory ) {
		if ( ! isset( $this->services[ $key ] ) ) {
			$this->services[ $key ] = $factory();
		}
		return $this->services[ $key ];
	}
}
