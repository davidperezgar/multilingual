<?php
/**
 * Tests for the languages in the admin lists of posts.
 *
 * @package Multilingual
 */

class Test_Multilingual_Admin_Lists extends Multilingual_TestCase {

	public function set_up() {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'edit-post' );
	}

	public function tear_down() {
		$_GET = array();
		remove_filter( 'the_title', 'multilingual_filter_list_title', 5 );
		set_current_screen( 'front' );

		parent::tear_down();
	}

	public function test_views_have_the_posts_of_each_language() {
		$this->create_translated_post();
		$draft = $this->create_translated_post();
		multilingual_set_translation_status( $draft, 'es_ES', 'draft' );
		self::factory()->post->create();

		$views = multilingual_add_language_views( array( 'all' => '<a href="edit.php?post_type=post">All</a>' ) );

		$this->assertSame( array( 'all', 'multilingual-all', 'multilingual-en-us', 'multilingual-es-es', 'multilingual-ca' ), array_keys( $views ) );
		$this->assertStringContainsString( '(3)', $views['multilingual-en-us'] );
		$this->assertStringContainsString( '(2)', $views['multilingual-es-es'] );
		$this->assertStringContainsString( 'aria-current', $views['multilingual-all'] );
		$this->assertStringNotContainsString( 'lang=', $views['all'] );

		$_GET = array(
			'lang'        => 'es-ES',
			'post_status' => 'draft',
		);

		$views = multilingual_add_language_views( array( 'all' => '<a href="edit.php?post_type=post">All</a>' ) );

		$this->assertStringContainsString( 'lang=es-ES', $views['all'], 'The views of the status keep the language.' );
		$this->assertStringContainsString( 'post_status=draft', $views['multilingual-es-es'] );
		$this->assertStringContainsString( '(1)', $views['multilingual-es-es'], 'The translation is a draft.' );
		$this->assertStringContainsString( 'aria-current', $views['multilingual-es-es'] );
	}

	public function test_dropdown_with_many_languages() {
		add_filter( 'multilingual_admin_language_views_limit', '__return_zero' );

		$this->assertSame( array(), multilingual_add_language_views( array() ) );

		$html = get_echo( 'multilingual_render_list_filters', array( 'post' ) );

		$this->assertStringContainsString( 'name="lang"', $html );
		$this->assertStringContainsString( 'name="multilingual_missing"', $html );
	}

	public function test_list_is_filtered() {
		global $wp_the_query, $wp_query;

		$translated = $this->create_translated_post();
		$other      = self::factory()->post->create();

		foreach ( array(
			'lang'                 => $translated,
			'multilingual_missing' => $other,
		) as $name => $expected ) {
			$_GET         = array( $name => 'es-ES' );
			$wp_query     = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$wp_the_query = $wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

			$this->assertSame( array( $expected ), wp_list_pluck( $wp_query->query( array( 'post_type' => 'post' ) ), 'ID' ), $name );
		}
	}

	public function test_titles_are_in_the_language_of_the_list() {
		$post_id = $this->create_translated_post();
		multilingual_load_post_list();

		$this->assertSame( 'Hello', get_the_title( $post_id ) );

		$_GET['lang'] = 'es-ES';

		$this->assertSame( 'Hola', get_the_title( $post_id ) );
	}

	public function test_languages_column() {
		$post_id = $this->create_translated_post();
		$columns = multilingual_add_languages_column(
			array(
				'title' => 'Title',
				'date'  => 'Date',
			)
		);
		$html    = get_echo( 'multilingual_render_languages_column', array( 'multilingual_languages', $post_id ) );

		$this->assertSame( array( 'title', 'multilingual_languages', 'date' ), array_keys( $columns ) );
		$this->assertStringContainsString( 'is-source" title="English: original"', $html );
		$this->assertMatchesRegularExpression( '/is-translated"[^>]+lang=es-ES">ES</', $html );
		$this->assertMatchesRegularExpression( '/is-missing"[^>]+lang=ca">CA</', $html );

		multilingual_set_translation_status( $post_id, 'es_ES', 'draft' );

		$this->assertStringContainsString( 'is-draft', get_echo( 'multilingual_render_languages_column', array( 'multilingual_languages', $post_id ) ) );
	}

	public function test_bulk_action() {
		$plain      = self::factory()->post->create();
		$translated = $this->create_translated_post();

		$url = multilingual_handle_bulk_actions( 'edit.php', 'multilingual_source:es_ES', array( $plain, $translated ) );

		$this->assertSame( 'edit.php?multilingual_changed=1&multilingual_skipped=1', $url );
		$this->assertSame( 'es_ES', multilingual_get_post_language( $plain ) );
		$this->assertSame( 'en_US', multilingual_get_post_language( $translated ), 'It already has a translation in Spanish.' );
		$this->assertSame( 'edit.php', multilingual_handle_bulk_actions( 'edit.php', 'multilingual_source:fr_FR', array( $plain ) ) );
	}

	public function test_bulk_action_needs_permission() {
		$post_id = self::factory()->post->create();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );

		$this->assertStringContainsString( 'multilingual_changed=0&multilingual_skipped=1', multilingual_handle_bulk_actions( 'edit.php', 'multilingual_source:es_ES', array( $post_id ) ) );
		$this->assertSame( 'en_US', multilingual_get_post_language( $post_id ) );
	}

	public function test_section() {
		$root       = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$child      = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $root,
			)
		);
		$grandchild = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $child,
				'post_status' => 'draft',
			)
		);
		$other      = self::factory()->post->create( array( 'post_type' => 'page' ) );

		multilingual_handle_bulk_actions( 'edit.php', 'multilingual_section:ca', array( $root ) );

		$this->assertSame( array( 'ca', 'ca', 'ca', 'en_US' ), array_map( 'multilingual_get_post_language', array( $root, $child, $grandchild, $other ) ) );

		$new = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $grandchild,
			)
		);

		$this->assertSame( 'ca', multilingual_get_post_language( $new ), 'A new page has the language of its parent.' );

		wp_update_post(
			array(
				'ID'          => $new,
				'post_parent' => $other,
			)
		);

		$this->assertSame( 'ca', multilingual_get_post_language( $new ), 'It keeps it when it is moved.' );
	}
}
