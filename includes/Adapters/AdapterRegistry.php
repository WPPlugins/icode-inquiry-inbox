<?php
/**
 * Adapter registry.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

use InquiryInbox\Capture\InquiryService;

defined( 'ABSPATH' ) || exit;

/**
 * Collects adapters (filterable) and connects them to the capture pipeline.
 */
final class AdapterRegistry {

	/**
	 * Capture pipeline.
	 *
	 * @var InquiryService
	 */
	private InquiryService $service;

	/**
	 * Cached adapters.
	 *
	 * @var AdapterInterface[]|null
	 */
	private static ?array $adapters = null;

	/**
	 * Constructor.
	 *
	 * @param InquiryService $service Capture pipeline.
	 */
	public function __construct( InquiryService $service ) {
		$this->service = $service;
	}

	/**
	 * All registered adapters.
	 *
	 * @return AdapterInterface[]
	 */
	public static function adapters(): array {
		if ( null === self::$adapters ) {
			/**
			 * Filters the list of form adapters.
			 *
			 * @param AdapterInterface[] $adapters Adapters.
			 */
			$adapters       = (array) apply_filters(
				'inquiry_inbox_adapters',
				array(
					new ContactForm7Adapter(),
					new WPFormsAdapter(),
					new ElementorAdapter(),
					new GravityFormsAdapter(),
					new FluentFormsAdapter(),
					new ForminatorAdapter(),
					new NinjaFormsAdapter(),
					new MetFormAdapter(),
					new SureFormsAdapter(),
					new FormidableAdapter(),
					new EverestFormsAdapter(),
				)
			);
			self::$adapters = array_values( array_filter( $adapters, static fn( $a ) => $a instanceof AdapterInterface ) );
		}
		return self::$adapters;
	}

	/**
	 * Registers every adapter. Hooks of inactive form plugins simply never fire.
	 */
	public function register_hooks(): void {
		// Run after all plugins (and add-ons using the filter) are loaded.
		add_action( 'init', array( $this, 'register_adapters' ), 1 );
	}

	/**
	 * Hooks each adapter into its form plugin.
	 */
	public function register_adapters(): void {
		$capture = array( $this->service, 'capture' );
		foreach ( self::adapters() as $adapter ) {
			$adapter->register( $capture );
		}
	}

	/**
	 * Adapter info for the settings screen.
	 *
	 * @return array<int,array{id:string,label:string,available:bool}>
	 */
	public static function describe(): array {
		return array_map(
			static fn( AdapterInterface $a ) => array(
				'id'        => $a->id(),
				'label'     => $a->label(),
				'available' => $a->is_available(),
			),
			self::adapters()
		);
	}

	/**
	 * Label for an adapter ID.
	 *
	 * @param string $id Adapter ID.
	 */
	public static function label_for( string $id ): string {
		if ( 'manual' === $id ) {
			return __( 'Entered manually', 'icode-inquiry-inbox' );
		}
		if ( 'email' === $id ) {
			return __( 'Captured from email', 'icode-inquiry-inbox' );
		}
		$connections = array(
			'universal' => __( 'Universal capture', 'icode-inquiry-inbox' ),
			'webhook'   => __( 'Inbound webhook', 'icode-inquiry-inbox' ),
			'api'       => __( 'Developer API', 'icode-inquiry-inbox' ),
		);
		if ( isset( $connections[ $id ] ) ) {
			return $connections[ $id ];
		}
		foreach ( self::adapters() as $adapter ) {
			if ( $adapter->id() === $id ) {
				return $adapter->label();
			}
		}
		return $id;
	}
}
