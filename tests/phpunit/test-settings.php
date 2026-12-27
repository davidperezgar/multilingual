<?php
/**
 * Tests: settings of the site and of the editor.
 *
 * @package Multilingual
 */

class Test_Settings extends Multilingual_TestCase {

	/**
	 * Saving options.php writes the options in this order, each one once.
	 */
	public function test_the_default_language_is_saved_once_and_last() {
		global $new_allowed_options;

		$options = array_values( array_intersect( $new_allowed_options['general'], array( 'multilingual_languages', 'multilingual_default_language' ) ) );

		$this->assertSame( array( 'multilingual_languages', 'multilingual_default_language' ), $options );
		$this->assertFalse( has_action( 'admin_init', 'multilingual_register_settings' ) );
	}

	public function test_the_previous_default_language_is_kept() {
		update_option( 'multilingual_languages', array( 'es_ES', 'ca' ) );
		update_option( 'multilingual_default_language', 'es_ES' );

		$this->assertSameSets( array( 'es_ES', 'ca', 'en_US' ), multilingual_get_languages() );
		$this->assertSame( 'es_ES', multilingual_get_languages()[0] );
	}

	public function test_the_editor_knows_what_can_be_translated() {
		register_post_meta(
			'post',
			'multilingual_subtitle',
			array(
				'type'         => 'string',
				'label'        => 'Subtitle',
				'single'       => true,
				'show_in_rest' => true,
				'translatable' => true,
			)
		);
		register_post_meta(
			'post',
			'multilingual_price',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
			)
		);

		$settings = multilingual_get_editor_settings();
		$fields   = $settings['metaFields']->post;

		unregister_post_meta( 'post', 'multilingual_subtitle' );
		unregister_post_meta( 'post', 'multilingual_price' );
		multilingual_translatable_meta_registry( 'post', 'multilingual_subtitle', false );

		$this->assertSame(
			array(
				array(
					'key'   => 'multilingual_subtitle',
					'label' => 'Subtitle',
				),
			),
			$fields
		);
		$this->assertSame( array( 'content' ), $settings['blockAttributes']->{'core/paragraph'} );
		$this->assertObjectNotHasProperty( 'core/table', $settings['blockAttributes'] );
		$this->assertSame( array( 'en_US', 'es_ES', 'ca' ), wp_list_pluck( $settings['languages'], 'locale' ) );
	}
}
