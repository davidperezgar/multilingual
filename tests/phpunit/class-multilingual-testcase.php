<?php
/**
 * Base class of the tests.
 *
 * @package Multilingual
 */

abstract class Multilingual_TestCase extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'multilingual_fallback_language', 'en_US' );
		update_option( 'multilingual_default_language', 'en_US' );
		update_option( 'multilingual_languages', array( 'es_ES', 'ca' ) );
		update_option( 'multilingual_index_complete', 1 );
		update_option( 'multilingual_url_strategy', 'none' );

		// The keys depend on the site languages, set above.
		multilingual_register_translation_meta();
	}

	public function tear_down() {
		while ( multilingual_language_stack() ) {
			multilingual_restore_language();
		}

		restore_previous_locale();
		parent::tear_down();
	}

	/**
	 * Creates a published post with a Spanish translation.
	 *
	 * @param array $args Post fields.
	 * @param array $data Translated fields.
	 * @return int Post ID.
	 */
	protected function create_translated_post( $args = array(), $data = array() ) {
		$post_id = self::factory()->post->create( array_merge( array( 'post_title' => 'Hello' ), $args ) );

		$this->assertTrue( multilingual_create_translation( $post_id, 'es_ES', array_merge( array( 'title' => 'Hola' ), $data ) ) );

		return $post_id;
	}

	/**
	 * Returns the index rows of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, stdClass> Rows keyed by locale.
	 */
	protected function get_rows( $post_id ) {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d ORDER BY locale', $wpdb->post_locales, $post_id ) );

		return array_combine( wp_list_pluck( $rows, 'locale' ), $rows );
	}
}
