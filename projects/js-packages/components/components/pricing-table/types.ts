import type { Placement } from '../icon-tooltip/types.ts';
import type { ReactElement, ReactNode } from 'react';

export type PricingTableProps = {
	/**
	 * Title of the pricing table.
	 */
	title: string;

	/**
	 * Optional header logo to display above the title.
	 */
	headerLogo?: ReactNode;

	/**
	 * Array of items to display in the pricing table.
	 */
	items: {
		name: string;
		tooltipInfo?: ReactNode;
		tooltipTitle?: string;
		tooltipPlacement?: Placement;
	}[];

	/**
	 * The columns to add to the table.
	 */
	children: ReactNode;

	/**
	 * Whether to show the intro offer disclaimer text with the ToS.
	 */
	showIntroOfferDisclaimer?: boolean;

	/**
	 * Viewport breakpoint at or above which the table renders as columns
	 * (below it, offers stack into blocks). Defaults to 'large' (960px).
	 * Interstitials hosting 3 offers can pass 'xlarge' (1080px) to stack
	 * earlier and avoid cramped columns. Accepts any `@wordpress/compose`
	 * viewport-match breakpoint name.
	 */
	breakpoint?: 'mobile' | 'small' | 'medium' | 'large' | 'xlarge' | 'wide' | 'huge' | 'xhuge';
};

export type PricingTableColumnProps = {
	/**
	 * Whether the column has the primary style.
	 */
	primary?: boolean;

	/**
	 * Items to show in a column.
	 */
	children: ( ReactElement | ReactElement[] )[];

	/**
	 * Additional CSS class name to apply to the column.
	 */
	className?: string;
};

export type PricingTableHeaderProps = {
	/**
	 * Title of the header.
	 */
	title?: string;

	/**
	 * Items to show in a header. If there is only one element, it sits at the bottom of the header.
	 */
	children: ReactNode;
};

export type PricingTableItemProps = {
	/**
	 * Whether or not the item is included in the column.
	 */
	isIncluded: boolean;

	/**
	 * Whether the feature is coming soon. Takes precedence over isIncluded.
	 */
	isComingSoon?: boolean;

	/**
	 * A custom label to display instead of the default one.
	 */
	label?: string | number | ReactElement;

	/**
	 * Index of the item, relative to other PricingTableItem components. Internal use only.
	 */
	index?: number;

	/*
	 * If the item has more description a popover info can contain that.
	 */
	tooltipInfo?: ReactNode;

	/**
	 * Title for the popover, not required.
	 */
	tooltipTitle?: string;

	/**
	 * Class name for the popover, not required.
	 */
	tooltipClassName?: string;
};
