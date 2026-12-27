<?php
/**
 * Block editor: language selector, translations of fields and blocks.
 *
 * @package Multilingual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the editor scripts.
 */
function multilingual_enqueue_editor_assets() {
	$scripts = array(
		'multilingual-editor-data'   => array( 'wp-block-editor', 'wp-blocks', 'wp-core-data', 'wp-data', 'wp-editor', 'wp-i18n', 'wp-rich-text' ),
		'multilingual-editor-blocks' => array( 'multilingual-editor-data', 'wp-components', 'wp-compose', 'wp-element', 'wp-hooks', 'wp-plugins' ),
		'multilingual-editor-fields' => array( 'multilingual-editor-blocks', 'wp-api-fetch', 'wp-components', 'wp-element', 'wp-plugins', 'wp-url' ),
	);

	foreach ( $scripts as $handle => $dependencies ) {
		$path = 'assets/js/' . substr( $handle, strlen( 'multilingual-' ) ) . '.js';

		wp_enqueue_script( $handle, plugins_url( $path, MULTILINGUAL_FILE ), $dependencies, MULTILINGUAL_VERSION . '.' . filemtime( MULTILINGUAL_DIR . $path ), true );
		wp_set_script_translations( $handle, 'multilingual' );
	}

	wp_enqueue_style(
		'multilingual-editor',
		plugins_url( 'assets/css/editor.css', MULTILINGUAL_FILE ),
		array( 'wp-components' ),
		MULTILINGUAL_VERSION . '.' . filemtime( MULTILINGUAL_DIR . 'assets/css/editor.css' )
	);

	wp_add_inline_script(
		'multilingual-editor-data',
		'window.multilingualEditorSettings = ' . wp_json_encode( multilingual_get_editor_settings() ) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'multilingual_enqueue_editor_assets' );

/**
 * Enqueues the styles of the content of the editor, which can be in an iframe.
 *
 * @since n.e.x.t
 */
function multilingual_enqueue_editor_canvas_assets() {
	if ( ! is_admin() ) {
		return;
	}

	wp_enqueue_style(
		'multilingual-editor-canvas',
		plugins_url( 'assets/css/editor-canvas.css', MULTILINGUAL_FILE ),
		array(),
		MULTILINGUAL_VERSION . '.' . filemtime( MULTILINGUAL_DIR . 'assets/css/editor-canvas.css' )
	);
}
add_action( 'enqueue_block_assets', 'multilingual_enqueue_editor_canvas_assets' );

/**
 * Returns the data that the editor scripts need.
 *
 * @since n.e.x.t
 *
 * @return array
 */
function multilingual_get_editor_settings() {
	$languages        = array();
	$block_attributes = array();
	$meta_fields      = array();

	foreach ( multilingual_get_languages() as $locale ) {
		$languages[] = array(
			'locale' => $locale,
			'name'   => multilingual_get_language_name( $locale ),
		);
	}

	foreach ( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $block_name ) {
		$attributes = multilingual_get_translatable_block_attributes( $block_name );

		if ( $attributes ) {
			$block_attributes[ $block_name ] = $attributes;
		}
	}

	foreach ( multilingual_get_translatable_post_types() as $post_type ) {
		$meta_fields[ $post_type ] = multilingual_get_editor_meta_fields( $post_type );
	}

	$translator = multilingual_get_translator();

	return array(
		'languages'       => $languages,
		'translator'      => $translator ? array_intersect_key( $translator, array_flip( array( 'name', 'origin', 'batch' ) ) ) : null,
		'metaKey'         => MULTILINGUAL_LANGUAGE_META_KEY,
		// The language of the link that opened the editor.
		'initialLanguage' => multilingual_get_list_filter(),
		'postTypes'       => multilingual_get_translatable_post_types(),
		// Templates and patterns do not store a language: they are in the one of the content without a language.
		'blockPostTypes'  => multilingual_get_block_post_types(),
		'siteLanguage'    => multilingual_get_fallback_language(),
		'blockLabels'     => (object) multilingual_get_block_labels(),
		'blockAttributes' => (object) $block_attributes,
		'metaFields'      => (object) $meta_fields,
	);
}

/**
 * Returns the translatable post meta that can be edited as text in the editor.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type.
 * @return array<int, array{key: string, label: string}>
 */
function multilingual_get_editor_meta_fields( $post_type ) {
	$registered = array_merge( get_registered_meta_keys( 'post' ), get_registered_meta_keys( 'post', $post_type ) );
	$fields     = array();

	// The editor saves the meta of a post only with custom fields support.
	foreach ( post_type_supports( $post_type, 'custom-fields' ) ? multilingual_get_translatable_meta_keys( $post_type ) : array() as $meta_key ) {
		$args = isset( $registered[ $meta_key ] ) ? $registered[ $meta_key ] : array();

		if ( empty( $args['show_in_rest'] ) || empty( $args['single'] ) || 'string' !== $args['type'] ) {
			continue;
		}

		$fields[] = array(
			'key'   => $meta_key,
			'label' => ! empty( $args['label'] ) ? $args['label'] : $meta_key,
		);
	}

	return $fields;
}
