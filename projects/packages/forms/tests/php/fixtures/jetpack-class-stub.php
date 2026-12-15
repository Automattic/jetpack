<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Named for what it is, not the class.
/**
 * Stand-in for the Jetpack plugin's main class, so `class_exists( 'Jetpack' )` takes the plugin branch.
 *
 * Only require this from a test running in a separate process.
 *
 * @phan-file-suppress PhanRedefineClass -- Loaded only in a separate test process, where the real class is absent.
 * @package automattic/jetpack-forms
 */
class Jetpack {}
