<?php
/**
 * Translation providers: where the translations of each post are.
 *
 * - `blocks`, the default: fields in post meta, texts in the blocks.
 * - `meta`: the content is in post meta too, for content without blocks.
 *
 * A plugin with another storage extends Multilingual_Provider and registers it on
 * `init`, before priority 10:
 *
 *     multilingual_register_provider( new My_Provider() );
 *
 * @package Multilingual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores or returns the providers.
 *
 * @since n.e.x.t
 * @access private
 *
 * @param Multilingual_Provider[]|null $providers Providers to store, or null to read them.
 * @return array<string, Multilingual_Provider> Providers keyed by name.
 */
function multilingual_provider_registry( $providers = null ) {
	static $registry = null;

	if ( null !== $providers ) {
		$registry = $providers;
	} elseif ( null === $registry ) {
		$registry = array(
			'meta'   => new Multilingual_Meta_Provider(),
			'blocks' => new Multilingual_Blocks_Provider(),
		);
	}

	return $registry;
}

/**
 * Registers a provider. It goes before the ones that are already registered.
 *
 * @since n.e.x.t
 *
 * @param Multilingual_Provider $provider Provider.
 * @return bool Whether it was registered. False when the name is taken.
 */
function multilingual_register_provider( Multilingual_Provider $provider ) {
	$providers = multilingual_provider_registry();

	if ( isset( $providers[ $provider->get_name() ] ) ) {
		/* translators: %s: Name of a provider. */
		_doing_it_wrong( __FUNCTION__, esc_html( sprintf( __( 'The provider "%s" is already registered.', 'multilingual' ), $provider->get_name() ) ), 'n.e.x.t' );

		return false;
	}

	multilingual_provider_registry( array( $provider->get_name() => $provider ) + $providers );

	return true;
}

/**
 * Removes a provider. The default one stays.
 *
 * @since n.e.x.t
 *
 * @param string $name Name.
 * @return bool Whether it was registered.
 */
function multilingual_unregister_provider( $name ) {
	$providers = multilingual_provider_registry();

	if ( 'blocks' === $name || ! isset( $providers[ $name ] ) ) {
		return false;
	}

	unset( $providers[ $name ] );
	multilingual_provider_registry( $providers );

	return true;
}

/**
 * Returns the provider of a post: the first one that handles it.
 *
 * @since n.e.x.t
 *
 * @param WP_Post $post Post.
 * @return Multilingual_Provider
 */
function multilingual_get_provider( WP_Post $post ) {
	$providers = multilingual_provider_registry();

	foreach ( $providers as $provider ) {
		if ( $provider->handles( $post ) ) {
			return $provider;
		}
	}

	return $providers['blocks'];
}

/**
 * Returns what a visitor gets when asking for a post in a language.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Language.
 * @return array{id: int, url: string, state: string, language: string}|null Post ID, URL, the language that
 *               is shown, and a state: `source`, `translated`, or `fallback` when the source is shown instead.
 *               Null when the post does not exist.
 */
function multilingual_get_post_in_language( $post, $locale ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return null;
	}

	$source = multilingual_get_post_language( $post );
	$state  = 'fallback';

	if ( $source === $locale ) {
		$state = 'source';
	} elseif ( in_array( $locale, multilingual_get_visible_post_languages( $post ), true ) ) {
		$state = 'translated';
	}

	return array(
		'id'       => $post->ID,
		'url'      => (string) multilingual_get_post_permalink( $post, 'fallback' === $state ? $source : $locale ),
		'state'    => $state,
		'language' => 'fallback' === $state ? $source : $locale,
	);
}

/**
 * Shows the content of the providers that do not have it in `post_content`.
 *
 * Runs when the post is prepared for the loop, so pages, "read more" and
 * automatic excerpts are those of the translation.
 *
 * @since n.e.x.t
 *
 * @param string[] $pages Pages of the content.
 * @param WP_Post  $post  Post.
 * @return string[]
 */
function multilingual_filter_content_pages( $pages, $post ) {
	if ( ! $post instanceof WP_Post || ! multilingual_has_language_context() || ! multilingual_is_translatable_post_type( $post->post_type ) ) {
		return $pages;
	}

	$locale = multilingual_get_displayed_post_language( $post );

	if ( multilingual_get_post_language( $post ) === $locale ) {
		return $pages;
	}

	$content = multilingual_get_provider( $post )->get_displayed_content( $post, $locale );

	if ( null === $content || $content === $post->post_content ) {
		return $pages;
	}

	// Same steps as WP_Query::generate_postdata().
	$content = str_replace( array( "\n<!--nextpage-->\n", "\n<!--nextpage-->", "<!--nextpage-->\n" ), '<!--nextpage-->', $content );
	$content = 0 === strpos( $content, '<!--nextpage-->' ) ? substr( $content, 15 ) : $content;

	return explode( '<!--nextpage-->', $content );
}
add_filter( 'content_pagination', 'multilingual_filter_content_pages', 5, 2 );
