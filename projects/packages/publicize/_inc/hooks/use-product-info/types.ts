export type PriceData = {
	price: number;
	introOffer: number | null;
};

export type ProductInfo = {
	currencyCode: string;
	v1: PriceData;
};

export type PricingInfo = {
	full_price: number;
	currency_code?: string | null;
	introductory_offer?: {
		cost_per_interval: number;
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
		discount_price: number;
	};
	has_paid_plan_for_product: boolean;
};
