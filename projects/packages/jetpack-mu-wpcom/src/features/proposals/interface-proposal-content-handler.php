<?php
/**
 * A handler whose items create content, which other items can refer to.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals;

use WP_Error;

/**
 * Creates content when the proposal is stored, so its real ID exists before the proposal is applied.
 */
interface Proposal_Content_Handler extends Proposal_Handler {

	/**
	 * Create the item's content, or update the previous version's, as the proposing user.
	 *
	 * @param array      $item     Built item.
	 * @param array|null $previous The same ref's item in the version being replaced, if any.
	 * @param string     $uuid     The proposal's uuid.
	 * @return array|WP_Error The item to store.
	 */
	public function prepare( array $item, ?array $previous, string $uuid );

	/**
	 * Undo prepare(), when the proposal is discarded or the item removed.
	 *
	 * @param array $item   Stored item.
	 * @param bool  $delete Delete outright, for content nobody has seen; otherwise trash it.
	 */
	public function release( array $item, bool $delete ): void;

	/**
	 * What a ref to this item refers to, such as a post type. Known after build().
	 *
	 * @param array $item Built item.
	 */
	public function ref_type( array $item ): string;

	/**
	 * The ID of the content, once prepared.
	 *
	 * @param array $item Prepared item.
	 */
	public function ref_id( array $item ): int;
}
