import type { ProductCamelCase } from '../data/types';

type StatusDetail = Pick< ProductCamelCase, 'status' | 'statusWithoutAccount' >;

/**
 * Whether the Overview shows the product's state, not Connect, on a site with no account.
 *
 * @param detail - The product, undefined while it loads.
 * @return Whether the product's module runs without an account.
 */
export const isAccountOptional = ( detail?: StatusDetail ): boolean =>
	Boolean( detail?.statusWithoutAccount );

/**
 * The product's status, as it would be with an account for products that run without one.
 *
 * @param detail - The product, undefined while it loads.
 * @return The status.
 */
export const getStatusWithoutAccount = ( detail?: StatusDetail ): ProductStatus | undefined =>
	detail?.statusWithoutAccount || detail?.status;
