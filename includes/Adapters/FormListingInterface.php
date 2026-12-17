<?php
/**
 * Adapters that can list the forms of their plugin.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

defined( 'ABSPATH' ) || exit;

/**
 * Lists forms for Settings → Form plugins. Called only when the plugin is active.
 */
interface FormListingInterface {

	/**
	 * Forms of the plugin.
	 *
	 * @return array<int,array{id:string,name:string,type?:string}>
	 */
	public function forms(): array;
}
