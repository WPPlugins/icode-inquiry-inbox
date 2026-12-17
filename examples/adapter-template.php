<?php
/**
 * Plugin Name: Inquiry Inbox – adapter for "My Forms"
 * Description: Template: connects a form plugin Inquiry Inbox does not support yet. Copy this file
 *              to wp-content/mu-plugins/ (or into your own plugin), then change the three marked places.
 *
 * Option A (simplest): call inquiry_inbox_capture() from the form plugin's "after submit" hook.
 * Option B (full adapter): extend AbstractAdapter – the plugin then appears in
 *           Settings → Form plugins with its forms, on/off switches, "Map fields" and the health check.
 *
 * @package InquiryInbox
 */

defined( 'ABSPATH' ) || exit;

/*
 * Option A – a few lines. (1) the plugin's hook, (2) where its values are.
 */
add_action(
	'myforms_after_submission', // (1) The hook your form plugin fires after a successful, validated submission.
	static function ( $form, $values ) {
		if ( ! function_exists( 'inquiry_inbox_capture' ) ) {
			return; // Inquiry Inbox not active.
		}
		inquiry_inbox_capture(
			array(
				// (2) Map the plugin's values. Email or phone is required.
				'name'      => $values['name'] ?? '',
				'email'     => $values['email'] ?? '',
				'phone'     => $values['phone'] ?? '',
				'message'   => $values['message'] ?? '',
				'arrival'   => $values['arrival'] ?? '',   // 2027-06-12 or 12.06.2027
				'departure' => $values['departure'] ?? '',
				'guests'    => $values['guests'] ?? '',
				'form_name' => $form->title ?? 'My Forms',
				'form_id'   => (string) ( $form->id ?? 'default' ),
				// Everything else is kept under "All form fields" and can be mapped later.
				'fields'    => $values,
			)
		);
	},
	10,
	2
);

/*
 * Option B – a full adapter (replace Option A with this).
 *
 * add_filter( 'inquiry_inbox_adapters', static function ( array $adapters ) {
 *     $adapters[] = new My_Forms_Adapter();
 *     return $adapters;
 * } );
 *
 * class My_Forms_Adapter extends \InquiryInbox\Adapters\AbstractAdapter implements \InquiryInbox\Adapters\FormListingInterface {
 *     public function id(): string { return 'myforms'; }
 *     public function label(): string { return 'My Forms'; }
 *     public function is_available(): bool { return defined( 'MYFORMS_VERSION' ); } // (3) How to detect the plugin.
 *
 *     public function register( callable $capture ): void {
 *         $this->capture = $capture;
 *         add_action( 'myforms_after_submission', array( $this, 'handle' ), 10, 2 );
 *     }
 *
 *     public function handle( $form, $values ): void {
 *         $this->seen(); // Tells the missed-capture detection that this request was handled.
 *         $fields = array();
 *         foreach ( (array) $values as $key => $value ) {
 *             $fields[] = array( 'key' => (string) $key, 'label' => (string) $key, 'type' => 'text', 'value' => $value );
 *         }
 *         $this->dispatch( new \InquiryInbox\Capture\Submission( $this->id(), (string) $form->id, (string) $form->title, $fields ) );
 *     }
 *
 *     public function forms(): array {
 *         return array( array( 'id' => '1', 'name' => 'Kontakt', 'type' => '' ) ); // Forms of the plugin.
 *     }
 * }
 */
