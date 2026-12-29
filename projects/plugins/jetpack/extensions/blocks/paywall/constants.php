<?php
/**
 * Constants for the Paywall Block.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Extensions\Paywall;

const FEATURE_NAME      = 'paywall';
const BLOCK_NAME        = 'jetpack/' . FEATURE_NAME;
const BLOCK_HTML        = '<!-- wp:' . BLOCK_NAME . ' /-->';
const THE_EXCERPT_BLOCK = '[[[[[' . BLOCK_NAME . ']]]]]';
