<?php
/**
 * Form adapter contract.
 *
 * @package InquiryInbox
 */

namespace InquiryInbox\Adapters;

defined( 'ABSPATH' ) || exit;

/**
 * An adapter listens to one form plugin and turns its submissions into Submission objects.
 *
 * To add a form plugin: implement this interface (or extend AbstractAdapter) and add an
 * instance via the `inquiry_inbox_adapters` filter. See README.md "Adding a form adapter".
 */
interface AdapterInterface {

	/**
	 * Short unique ID stored in inquiry_inbox_inquiries.form_plugin, e.g. "cf7".
	 */
	public function id(): string;

	/**
	 * Human readable name, e.g. "Contact Form 7".
	 */
	public function label(): string;

	/**
	 * Whether the form plugin is active on this site.
	 */
	public function is_available(): bool;

	/**
	 * Hooks into the form plugin. Call $capture( Submission ) for every successful submission.
	 *
	 * @param callable $capture Receives a \InquiryInbox\Capture\Submission.
	 */
	public function register( callable $capture ): void;
}
