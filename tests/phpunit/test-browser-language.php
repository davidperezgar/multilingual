<?php
/**
 * Tests for the browser language redirect.
 *
 * @package Multilingual
 */

class Test_Multilingual_Browser_Language extends Multilingual_TestCase {

	public function set_up() {
		parent::set_up();

		update_option( 'multilingual_url_strategy', 'directory' );
		update_option( 'multilingual_languages', array( 'es_ES', 'pt_BR' ) );
		update_option( 'multilingual_browser_redirect', true );
		$this->set_permalink_structure( '/%postname%/' );

		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'es-MX,es;q=0.9,en;q=0.8';
		$_SERVER['REQUEST_METHOD']       = 'GET';
		unset( $_SERVER['HTTP_REFERER'] );
	}

	public function tear_down() {
		unset( $_SERVER['HTTP_ACCEPT_LANGUAGE'], $_SERVER['HTTP_REFERER'] );
		$_SERVER['REQUEST_URI'] = '';

		parent::tear_down();
	}

	public function test_parse_accept_language() {
		$this->assertSame( array( 'fr', 'es-es', 'en' ), multilingual_parse_accept_language( 'en;q=0.5, es-ES;q=0.8, fr, de;q=0, *;q=0.1' ) );
		$this->assertSame( array(), multilingual_parse_accept_language( '' ) );
	}

	public function test_match_browser_language() {
		$this->assertSame( 'pt_BR', multilingual_match_browser_language( 'pt-BR,pt;q=0.9' ) );
		$this->assertSame( 'pt_BR', multilingual_match_browser_language( 'pt-PT' ) );
		$this->assertSame( 'es_ES', multilingual_match_browser_language( 'de, es-AR;q=0.5' ) );
		$this->assertSame( 'en_US', multilingual_match_browser_language( 'en-GB, es;q=0.9' ) );
		$this->assertSame( '', multilingual_match_browser_language( 'de, fr' ) );
	}

	public function test_redirects_the_bare_home() {
		$this->go_to( '/' );

		$this->assertSame( 'http://example.org/es/', multilingual_get_browser_redirect_url() );
	}

	public function test_off_by_default() {
		delete_option( 'multilingual_browser_redirect' );
		$this->go_to( '/' );

		$this->assertNull( multilingual_get_browser_redirect_url() );
	}

	public function test_only_the_bare_home() {
		$this->go_to( '/es/' );
		$this->assertNull( multilingual_get_browser_redirect_url() );

		$this->go_to( '/?s=hola' );
		$this->assertNull( multilingual_get_browser_redirect_url() );

		$post = self::factory()->post->create( array( 'post_name' => 'hello' ) );
		$this->go_to( get_permalink( $post ) );
		$this->assertNull( multilingual_get_browser_redirect_url() );
	}

	public function test_not_from_inside_the_site() {
		$_SERVER['HTTP_REFERER'] = 'http://example.org/es/';
		$this->go_to( '/' );
		$this->assertNull( multilingual_get_browser_redirect_url() );

		$_SERVER['HTTP_REFERER'] = 'https://www.example.net/search?q=x';
		$this->go_to( '/' );
		$this->assertSame( 'http://example.org/es/', multilingual_get_browser_redirect_url() );
	}

	public function test_not_without_header_or_for_the_default_language() {
		unset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] );
		$this->go_to( '/' );
		$this->assertNull( multilingual_get_browser_redirect_url() );

		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US,en;q=0.9';
		$this->go_to( '/' );
		$this->assertNull( multilingual_get_browser_redirect_url() );

		$_SERVER['REQUEST_METHOD']       = 'POST';
		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'es';
		$this->go_to( '/' );
		$this->assertNull( multilingual_get_browser_redirect_url() );
	}

	public function test_none_strategy() {
		update_option( 'multilingual_url_strategy', 'none' );
		$this->go_to( '/' );

		$this->assertSame( 'http://example.org/?lang=es-ES', multilingual_get_browser_redirect_url() );
	}
}
