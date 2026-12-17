export type PricingInfo = {
	full_price: number;
	discount_price?: number;
	coupon_discount?: number;
	product_term?: 'year' | 'two years';
	currency_code?: string | null;
	introductory_offer?: {
		interval_unit?: string;
		interval_count?: number;
		transition_after_renewal_count?: number;
		reason?: string;
	} | null;
};

export type ProOffer = {
	features: string[];
	pricing_for_ui: PricingInfo & {
		catalog_available: boolean;
		available: boolean;
		wpcom_product_slug: string;
		product_term: 'year' | 'two years';
	};
	has_paid_plan_for_product: boolean;
};
