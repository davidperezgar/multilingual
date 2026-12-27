<?php
/**
 * Settings with a value per language, such as the site title.
 *
 * A setting is translatable when it is registered with
 * `'translatable' => true`. The option has the value in the default
 * language, and each other language has an option of its own,
 * `_multilingual_{locale}_{option}`. `get_option()` returns the value in the
 * language being viewed.
 *
 *     register_setting( 'my-plugin', 'my_plugin_notice', array( 'translatable' => true ) );
 *
 * Register it on `init`, so visitors get the translation too. In the
 * settings screen, print the fields with `multilingual_render_setting_translations()`.
 *
 * @package Multilingual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the list of translatable settings.
 *
 * @internal
 *
 * @param string|null $option       Option to add or remove, or null to only read the list.
 * @param string      $group        Settings group.
 * @param bool        $translatable Whether it is translatable.
 * @return array<string, string> Settings groups keyed by option.
 */
function multilingual_translatable_settings_registry( $option = null, $group = '', $translatable = true ) {
	// WordPress only registers its own for the REST API and the admin.
	static $registry = array(
		'blogname'        => 'general',
		'blogdescription' => 'general',
	);

	if ( null !== $option ) {
		if ( $translatable ) {
			$registry[ $option ] = $group;
		} else {
			unset( $registry[ $option ] );
		}
	}

	return $registry;
}

/**
 * Reads the `translatable` argument of `register_setting()`.
 *
 * @since n.e.x.t
 *
 * @param array  $args     Arguments.
 * @param array  $defaults Default arguments.
 * @param string $group    Settings group.
 * @param string $option   Option.
 * @return array
 */
function multilingual_read_translatable_setting_arg( $args, $defaults, $group, $option ) {
	if ( is_array( $args ) && isset( $args['translatable'] ) ) {
		multilingual_translatable_settings_registry( $option, $group, (bool) $args['translatable'] );
	}

	return $args;
}
add_filter( 'register_setting_args', 'multilingual_read_translatable_setting_arg', 10, 4 );

/**
 * Returns the translatable settings.
 *
 * @since n.e.x.t
 *
 * @return string[] Options.
 */
function multilingual_get_translatable_settings() {
	return array_keys( multilingual_translatable_settings_registry() );
}

/**
 * Whether a setting has a value per language.
 *
 * @since n.e.x.t
 *
 * @param string $option Option.
 * @return bool
 */
function multilingual_is_translatable_setting( $option ) {
	return isset( multilingual_translatable_settings_registry()[ $option ] );
}

/**
 * Returns the value of a setting in a language other than the default.
 *
 * @since n.e.x.t
 *
 * @param string $option Option.
 * @param string $locale Locale.
 * @return mixed|null Null without a translation.
 */
function multilingual_get_setting_translation( $option, $locale ) {
	return get_option( multilingual_get_meta_key( $option, $locale ), null );
}

/**
 * Saves the value of a setting in a language other than the default.
 *
 * It is sanitized like the setting.
 *
 * @since n.e.x.t
 *
 * @param string $option Option.
 * @param string $locale Locale.
 * @param mixed  $value  Value, unslashed. Null, or an empty string, deletes the translation.
 * @return true|WP_Error
 */
function multilingual_update_setting_translation( $option, $locale, $value ) {
	if ( ! multilingual_is_translatable_setting( $option ) ) {
		return new WP_Error( 'multilingual_invalid_setting', __( 'The setting cannot be translated.', 'multilingual' ), array( 'status' => 400 ) );
	}

	if ( ! multilingual_is_site_language( $locale ) || multilingual_get_default_language() === $locale ) {
		return new WP_Error( 'multilingual_invalid_language', __( 'The language is not one the setting can be translated into.', 'multilingual' ), array( 'status' => 400 ) );
	}

	$key   = multilingual_get_meta_key( $option, $locale );
	$value = null === $value || '' === $value ? '' : sanitize_option( $option, $value );

	if ( '' === $value ) {
		delete_option( $key );
	} else {
		update_option( $key, $value );
	}

	return true;
}

/**
 * Returns the value of a setting in the language being viewed.
 *
 * @since n.e.x.t
 *
 * @param mixed  $pre    Value to return instead of the one of the option.
 * @param string $option Option.
 * @return mixed
 */
function multilingual_filter_setting( $pre, $option ) {
	if ( false !== $pre || ! multilingual_is_translatable_setting( $option ) || ! multilingual_has_language_context() ) {
		return $pre;
	}

	$locale = multilingual_get_current_language();
	$value  = multilingual_get_default_language() === $locale ? null : multilingual_get_setting_translation( $option, $locale );

	return null === $value ? $pre : $value;
}
add_filter( 'pre_option', 'multilingual_filter_setting', 10, 2 );

/**
 * Moves the values when the default language changes, as the options have the one of the default language.
 *
 * A setting without a translation into the new default language keeps its value.
 *
 * @since n.e.x.t
 *
 * @param string $old_locale Previous default language.
 * @param string $locale     New default language.
 */
function multilingual_swap_setting_translations( $old_locale, $locale ) {
	foreach ( multilingual_get_translatable_settings() as $option ) {
		$value       = get_option( $option, null );
		$translation = multilingual_get_setting_translation( $option, $locale );

		if ( null === $value || null === $translation || ! multilingual_is_valid_locale( $old_locale ) ) {
			continue;
		}

		update_option( multilingual_get_meta_key( $option, $old_locale ), $value );
		update_option( $option, $translation );
		delete_option( multilingual_get_meta_key( $option, $locale ) );
	}
}
add_action( 'update_option_multilingual_default_language', 'multilingual_swap_setting_translations', 20, 2 );

/**
 * Prints a text field for each language of a setting, except the default one.
 *
 * They are saved with the settings screen they are in, as long as it posts to `options.php`.
 *
 * @since n.e.x.t
 *
 * @param string $option Option.
 * @param array  $args {
 *     Optional. Arguments.
 *
 *     @type string $type `text` or `textarea`. Default `text`.
 * }
 */
function multilingual_render_setting_translations( $option, $args = array() ) {
	$type   = isset( $args['type'] ) ? $args['type'] : 'text';
	$source = get_option( $option );

	foreach ( array_slice( multilingual_get_languages(), 1 ) as $locale ) {
		$value = multilingual_get_setting_translation( $option, $locale );
		$attrs = sprintf(
			'name="multilingual_settings[%1$s][%2$s]" id="multilingual-setting-%1$s-%2$s" lang="%3$s" placeholder="%4$s"',
			esc_attr( $option ),
			esc_attr( $locale ),
			esc_attr( multilingual_locale_to_tag( $locale ) ),
			esc_attr( is_string( $source ) ? $source : '' )
		);

		echo '<p><label>' . esc_html( multilingual_get_language_name( $locale ) ) . '<br />';

		if ( 'textarea' === $type ) {
			// phpcs:ignore WordPress.Security.EscapeOutput -- Attributes escaped above.
			echo '<textarea class="large-text" rows="3" ' . $attrs . '>' . esc_textarea( is_string( $value ) ? $value : '' ) . '</textarea>';
		} else {
			// phpcs:ignore WordPress.Security.EscapeOutput -- Attributes escaped above.
			echo '<input type="text" class="regular-text" ' . $attrs . ' value="' . esc_attr( is_string( $value ) ? $value : '' ) . '" />';
		}

		echo '</label></p>';
	}
}

/**
 * Saves the fields of multilingual_render_setting_translations() with the ones of the settings screen.
 *
 * @since n.e.x.t
 */
function multilingual_save_setting_translations() {
	if ( ! isset( $_POST['multilingual_settings'], $_POST['option_page'], $_POST['action'] ) || ! is_array( $_POST['multilingual_settings'] ) || 'update' !== $_POST['action'] ) {
		return;
	}

	$group = sanitize_text_field( wp_unslash( $_POST['option_page'] ) );

	check_admin_referer( $group . '-options' );

	/** This filter is documented in wp-admin/options.php */
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Of WordPress.
	if ( ! current_user_can( apply_filters( "option_page_capability_{$group}", 'manage_options' ) ) ) {
		return;
	}

	$registry = multilingual_translatable_settings_registry();

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized like the setting.
	foreach ( wp_unslash( $_POST['multilingual_settings'] ) as $option => $values ) {
		if ( ! isset( $registry[ $option ] ) || $registry[ $option ] !== $group || ! is_array( $values ) ) {
			continue;
		}

		foreach ( $values as $locale => $value ) {
			multilingual_update_setting_translation( $option, (string) $locale, is_string( $value ) ? trim( $value ) : $value );
		}
	}
}
add_action( 'load-options.php', 'multilingual_save_setting_translations' );

/**
 * Adds the translations of the title and the tagline to Settings → General.
 *
 * @since n.e.x.t
 */
function multilingual_add_site_title_fields() {
	if ( count( multilingual_get_languages() ) < 2 ) {
		return;
	}

	$fields = array(
		'blogname'        => __( 'Site Title in other languages', 'multilingual' ),
		'blogdescription' => __( 'Tagline in other languages', 'multilingual' ),
	);

	foreach ( $fields as $option => $label ) {
		add_settings_field(
			"multilingual_$option",
			$label,
			'multilingual_render_site_title_field',
			'general',
			'default',
			array(
				'option' => $option,
				'class'  => "multilingual-$option-row",
			)
		);
	}
}
add_action( 'admin_init', 'multilingual_add_site_title_fields' );

/**
 * Renders the translations of the title or the tagline.
 *
 * @internal
 *
 * @param array $args Arguments of the field.
 */
function multilingual_render_site_title_field( $args ) {
	multilingual_render_setting_translations( $args['option'] );
}

/**
 * Registers the REST API route of the translations of settings.
 *
 * @since n.e.x.t
 */
function multilingual_register_settings_route() {
	$permission = static function () {
		return current_user_can( 'manage_options' );
	};

	register_rest_route(
		'multilingual/v1',
		'/settings',
		array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'multilingual_rest_get_settings',
				'permission_callback' => $permission,
			),
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => 'multilingual_rest_update_settings',
				'permission_callback' => $permission,
				'args'                => array(
					'translations' => array(
						'description'          => __( 'Values keyed by setting and locale. Send null to delete one.', 'multilingual' ),
						'type'                 => 'object',
						'required'             => true,
						'additionalProperties' => array( 'type' => 'object' ),
					),
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'multilingual_register_settings_route' );

/**
 * Returns the translatable settings shown in the REST API, keyed by their names there.
 *
 * @internal
 *
 * @return array<string, string> Options.
 */
function multilingual_get_rest_settings() {
	$settings = array();

	foreach ( get_registered_settings() as $option => $args ) {
		if ( ! empty( $args['show_in_rest'] ) && multilingual_is_translatable_setting( $option ) ) {
			$name              = is_array( $args['show_in_rest'] ) && ! empty( $args['show_in_rest']['name'] ) ? $args['show_in_rest']['name'] : $option;
			$settings[ $name ] = $option;
		}
	}

	return $settings;
}

/**
 * Returns the values of the translatable settings in every language.
 *
 * @since n.e.x.t
 *
 * @return WP_REST_Response
 */
function multilingual_rest_get_settings() {
	$translations = array();

	foreach ( multilingual_get_rest_settings() as $name => $option ) {
		$translations[ $name ] = array( multilingual_get_default_language() => get_option( $option ) );

		foreach ( array_slice( multilingual_get_languages(), 1 ) as $locale ) {
			$translations[ $name ][ $locale ] = multilingual_get_setting_translation( $option, $locale );
		}
	}

	return rest_ensure_response( array( 'translations' => $translations ) );
}

/**
 * Updates the translations of settings.
 *
 * @since n.e.x.t
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function multilingual_rest_update_settings( WP_REST_Request $request ) {
	$settings   = multilingual_get_rest_settings();
	$registered = get_registered_settings();

	foreach ( $request['translations'] as $name => $values ) {
		if ( ! isset( $settings[ $name ] ) ) {
			return new WP_Error( 'multilingual_invalid_setting', __( 'The setting cannot be translated.', 'multilingual' ), array( 'status' => 400 ) );
		}

		$option = $settings[ $name ];
		$args   = $registered[ $option ];
		$schema = array_merge( array( 'type' => $args['type'] ), is_array( $args['show_in_rest'] ) && isset( $args['show_in_rest']['schema'] ) ? $args['show_in_rest']['schema'] : array() );

		// The source can come back as it was read. It is updated in `/wp/v2/settings`.
		foreach ( array_diff_key( (array) $values, array( multilingual_get_default_language() => true ) ) as $locale => $value ) {
			$valid  = null === $value ? true : rest_validate_value_from_schema( $value, $schema, $name );
			$result = is_wp_error( $valid ) ? $valid : multilingual_update_setting_translation( $option, $locale, $value );

			if ( is_wp_error( $result ) ) {
				$result->add_data( array( 'status' => 400 ) );

				return $result;
			}
		}
	}

	return multilingual_rest_get_settings();
}
