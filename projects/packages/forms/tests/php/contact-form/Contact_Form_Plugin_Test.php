<?php
/**
 * Unit Tests for Contact_Form_Plugin.
 *
 * @package automattic/jetpack-forms
 */

namespace Automattic\Jetpack\Forms\ContactForm;

require_once __DIR__ . '/class-utility.php';

use Automattic\Jetpack\Extensions\Contact_Form\Contact_Form_Block;
use Automattic\Jetpack\Forms\Dashboard\Dashboard;
use Automattic\Jetpack\Menu_Badges\Notification_Counts;
use Closure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WorDBless\BaseTestCase;
use WP_Block;
use WP_Block_Type_Registry;
use WP_Error;

// Load the Form_Submission_Error class for testing.
require_once __DIR__ . '/../../../src/contact-form/class-form-submission-error.php';

/**
 * Test class for Contact_Form_Plugin
 *
 * @covers Automattic\Jetpack\Forms\ContactForm\Contact_Form_Plugin
 */
#[CoversClass( Contact_Form_Plugin::class )]
class Contact_Form_Plugin_Test extends BaseTestCase {

	/**
	 * The `$post` global as it was when the test started, restored in tearDown().
	 *
	 * @var \WP_Post|null
	 */
	private $post_global_backup;

	/**
	 * The `$_POST` superglobal as it was when the test started, restored in tearDown().
	 *
	 * @var array
	 */
	private $post_superglobal_backup;

	/**
	 * Test that ::revert_that_print works correctly
	 *
	 * @dataProvider arrayReversals
	 */
	#[DataProvider( 'arrayReversals' )]
	public function testStaticPrintReversal( $array, $decode_html ) {
		$print = print_r( $array, true );
		$this->assertEquals( $array, Contact_Form_Plugin::reverse_that_print( $print, $decode_html ) );
	}

	/**
	 * Data provider for testStaticPrintReversal
	 */
	public static function arrayReversals() {
		return array(
			'nested array' => array(
				array(
					'some',
					'array',
					'with' => array( 'nested', 'arrays' ),
				),
				false,
			),
			'multiline'    => array(
				array(
					'entry'        => "with\njumps",
					'tricky entry' => "with\n[line] =&gt; jumps",
				),
				true,
			),
		);
	}

	/**
	 * Tests the render output of gutenblock_render_field_checkbox_multiple.
	 */
	public function test_gutenblock_render_field_checkbox_multiple_shortcode() {
		$block = array(
			'blockName'   => 'jetpack/field-checkbox-multiple',
			'attrs'       => array(
				'required'             => false,
				'shareFieldAttributes' => false,
				'className'            => 'is-style-list',
			),
			'innerBlocks' => array(
				array(
					'blockName' => 'jetpack/label',
					'attrs'     => array(
						'label'       => 'Choose several options',
						'placeholder' => 'Add label…',
						'textColor'   => 'swamp-green',
						'style'       => array(
							'elements' => array(
								'link' => array( 'color' => array( 'text' => 'var:preset|color|accent-3' ) ),
							),
						),
					),
				),
				array(
					'blockName'   => 'jetpack/options',
					'attrs'       => array(
						'style' => array(
							'spacing' => array(
								'blockGap' => 'var:preset|spacing|40',
							),
						),
					),
					'innerBlocks' => array(
						array(
							'blockName' => 'jetpack/option',
							'attrs'     => array(
								'label' => 'truth',
								'style' => array(
									'color'      => array( 'text' => 'caramel' ),
									'elements'   => array(
										'link' => array( 'color' => array( 'text' => 'caramel' ) ),
									),
									'typography' => array(
										'fontSize' => '24px',
									),
								),
							),
						),
						array(
							'blockName' => 'jetpack/option',
							'attrs'     => array(
								'label' => 'dare',
								'style' => array(
									'color'      => array( 'text' => 'gummy' ),
									'elements'   => array(
										'link' => array( 'color' => array( 'text' => 'gummy' ) ),
									),
									'typography' => array(
										'fontSize' => '24px',
									),
								),
							),
						),
					),
				),
			),
		);

		// Render the shortcode.
		$shortcode = Contact_Form_Plugin::gutenblock_render_field_checkbox_multiple( array(), '', new WP_Block( $block ) );
		$expected  = '[contact-field type="checkbox-multiple" label="Choose several options" labelclasses="wp-block-jetpack-label has-text-color has-swamp-green-color" labelhiddenbyblockvisibility="" optionsclasses="wp-block-jetpack-options" options="truth,dare" optionsdata="&#091;{&quot;label&quot;:&quot;truth&quot;&#044;&quot;class&quot;:&quot;has-text-color wp-block-jetpack-option&quot;&#044;&quot;style&quot;:&quot;color:caramel; font-size:24px;&quot;}&#044;{&quot;label&quot;:&quot;dare&quot;&#044;&quot;class&quot;:&quot;has-text-color wp-block-jetpack-option&quot;&#044;&quot;style&quot;:&quot;color:gummy; font-size:24px;&quot;}&#093;" stylevariationattributes="" stylevariationclasses="" stylevariationstyles="" fieldwrapperclasses="wp-block-jetpack-field-checkbox-multiple"/]';

		$this->assertEquals( $expected, $shortcode, 'Shortcode is not as expected' );
	}

	/**
	 * Tests the render output of gutenblock_render_field_checkbox.
	 */
	public function test_gutenblock_render_field_checkbox_shortcode() {
		$block     = array(
			'blockName'   => 'jetpack/field-checkbox',
			'attrs'       => array(
				'required' => false,
			),
			'innerBlocks' => array(
				array(
					'blockName' => 'jetpack/option',
					'attrs'     => array(
						'label'        => 'single',
						'isStandalone' => true,
						'style'        => array(
							'color'      => array( 'text' => 'caramel' ),
							'elements'   => array(
								'link' => array( 'color' => array( 'text' => 'caramel' ) ),
							),
							'typography' => array(
								'fontSize' => '24px',
							),
						),
					),
				),
			),
		);
		$shortcode = Contact_Form_Plugin::gutenblock_render_field_checkbox( array(), '', new WP_Block( $block ) );
		$expected  = '[contact-field type="checkbox" label="single" optionclasses="wp-block-jetpack-option has-text-color" optionstyles="color:caramel;font-size:24px" fieldwrapperclasses="wp-block-jetpack-field-checkbox"/]';

		$this->assertEquals( $expected, $shortcode );
	}

	/**
	 * Tests that requiredText from jetpack/option block is passed through correctly in checkbox field.
	 */
	public function test_gutenblock_render_field_checkbox_with_required_text() {
		$block     = array(
			'blockName'   => 'jetpack/field-checkbox',
			'attrs'       => array(
				'required' => true,
			),
			'innerBlocks' => array(
				array(
					'blockName' => 'jetpack/option',
					'attrs'     => array(
						'label'        => 'I agree to the terms',
						'isStandalone' => true,
						'requiredText' => '(must check)',
					),
				),
			),
		);
		$shortcode = Contact_Form_Plugin::gutenblock_render_field_checkbox( array(), '', new WP_Block( $block ) );
		$expected  = '[contact-field type="checkbox" label="I agree to the terms" optionclasses="wp-block-jetpack-option" requiredText="(must check)" fieldwrapperclasses="wp-block-jetpack-field-checkbox"/]';

		$this->assertEquals( $expected, $shortcode );
	}

	/**
	 * Tests the render output of gutenblock_render_field_hidden.
	 */
	public function test_gutenblock_render_field_hidden_shortcode() {
		// Test with attributes passed directly to the method
		$atts = array(
			'name'  => 'hidden_field',
			'value' => 'hidden_value',
		);

		$shortcode = Contact_Form_Plugin::gutenblock_render_field_hidden( $atts, '' );
		$expected  = '[contact-field name="hidden_field" value="hidden_value" type="hidden"/]';

		$this->assertEquals( $expected, $shortcode );
	}

	/**
	 * Tests the render output of gutenblock_render_field_text.
	 */
	public function test_gutenblock_gutenblock_render_field_text_shortcode() {
		$block     = array(
			'blockName'   => 'field-text',
			'innerBlocks' => array(
				array(
					'blockName' => 'jetpack/label',
					'attrs'     => array(
						'label'        => 'Label',
						'requiredText' => 'Do it',
						'style'        => array(
							'color'      => array( 'text' => 'caramel' ),
							'elements'   => array(
								'link' => array( 'color' => array( 'text' => 'caramel' ) ),
							),
							'typography' => array(
								'fontSize' => '24px',
							),
						),
					),
				),
				array(
					'blockName' => 'jetpack/input',
					'attrs'     => array(
						'label'       => 'Label',
						'placeholder' => 'hi!',
						'min'         => '1',
						'max'         => '10',
						'style'       => array(
							'color'      => array( 'text' => 'toot' ),
							'border'     => array(
								'color' => 'toot',
								'width' => '1px',
							),
							'typography' => array(
								'fontSize' => '33rem',
							),
						),
					),
				),
			),
		);
		$shortcode = Contact_Form_Plugin::gutenblock_render_field_text( array(), '', new WP_Block( $block ) );
		$expected  = '[contact-field type="text" label="Label" requiredText="Do it" labelclasses="wp-block-jetpack-label has-text-color" labelstyles="color:caramel;font-size:24px" labelhiddenbyblockvisibility="" placeholder="hi!" min="1" max="10" inputclasses="wp-block-jetpack-input has-text-color has-border-color" inputstyles="color:toot;font-size:33rem;border-color:toot;border-width:1px" stylevariationattributes="{&quot;border&quot;:{&quot;color&quot;:&quot;toot&quot;&#044;&quot;width&quot;:&quot;1px&quot;}}" stylevariationclasses=" has-border-color" stylevariationstyles="border-color:toot;border-width:1px" fieldwrapperclasses="wp-block-jetpack-field-text"/]';

		$this->assertEquals( $expected, $shortcode );
	}

	/**
	 * Tests that gutenblock_render_field_file does not wrap its output in an extra element.
	 *
	 * The file field must render like every other gutenblock_render_field_* method - the
	 * bare shortcode, with no extra wrapper. An extra wrapper demotes the field's own
	 * `.grunion-field-wrap` shell from being the contact form's direct flex child, which
	 * makes the field collapse to its content width on the front end instead of filling
	 * the form.
	 */
	public function test_gutenblock_render_field_file_has_no_extra_wrapper() {
		$block = array(
			'blockName'   => 'jetpack/field-file',
			'attrs'       => array(),
			'innerBlocks' => array(
				array(
					'blockName' => 'jetpack/label',
					'attrs'     => array( 'label' => 'Upload a file' ),
				),
				array(
					'blockName' => 'jetpack/dropzone',
					'attrs'     => array(),
				),
			),
		);

		$output = Contact_Form_Plugin::gutenblock_render_field_file( array(), '', new WP_Block( $block ) );

		$this->assertStringNotContainsString( '<div class="jetpack-form-file-field">', $output );
		$this->assertStringStartsWith( '[contact-field', trim( $output ) );
		$this->assertStringContainsString( 'type="file"', $output );
	}

	/**
	 * The block's `maxfiles` attribute has to survive the trip into the shortcode the field
	 * renders as, or the editor setting silently does nothing.
	 *
	 * The name is lowercase to match the PHP side, where shortcode_atts() reads an all-lowercase
	 * list of defaults. Camel case would survive this particular path anyway, because WordPress
	 * lowercases attribute names as it parses the shortcode text back — so this pins the name as
	 * much as the plumbing.
	 */
	public function test_gutenblock_render_field_file_carries_max_files() {
		$block = array(
			'blockName'   => 'jetpack/field-file',
			'attrs'       => array( 'maxfiles' => 3 ),
			'innerBlocks' => array(
				array(
					'blockName' => 'jetpack/label',
					'attrs'     => array( 'label' => 'Attachments' ),
				),
				array(
					'blockName' => 'jetpack/dropzone',
					'attrs'     => array(),
				),
			),
		);

		$output = Contact_Form_Plugin::gutenblock_render_field_file(
			array( 'maxfiles' => 3 ),
			'',
			new WP_Block( $block )
		);

		$this->assertStringContainsString( 'maxfiles="3"', $output );
	}

	/**
	 * Tests the render output of gutenblock_render_field_radio.
	 */
	public function test_gutenblock_gutenblock_render_field_radio() {
		$block = array(
			'blockName'   => 'jetpack/field-radio',
			'attrs'       => array(
				'required'  => true,
				'width'     => '100%',
				'className' => 'is-style-button some-custom-class',
			),
			'innerBlocks' => array(
				array(
					'blockName' => 'jetpack/label',
					'attrs'     => array(
						'label'       => 'Radio gaga',
						'placeholder' => 'Radio gaga…',
						'textColor'   => 'turmoil-purple',
						'style'       => array(
							'elements' => array(
								'link' => array( 'color' => array( 'text' => 'var:preset|color|turmoil-purple' ) ),
							),
						),
					),
				),
				array(
					'blockName'   => 'jetpack/options',
					'attrs'       => array(
						'type' => 'radio',
					),
					'innerBlocks' => array(
						array(
							'blockName' => 'jetpack/option',
							'attrs'     => array(
								'label' => 'freddy',
								'style' => array(
									'color'      => array( 'text' => 'reddo' ),
									'elements'   => array(
										'link' => array( 'color' => array( 'text' => 'greeno' ) ),
									),
									'typography' => array(
										'fontSize' => '24px',
									),
								),
							),
						),
						array(
							'blockName' => 'jetpack/option',
							'attrs'     => array(
								'label' => 'brian',
								'style' => array(
									'color'      => array( 'text' => 'blueo' ),
									'elements'   => array(
										'link' => array( 'color' => array( 'text' => 'orango' ) ),
									),
									'typography' => array(
										'fontSize' => '100rem',
									),
								),
							),
						),
					),
				),
			),
		);

		// Render the shortcode.
		$shortcode = Contact_Form_Plugin::gutenblock_render_field_radio( array(), '', new WP_Block( $block ) );
		$expected  = '[contact-field type="radio" label="Radio gaga" labelclasses="wp-block-jetpack-label has-text-color has-turmoil-purple-color" labelhiddenbyblockvisibility="" optionsclasses="wp-block-jetpack-options" options="freddy,brian" optionsdata="&#091;{&quot;label&quot;:&quot;freddy&quot;&#044;&quot;class&quot;:&quot;has-text-color wp-block-jetpack-option&quot;&#044;&quot;style&quot;:&quot;color:reddo; font-size:24px;&quot;}&#044;{&quot;label&quot;:&quot;brian&quot;&#044;&quot;class&quot;:&quot;has-text-color wp-block-jetpack-option&quot;&#044;&quot;style&quot;:&quot;color:blueo; font-size:100rem;&quot;}&#093;" stylevariationattributes="" stylevariationclasses="" stylevariationstyles="" fieldwrapperclasses="wp-block-jetpack-field-radio"/]';

		$this->assertEquals( $expected, $shortcode, 'Shortcode is not as expected' );
	}

	/**
	 * Test that ::block_attributes_to_shortcode_attributes works correctly with styles.
	 *
	 * @dataProvider data_provider_block_attributes_to_shortcode_attributes_with_styles
	 *
	 * @param array  $expected The expected shortcode attributes.
	 * @param array  $atts The attributes of the shortcode block.
	 * @param array  $inner_blocks The inner blocks of the block.
	 * @param string $type The type of the field.
	 */
	#[DataProvider( 'data_provider_block_attributes_to_shortcode_attributes_with_styles' )]
	public function test_block_attributes_to_shortcode_attributes_with_styles( $expected, $atts = array(), $inner_blocks = array(), $type = 'text' ) {
		$block                = array(
			'blockName'   => 'jetpack/field-name',
			'attrs'       => array(
				'required' => false,
			),
			'innerBlocks' => $inner_blocks,
		);
		$shortcode_attributes = Contact_Form_Plugin::block_attributes_to_shortcode_attributes( $atts, $type, new WP_Block( $block ) );

		// Sorting here so we don't have to care about the order of the attributes in the shortcode/data provider.
		$expected_keys = array_keys( $expected );
		$actual_keys   = array_keys( $shortcode_attributes );
		sort( $expected_keys );
		sort( $actual_keys );
		$this->assertEquals( $expected_keys, $actual_keys );

		foreach ( $expected as $key => $value ) {
			$this->assertEquals( $value, $shortcode_attributes[ $key ] );
		}
	}

	/**
	 * Data provider for test_block_attributes_to_shortcode_attributes_with_styles
	 *
	 * @return array
	 */
	public static function data_provider_block_attributes_to_shortcode_attributes_with_styles() {
		return array(
			'label and input'   => array(
				'expected'     => array(
					'labelclasses'                 => 'wp-block-jetpack-label has-text-color has-accent-3-color',
					'labelstyles'                  => 'font-size:32px;',
					'labelhiddenbyblockvisibility' => '',
					'inputclasses'                 => 'wp-block-jetpack-input has-text-color has-background has-border-color',
					'inputstyles'                  => 'color:swamp-green;background-color:swamp-red; font-size:24px;font-style:italic;font-weight:bold;line-height:1.5;letter-spacing:0.1em; border-color:swamp-blue;border-style:dashed;border-width:1px;',
					'label'                        => 'Label and Input',
					'requiredText'                 => 'Do it',
					'placeholder'                  => 'Yo',
					'min'                          => '1',
					'max'                          => '10',
					'type'                         => 'text',
					'fieldwrapperclasses'          => 'wp-block-jetpack-field-text',
					'stylevariationclasses'        => ' has-background has-border-color',
					'stylevariationattributes'     => '{"border":{"color":"swamp-blue","width":"1px","style":"dashed"},"color":{"background":"swamp-red"}}',
					'stylevariationstyles'         => 'background-color:swamp-red; border-color:swamp-blue;border-style:dashed;border-width:1px;',
				),
				'atts'         => array(),
				'inner_blocks' => array(
					array(
						'blockName' => 'jetpack/label',
						'attrs'     => array(
							'label'        => 'Label and Input',
							'textColor'    => 'accent-3',
							'requiredText' => 'Do it',
							'style'        => array(
								'elements'   => array(
									'link' => array( 'color' => array( 'text' => 'var:preset|color|accent-3' ) ),
								),
								'typography' => array(
									'fontSize' => '32px',
								),
							),
						),
					),
					array(
						'blockName' => 'jetpack/input',
						'attrs'     => array(
							'placeholder' => 'Yo',
							'min'         => '1',
							'max'         => '10',
							'type'        => 'text',
							'style'       => array(
								'color'      => array(
									'text'       => 'swamp-green',
									'background' => 'swamp-red',
								),
								'typography' => array(
									'fontSize'      => '24px',
									'fontWeight'    => 'bold',
									'fontStyle'     => 'italic',
									'lineHeight'    => '1.5',
									'letterSpacing' => '0.1em',
								),
								'border'     => array(
									'color' => 'swamp-blue',
									'width' => '1px',
									'style' => 'dashed',
								),
							),
						),
					),
				),
			),
			'option'            => array(
				'expected'     => array(
					'optionclasses'       => 'wp-block-jetpack-option has-text-color has-swamp-cheese-color',
					'optionstyles'        => 'font-size:24px;font-style:italic;font-weight:bold;line-height:1.5;letter-spacing:0.1em;',
					'label'               => 'Option',
					'requiredText'        => null,
					'type'                => 'radio',
					'fieldwrapperclasses' => 'wp-block-jetpack-field-radio',
				),
				'atts'         => array(),
				'inner_blocks' => array(
					array(
						'blockName' => 'jetpack/option',
						'attrs'     => array(
							'label'     => 'Option',
							'textColor' => 'swamp-cheese',
							'style'     => array(
								'color'      => array(
									'background' => 'swamp-cheese',
								),
								'typography' => array(
									'fontSize'      => '24px',
									'fontWeight'    => 'bold',
									'fontStyle'     => 'italic',
									'lineHeight'    => '1.5',
									'letterSpacing' => '0.1em',
								),
								'border'     => array(
									'color' => 'swamp-cheese',
									'width' => '1px',
									'style' => 'dashed',
								),
							),
						),
					),
				),
				'type'         => 'radio',
			),
			'label and options' => array(
				'expected'     => array(
					'class'                        => 'some-custom-class',
					'labelclasses'                 => 'wp-block-jetpack-label has-text-color has-accent-3-color',
					'labelstyles'                  => 'letter-spacing:0.1em;',
					'labelhiddenbyblockvisibility' => '',
					'options'                      => 'Option 1,Option 2',
					'optionsdata'                  => '[{"label":"Option 1","class":"has-text-color has-sweet-potato-option-1-color wp-block-jetpack-option","style":"font-size:24px;font-weight:bold;line-height:1.5;letter-spacing:0.1em;"},{"label":"Option 2","class":"has-text-color has-sweet-potato-option-2-color wp-block-jetpack-option","style":"font-size:22px;font-weight:normal;"}]',
					'label'                        => 'Label multiple options',
					'type'                         => 'checkbox-multiple',
					'requiredText'                 => 'Do it again',
					'fieldwrapperclasses'          => 'wp-block-jetpack-field-checkbox-multiple is-style-button  is-style-button-wrap',
					'optionsclasses'               => 'wp-block-jetpack-options has-background',
					'optionsstyles'                => 'background-color:green-tonight; border-top-width:2px;border-top-color:terrible-red;border-top-style:solid;',
					'stylevariationclasses'        => ' has-background',
					'stylevariationattributes'     => '{"border":{"top":{"color":"terrible-red","width":"2px","style":"solid","radius":"10px"}},"color":{"background":"green-tonight"}}',
					'stylevariationstyles'         => 'background-color:green-tonight; border-top-width:2px;border-top-color:terrible-red;border-top-style:solid;',
				),
				'atts'         => array(
					'className' => 'is-style-button some-custom-class',
				),
				'inner_blocks' => array(
					array(
						'blockName' => 'jetpack/label',
						'attrs'     => array(
							'label'        => 'Label multiple options',
							'textColor'    => 'accent-3',
							'requiredText' => 'Do it again',
							'style'        => array(
								'elements'   => array(
									'link' => array( 'color' => array( 'text' => 'var:preset|color|accent-3' ) ),
								),
								'typography' => array(
									'letterSpacing' => '0.1em',
								),
							),
						),
					),
					array(
						'blockName'   => 'jetpack/options',
						'attrs'       => array(
							'type'  => 'radio',
							'style' => array(
								'border' => array(
									'top' => array(
										'color'  => 'terrible-red',
										'width'  => '2px',
										'style'  => 'solid',
										'radius' => '10px',
									),
								),
								'color'  => array(
									'background' => 'green-tonight',
								),
							),
						),
						'innerBlocks' => array(
							array(
								'blockName' => 'jetpack/option',
								'attrs'     => array(
									'label'     => 'Option 1',
									'textColor' => 'sweet-potato-option1',
									'style'     => array(
										'color'      => array(
											'background' => 'sweet-potato-option1',
										),
										'typography' => array(
											'fontSize'   => '24px',
											'fontWeight' => 'bold',
											'lineHeight' => '1.5',
											'letterSpacing' => '0.1em',
										),
										'border'     => array(
											'color' => 'sweet-potato-option1',
											'style' => 'dashed',
										),
									),
								),
							),
							array(
								'blockName' => 'jetpack/option',
								'attrs'     => array(
									'label'     => 'Option 2',
									'textColor' => 'sweet-potato-option2',
									'style'     => array(
										'color'      => array(
											'background' => 'sweet-potato-option2',
										),
										'typography' => array(
											'fontSize'   => '22px',
											'fontWeight' => 'normal',
										),
										'border'     => array(
											'color' => 'sweet-potato-option2',
											'width' => '1px',
											'style' => 'gotted',
										),
									),
								),
							),
						),
					),
				),
				'type'         => 'checkbox-multiple',
			),
		);
	}

	/**
	 * The constructor is what wires this package into WordPress, and the rest of
	 * the suite leans on that wiring: the shortcodes the Contact_Form
	 * constructor parses with, the feedback post type the REST routes hang off,
	 * the spam and comment filters. tests/php/bootstrap.php runs it once for the
	 * whole run, so assert here what it registered rather than leaving it to be
	 * assumed.
	 *
	 * Contact_Form_Plugin::init() keeps its instance in a function static, so a
	 * second one has to come from the constructor directly. The constructor is
	 * protected, hence the closure bound to the class's scope - reflection would
	 * need setAccessible(), which is required before PHP 8.1 and deprecated from
	 * PHP 8.5. The duplicate hooks it adds go away with the rest of the test's
	 * hooks when WorDBless tears down.
	 */
	public function test_construction_registers_the_wordpress_integration() {
		$construct = Closure::bind(
			static function () {
				// @phan-suppress-next-line PhanAccessMethodProtected -- The closure is bound to the class's own scope below, which Phan does not model.
				return new Contact_Form_Plugin();
			},
			null,
			Contact_Form_Plugin::class
		);
		$plugin    = $construct();

		$this->assertTrue( shortcode_exists( 'contact-form' ), 'The contact-form shortcode should be registered.' );
		$this->assertTrue( shortcode_exists( 'contact-field' ), 'The contact-field shortcode should be registered.' );
		$this->assertTrue( shortcode_exists( 'contact-field-option' ), 'The contact-field-option shortcode should be registered.' );

		$this->assertTrue( post_type_exists( 'feedback' ), 'The feedback post type should be registered.' );

		$this->assertNotFalse(
			has_filter( 'jetpack_contact_form_is_spam', array( $plugin, 'is_spam_blocklist' ) ),
			'Submissions should be run past the blocklist.'
		);
		$this->assertNotFalse(
			has_filter( 'comments_open', array( $plugin, 'restrict_feedback_comments_to_logged_in' ) ),
			'Feedback comments should be restricted to logged-in users.'
		);
		$this->assertNotFalse(
			has_action( 'transition_post_status', array( $plugin, 'track_feedback_status_change' ) ),
			'Feedback status changes should be tracked.'
		);
		$this->assertNotFalse(
			has_filter( 'wp_privacy_personal_data_exporters', array( $plugin, 'register_personal_data_exporter' ) ),
			'Feedback should be included in a personal data export.'
		);
	}

	public function test_process_form_with_jwt() {
		$this->setup_token_test( null, 'Test User' );

		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->process_form_submission();

		$this->assertInstanceOf( WP_Error::class, $result, 'Expected a WP_Error when processing the form submission.' );
		$this->assertEquals( 'check_spam', $result->get_error_code(), 'Expected the error code to be "check_spam".' );
	}

	public function test_process_form_with_jwt_validation_error() {
		$this->setup_token_test( null );

		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->process_form_submission();
		$this->assertInstanceOf( Form_Submission_Error::class, $result, 'Expected a Form_Submission_Error when processing the form submission.' );
		$this->assertEquals( 'Name field is required.', $result->get_error_message(), 'Expected the error message to be "Name field is required.".' );
		$this->assertTrue( $result->is_validation_type(), 'Expected this to be a validation error.' );
	}

	public function test_process_form_with_fake_jwt() {
		$this->setup_token_test( 'fake.jwt.token' );

		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->process_form_submission();

		$this->assertInstanceOf( Form_Submission_Error::class, $result, 'Expected a Form_Submission_Error when processing the form submission with invalid JWT.' );
		$this->assertEquals( 'invalid_jwt', $result->get_error_code(), 'Expected the error code to be "invalid_jwt".' );
		$this->assertTrue( $result->is_system_type(), 'Expected this to be a system error.' );
	}

	public function test_process_form_rejects_zero_form_id_with_jwt() {
		$this->setup_token_test( null, 'Test User' );

		// A valid signed token, but the posted id does not identify the signed form.
		$_POST['contact-form-id'] = '0';

		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->process_form_submission();

		$this->assertInstanceOf( Form_Submission_Error::class, $result, 'Expected a Form_Submission_Error when the posted id does not match the signed source.' );
		$this->assertEquals( 'form_id_mismatch_post', $result->get_error_code(), 'Expected the error code to be "form_id_mismatch_post".' );
		$this->assertTrue( $result->is_system_type(), 'Expected this to be a system error.' );
	}

	public function test_process_form_rejects_foreign_form_id_with_jwt() {
		$this->setup_token_test( null, 'Test User' );

		// Another real post is still not the source the token was signed for.
		$other_post_id = wp_insert_post(
			array(
				'post_title'  => 'Another Post',
				'post_status' => 'publish',
				'post_type'   => 'post',
			)
		);
		$this->assertGreaterThan( 0, $other_post_id, 'Failed to create the second post the test relies on.' );
		$_POST['contact-form-id'] = (string) $other_post_id;

		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->process_form_submission();

		$this->assertInstanceOf( Form_Submission_Error::class, $result, 'Expected a Form_Submission_Error for a form id that is not the signed source.' );
		$this->assertEquals( 'form_id_mismatch_post', $result->get_error_code(), 'Expected the error code to be "form_id_mismatch_post".' );

		wp_delete_post( $other_post_id, true );
	}

	public function test_process_form_accepts_no_post_context_with_jwt() {
		/*
		 * A form rendered with no post in scope signs a ('single', 0) source and
		 * posts a non-numeric id ('jp-form'). The id gate must not treat that as a
		 * mismatch -- there is no post to bind to. Mirrors validate_parent_post().
		 *
		 * setUp() has already nulled the $post global, and tearDown() restores the
		 * $post global, $_POST and the current user, so there is nothing to save or
		 * clean up here. Submit as a logged-out visitor, the way the JWT path runs.
		 */
		wp_set_current_user( 0 );

		$form                              = new Contact_Form( array( 'to' => 'test@example.com' ), "[contact-field label='Name' type='name' required='1'/]" );
		$_POST['jetpack_contact_form_jwt'] = $form->get_jwt();
		$_POST['contact-form-hash']        = $form->hash;
		$_POST['contact-form-id']          = 'jp-form';

		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->process_form_submission();

		// It should fall through to normal validation (Name is required and empty),
		// not be rejected by the id gate.
		$this->assertInstanceOf( Form_Submission_Error::class, $result );
		$this->assertNotEquals( 'form_id_mismatch_post', $result->get_error_code(), 'A form with no post in scope must not be rejected by the id gate.' );
	}

	public function test_process_form_accepts_non_post_source_mismatch_with_jwt() {
		/*
		 * A widget (non-post) source is never bound to a post id, whatever the
		 * posted contact-form-id is.
		 *
		 * setUp() has already nulled the $post global, and tearDown() restores the
		 * $post global, $_POST and the current user, so there is nothing to save or
		 * clean up here. Submit as a logged-out visitor, the way the JWT path runs.
		 */
		wp_set_current_user( 0 );

		$form                              = new Contact_Form(
			array(
				'to'     => 'test@example.com',
				'widget' => 'text-2',
			),
			"[contact-field label='Name' type='name' required='1'/]"
		);
		$_POST['jetpack_contact_form_jwt'] = $form->get_jwt();
		$_POST['contact-form-hash']        = $form->hash;
		$_POST['contact-form-id']          = 'widget-does-not-match';

		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->process_form_submission();

		$this->assertInstanceOf( Form_Submission_Error::class, $result );
		$this->assertNotEquals( 'form_id_mismatch_post', $result->get_error_code(), 'A non-post source must not be bound to a post id.' );
	}

	/**
	 * A submission without a token is ignored, whichever kind of form it claims to be.
	 *
	 * @dataProvider data_provider_missing_token_form_ids
	 *
	 * @param string|null $id The posted form id, or null for the id of the post holding the form.
	 */
	#[DataProvider( 'data_provider_missing_token_form_ids' )]
	public function test_process_form_without_jwt_is_rejected( $id ) {
		$this->setup_token_test( null, 'Test User' );
		unset( $_POST['jetpack_contact_form_jwt'] );
		$_POST['contact-form-id'] = $id ?? (string) $_POST['contact-form-id'];
		$rendered                 = did_filter( 'the_content' );

		$result = Contact_Form_Plugin::init()->process_form_submission();

		$this->assertInstanceOf( Form_Submission_Error::class, $result );
		$this->assertSame( 'missing_jwt', $result->get_error_code() );
		$this->assertTrue( $result->is_system_type() );
		$this->assertSame( $rendered, did_filter( 'the_content' ), 'The form should not be rebuilt from content.' );
	}

	/**
	 * A full-page submission has no other response, so the form it renders again must show the error and keep the answers.
	 *
	 * @dataProvider data_provider_rejected_tokens
	 *
	 * @param string|null $jwt The submitted token, or null for none.
	 */
	#[DataProvider( 'data_provider_rejected_tokens' )]
	public function test_rejected_submission_shows_error_on_rendered_form( $jwt ) {
		global $post;

		wp_set_current_user( 0 );
		$post   = get_post( $this->create_published_post( 'Form page.' ) );
		$_POST  = array_filter(
			array(
				'contact-form-id'          => (string) $post->ID,
				'contact-form-hash'        => 'abcdef',
				'jetpack_contact_form_jwt' => $jwt,
				"g{$post->ID}-name"        => 'Typed Name',
			)
		);
		$render = function () {
			Contact_Form::$forms         = array();
			Contact_Form::$forms_context = array();
			return Contact_Form::parse( array(), '[contact-field label="Name" type="name" /]' );
		};
		$this->assertStringNotContainsString( 'form-error-message', $render() );

		Contact_Form_Plugin::init()->process_form_submission();
		$html = $render();
		Contact_Form::reset_errors();

		$this->assertStringContainsString( "<li class='form-error-message'>Your form was not submitted.", $html );
		$this->assertMatchesRegularExpression( "/<div class='form-error'[^>]* autofocus/", $html, 'The page should scroll to the error.' );
		$this->assertStringContainsString( 'Typed Name', $html );
		$this->assertStringContainsString( "name='jetpack_contact_form_jwt'", $html );
	}

	/**
	 * AJAX errors need somewhere to show when the step navigation block was removed from a multi-step form.
	 */
	public function test_multistep_form_without_navigation_has_error_area() {
		$html = Contact_Form::parse(
			array(),
			'<div data-wp-context=\'{"step":1}\'>[contact-field label="Name" type="name" /]</div><div class="wp-block-button"><button type="submit">Send</button></div>'
		);

		$this->assertSame( 1, substr_count( $html, 'state.showSubmissionError' ) );
	}

	/**
	 * The error is printed in the footer only when no form showed it, such as when the form is gone from the page.
	 */
	public function test_submission_error_falls_back_to_footer() {
		global $post;

		$post = get_post( $this->create_published_post( 'Form page.' ) );
		Contact_Form::set_submission_error( "{$post->ID}-1", 'Not submitted.' );
		Contact_Form::$forms_context = array();

		Contact_Form::parse( array(), '[contact-field label="Name" type="name" /]' );
		ob_start();
		Contact_Form::render_unshown_submission_errors();
		$before = ob_get_clean();

		Contact_Form::parse( array(), '[contact-field label="Name" type="name" /]' );
		ob_start();
		Contact_Form::render_unshown_submission_errors();
		$after = ob_get_clean();
		Contact_Form::reset_errors();

		$this->assertStringContainsString( 'Not submitted.', $before );
		$this->assertSame( '', $after );
	}

	/**
	 * Data provider for test_rejected_submission_shows_error_on_rendered_form.
	 *
	 * @return array
	 */
	public static function data_provider_rejected_tokens() {
		return array(
			'missing' => array( null ),
			'invalid' => array( 'not-a-token' ),
		);
	}

	/**
	 * A submission that fails after its token check must show why, on the form it came from.
	 *
	 * @dataProvider data_provider_late_failures
	 *
	 * @param bool        $with_token Whether the submission carries the form's token.
	 * @param string|null $hash       The posted form hash, or null for the form's own.
	 * @param string      $expected   The message the form should show.
	 */
	#[DataProvider( 'data_provider_late_failures' )]
	public function test_late_failure_shows_error_on_rendered_form( $with_token, $hash, $expected ) {
		global $post;

		wp_set_current_user( 0 );
		add_filter( 'jetpack_forms_require_jwt', '__return_false' );
		add_filter( 'jetpack_contact_form_is_spam', array( $this, 'return_error_for_test' ) );
		kses_remove_filters(); // Kses would leave the shortcode's quotes slashed in WorDBless.
		$post = get_post( $this->create_published_post( '[contact-form][contact-field label="Name" type="name" /][/contact-form]' ) );
		kses_init_filters();
		$render = function () use ( $post ) {
			return apply_filters( 'the_content', $post->post_content );
		};

		Contact_Form::$forms_context = array();
		$html                        = $render();
		preg_match( "/name='contact-form-hash' value='([0-9a-f]+)'/", $html, $form_hash );
		preg_match( "/name='jetpack_contact_form_jwt' value='([^']+)'/", $html, $jwt );
		$_POST = array(
			'action'            => 'grunion-contact-form',
			'contact-form-id'   => (string) $post->ID,
			'contact-form-hash' => $hash ?? $form_hash[1],
			"g{$post->ID}-name" => 'Typed Name',
		) + ( $with_token ? array( 'jetpack_contact_form_jwt' => $jwt[1] ) : array() );

		// The submission request starts with fresh per-request form state.
		Contact_Form::$forms         = array();
		Contact_Form::$forms_context = array();
		Contact_Form_Plugin::init()->process_form_submission();
		$html = $render();
		Contact_Form::reset_errors();

		$this->assertStringContainsString( "<li class='form-error-message'>{$expected}</li>", $html );
	}

	/**
	 * Data provider for test_late_failure_shows_error_on_rendered_form.
	 *
	 * @return array
	 */
	public static function data_provider_late_failures() {
		return array(
			'aborted by the spam check'                 => array( true, null, 'check_spam form submission.' ),
			'aborted by the spam check without a token' => array( false, null, 'check_spam form submission.' ),
			'form not found without a token'            => array( false, 'abcdef', 'An error occurred. Please try again later.' ),
		);
	}

	/**
	 * Data provider for test_process_form_without_jwt_is_rejected.
	 *
	 * @return array
	 */
	public static function data_provider_missing_token_form_ids() {
		return array(
			'post'                => array( null ),
			'widget'              => array( 'widget-text-2-sidebar-1' ),
			'block template'      => array( 'block-template-canvas' ),
			'block template part' => array( 'block-template-part-theme//footer' ),
		);
	}

	/**
	 * A submission without a token renders the post it names as that post, whatever page receives it.
	 *
	 * @dataProvider data_provider_submission_receiving_page
	 *
	 * @param string $receiver         'another' post's page, the requested post's 'own' page, or 'ajax' for admin-ajax.php.
	 * @param bool   $page_in_url      Whether page 2 comes from the URL, as opposed to the submitted fields.
	 * @param string $content          The requested post's content.
	 * @param int    $expected_page    The page the content filters should run on.
	 * @param string $expected_content The content they should receive.
	 */
	#[DataProvider( 'data_provider_submission_receiving_page' )]
	public function test_process_form_without_jwt_renders_content_as_the_requested_post( $receiver, $page_in_url, $content, $expected_page, $expected_content ) {
		global $post, $page, $wp_query;

		add_filter( 'jetpack_forms_require_jwt', '__return_false' );
		wp_set_current_user( 0 );
		$current_id   = $this->create_published_post( 'Current page.' );
		$requested_id = $this->create_published_post( $content );
		$receiver_id  = array(
			'another' => $current_id,
			'own'     => $requested_id,
			'ajax'    => null,
		)[ $receiver ];
		$post         = $receiver_id ? get_post( $receiver_id ) : null;
		$page         = null;

		$seen = array();
		add_filter(
			'the_content',
			function ( $content ) use ( &$seen ) {
				$seen[] = array( get_the_ID(), $GLOBALS['page'], $content );
				return $content;
			},
			1
		);

		$_POST      = array(
			'contact-form-id'   => (string) $requested_id,
			'contact-form-hash' => 'abcdef',
		);
		$main_query = $wp_query;
		$wp_query   = new \WP_Query();
		if ( $receiver_id ) {
			$wp_query->is_single         = true;
			$wp_query->is_singular       = true;
			$wp_query->queried_object    = get_post( $receiver_id );
			$wp_query->queried_object_id = $receiver_id;
		}
		if ( $page_in_url ) {
			$wp_query->set( 'page', 2 );
		} else {
			$_POST['page'] = '2';
		}
		$loops    = did_action( 'the_post' );
		$result   = Contact_Form_Plugin::init()->process_form_submission();
		$wp_query = $main_query;

		$this->assertSame( array( array( $requested_id, $expected_page, $expected_content ) ), $seen );
		$this->assertSame( 'form_not_found', $result->get_error_code() );
		$this->assertSame( $receiver_id, $post->ID ?? null, 'The current post should be restored.' );
		$this->assertNull( $page, 'The current page number should be restored.' );
		$this->assertSame( $loops, did_action( 'the_post' ), 'Core would read the restored, empty loop globals.' );
	}

	/**
	 * Data provider for test_process_form_without_jwt_renders_content_as_the_requested_post.
	 *
	 * @return array
	 */
	public static function data_provider_submission_receiving_page() {
		return array(
			'another post, page submitted'        => array( 'another', false, 'First page.<!--nextpage-->Second page.', 2, 'Second page.' ),
			'another post, its URL on page 2'     => array( 'another', true, 'First page.<!--nextpage-->Second page.', 1, 'First page.' ),
			'its own post, URL on page 2'         => array( 'own', true, 'First page.<!--nextpage-->Second page.', 2, 'Second page.' ),
			'its own unsplit post, URL on page 2' => array( 'own', true, 'Only page.', 1, 'Only page.' ),
			'admin-ajax.php, page submitted'      => array( 'ajax', false, 'First page.<!--nextpage-->Second page.', 2, 'Second page.' ),
		);
	}

	/**
	 * A loop in the requested post's content leaves the current post's loop state usable afterwards.
	 */
	public function test_process_form_without_jwt_after_a_loop_in_the_content() {
		global $post, $page, $wp_query;

		add_filter( 'jetpack_forms_require_jwt', '__return_false' );
		wp_set_current_user( 0 );
		$current_id   = $this->create_published_post( 'Current page.' );
		$requested_id = $this->create_published_post( 'Requested post.' );
		$listed_id    = $this->create_published_post( 'Listed post.' );
		$post         = get_post( $current_id );
		$page         = null;
		$main_query   = $wp_query;
		$wp_query     = new \WP_Query();

		// What a Query Loop block does while it renders.
		add_filter(
			'the_content',
			function ( $content ) use ( $listed_id ) {
				setup_postdata( get_post( $listed_id ) );
				return $content;
			}
		);

		$_POST = array(
			'contact-form-id'   => (string) $requested_id,
			'contact-form-hash' => 'abcdef',
		);
		Contact_Form_Plugin::init()->process_form_submission();
		$wp_query = $main_query;

		$this->assertSame( $current_id, $post->ID );
		$this->assertSame( 'Current page.', get_the_content() );
	}

	/**
	 * A submission without a token reaches only the forms the requested post shows the visitor.
	 *
	 * @dataProvider data_provider_form_position
	 *
	 * @param string $content  The post content, where GATE marks the end of what the visitor may see.
	 * @param string $expected The expected result code; check_spam means the form accepted the submission.
	 */
	#[DataProvider( 'data_provider_form_position' )]
	public function test_process_form_without_jwt_respects_gated_content( $content, $expected ) {
		global $post, $page;

		add_filter( 'jetpack_forms_require_jwt', '__return_false' );
		wp_set_current_user( 0 );
		$requested_id = $this->create_published_post( $content );
		add_filter( 'jetpack_contact_form_is_spam', array( $this, 'return_error_for_test' ) );

		// The form as a visitor with access loaded it.
		$post                        = get_post( $requested_id );
		$page                        = 1;
		Contact_Form::$forms         = array();
		Contact_Form::$forms_context = array();
		apply_filters( 'the_content', $content );
		$hash = array_key_first( Contact_Form::$forms );

		Contact_Form::$forms         = array();
		Contact_Form::$forms_context = array();
		$post                        = null;
		$page                        = null;
		add_filter(
			'the_content',
			function ( $content ) use ( $requested_id ) {
				return get_the_ID() === $requested_id ? strstr( $content, 'GATE', true ) : $content;
			},
			8
		);

		$_POST  = array(
			'contact-form-id'       => (string) $requested_id,
			'contact-form-hash'     => $hash,
			"g{$requested_id}-name" => 'Test User',
		);
		$result = Contact_Form_Plugin::init()->process_form_submission();

		$this->assertSame( $expected, $result->get_error_code() );
	}

	/**
	 * Data provider for test_process_form_without_jwt_respects_gated_content.
	 *
	 * @return array
	 */
	public static function data_provider_form_position() {
		$form = '[contact-form][contact-field label=Name type=name /][/contact-form]';

		return array(
			'form above the gate' => array( $form . 'GATE', 'check_spam' ),
			'form below the gate' => array( 'GATE' . $form, 'form_not_found' ),
		);
	}

	/**
	 * Create a published post.
	 *
	 * @param string $content The post content.
	 * @return int The post ID.
	 */
	private function create_published_post( $content ) {
		return wp_insert_post(
			array(
				'post_title'   => 'Test post',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);
	}

	public function test_process_form_with_deleted_parent_post() {
		$post_id = $this->setup_token_test( null, 'Test User' );

		// Delete the parent post after JWT is created
		wp_delete_post( $post_id, true );

		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->process_form_submission();

		$this->assertInstanceOf( Form_Submission_Error::class, $result, 'Expected a Form_Submission_Error when parent post is deleted.' );
		$this->assertEquals( 'form_unavailable', $result->get_error_code(), 'Expected the error code to be "form_unavailable".' );
		$this->assertEquals( 'This form is no longer available.', $result->get_error_message(), 'Expected appropriate error message.' );
		$this->assertTrue( $result->is_system_type(), 'Expected this to be a system error.' );
	}

	public function test_process_form_with_trashed_parent_post() {
		$post_id = $this->setup_token_test( null, 'Test User' );

		// Move the parent post to trash after JWT is created
		wp_trash_post( $post_id );

		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->process_form_submission();

		$this->assertInstanceOf( Form_Submission_Error::class, $result, 'Expected a Form_Submission_Error when parent post is trashed.' );
		$this->assertEquals( 'form_unavailable', $result->get_error_code(), 'Expected the error code to be "form_unavailable".' );
		$this->assertEquals( 'This form is no longer available.', $result->get_error_message(), 'Expected appropriate error message.' );
		$this->assertTrue( $result->is_system_type(), 'Expected this to be a system error.' );
	}

	/**
	 * Publish a post holding a contact form and stage a submission for it in `$_POST`.
	 *
	 * The `$post` global, `$_POST` and the current user are all reset by
	 * tearDown(), so callers don't have to clean up after themselves.
	 *
	 * @param string|null $token The JWT to submit. Defaults to a valid one for the form.
	 * @param string|null $name  Value for the form's required Name field. Omit to submit it empty.
	 * @return int The ID of the post holding the form.
	 */
	private function setup_token_test( $token = null, $name = null ) {
		global $post;
		wp_set_current_user( 0 );
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Test Contact Form',
				'post_content' => '<!-- wp:jetpack/contact-form {"id":"test-contact-form"} /-->',
				'post_status'  => 'publish',
				'post_type'    => 'post',
			)
		);

		$post = get_post( $post_id );
		// We do this because we don't currenly have a way to prevent the redirect to happen.
		add_filter( 'jetpack_contact_form_is_spam', array( $this, 'return_error_for_test' ) );
		$form                              = new Contact_Form( array( 'to' => 'test@example.com' ), "[contact-field label='Name' type='name' required='1'/]" );
		$_POST['jetpack_contact_form_jwt'] = $token ?? $form->get_jwt();
		$_POST['contact-form-hash']        = $form->hash;
		$_POST['contact-form-id']          = $post_id;

		if ( $name ) {
			$_POST[ 'g' . $post_id . '-name' ] = $name;
		}

		return $post_id;
	}

	public function return_error_for_test() {
		return new WP_Error( 'check_spam', 'check_spam form submission.' );
	}

	public function test_export_csv_legacy_data() {
		$plugin       = Contact_Form_Plugin::init();
		$current_post = Utility::create_post_context();
		$post_ids     = array();

		$post_id_1  = Utility::create_legacy_feedback(
			array(
				'1_field_A' => 'value1',
				'2_field_B' => 'value2',
			)
		);
		$post_1     = get_post( $post_id_1 );
		$post_ids[] = $post_id_1;

		$post_id_2  = Utility::create_legacy_feedback(
			array(
				'1_field_A' => 'value1',
				'2_field_C' => 'value2',
				'3_Date'    => '2024-01-01',
			)
		);
		$post_2     = get_post( $post_id_2 );
		$post_ids[] = $post_id_2;

		$default_consent = 'No';
		$ip              = 'https://127.0.0.1';

		$country_code = null; // No country code for legacy feedback
		$prefix_meta  = ' ';
		$this->assertEquals(
			array(
				$prefix_meta . 'ID'           => array( $post_id_1, $post_id_2 ),
				$prefix_meta . 'Date'         => array( $post_1->post_date, $post_2->post_date ),
				$prefix_meta . 'Title'        => array( $current_post->post_title, $current_post->post_title ),
				'field_A'                     => array( 'value1', 'value1' ),
				'field_B'                     => array( 'value2', '' ),
				'field_C'                     => array( '', 'value2' ),
				'Date'                        => array( '', '2024-01-01' ),
				$prefix_meta . 'Source'       => array( '/?p=' . $current_post->ID, '/?p=' . $current_post->ID ),
				$prefix_meta . 'Consent'      => array( $default_consent, $default_consent ),
				$prefix_meta . 'IP Address'   => array( $ip, $ip ),
				$prefix_meta . 'Country code' => array( $country_code, $country_code ),
				$prefix_meta . 'Browser'      => array( null, null ), // No browser for legacy feedback
			),
			$plugin->get_export_feedback_data( $post_ids )
		);

		Utility::destroy_post_context( $current_post );
	}

	/**
	 * Test get_export_feedback_data with empty feedback list
	 */
	public function test_get_export_feedback_data_empty_list() {
		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->get_export_feedback_data( array() );
		$this->assertEquals( array(), $result );
	}

	/**
	 * Test get_export_feedback_data with non-existent feedback IDs
	 */
	public function test_get_export_feedback_data_invalid_ids() {
		// Test with non-existent feedback IDs
		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->get_export_feedback_data( array( 99999, 99998 ) );
		$this->assertEquals( array(), $result );
	}

	/**
	 * Test get_export_feedback_data with mixed field types
	 */
	public function test_get_export_feedback_data_mixed_fields() {
		$current_post = Utility::create_post_context();

		// Create two feedback entries with different field combinations
		$post_id_1 = Utility::create_legacy_feedback(
			array(
				'1_Name'    => 'User 1',
				'2_Message' => 'First message',
			)
		);

		$post_id_2 = Utility::create_legacy_feedback(
			array(
				'1_Name'  => 'User 2',
				'3_Phone' => '123-456-7890',
			)
		);
		$plugin    = Contact_Form_Plugin::init();
		$result    = $plugin->get_export_feedback_data( array( $post_id_1, $post_id_2 ) );

		// Verify that the result contains the expected fields
		$this->assertIsArray( $result );
		$this->assertTrue( isset( $result['Name'] ) );
		$this->assertCount( 2, $result['Name'] );
		$this->assertEquals( array( 'User 1', 'User 2' ), $result['Name'] );

		$this->assertTrue( isset( $result['Message'] ) );
		$this->assertCount( 2, $result['Message'] );
		$this->assertEquals( array( 'First message', '' ), $result['Message'] );

		$this->assertTrue( isset( $result['Phone'] ) );
		$this->assertCount( 2, $result['Phone'] );
		$this->assertEquals( array( '', '123-456-7890' ), $result['Phone'] );

		Utility::destroy_post_context( $current_post );
	}

	public function test_write_export_csv_escapes_formulas_in_labels_and_responses() {
		$current_post    = Utility::create_post_context();
		$triggers        = array( '=', '+', '-', '@', "\t", "\r" );
		$fields          = array( '1_Name' => 'Plain answer' );
		$expected_header = array();
		foreach ( $triggers as $i => $trigger ) {
			// Labels are trimmed, so only answers can start with a tab or CR.
			$label = trim( $trigger ) === '' ? "Label{$i}" : "{$trigger}Label{$i}";

			$fields[ ( $i + 2 ) . "_{$label}" ] = "{$trigger}Answer{$i}";
			$expected_header[ $i ]              = trim( $trigger ) === '' ? $label : "'{$label}";
		}
		$post_ids = array( Utility::create_legacy_feedback( $fields ) );

		$plugin = Contact_Form_Plugin::init();
		$output = fopen( 'php://memory', 'w+' );
		$count  = $plugin->write_export_csv( $output, $plugin->get_export_rows( $post_ids ) );
		rewind( $output );
		$header = fgetcsv( $output, 0, ',', '"', '' );
		$row    = fgetcsv( $output, 0, ',', '"', '' );
		fclose( $output );

		$this->assertSame( 1, $count );
		$this->assertSame( 'Plain answer', $row[ array_search( 'Name', $header, true ) ] );
		foreach ( $triggers as $i => $trigger ) {
			$column = array_search( $expected_header[ $i ], $header, true );
			$this->assertNotFalse( $column, 'Header has ' . wp_json_encode( $expected_header[ $i ], JSON_UNESCAPED_SLASHES ) . '.' );
			$this->assertSame( "'{$trigger}Answer{$i}", $row[ $column ] );
		}

		Utility::destroy_post_context( $current_post );
	}

	/**
	 * Runs isolated because it sends headers, which older PHPUnit refuses after printing output.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_stream_export_csv_writes_every_response_and_returns_the_count() {
		$current_post = Utility::create_post_context();
		$post_ids     = array(
			Utility::create_legacy_feedback( array( '1_Name' => 'First' ) ),
			Utility::create_legacy_feedback( array( '1_Name' => 'Second' ) ),
		);

		ob_start();
		$count = Contact_Form_Plugin::init()->stream_export_csv( $post_ids, false );
		$csv   = ob_get_clean();

		$lines  = array_map(
			static function ( $line ) {
				return str_getcsv( $line, ',', '"', '' );
			},
			array_filter( explode( "\n", $csv ) )
		);
		$header = array_shift( $lines );
		$column = array_search( 'Name', $header, true );

		$this->assertSame( 2, $count );
		$this->assertSame( array( 'First', 'Second' ), array_column( $lines, $column ) );

		Utility::destroy_post_context( $current_post );
	}

	public function test_stream_export_csv_sends_nothing_when_no_response_qualifies() {
		ob_start();
		$count = Contact_Form_Plugin::init()->stream_export_csv( array(), false );
		$csv   = ob_get_clean();

		$this->assertSame( 0, $count );
		$this->assertSame( '', $csv );
	}

	public function test_export_to_gdrive_escapes_formulas_in_labels_and_responses() {
		$current_post = Utility::create_post_context();
		$feedback_id  = Utility::create_legacy_feedback( array( '1_=Label' => '=Answer' ) );
		$user_id      = wp_insert_user(
			array(
				'user_login' => 'gdrive-exporter',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		\Jetpack_Options::update_option( 'id', 1234 );
		\Jetpack_Options::update_option( 'user_tokens', array( $user_id => "key.secret.{$user_id}" ) );
		\Jetpack_Options::update_option( 'blog_token', 'blog.secret' );
		\Automattic\Jetpack\Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		$_POST    = array(
			'feedback_export_nonce_gdrive' => wp_create_nonce( 'feedback_export' ),
			'selected'                     => array( $feedback_id ),
		);
		$_REQUEST = $_POST;

		$sent_rows = null;
		$capture   = function ( $preempt, $args, $url ) use ( &$sent_rows ) {
			if ( str_contains( $url, '/google-drive/sheets' ) ) {
				$body      = json_decode( $args['body'], true );
				$sent_rows = is_array( $body ) ? $body['rows'] : null;
			}
			return array(
				'response' => array( 'code' => 500 ),
				'body'     => '',
			);
		};
		$ids       = function ( $posts, $query ) use ( $feedback_id ) {
			return 'feedback' === $query->get( 'post_type' ) ? array( $feedback_id ) : $posts;
		};
		$die       = function () {
			return /** @return never */ static function () {
				throw new \RuntimeException( 'wp_die' );
			};
		};
		add_filter( 'pre_http_request', $capture, 10, 3 );
		add_filter( 'posts_pre_query', $ids, 10, 2 );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $die );
		try {
			ob_start();
			Contact_Form_Plugin::init()->export_to_gdrive();
		} catch ( \RuntimeException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- wp_send_json() ends the request.
		} finally {
			ob_end_clean();
			remove_filter( 'pre_http_request', $capture, 10 );
			remove_filter( 'posts_pre_query', $ids, 10 );
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', $die );
			$_POST    = array();
			$_REQUEST = array();
			wp_set_current_user( 0 );
			\Jetpack_Options::delete_option( array( 'id', 'user_tokens', 'blog_token' ) );
			\Automattic\Jetpack\Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
			Utility::destroy_post_context( $current_post );
		}

		$this->assertIsArray( $sent_rows );
		$column = array_search( "'=Label", $sent_rows[0], true );
		$this->assertNotFalse( $column );
		$this->assertSame( "'=Answer", $sent_rows[1][ $column ] );
	}

	public function test_get_export_feedback_data_includes_fields_first_seen_in_a_later_batch() {
		$current_post = Utility::create_post_context();

		$post_ids = array();
		for ( $i = 0; $i < Contact_Form_Plugin::EXPORT_BATCH_SIZE; $i++ ) {
			$post_ids[] = Utility::create_legacy_feedback( array( '1_Name' => "User $i" ) );
		}
		$post_ids[] = Utility::create_legacy_feedback(
			array(
				'1_Name'  => 'Late user',
				'3_Phone' => '123-456-7890',
			)
		);

		$result = Contact_Form_Plugin::init()->get_export_feedback_data( $post_ids );

		$this->assertSameSize( $post_ids, $result['Name'] );
		$this->assertSame( 'Late user', end( $result['Name'] ) );
		$this->assertSame( '', $result['Phone'][0] );
		$this->assertSame( '123-456-7890', end( $result['Phone'] ) );

		Utility::destroy_post_context( $current_post );
	}

	/**
	 * Test get_export_feedback_data with duplicate field labels (legacy format).
	 * Ensures that when the same label appears multiple times in a form response,
	 * the duplicates are incremented with "(2)", "(3)", etc.
	 */
	public function test_get_export_feedback_data_same_fields() {
		$current_post = Utility::create_post_context();

		// Create two feedback entries with duplicate "Name" fields
		$post_id_1 = Utility::create_legacy_feedback(
			array(
				'1_Name' => 'User 1',
				'2_Name' => 'First message',
			)
		);

		$post_id_2 = Utility::create_legacy_feedback(
			array(
				'1_Name' => 'User 2',
				'2_Name' => '123-456-7890',
			)
		);
		$plugin    = Contact_Form_Plugin::init();
		$result    = $plugin->get_export_feedback_data( array( $post_id_1, $post_id_2 ) );

		// Verify that the result contains the expected fields with incremented labels
		$this->assertIsArray( $result );
		$this->assertTrue( isset( $result['Name'] ), 'First Name field should exist' );
		$this->assertCount( 2, $result['Name'] );
		$this->assertEquals( array( 'User 1', 'User 2' ), $result['Name'] );

		$this->assertTrue( isset( $result['Name (2)'] ), 'Second Name field should be incremented to "Name (2)"' );
		$this->assertCount( 2, $result['Name (2)'] );
		$this->assertEquals( array( 'First message', '123-456-7890' ), $result['Name (2)'] );

		Utility::destroy_post_context( $current_post );
	}

	/**
	 * Test get_export_feedback_data returns correct structure
	 */
	public function test_get_export_feedback_data_structure() {
		$current_post = Utility::create_post_context();
		$special_data = array(
			'1_Name'    => 'Test "Quotes" User',
			'2_Text'    => 'test@example.com',
			'3_Message' => 'Message with, commas and "quotes"',
			'4_Formula' => '=SUM(A1:A10)', // Potential CSV injection
			'5_Unicode' => 'Café naïve résumé',
		);
		$post_id      = Utility::create_legacy_feedback( $special_data );
		$plugin       = Contact_Form_Plugin::init();
		$result       = $plugin->get_export_feedback_data( array( $post_id ) );

		$prefix_meta = ' ';

		// Verify the basic structure
		$this->assertIsArray( $result );
		$this->assertTrue( isset( $result[ $prefix_meta . 'ID' ] ) );
		$this->assertTrue( isset( $result[ $prefix_meta . 'Date' ] ) );
		$this->assertTrue( isset( $result[ $prefix_meta . 'Title' ] ) );
		$this->assertTrue( isset( $result[ $prefix_meta . 'Source' ] ) );
		$this->assertTrue( isset( $result[ $prefix_meta . 'Consent' ] ) );
		$this->assertTrue( isset( $result[ $prefix_meta . 'IP Address' ] ) );
		$this->assertTrue( isset( $result[ $prefix_meta . 'Browser' ] ) );
		$this->assertTrue( isset( $result[ $prefix_meta . 'Country code' ] ) );

		// check that none of the fields are null
		$fields = array_keys( $result );

		foreach ( $fields as $field ) {
			foreach ( $result[ $field ] as $index => $value ) {
				$this->assertNotNull( $value, "Field {$field}[{$index}] should not be null." );
			}
		}
		$equals = array(
			'Name'    => array( 'Test "Quotes" User' ),
			'Text'    => array( 'test@example.com' ),
			'Message' => array( 'Message with, commas and "quotes"' ),
			'Formula' => array( '=SUM(A1:A10)' ), // Potential CSV injection
			'Unicode' => array( 'Café naïve résumé' ),
		);

		// Each field should be an array with one entry
		$this->assertCount( 1, $result[ $prefix_meta . 'ID' ] );
		$this->assertEquals( $post_id, $result[ $prefix_meta . 'ID' ][0] );

		foreach ( $equals as $key => $value ) {
			$this->assertTrue( isset( $result[ $key ] ) );
			$this->assertCount( 1, $result[ $key ] );
			$this->assertEquals( $value, $result[ $key ] );
		}

		Utility::destroy_post_context( $current_post );
	}

	/**
	 * Helper: insert a v3-format feedback post, optionally flagged as a test submission.
	 *
	 * @param bool $is_test Whether to mark the feedback as a test submission.
	 * @return int The new feedback post ID.
	 */
	private function insert_v3_feedback_post( $is_test = false ) {
		$content = array(
			'subject'     => 'Test Subject',
			'ip'          => '127.0.0.1',
			'entry_title' => 'Source Post',
			'entry_page'  => 1,
			'source_id'   => 0,
			'source_type' => 'single',
			'request_url' => '',
			'fields'      => array(
				array(
					'id'    => '1_Name',
					'label' => 'Name',
					'type'  => 'text',
					'value' => $is_test ? 'Preview Tester' : 'Real User',
				),
			),
		);

		if ( $is_test ) {
			$content['is_test'] = true;
		}

		// Clear the Feedback static cache so repeat calls in one test see fresh data.
		Feedback::clear_cache();

		return wp_insert_post(
			array(
				'post_type'      => 'feedback',
				'post_status'    => 'publish',
				'post_title'     => 'Preview ' . ( $is_test ? 'test' : 'real' ) . ' ' . microtime(),
				'post_content'   => wp_json_encode( $content, JSON_UNESCAPED_SLASHES ),
				'post_mime_type' => 'v3',
			)
		);
	}

	/**
	 * By default, the export excludes feedback flagged as test submissions.
	 */
	public function test_export_excludes_test_feedback_by_default() {
		$plugin  = Contact_Form_Plugin::init();
		$real_id = $this->insert_v3_feedback_post( false );
		$test_id = $this->insert_v3_feedback_post( true );

		$result = $plugin->get_export_feedback_data( array( $real_id, $test_id ) );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( ' ID', $result );
		$this->assertEquals(
			array( $real_id ),
			$result[' ID'],
			'The default export should only return the non-test feedback row.'
		);

		wp_delete_post( $real_id, true );
		wp_delete_post( $test_id, true );
	}

	/**
	 * Callers that pass an explicit selection (e.g. the dashboard's selected
	 * row IDs) include the test responses in that selection — the user
	 * deliberately picked them.
	 */
	public function test_export_includes_test_feedback_when_explicitly_requested() {
		$plugin  = Contact_Form_Plugin::init();
		$real_id = $this->insert_v3_feedback_post( false );
		$test_id = $this->insert_v3_feedback_post( true );

		$result = $plugin->get_export_feedback_data( array( $real_id, $test_id ), true );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( ' ID', $result );
		$this->assertEqualsCanonicalizing(
			array( $real_id, $test_id ),
			$result[' ID'],
			'When include_test_responses is true, both rows should be present in the export.'
		);

		wp_delete_post( $real_id, true );
		wp_delete_post( $test_id, true );
	}

	/**
	 * A feedback whose source post has since been deleted exports the stored
	 * entry title, flagged as deleted, and no source URL.
	 */
	public function test_interpersonal_data_exporter() {
		// create_legacy_feedback() files the feedback under the `$post` global.
		$source_post = Utility::create_post_context();

		$post_id = Utility::create_legacy_feedback(
			array(
				'1_field' => 'value1',
				'2_field' => 'value2',
				'3_email' => 'hello@example.com',
			)
		);

		// The feedback outlives the post the form was on.
		Utility::destroy_post_context( $source_post );

		$plugin   = Contact_Form_Plugin::init();
		$exporter = $plugin->internal_personal_data_formater( array( $post_id ) );

		$assert = array(
			'group_id'    => 'feedback',
			'group_label' => 'Feedback',
			'item_id'     => 'feedback-' . $post_id,
			'data'        => array(
				array(
					'name'  => 'Date',
					'value' => get_post_field( 'post_date', $post_id ),
				),
				array(
					'name'  => 'Source Title',
					'value' => '(deleted) Cool Post Title', // the default value in the create_legacy_feedback
				),
				array(
					'name'  => 'Source URL:',
					'value' => '',
				),
				array(
					'name'  => 'field',
					'value' => 'value1',
				),
				array(
					'name'  => 'field',
					'value' => 'value2',
				),
				array(
					'name'  => 'email',
					'value' => 'hello@example.com',
				),
				array(
					'name'  => 'Consent',
					'value' => 'No',
				),
				array(
					'name'  => 'IP Address',
					'value' => 'https://127.0.0.1',
				), // same as the default value in the create_legacy_feedback
				array(
					'name'  => 'Country code',
					'value' => null,
				), // no country code for legacy feedback
			),
		);

		$this->assertEquals(
			$assert,
			$exporter[0]
		);
		$this->assertIsArray( $exporter, 'Expected the exporter to return an array.' );
	}

	/**
	 * While the source post still exists, the exporter reports its current
	 * title and permalink rather than the values stored with the feedback.
	 */
	public function test_interpersonal_data_exporter_with_existing_source_post() {
		$source_post = Utility::create_post_context();

		$post_id = Utility::create_legacy_feedback( array( '1_field' => 'value1' ) );

		$plugin   = Contact_Form_Plugin::init();
		$exporter = $plugin->internal_personal_data_formater( array( $post_id ) );

		$this->assertContains(
			array(
				'name'  => 'Source Title',
				'value' => $source_post->post_title,
			),
			$exporter[0]['data'],
			'Expected the exporter to report the live source post title.'
		);
		$this->assertContains(
			array(
				'name'  => 'Source URL:',
				'value' => get_permalink( $source_post->ID ),
			),
			$exporter[0]['data'],
			'Expected the exporter to report the live source post permalink.'
		);
	}

	public function test_personal_data_search_filter_v2_unicode_search() {

		$email_with_emoji = 'test🎉@example.com';

		// Test the conversion function
		$plugin = Contact_Form_Plugin::init();
		$plugin->set_pde_email_address( $email_with_emoji );

		$search = '..PDE..AUTHOR EMAIL:..PDE..';
		$result = $plugin->personal_data_search_filter( $search );

		// Should search for both original AND V2 corrupted version
		$this->assertStringContainsString( $email_with_emoji, $result, 'Should search for original email' );
		$this->assertStringContainsString( 'testud83cudf89@example.com', $result, 'Should ALSO search for V2 corrupted version' );
	}

	public function test_personal_data_search_filter_includes_v2_v3_json_patterns() {
		// Test that the filter generates the correct SQL pattern for V2/V3 JSON formats
		$test_email = 'user+test@example.com'; // Email with + sign
		$plugin     = Contact_Form_Plugin::init();
		$plugin->set_pde_email_address( $test_email );

		// Call the filter with a mock search string
		$search = '..PDE..AUTHOR EMAIL:..PDE..';
		$result = $plugin->personal_data_search_filter( $search );

		// Verify JSON format pattern: \"value\":\"email
		// The pattern should contain the escaped quotes and the email
		$this->assertStringContainsString( $test_email, $result, 'Should include email address in pattern' );

		// Verify it contains multiple OR conditions (for legacy + JSON patterns)
		$or_count = substr_count( $result, ' OR ' );
		$this->assertGreaterThanOrEqual( 3, $or_count, 'Should have at least 3 OR clauses (legacy LF, legacy CR, JSON escaped, JSON unescaped)' );
		$this->assertStringContainsString( 'AND (', $result, 'Should start with AND (' );
		$this->assertStringContainsString( 'post_content LIKE', $result, 'Should include LIKE clause' );
		$this->assertStringContainsString( '\"value\":\"' . $test_email, $result, 'Should include JSON value pattern with single-escaped quotes' );
		$this->assertStringContainsString( '\\"value\\":\\"' . $test_email, $result, 'Should include JSON value pattern' );
	}

	/**
	 * Data provider for test_personal_data_search_filter_matches_whole_email.
	 *
	 * @return array
	 */
	public static function provide_personal_data_search_emails() {
		return array(
			'same address'               => array( 'foo@example.com', true ),
			'requested address + suffix' => array( 'foo@example.com.au', false ),
		);
	}

	/**
	 * Runs the generated LIKE clauses against a V3 feedback post_content as it is stored.
	 *
	 * @param string $stored_email   Email address saved in the feedback.
	 * @param bool   $expected_match Whether a request for foo@example.com should find it.
	 * @dataProvider provide_personal_data_search_emails
	 */
	#[DataProvider( 'provide_personal_data_search_emails' )]
	public function test_personal_data_search_filter_matches_whole_email( $stored_email, $expected_match ) {
		global $wpdb;

		$plugin = Contact_Form_Plugin::init();
		$plugin->set_pde_email_address( 'foo@example.com' );
		$sql = $wpdb->remove_placeholder_escape( $plugin->personal_data_search_filter( '..PDE..AUTHOR EMAIL:..PDE..' ) );

		$post_content = wp_json_encode(
			array(
				'fields' => array(
					array(
						'key'   => '1_Email',
						'label' => 'Email',
						'value' => $stored_email,
						'type'  => 'email',
					),
				),
			),
			JSON_UNESCAPED_SLASHES | JSON_HEX_TAG
		);

		preg_match_all( "/LIKE '(.*?)'(?= OR | \))/s", $sql, $matches );
		$this->assertNotEmpty( $matches[1] );

		$matched = false;
		foreach ( $matches[1] as $like ) {
			// Translate the LIKE pattern: `\x` is a literal x, `%` any run, `_` any one character.
			$regex   = preg_replace_callback(
				'/\\\\(.)|%|_|[^\\\\%_]+/s',
				function ( $token ) {
					if ( isset( $token[1] ) && '' !== $token[1] ) {
						return preg_quote( $token[1], '/' );
					}
					if ( '%' === $token[0] ) {
						return '.*';
					}
					return '_' === $token[0] ? '.' : preg_quote( $token[0], '/' );
				},
				$like
			);
			$matched = $matched || (bool) preg_match( '/^' . $regex . '$/is', $post_content );
		}

		$this->assertSame( $expected_match, $matched );
	}

	public function test_get_unread_count_zero() {
		delete_option( 'jetpack_feedback_unread_count' );
		$this->assertIsInt( Contact_Form_Plugin::get_unread_count() );
		$this->assertGreaterThanOrEqual( 0, Contact_Form_Plugin::get_unread_count() );
	}

	public function test_get_unread_count_nonzero() {
		update_option( 'jetpack_feedback_unread_count', 5 );
		$this->assertEquals( 5, Contact_Form_Plugin::get_unread_count() );
		delete_option( 'jetpack_feedback_unread_count' );
	}

	public function test_recalculate_unread_count() {
		update_option( 'jetpack_feedback_unread_count', 5 );
		$this->assertEquals( 5, Contact_Form_Plugin::get_unread_count() );
		Contact_Form_Plugin::recalculate_unread_count();
		$this->assertSame( 0, Contact_Form_Plugin::get_unread_count() );
	}

	/**
	 * Give each test a clean `$post` and `$_POST` to work from, and reset the
	 * menu-badges registry so entries left by other test classes in the same
	 * PHPUnit process don't leak in. The previous values are put back in
	 * tearDown() so this class doesn't disturb the rest of the suite either.
	 */
	public function setUp(): void {
		parent::setUp();
		global $post;
		$this->post_global_backup      = $post;
		$this->post_superglobal_backup = $_POST ?? array();
		$post                          = null;
		$_POST                         = array();
		Notification_Counts::reset();

		/*
		 * The field blocks carry the color and typography supports that
		 * gutenblock_render_field_*() turns into shortcode attributes. Register
		 * them here rather than relying on another test class in the same
		 * PHPUnit process having done it. (The feedback post type these tests
		 * also need comes from the plugin, which tests/php/bootstrap.php brings
		 * up for the whole run.)
		 */
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'jetpack/label' ) ) {
			Contact_Form_Block::register_child_blocks();
		}

		/*
		 * The recount is scheduled on shutdown by the plugin's
		 * transition_post_status handler, so any test class that has already
		 * saved an unread feedback has left it scheduled - and if that class was
		 * one of the two that extend PHPUnit's TestCase rather than
		 * WorDBless's, it is in the hook baseline WorDBless restores after every
		 * test. The track_feedback_status_change tests assert on whether they
		 * scheduled it, so start from not scheduled.
		 */
		remove_action( 'shutdown', array( Contact_Form_Plugin::class, 'recalculate_unread_count' ) );
	}

	/**
	 * Restore the globals and clean up the menu-badges registry and options.
	 *
	 * This runs even when an assertion fails part-way through a test, so no
	 * test can leave a stale `$post` or extra `$_POST` keys behind for the
	 * next one. Posts, users, options and hooks are cleared for us by
	 * WorDBless, which is why none of that is repeated here.
	 */
	public function tearDown(): void {
		global $post;
		$post  = $this->post_global_backup;
		$_POST = $this->post_superglobal_backup;
		Notification_Counts::reset();
		delete_option( 'jetpack_feedback_unread_count' );
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Helper: create an admin user (with edit_pages capability) and set as current user.
	 *
	 * @return int The user ID.
	 */
	private function create_admin_user() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'forms_test_admin_' . wp_rand(),
				'user_pass'  => 'password',
				'role'       => 'editor', // editors have edit_pages capability.
			)
		);
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * Unread_count() should register the unread count with the central
	 * menu-badges registry, under the Forms dashboard slug.
	 */
	public function test_unread_count_registers_with_menu_badges() {
		$this->create_admin_user();
		update_option( 'jetpack_feedback_unread_count', 3 );

		Contact_Form_Plugin::init()->unread_count();

		$this->assertSame( 3, Notification_Counts::get_for_menu( Dashboard::FORMS_WPBUILD_ADMIN_SLUG ) );
	}

	/**
	 * When the current user lacks edit_pages capability, unread_count() should
	 * not register anything with the menu-badges registry.
	 */
	public function test_unread_count_skips_for_user_without_edit_pages() {
		// Create a subscriber (no edit_pages capability).
		$user_id = wp_insert_user(
			array(
				'user_login' => 'forms_test_subscriber_' . wp_rand(),
				'user_pass'  => 'password',
				'role'       => 'subscriber',
			)
		);
		wp_set_current_user( $user_id );
		update_option( 'jetpack_feedback_unread_count', 5 );

		Contact_Form_Plugin::init()->unread_count();

		$this->assertSame( 0, Notification_Counts::get_for_menu( Dashboard::FORMS_WPBUILD_ADMIN_SLUG ) );
	}

	/**
	 * Test has_editor_feature_flag returns true when flag is enabled
	 */
	public function test_has_editor_feature_flag_enabled() {
		add_filter(
			'jetpack_block_editor_feature_flags',
			function ( $flags ) {
				$flags['central-form-management'] = true;
				return $flags;
			}
		);

		$this->assertTrue( Contact_Form_Plugin::has_editor_feature_flag( 'central-form-management' ) );

		remove_all_filters( 'jetpack_block_editor_feature_flags' );
	}

	/**
	 * Test has_editor_feature_flag returns false when flag is disabled
	 */
	public function test_has_editor_feature_flag_disabled() {
		add_filter(
			'jetpack_block_editor_feature_flags',
			function ( $flags ) {
				$flags['central-form-management'] = false;
				return $flags;
			}
		);

		$this->assertFalse( Contact_Form_Plugin::has_editor_feature_flag( 'central-form-management' ) );

		remove_all_filters( 'jetpack_block_editor_feature_flags' );
	}

	/**
	 * Test has_editor_feature_flag returns false when flag does not exist
	 */
	public function test_has_editor_feature_flag_not_set() {
		add_filter(
			'jetpack_block_editor_feature_flags',
			function ( $flags ) {
				return $flags;
			}
		);

		$this->assertFalse( Contact_Form_Plugin::has_editor_feature_flag( 'non-existent-flag' ) );

		remove_all_filters( 'jetpack_block_editor_feature_flags' );
	}

	/**
	 * Test has_editor_feature_flag returns false when no filter is applied
	 */
	public function test_has_editor_feature_flag_no_filter() {
		$this->assertFalse( Contact_Form_Plugin::has_editor_feature_flag( 'any-flag' ) );
	}

	/**
	 * Test get_export_feedback_data with duplicate field labels and empty labels.
	 * Ensures that duplicate labels are incremented (e.g., "Name", "Name (2)", "Name (3)")
	 * and empty labels are replaced with "Field", "Field (2)", etc.
	 */
	public function test_get_export_feedback_data_duplicate_and_empty_labels() {
		global $post;
		$current_post = Utility::create_post_context();

		// Create feedback with duplicate field labels manually
		$feedback_time_1  = current_time( 'mysql' );
		$feedback_title_1 = 'Test User 1 - ' . $feedback_time_1;
		$feedback_id_1    = md5( $feedback_title_1 );

		// Create fields with duplicates and empty labels
		$fields_1 = array(
			( new Feedback_Field( '1_question', 'Question', 'Answer 1', 'text', array(), 'question' ) )->serialize(),
			( new Feedback_Field( '2_email', 'Email', 'user1@example.com', 'email', array(), 'email' ) )->serialize(),
			( new Feedback_Field( '3_question', 'Question', 'Answer 2', 'text', array(), 'question' ) )->serialize(), // Duplicate label
			( new Feedback_Field( '4_empty', '', 'Hidden value 1', 'text', array(), 'empty' ) )->serialize(), // Empty label
			( new Feedback_Field( '5_question', 'Question', 'Answer 3', 'text', array(), 'question' ) )->serialize(), // Another duplicate
			( new Feedback_Field( '6_empty', '', 'Hidden value 2', 'text', array(), 'empty' ) )->serialize(), // Another empty label
		);

		$content_1 = array(
			'subject'     => 'Test Subject',
			'ip'          => 'https://127.0.0.1',
			'entry_title' => 'Cool Post Title',
			'entry_page'  => 1,
			'fields'      => $fields_1,
		);

		$post_id_1 = wp_insert_post(
			array(
				'post_type'      => 'feedback',
				'post_status'    => 'publish',
				'post_title'     => addslashes( wp_kses( $feedback_title_1, array() ) ),
				'post_date'      => $feedback_time_1,
				'post_name'      => $feedback_id_1,
				'post_content'   => wp_json_encode( $content_1, JSON_UNESCAPED_SLASHES ),
				'post_mime_type' => 'v2',
				'post_parent'    => $post ? $post->ID : 0,
			)
		);

		// Create another feedback with different duplicate pattern
		$feedback_time_2  = current_time( 'mysql' );
		$feedback_title_2 = 'Test User 2 - ' . $feedback_time_2;
		$feedback_id_2    = md5( $feedback_title_2 );

		$fields_2 = array(
			( new Feedback_Field( '1_name', 'Name', 'John Doe', 'text', array(), 'name' ) )->serialize(),
			( new Feedback_Field( '2_question', 'Question', 'What is this?', 'text', array(), 'question' ) )->serialize(),
			( new Feedback_Field( '3_empty', '', 'Some data', 'text', array(), 'empty' ) )->serialize(), // Empty label
		);

		$content_2 = array(
			'subject'     => 'Test Subject 2',
			'ip'          => 'https://127.0.0.2',
			'entry_title' => 'Cool Post Title',
			'entry_page'  => 1,
			'fields'      => $fields_2,
		);

		$post_id_2 = wp_insert_post(
			array(
				'post_type'      => 'feedback',
				'post_status'    => 'publish',
				'post_title'     => addslashes( wp_kses( $feedback_title_2, array() ) ),
				'post_date'      => $feedback_time_2,
				'post_name'      => $feedback_id_2,
				'post_content'   => wp_json_encode( $content_2, JSON_UNESCAPED_SLASHES ),
				'post_mime_type' => 'v2',
				'post_parent'    => $post ? $post->ID : 0,
			)
		);

		$plugin = Contact_Form_Plugin::init();
		$result = $plugin->get_export_feedback_data( array( $post_id_1, $post_id_2 ) );

		// Verify that the result contains the expected fields with incremented labels
		$this->assertIsArray( $result );

		// Check that duplicate "Question" labels are incremented
		$this->assertTrue( isset( $result['Question'] ), 'First Question field should exist' );
		$this->assertTrue( isset( $result['Question (2)'] ), 'Second Question field should be incremented' );
		$this->assertTrue( isset( $result['Question (3)'] ), 'Third Question field should be incremented' );

		// Check that empty labels are replaced with "Field" and incremented
		$this->assertTrue( isset( $result['Field'] ), 'First empty field should be "Field"' );
		$this->assertTrue( isset( $result['Field (2)'] ), 'Second empty field should be "Field (2)"' );

		// Check regular fields
		$this->assertTrue( isset( $result['Email'] ), 'Email field should exist' );
		$this->assertTrue( isset( $result['Name'] ), 'Name field should exist' );

		// Verify the data integrity - all fields should have 2 entries (one per feedback)
		$this->assertCount( 2, $result['Question'], 'Question should have 2 entries' );
		$this->assertCount( 2, $result['Question (2)'], 'Question (2) should have 2 entries' );
		$this->assertCount( 2, $result['Question (3)'], 'Question (3) should have 2 entries' );

		// Verify the actual values for the first feedback
		$this->assertEquals( 'Answer 1', $result['Question'][0], 'First Question should have correct value' );
		$this->assertEquals( 'Answer 2', $result['Question (2)'][0], 'Second Question should have correct value' );
		$this->assertEquals( 'Answer 3', $result['Question (3)'][0], 'Third Question should have correct value' );
		$this->assertEquals( 'Hidden value 1', $result['Field'][0], 'First Field should have correct value' );
		$this->assertEquals( 'Hidden value 2', $result['Field (2)'][0], 'Second Field should have correct value' );

		// Verify the second feedback has empty values for fields it doesn't have
		$this->assertEquals( 'What is this?', $result['Question'][1], 'Second feedback Question should have value' );
		$this->assertSame( '', $result['Question (2)'][1], 'Second feedback should have empty Question (2)' );
		$this->assertSame( '', $result['Question (3)'][1], 'Second feedback should have empty Question (3)' );

		Utility::destroy_post_context( $current_post );
	}

	/**
	 * Test that feedback post type supports comments
	 */
	public function test_feedback_post_type_supports_comments() {
		$this->assertTrue( post_type_supports( 'feedback', 'comments' ), 'Feedback post type should support comments' );
	}

	/**
	 * Test that feedback posts have default comment status 'open'
	 */
	public function test_feedback_default_comment_status() {
		$post_type_object = get_post_type_object( 'feedback' );
		$this->assertEquals( 'open', $post_type_object->default_comment_status, 'Feedback should have default comment status "open"' );
	}

	/**
	 * Test that non-logged-in users cannot comment on feedback
	 */
	public function test_comments_restricted_to_logged_in_users() {
		$feedback_id = wp_insert_post(
			array(
				'post_type' => 'feedback',
			)
		);

		wp_set_current_user( 0 ); // Log out

		$plugin        = Contact_Form_Plugin::init();
		$comments_open = $plugin->restrict_feedback_comments_to_logged_in( true, $feedback_id );

		$this->assertFalse( $comments_open, 'Comments should be closed for non-logged-in users on feedback posts' );
	}

	/**
	 * Test that logged-in users can comment on feedback
	 */
	public function test_logged_in_users_can_comment() {
		$feedback_id = wp_insert_post(
			array(
				'post_type' => 'feedback',
			)
		);

		$user_id = wp_insert_user(
			array(
				'user_login' => 'testuser3',
				'user_pass'  => 'password',
				'role'       => 'editor',
			)
		);
		wp_set_current_user( $user_id );

		$plugin        = Contact_Form_Plugin::init();
		$comments_open = $plugin->restrict_feedback_comments_to_logged_in( true, $feedback_id );

		$this->assertTrue( $comments_open, 'Comments should be open for logged-in users on feedback posts' );
	}

	/**
	 * Test that logged-in editor can comment even when comment_status is 'closed' (read posts)
	 */
	public function test_logged_in_editor_can_comment_on_read_feedback() {
		$feedback_id = wp_insert_post(
			array(
				'post_type'      => 'feedback',
				'comment_status' => 'closed', // Marked as read
			)
		);

		$user_id = wp_insert_user(
			array(
				'user_login' => 'testuser2',
				'user_pass'  => 'password',
				'role'       => 'editor',
			)
		);
		wp_set_current_user( $user_id );

		$plugin = Contact_Form_Plugin::init();

		// Pass false to simulate that comment_status is 'closed'
		$comments_open = $plugin->restrict_feedback_comments_to_logged_in( false, $feedback_id );

		$this->assertTrue( $comments_open, 'Comments should be open for logged-in users even when feedback is marked as read (comment_status=closed)' );
	}

	/**
	 * Test that logged-in subscribers cannot comment even when comment_status is 'closed' (read posts)
	 */
	public function test_logged_in_subscriber_cannot_comment_on_read_feedback() {
		$feedback_id = wp_insert_post(
			array(
				'post_type'      => 'feedback',
				'comment_status' => 'closed', // Marked as read
			)
		);

		$user_id = wp_insert_user(
			array(
				'user_login' => 'testuser1',
				'user_pass'  => 'password',
				'role'       => 'subscriber',
			)
		);
		wp_set_current_user( $user_id );

		$plugin = Contact_Form_Plugin::init();

		// Pass false to simulate that comment_status is 'closed'
		$comments_open = $plugin->restrict_feedback_comments_to_logged_in( false, $feedback_id );

		$this->assertFalse( $comments_open, 'Comments should be closed for logged-in subscribers when feedback is marked as read (comment_status=closed)' );
	}

	/**
	 * Test that filter doesn't affect other post types
	 */
	public function test_comment_filter_only_affects_feedback_posts() {
		$regular_post_id = wp_insert_post(
			array(
				'post_type'  => 'post',
				'post_title' => 'Regular Post',
			)
		);

		wp_set_current_user( 0 ); // Log out

		$plugin        = Contact_Form_Plugin::init();
		$comments_open = $plugin->restrict_feedback_comments_to_logged_in( true, $regular_post_id );

		$this->assertTrue( $comments_open, 'Comment filter should not affect non-feedback posts' );
	}

	/**
	 * Notes on responses are always stored held, whatever core or Akismet decided.
	 *
	 * @dataProvider provide_note_approvals
	 *
	 * @param string     $post_type Post type the comment is left on.
	 * @param int|string $approved  Approval status core computed.
	 * @param int|string $expected  Approval status that should be stored.
	 */
	#[DataProvider( 'provide_note_approvals' )]
	public function test_feedback_notes_are_held( $post_type, $approved, $expected ) {
		Contact_Form_Plugin::init();
		$post_id = wp_insert_post(
			array(
				'post_type'   => $post_type,
				'post_status' => 'publish',
			)
		);

		$result = apply_filters( 'pre_comment_approved', $approved, array( 'comment_post_ID' => $post_id ) );

		$this->assertSame( $expected, $result );
	}

	/**
	 * Post type, computed approval and the approval that should be stored.
	 *
	 * @return array
	 */
	public static function provide_note_approvals() {
		return array(
			'approved note is held'          => array( 'feedback', 1, 0 ),
			'Akismet spam verdict is held'   => array( 'feedback', 'spam', 0 ),
			'regular post comment untouched' => array( 'post', 1, 1 ),
			'regular post spam untouched'    => array( 'post', 'spam', 'spam' ),
		);
	}

	/**
	 * Comments on responses get the note type, and stay held after Akismet's REST verdict.
	 *
	 * @dataProvider provide_note_type_cases
	 *
	 * @param string     $hook              Filter the comment data passes through.
	 * @param string     $post_type         Post type the comment is left on.
	 * @param string     $expected_type     Comment type that should be stored.
	 * @param int|string $expected_approved Approval status that should be stored.
	 */
	#[DataProvider( 'provide_note_type_cases' )]
	public function test_feedback_notes_get_note_type( $hook, $post_type, $expected_type, $expected_approved ) {
		Contact_Form_Plugin::init();
		$post_id = wp_insert_post(
			array(
				'post_type'   => $post_type,
				'post_status' => 'publish',
			)
		);

		$data = apply_filters(
			$hook,
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'comment',
				'comment_approved' => 'spam',
			),
			null
		);

		$this->assertSame( array( $expected_type, $expected_approved ), array( $data['comment_type'], $data['comment_approved'] ) );
	}

	/**
	 * Hook, post type, and the comment type and approval that should be stored.
	 *
	 * @return array
	 */
	public static function provide_note_type_cases() {
		return array(
			'REST note'          => array( 'rest_pre_insert_comment', 'feedback', Feedback::NOTE_COMMENT_TYPE, 0 ),
			'classic note'       => array( 'preprocess_comment', 'feedback', Feedback::NOTE_COMMENT_TYPE, 0 ),
			'REST post comment'  => array( 'rest_pre_insert_comment', 'post', 'comment', 'spam' ),
			'classic post reply' => array( 'preprocess_comment', 'post', 'comment', 'spam' ),
		);
	}

	/**
	 * Core stores `comment_type` in a varchar(20) column, and MySQL rejects the whole insert when it's longer.
	 */
	public function test_note_comment_type_fits_core_column() {
		$this->assertLessThanOrEqual( 20, strlen( Feedback::NOTE_COMMENT_TYPE ) );
	}

	/**
	 * Comment queries leave notes out unless they ask for them, and the Comments screen never lists them.
	 *
	 * @dataProvider provide_note_query_cases
	 *
	 * @param array $args            Comment query arguments.
	 * @param bool  $excluded        Whether notes should be excluded.
	 * @param bool  $comments_screen Whether the query comes from wp-admin's Comments screen.
	 */
	#[DataProvider( 'provide_note_query_cases' )]
	public function test_comment_queries_exclude_feedback_notes( $args, $excluded, $comments_screen = false ) {
		Contact_Form_Plugin::init();
		if ( $comments_screen ) {
			$args = apply_filters( 'comments_list_table_query_args', $args );
		}
		$query = new \WP_Comment_Query();
		$query->parse_query( $args );

		do_action_ref_array( 'pre_get_comments', array( &$query ) );

		$this->assertSame( $excluded, in_array( Feedback::NOTE_COMMENT_TYPE, (array) $query->query_vars['type__not_in'], true ) );
	}

	/**
	 * Query arguments and whether notes should be excluded.
	 *
	 * @return array
	 */
	public static function provide_note_query_cases() {
		return array(
			'default query'                        => array( array(), true ),
			'pending comments count'               => array(
				array(
					'status' => 'hold',
					'count'  => true,
				),
				true,
			),
			'other excluded types'                 => array( array( 'type__not_in' => array( 'pings' ) ), true ),
			'notes requested by type'              => array( array( 'type' => Feedback::NOTE_COMMENT_TYPE ), false ),
			'notes in type__in'                    => array( array( 'type__in' => array( Feedback::NOTE_COMMENT_TYPE ) ), false ),
			'all types requested'                  => array( array( 'type' => 'all' ), false ),
			'Comments screen URL asking for notes' => array( array( 'type' => Feedback::NOTE_COMMENT_TYPE ), true, true ),
		);
	}

	/**
	 * Cache a comment so get_comment() finds it without a database.
	 *
	 * @param int    $id   Comment ID.
	 * @param string $type Comment type.
	 * @return \WP_Comment
	 */
	private function cache_comment( $id, $type ) {
		$comment = new \WP_Comment(
			(object) array(
				'comment_ID'       => $id,
				'comment_post_ID'  => 1,
				'comment_type'     => $type,
				'comment_approved' => 'spam',
			)
		);
		wp_cache_set( $id, $comment, 'comment' );

		return $comment;
	}

	/**
	 * A note marked as spam, e.g. by Akismet's bulk recheck, goes back on hold; other comments stay spam.
	 *
	 * @dataProvider provide_note_and_regular_comment
	 *
	 * @param string $type    Comment type.
	 * @param bool   $is_note Whether the comment is a note.
	 */
	#[DataProvider( 'provide_note_and_regular_comment' )]
	public function test_feedback_notes_are_kept_out_of_spam( $type, $is_note ) {
		Contact_Form_Plugin::init();
		$comment  = $this->cache_comment( 9001, $type );
		$statuses = array();
		// Report the write as failed so core stops before re-reading the comment from a database we don't have.
		$spy = function ( $result, $table, $data ) use ( &$statuses ) {
			$statuses[] = $data['comment_approved'] ?? null;
			return false;
		};
		add_filter( 'wordbless_wpdb_update', $spy, 10, 3 );

		do_action( 'transition_comment_status', 'spam', 'unapproved', $comment );
		remove_filter( 'wordbless_wpdb_update', $spy, 10 );

		$this->assertSame( $is_note ? array( '0' ) : array(), $statuses );
	}

	/**
	 * A note and a regular comment.
	 *
	 * @return array
	 */
	public static function provide_note_and_regular_comment() {
		return array(
			'note'            => array( Feedback::NOTE_COMMENT_TYPE, true ),
			'regular comment' => array( 'comment', false ),
		);
	}

	/**
	 * Moderators aren't emailed about held notes, but still are about other held comments.
	 *
	 * @dataProvider provide_note_and_regular_comment
	 *
	 * @param string $type    Comment type.
	 * @param bool   $is_note Whether the comment is a note.
	 */
	#[DataProvider( 'provide_note_and_regular_comment' )]
	public function test_moderators_are_not_emailed_about_feedback_notes( $type, $is_note ) {
		Contact_Form_Plugin::init();
		$this->cache_comment( 9002, $type );

		$this->assertSame( ! $is_note, apply_filters( 'notify_moderator', true, 9002 ) );
	}

	/**
	 * Only people who manage responses can read one; wp-admin's Comments screen shows a note to anyone who can.
	 *
	 * @dataProvider provide_response_readers
	 *
	 * @param string $role     Role of the user.
	 * @param bool   $can_read Whether the user can read a published response.
	 */
	#[DataProvider( 'provide_response_readers' )]
	public function test_only_response_managers_can_read_responses( $role, $can_read ) {
		Contact_Form_Plugin::init();
		$feedback_id = wp_insert_post(
			array(
				'post_type'   => 'feedback',
				'post_status' => 'publish',
			)
		);
		$user_id     = wp_insert_user(
			array(
				'user_login' => 'response_reader_' . $role,
				'user_pass'  => 'password',
				'role'       => $role,
			)
		);

		$this->assertSame( $can_read, user_can( $user_id, 'read_post', $feedback_id ) );
	}

	/**
	 * Roles and whether each can read a response.
	 *
	 * @return array
	 */
	public static function provide_response_readers() {
		return array(
			'contributor' => array( 'contributor', false ),
			'author'      => array( 'author', false ),
			'editor'      => array( 'editor', true ),
		);
	}

	/**
	 * The registered notes exporter and eraser run core's comment callbacks against notes only, and leave other queries alone after.
	 *
	 * @dataProvider provide_notes_privacy_callbacks
	 *
	 * @param string $register Contact_Form_Plugin method that registers the callback.
	 */
	#[DataProvider( 'provide_notes_privacy_callbacks' )]
	public function test_notes_privacy_callbacks_query_notes_only( $register ) {
		$plugin     = Contact_Form_Plugin::init();
		$registered = $plugin->$register( array() );
		$types      = array();
		$probe      = function ( $query ) use ( &$types ) {
			$types[] = $query->query_vars['type'];
		};
		add_action( 'pre_get_comments', $probe, 6 );

		call_user_func( $registered['jetpack-feedback-notes']['callback'], 'someone@example.com', 1 );
		get_comments( array( 'number' => 1 ) );
		remove_action( 'pre_get_comments', $probe, 6 );

		$this->assertSame( array( Feedback::NOTE_COMMENT_TYPE, '' ), $types );
	}

	/**
	 * Privacy callbacks for notes.
	 *
	 * @return array
	 */
	public static function provide_notes_privacy_callbacks() {
		return array(
			'exporter' => array( 'register_personal_data_exporter' ),
			'eraser'   => array( 'register_personal_data_eraser' ),
		);
	}

	/**
	 * Test track_feedback_status_change sets spam meta when transitioning to spam
	 */
	public function test_track_feedback_status_change_sets_spam_meta() {
		$feedback_id = wp_insert_post(
			array(
				'post_type'   => 'feedback',
				'post_status' => 'publish',
			)
		);

		$post   = get_post( $feedback_id );
		$plugin = Contact_Form_Plugin::init();

		// Transition from publish to spam
		$plugin->track_feedback_status_change( 'spam', 'publish', $post );

		$spam_meta = get_post_meta( $feedback_id, '_spam_status_changed_gmt', true );
		$this->assertNotEmpty( $spam_meta, 'Spam meta should be set when transitioning to spam' );
	}

	/**
	 * Test track_feedback_status_change removes spam meta when transitioning from spam
	 */
	public function test_track_feedback_status_change_removes_spam_meta() {
		$feedback_id = wp_insert_post(
			array(
				'post_type'   => 'feedback',
				'post_status' => 'spam',
			)
		);

		// Set spam meta
		update_post_meta( $feedback_id, '_spam_status_changed_gmt', current_time( 'mysql', true ) );

		$post   = get_post( $feedback_id );
		$plugin = Contact_Form_Plugin::init();

		// Transition from spam to publish
		$plugin->track_feedback_status_change( 'publish', 'spam', $post );

		$spam_meta = get_post_meta( $feedback_id, '_spam_status_changed_gmt', true );
		$this->assertEmpty( $spam_meta, 'Spam meta should be removed when transitioning from spam' );
	}
	/**
	 * Helper that calls shutdown actions to simulate end of request.
	 */
	private function mock_shutdown_recalculate() {
		if ( has_action( 'shutdown', array( 'Automattic\Jetpack\Forms\ContactForm\Contact_Form_Plugin', 'recalculate_unread_count' ) ) ) {
			Contact_Form_Plugin::recalculate_unread_count();
		}
		remove_all_actions( 'shutdown' );
		remove_action( 'shutdown', array( 'Automattic\Jetpack\Forms\ContactForm\Contact_Form_Plugin', 'recalculate_unread_count' ) );
	}

	/**
	 * Test track_feedback_status_change recalculates unread count when status changes to publish
	 */
	public function test_track_feedback_status_change_recalculates_on_publish() {
		// Set initial count
		update_option( 'jetpack_feedback_unread_count', 999 );

		$feedback_id = wp_insert_post(
			array(
				'post_type'      => 'feedback',
				'post_status'    => 'draft',
				'comment_status' => Feedback::STATUS_UNREAD,
			)
		);

		$post   = get_post( $feedback_id );
		$plugin = Contact_Form_Plugin::init();
		// Transition from draft to publish
		$plugin->track_feedback_status_change( 'publish', 'draft', $post );
		$this->assertEquals( 10, has_action( 'shutdown', array( 'Automattic\Jetpack\Forms\ContactForm\Contact_Form_Plugin', 'recalculate_unread_count' ) ), 'Recalculate unread count should be scheduled on shutdown' );
		$this->mock_shutdown_recalculate();

		// Count should be recalculated
		$count = get_option( 'jetpack_feedback_unread_count' );
		// Since this test mocking can't do a proper recount, just check that it was reset to 0.
		$this->assertSame( 0, $count, 'Unread count should be recalculated when status changes from publish' );
	}

	/**
	 * Test track_feedback_status_change recalculates unread count when status changes from publish
	 */
	public function test_track_feedback_status_change_recalculates_on_unpublish() {
		// Set initial count
		update_option( 'jetpack_feedback_unread_count', 999 );

		$feedback_id = wp_insert_post(
			array(
				'post_type'      => 'feedback',
				'post_status'    => 'publish',
				'comment_status' => Feedback::STATUS_UNREAD,
			)
		);

		$post   = get_post( $feedback_id );
		$plugin = Contact_Form_Plugin::init();

		// Transition from publish to draft
		$plugin->track_feedback_status_change( 'draft', 'publish', $post );
		$this->assertEquals( 10, has_action( 'shutdown', array( 'Automattic\Jetpack\Forms\ContactForm\Contact_Form_Plugin', 'recalculate_unread_count' ) ), 'Recalculate unread count should be scheduled on shutdown' );
		$this->mock_shutdown_recalculate();

		// Count should be recalculated
		$count = get_option( 'jetpack_feedback_unread_count' );
		// Since this test mocking can't do a proper recount, just check that it was reset to 0.
		$this->assertSame( 0, $count, 'Unread count should be recalculated when status changes from publish' );
	}

	/**
	 * Test track_feedback_status_change does not recalculate when comment_status is read
	 */
	public function test_track_feedback_status_change_skips_recount_when_read() {
		// Set initial count
		update_option( 'jetpack_feedback_unread_count', 999 );

		$feedback_id = wp_insert_post(
			array(
				'post_type'      => 'feedback',
				'post_status'    => 'draft',
				'comment_status' => Feedback::STATUS_READ,
			)
		);

		$post   = get_post( $feedback_id );
		$plugin = Contact_Form_Plugin::init();

		// Transition from draft to publish
		$plugin->track_feedback_status_change( 'publish', 'draft', $post );
		$this->assertFalse( has_action( 'shutdown', array( 'Automattic\Jetpack\Forms\ContactForm\Contact_Form_Plugin', 'recalculate_unread_count' ) ), 'Recalculate unread count should be scheduled on shutdown' );
		$this->mock_shutdown_recalculate();

		// Count should NOT be recalculated
		$count = get_option( 'jetpack_feedback_unread_count' );
		$this->assertEquals( 999, $count, 'Unread count should not be recalculated when comment_status is read' );
	}

	/**
	 * Test track_feedback_status_change ignores non-feedback posts
	 */
	public function test_track_feedback_status_change_ignores_non_feedback() {
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'post',
				'post_title'  => 'Regular Post',
				'post_status' => 'publish',
			)
		);

		$post   = get_post( $post_id );
		$plugin = Contact_Form_Plugin::init();

		// Transition to spam
		$plugin->track_feedback_status_change( 'spam', 'publish', $post );
		$this->assertFalse( has_action( 'shutdown', array( 'Automattic\Jetpack\Forms\ContactForm\Contact_Form_Plugin', 'recalculate_unread_count' ) ), 'Recalculate unread count should NOT be scheduled on shutdown' );
		$this->mock_shutdown_recalculate();

		// Spam meta should NOT be set for non-feedback posts
		$spam_meta = get_post_meta( $post_id, '_spam_status_changed_gmt', true );
		$this->assertEmpty( $spam_meta, 'Spam meta should not be set for non-feedback posts' );
	}

	/**
	 * Data provider for edge cache purge tests.
	 */
	public static function edge_cache_purge_cases() {
		return array(
			'published'               => array( 'publish', 'draft', Contact_Form::POST_TYPE, true ),
			'updated while published' => array( 'publish', 'publish', Contact_Form::POST_TYPE, true ),
			'unpublished'             => array( 'draft', 'publish', Contact_Form::POST_TYPE, true ),
			'non-publish transition'  => array( 'pending', 'draft', Contact_Form::POST_TYPE, false ),
			'other post type'         => array( 'publish', 'draft', 'post', false ),
		);
	}

	/**
	 * Test edge cache purge behavior on form status changes.
	 *
	 * @dataProvider edge_cache_purge_cases
	 */
	#[DataProvider( 'edge_cache_purge_cases' )]
	public function test_edge_cache_purge_on_form_status_change( $new_status, $old_status, $post_type, $expected ) {
		$post_id = wp_insert_post(
			array(
				'post_type'   => $post_type,
				'post_title'  => 'Test Form',
				'post_status' => $old_status,
			)
		);

		$post   = get_post( $post_id );
		$plugin = Contact_Form_Plugin::init();
		$purged = false;

		add_action(
			'edge_cache_purge_domain',
			function () use ( &$purged ) {
				$purged = true;
			}
		);

		$plugin->purge_edge_cache_on_form_status_change( $new_status, $old_status, $post );

		$this->assertSame( $expected, $purged );

		remove_all_actions( 'edge_cache_purge_domain' );
	}

	/**
	 * Test edge cache purge handles null post gracefully.
	 */
	public function test_no_edge_cache_purge_for_null_post() {
		$plugin = Contact_Form_Plugin::init();
		$purged = false;

		add_action(
			'edge_cache_purge_domain',
			function () use ( &$purged ) {
				$purged = true;
			}
		);

		$plugin->purge_edge_cache_on_form_status_change( 'publish', 'draft', null );

		$this->assertFalse( $purged );

		remove_all_actions( 'edge_cache_purge_domain' );
	}

	/**
	 * Test that prepare_for_akismet includes blog_lang.
	 */
	public function test_prepare_for_akismet_includes_blog_lang() {
		$plugin = Contact_Form_Plugin::init();
		$form   = array(
			'comment_author'  => 'Test',
			'comment_content' => 'Hello',
		);

		$result = $plugin->prepare_for_akismet( $form );

		$this->assertArrayHasKey( 'blog_lang', $result, 'prepare_for_akismet should include blog_lang' );
		$this->assertEquals( get_bloginfo( 'language' ), $result['blog_lang'], 'blog_lang should match site language' );
	}

	/**
	 * Test that prepare_for_akismet includes blog and other standard fields.
	 */
	public function test_prepare_for_akismet_includes_standard_fields() {
		$plugin = Contact_Form_Plugin::init();
		$form   = array(
			'comment_author'  => 'Test',
			'comment_content' => 'Hello',
		);

		$result = $plugin->prepare_for_akismet( $form );

		$expected_keys = array(
			'comment_type',
			'user_ip',
			'user_agent',
			'referrer',
			'blog',
			'blog_lang',
			'comment_date_gmt',
		);

		foreach ( $expected_keys as $key ) {
			$this->assertArrayHasKey( $key, $result, "prepare_for_akismet should include '$key'" );
		}

		$this->assertEquals( 'contact_form', $result['comment_type'] );
		$this->assertEquals( get_option( 'home' ), $result['blog'] );
	}

	/**
	 * Test that the block editor is disabled for the feedback post type.
	 */
	public function test_use_block_editor_for_post_type_feedback() {
		$plugin = Contact_Form_Plugin::init();
		$this->assertFalse( $plugin->use_block_editor_for_post_type( true, 'feedback' ) );
	}

	/**
	 * Test that the block editor is forced on for the jetpack_form post type.
	 */
	public function test_use_block_editor_for_post_type_jetpack_form() {
		$plugin = Contact_Form_Plugin::init();
		$this->assertTrue( $plugin->use_block_editor_for_post_type( false, Contact_Form::POST_TYPE ) );
	}

	/**
	 * Test that the block editor filter passes through for other post types.
	 */
	public function test_use_block_editor_for_post_type_other() {
		$plugin = Contact_Form_Plugin::init();
		$this->assertTrue( $plugin->use_block_editor_for_post_type( true, 'post' ) );
		$this->assertFalse( $plugin->use_block_editor_for_post_type( false, 'page' ) );
	}

	/**
	 * Test that the block editor is forced on for individual jetpack_form posts.
	 */
	public function test_use_block_editor_for_post_jetpack_form() {
		$plugin  = Contact_Form_Plugin::init();
		$post_id = wp_insert_post(
			array(
				'post_type'   => Contact_Form::POST_TYPE,
				'post_title'  => 'Test Form',
				'post_status' => 'publish',
			)
		);
		$post    = get_post( $post_id );

		$this->assertTrue( $plugin->use_block_editor_for_post( false, $post ) );
	}

	/**
	 * Test that the block editor filter passes through for non-form posts.
	 */
	public function test_use_block_editor_for_post_other() {
		$plugin  = Contact_Form_Plugin::init();
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'post',
				'post_title'  => 'Regular Post',
				'post_status' => 'publish',
			)
		);
		$post    = get_post( $post_id );

		$this->assertTrue( $plugin->use_block_editor_for_post( true, $post ) );
		$this->assertFalse( $plugin->use_block_editor_for_post( false, $post ) );
	}

	/**
	 * Creates a user and grants the `export` cap via the `user_has_cap`
	 * filter so tests don't depend on role/option state (which WorDBless
	 * can clear between tests).
	 *
	 * Returns a cleanup closure that removes the cap filter.
	 *
	 * @param string $login The user login.
	 * @return array{0:int,1:callable} [ user_id, cleanup callback ]
	 */
	private static function create_export_capable_user( $login ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		$grant   = function ( $allcaps ) {
			$allcaps['export'] = true;
			return $allcaps;
		};
		add_filter( 'user_has_cap', $grant );
		$cleanup = function () use ( $grant ) {
			remove_filter( 'user_has_cap', $grant );
		};
		return array( $user_id, $cleanup );
	}

	/**
	 * Regression test: the response export must apply the Source filter so the
	 * downloaded CSV matches the filtered inbox view — the export handler must
	 * read $_POST[source] and apply the same JOIN/WHERE the list view uses.
	 */
	public function test_export_applies_source_filter_when_source_post_param_is_set() {
		list( $admin_id, $cleanup_cap ) = self::create_export_capable_user( 'export_source_admin' );
		wp_set_current_user( $admin_id );

		$plugin = Contact_Form_Plugin::init();

		$captured_query = null;
		$capture_query  = function ( $results, $query ) use ( &$captured_query ) {
			if ( strpos( $query, 'source_meta' ) !== false ) {
				$captured_query = $query;
			}
			return $results;
		};
		add_filter( 'wordbless_wpdb_query_results', $capture_query, 10, 2 );

		$nonce                                 = wp_create_nonce( 'feedback_export' );
		$_POST['feedback_export_nonce_csv']    = $nonce;
		$_REQUEST['feedback_export_nonce_csv'] = $nonce;
		$_POST['source']                       = '42';

		try {
			$plugin->get_feedback_entries_from_post();

			$this->assertNotNull( $captured_query, 'Export query should include the source filter SQL when $_POST[source] is set' );
			$this->assertStringContainsString( '_feedback_source_post_id', $captured_query, 'Export query should reference the source meta key' );
			$this->assertStringContainsString( 'source_meta.meta_value', $captured_query, 'Export query should filter by source meta value' );
			$this->assertStringContainsString( 'post_parent', $captured_query, 'Export query should include the post_parent fallback' );
		} finally {
			remove_filter( 'wordbless_wpdb_query_results', $capture_query, 10 );
			$cleanup_cap();
			unset(
				$_POST['feedback_export_nonce_csv'],
				$_REQUEST['feedback_export_nonce_csv'],
				$_POST['source']
			);
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Regression test: without `$_POST['source']`, the export must not inject
	 * source-filter SQL (so unfiltered exports stay unfiltered).
	 */
	public function test_export_without_source_post_param_does_not_include_source_sql() {
		list( $admin_id, $cleanup_cap ) = self::create_export_capable_user( 'export_no_source_admin' );
		wp_set_current_user( $admin_id );

		$plugin = Contact_Form_Plugin::init();

		$found_source_sql = false;
		$capture_query    = function ( $results, $query ) use ( &$found_source_sql ) {
			if ( strpos( $query, 'source_meta' ) !== false ) {
				$found_source_sql = true;
			}
			return $results;
		};
		add_filter( 'wordbless_wpdb_query_results', $capture_query, 10, 2 );

		$nonce                                 = wp_create_nonce( 'feedback_export' );
		$_POST['feedback_export_nonce_csv']    = $nonce;
		$_REQUEST['feedback_export_nonce_csv'] = $nonce;

		try {
			$plugin->get_feedback_entries_from_post();

			$this->assertFalse( $found_source_sql, 'Export query should not include source filter SQL when $_POST[source] is absent' );
		} finally {
			remove_filter( 'wordbless_wpdb_query_results', $capture_query, 10 );
			$cleanup_cap();
			unset(
				$_POST['feedback_export_nonce_csv'],
				$_REQUEST['feedback_export_nonce_csv']
			);
			wp_set_current_user( 0 );
		}
	}

	/**
	 * @dataProvider provide_posted_export_date_ranges
	 *
	 * @param string $after    Posted start of the range.
	 * @param string $before   Posted end of the range.
	 * @param array  $expected Date query the export runs.
	 */
	#[DataProvider( 'provide_posted_export_date_ranges' )]
	public function test_export_applies_a_posted_date_range_only_when_it_is_in_order( $after, $before, $expected ) {
		list( $admin_id, $cleanup_cap ) = self::create_export_capable_user( 'export_dates_admin' );
		wp_set_current_user( $admin_id );

		$date_query    = null;
		$capture_query = function ( $posts, $query ) use ( &$date_query ) {
			if ( Feedback::POST_TYPE !== $query->get( 'post_type' ) ) {
				return $posts;
			}
			$date_query = $query->get( 'date_query' );
			return array();
		};
		add_filter( 'posts_pre_query', $capture_query, 10, 2 );

		$nonce                                 = wp_create_nonce( 'feedback_export' );
		$_POST['feedback_export_nonce_csv']    = $nonce;
		$_REQUEST['feedback_export_nonce_csv'] = $nonce;
		$_POST['after']                        = $after;
		$_POST['before']                       = $before;

		try {
			Contact_Form_Plugin::init()->get_feedback_entries_from_post();

			$this->assertSame( $expected, $date_query );
		} finally {
			remove_filter( 'posts_pre_query', $capture_query, 10 );
			$cleanup_cap();
			unset(
				$_POST['feedback_export_nonce_csv'],
				$_REQUEST['feedback_export_nonce_csv'],
				$_POST['after'],
				$_POST['before']
			);
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Posted date ranges and the date query each one gives the export.
	 */
	public static function provide_posted_export_date_ranges() {
		return array(
			'in order'   => array(
				'2026-10-01T00:00:00',
				'2026-11-01T00:00:00',
				array(
					'after'  => '2026-10-01 00:00:00',
					'before' => '2026-11-01 00:00:00',
				),
			),
			'reversed'   => array( '2026-11-01T00:00:00', '2026-10-01T00:00:00', array() ),
			'unreadable' => array( 'not a date', '2026-11-01T00:00:00', array() ),
		);
	}

	/**
	 * Test that ::block_attributes_to_shortcode_attributes honors the label's
	 * blockVisibility support: full-hide (blockVisibility === false) sets
	 * labelhiddenbyblockvisibility, and per-viewport hide adds the matching
	 * wp-block-hidden-{mobile,tablet,desktop} classes to the label. See FORMS-694.
	 *
	 * @dataProvider data_provider_label_block_visibility
	 *
	 * @param mixed $block_visibility   The label's metadata.blockVisibility value (null to omit).
	 * @param bool  $expected_full_hide Whether labelhiddenbyblockvisibility should be truthy.
	 * @param array $expected_hidden    The viewports expected to add a wp-block-hidden-* class.
	 */
	#[DataProvider( 'data_provider_label_block_visibility' )]
	public function test_block_attributes_to_shortcode_attributes_label_block_visibility( $block_visibility, $expected_full_hide, $expected_hidden ) {
		$label_attrs = array( 'label' => 'Name' );
		if ( null !== $block_visibility ) {
			$label_attrs['metadata'] = array( 'blockVisibility' => $block_visibility );
		}
		$block = array(
			'blockName'   => 'jetpack/field-name',
			'attrs'       => array( 'required' => false ),
			'innerBlocks' => array(
				array(
					'blockName' => 'jetpack/label',
					'attrs'     => $label_attrs,
				),
			),
		);
		$atts  = Contact_Form_Plugin::block_attributes_to_shortcode_attributes( array(), 'text', new WP_Block( $block ) );

		$this->assertSame( $expected_full_hide, (bool) $atts['labelhiddenbyblockvisibility'] );

		foreach ( array( 'mobile', 'tablet', 'desktop' ) as $viewport ) {
			$class = 'wp-block-hidden-' . $viewport;
			if ( in_array( $viewport, $expected_hidden, true ) ) {
				$this->assertStringContainsString( $class, $atts['labelclasses'] );
			} else {
				$this->assertStringNotContainsString( $class, $atts['labelclasses'] );
			}
		}
	}

	/**
	 * Data provider for test_block_attributes_to_shortcode_attributes_label_block_visibility.
	 *
	 * @return array
	 */
	public static function data_provider_label_block_visibility() {
		return array(
			'no visibility set'       => array( null, false, array() ),
			'full hide (false)'       => array( false, true, array() ),
			'hide on mobile'          => array( array( 'viewport' => array( 'mobile' => false ) ), false, array( 'mobile' ) ),
			'hide on mobile + tablet' => array(
				array(
					'viewport' => array(
						'mobile' => false,
						'tablet' => false,
					),
				),
				false,
				array( 'mobile', 'tablet' ),
			),
			'viewport all visible'    => array(
				array(
					'viewport' => array(
						'mobile' => true,
						'tablet' => true,
					),
				),
				false,
				array(),
			),
		);
	}
}
