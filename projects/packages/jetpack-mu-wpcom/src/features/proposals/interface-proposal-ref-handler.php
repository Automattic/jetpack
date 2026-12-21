<?php
/**
 * A handler whose items can refer to content another item creates.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals;

/**
 * Receives ref values in build() as { ref, type }, and their IDs once the content exists.
 */
interface Proposal_Ref_Handler extends Proposal_Handler {

	/**
	 * Fill in the IDs of the content the item refers to.
	 *
	 * @param array              $item Built item.
	 * @param array<string, int> $ids  Ref => ID.
	 * @return array The item to store.
	 */
	public function resolve_refs( array $item, array $ids ): array;
}
