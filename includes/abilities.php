<?php
/**
 * Abilities API: lets AI agents and MCP clients read and create translations.
 *
 * Translating the text is not done here. An agent reads the source with
 * `multilingual/get-translation`, translates it and saves it with
 * `multilingual/save-translation`, or a plugin gives a translator to the
 * editor. See machine-translation.php.
 *
 * @package Multilingual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the ability category.
 */
function multilingual_register_ability_category() {
	wp_register_ability_category(
		'multilingual',
		array(
			'label'       => __( 'Languages', 'multilingual' ),
			'description' => __( 'Site languages and content translations.', 'multilingual' ),
		)
	);
}
add_action( 'wp_abilities_api_categories_init', 'multilingual_register_ability_category' );

/**
 * Registers the abilities.
 */
function multilingual_register_abilities() {
	$post_schema = array(
		'type'        => 'integer',
		'description' => __( 'Post ID. It is the same in every language.', 'multilingual' ),
	);

	$locale_schema = array(
		'type'        => 'string',
		'description' => __( 'One of the site languages, as a WordPress locale.', 'multilingual' ),
	);

	$readonly_meta = array(
		'public'      => true,
		'annotations' => array(
			'readonly'   => true,
			'idempotent' => true,
		),
	);

	wp_register_ability(
		'multilingual/get-languages',
		array(
			'label'               => __( 'Get site languages', 'multilingual' ),
			'description'         => __( 'Returns the content languages of the site as WordPress locales. The first one is the default language.', 'multilingual' ),
			'category'            => 'multilingual',
			'output_schema'       => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
			'execute_callback'    => 'multilingual_get_languages',
			'permission_callback' => static function () {
				return current_user_can( 'edit_posts' );
			},
			'meta'                => array(
				'public'      => true,
				'annotations' => array(
					'readonly'   => true,
					'idempotent' => true,
				),
			),
		)
	);

	wp_register_ability(
		'multilingual/get-translations',
		array(
			'label'               => __( 'Get post languages', 'multilingual' ),
			'description'         => __( 'Returns the source language of a post and the languages it is translated into.', 'multilingual' ),
			'category'            => 'multilingual',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array( 'id' => $post_schema ),
				'required'             => array( 'id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'source'  => $locale_schema,
					'locales' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
			),
			'execute_callback'    => static function ( $input ) {
				return array(
					'source'  => multilingual_get_post_language( (int) $input['id'] ),
					'locales' => array_keys( multilingual_get_post_translations( (int) $input['id'] ) ),
				);
			},
			'permission_callback' => 'multilingual_rest_translation_permissions',
			'meta'                => $readonly_meta,
		)
	);

	wp_register_ability(
		'multilingual/get-translation',
		array(
			'label'               => __( 'Get a post in a language', 'multilingual' ),
			'description'         => __( 'Returns the title, excerpt, slug and content of a post in one of its languages, the source included.', 'multilingual' ),
			'category'            => 'multilingual',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'id'     => $post_schema,
					'locale' => $locale_schema,
				),
				'required'             => array( 'id', 'locale' ),
				'additionalProperties' => false,
			),
			'output_schema'       => multilingual_get_translation_schema(),
			'execute_callback'    => static function ( $input ) {
				$post = get_post( (int) $input['id'] );

				if ( ! multilingual_get_post_translation( $post, $input['locale'] ) ) {
					return new WP_Error( 'multilingual_no_translation', __( 'This post has no translation in that language.', 'multilingual' ) );
				}

				return multilingual_prepare_translation( $post, $input['locale'], true );
			},
			'permission_callback' => 'multilingual_rest_translation_permissions',
			'meta'                => $readonly_meta,
		)
	);

	$fields = multilingual_get_translation_schema()['properties'];
	unset( $fields['link'] );
	$fields['status']['enum'] = array( 'draft', 'publish' );

	wp_register_ability(
		'multilingual/save-translation',
		array(
			'label'               => __( 'Save a translation', 'multilingual' ),
			'description'         => __( 'Creates or updates the translation of a post. The translation has the status of the post: on a published post it is public at once, unless its status is "draft". A new translation written by AI, the default origin, is a draft until a person reviews it. Send the content translated, with the same blocks as the source.', 'multilingual' ),
			'category'            => 'multilingual',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array_merge(
					array(
						'id'     => $post_schema,
						'locale' => $locale_schema,
					),
					$fields
				),
				'required'             => array( 'id', 'locale' ),
				'additionalProperties' => false,
			),
			'output_schema'       => multilingual_get_translation_schema(),
			'execute_callback'    => static function ( $input ) {
				$post   = get_post( (int) $input['id'] );
				$save   = multilingual_get_post_translation( $post, $input['locale'] ) ? 'multilingual_update_translation' : 'multilingual_create_translation';
				$data   = multilingual_get_translation_data( $input );

				// Agents call this. Only the texts have an origin.
				if ( ! isset( $data['origin'] ) && array_intersect_key( $data, array_flip( array( 'title', 'excerpt', 'content' ) ) ) ) {
					$data['origin'] = 'ai';
				}

				$result = $save( $post, $input['locale'], $data );

				return is_wp_error( $result ) ? $result : multilingual_prepare_translation( get_post( $post->ID ), $input['locale'], true );
			},
			'permission_callback' => 'multilingual_rest_translation_permissions',
			'meta'                => array(
				'public'      => true,
				'annotations' => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
			),
		)
	);
}
add_action( 'wp_abilities_api_init', 'multilingual_register_abilities' );
