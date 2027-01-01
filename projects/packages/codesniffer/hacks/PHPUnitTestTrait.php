<?php
/**
 * Replace MediaWiki\Sniffs\PHPUnit\PHPUnitTestTrait with something that will detect
 * WordPress's test class names, as MediaWiki's version is insufficiently flexible.
 *
 * @package automattic/jetpack-codesniffer
 */

namespace MediaWiki\Sniffs\PHPUnit;

use PHP_CodeSniffer\Files\File;

/**
 * Trait adding functions to check if a class is a test class, or a file has a test class.
 */
trait PHPUnitTestTrait {
	use \Automattic\Jetpack\Codesniffer\Utils\IsTestClassTrait;

	/**
	 * Test if a function is a test method or data provider in a PHPUnit test class.
	 * Adapted from the MediaWiki trait so as to prevent a fatal when running FunctionComment sniff.
	 *
	 * @param File $phpcsFile PHPCS File object.
	 * @param int  $functionToken PHPCS stack token pointer to a T_FUNCTION.
	 * @return bool
	 */
	private function isTestFunction( File $phpcsFile, $functionToken ): bool {
		return $this->isTestClass( $phpcsFile, $phpcsFile->getCondition( $functionToken, T_CLASS ) )
			&& preg_match( '/^(?:test|provide)|Provider$/', $phpcsFile->getDeclarationName( $functionToken ) );
	}
}
