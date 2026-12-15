<?php
/**
 * A stand-in for WordPress.com's Domain_Mapping class, which is not in the
 * package's stubs. Mappings come from a global: domain name => whether
 * is_wpcom_tld() says it is a WordPress.com address.
 *
 * @package automattic/jetpack-mu-wpcom
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting.FunctionComment.Missing, Squiz.Commenting.ClassComment.Missing, Squiz.Commenting.VariableComment.Missing

class Domain_Mapping {
	private $domain;

	public function __construct( $domain ) {
		$this->domain = $domain;
	}

	public static function find_by_blog_id( $blog_id ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- single-site test env.
		if ( ! isset( $GLOBALS['wpcom_domain_mappings_test_value'] ) ) {
			return null;
		}
		$mappings = array();
		foreach ( $GLOBALS['wpcom_domain_mappings_test_value'] as $is_wpcom_tld ) {
			$mappings[] = new self( new Domain_Mapping_Test_Domain( $is_wpcom_tld ) );
		}
		return $mappings;
	}

	public function get_domain() {
		return $this->domain;
	}
}

class Domain_Mapping_Test_Domain {
	private $is_wpcom_tld;

	public function __construct( $is_wpcom_tld ) {
		$this->is_wpcom_tld = $is_wpcom_tld;
	}

	public function is_wpcom_tld() {
		return $this->is_wpcom_tld;
	}
}
