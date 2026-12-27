<?php
/**
 * Site languages.
 *
 * The languages of the content are a setting of their own, apart from the
 * language of the site (`WPLANG`), which is the one of the admin and the theme
 * strings. The `multilingual_default_language` option starts as the site language.
 * Additional content languages are stored in the `multilingual_languages` option as a
 * list of WordPress locales.
 *
 * @package Multilingual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether a string looks like a WordPress locale (`es_ES`, `ca`, `de_DE_formal`, `pt_PT_ao90`).
 *
 * @param mixed $locale Value to check.
 * @return bool
 */
function multilingual_is_valid_locale( $locale ) {
	return is_string( $locale ) && 1 === preg_match( '/^[a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?$/', $locale );
}

/**
 * Returns the default content language.
 *
 * New posts are in this language, and its URLs do not name it.
 *
 * @return string Locale.
 */
function multilingual_get_default_language() {
	$locale = get_option( 'multilingual_default_language' );

	if ( ! multilingual_is_valid_locale( $locale ) ) {
		// The option and not get_locale(), which can be the language of the user.
		$locale = get_option( 'WPLANG' );
	}

	if ( ! multilingual_is_valid_locale( $locale ) ) {
		$locale = 'en_US';
	}

	/**
	 * Filters the default content language.
	 *
	 * @param string $locale Locale.
	 */
	return (string) apply_filters( 'multilingual_default_language', $locale );
}

/**
 * Returns the content languages of the site, the default language first.
 *
 * @return string[] Locales.
 */
function multilingual_get_languages() {
	$additional = get_option( 'multilingual_languages', array() );
	$languages  = array_merge( array( multilingual_get_default_language() ), is_array( $additional ) ? $additional : array() );
	$languages  = array_values( array_unique( array_filter( $languages, 'multilingual_is_valid_locale' ) ) );

	/**
	 * Filters the content languages of the site.
	 *
	 * @param string[] $languages Locales, the default language first.
	 */
	return (array) apply_filters( 'multilingual_languages', $languages );
}

/**
 * Whether a locale is one of the site's content languages.
 *
 * @param string $locale Locale.
 * @return bool
 */
function multilingual_is_site_language( $locale ) {
	return in_array( $locale, multilingual_get_languages(), true );
}

/**
 * Converts a WordPress locale to a BCP 47 language tag (`es_ES` → `es-ES`).
 *
 * Same conversion as get_bloginfo( 'language' ).
 *
 * @param string $locale Locale.
 * @return string
 */
function multilingual_locale_to_tag( $locale ) {
	return str_replace( '_', '-', $locale );
}

/**
 * Returns the human-readable name of a locale, in that language when known.
 *
 * @param string $locale Locale.
 * @return string
 */
function multilingual_get_language_name( $locale ) {
	if ( 'en_US' === $locale ) {
		return 'English (United States)';
	}

	static $translations = null;

	if ( null === $translations ) {
		// Cached for a few hours. When it has expired, fetch the list again
		// like Settings → General does.
		$translations = get_site_transient( 'available_translations' );

		if ( ! is_array( $translations ) && is_admin() ) {
			require_once ABSPATH . 'wp-admin/includes/translation-install.php';
			$translations = wp_get_available_translations();
		}

		$translations = is_array( $translations ) ? $translations : array();
	}

	if ( isset( $translations[ $locale ]['native_name'] ) ) {
		return $translations[ $locale ]['native_name'];
	}

	// Offline: the intl extension knows most language names.
	if ( class_exists( 'Locale' ) ) {
		$name = Locale::getDisplayName( $locale, $locale );

		if ( $name && $name !== $locale ) {
			return $name;
		}
	}

	return $locale;
}
