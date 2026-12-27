<?php
/**
 * Language in URLs.
 *
 * With the `directory` strategy (the default), content in an additional
 * language lives under a prefix: `/es/hola-mundo/`, `/es/category/noticias/`,
 * `/es/`. The default language keeps its URLs without a prefix, so activating
 * the plugin changes no existing URL.
 *
 * Routing needs no rewrite rules. When a request starts with a language
 * prefix, home_url() includes that prefix, and WP::parse_request() strips the
 * home path before matching the rewrite rules, so every existing rule works
 * under every prefix. The permalink of a post has the prefix of the language
 * that it is shown in.
 *
 * The `multilingual_url_prefix_default` option gives the default language a prefix
 * too (`/en/hello-world/`). Old URLs without a prefix keep working, and
 * redirect_canonical() sends singular views to the prefixed permalink.
 *
 * The directory needs pretty permalinks: with Plain or `index.php`
 * permalinks the strategy is `none`. The setting is in Settings → Permalinks.
 *
 * With the `domain` strategy each additional language has its own domain
 * (`example.es`), pointed at the same install. The default language keeps the
 * home URL. The admin and drafts stay on the home domain, where the login
 * cookies are.
 *
 * With the `none` strategy the language is the `lang` parameter
 * (`?lang=es-ES`). It works with the other strategies too, for previews and
 * old links, and visitors are redirected to the URL of the strategy.
 *
 * @package Multilingual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the URL strategy.
 *
 * @since n.e.x.t
 *
 * @return string `directory`, `domain` or `none`.
 */
function multilingual_get_url_strategy() {
	$strategy = get_option( 'multilingual_url_strategy', 'directory' );

	/**
	 * Filters the URL strategy.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $strategy `directory`, `domain` or `none`.
	 */
	$strategy = (string) apply_filters( 'multilingual_url_strategy', $strategy );

	if ( ! in_array( $strategy, multilingual_get_url_strategies(), true ) ) {
		$strategy = 'directory';
	}

	// A prefix needs the web server to send every path to WordPress.
	if ( 'directory' === $strategy && ! multilingual_permalinks_support_directory() ) {
		$strategy = 'none';
	}

	if ( 'domain' === $strategy && ! multilingual_get_language_domains() ) {
		$strategy = 'none';
	}

	return $strategy;
}

/**
 * Whether the permalink structure supports a language directory: any
 * structure other than Plain, and not under `index.php`.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function multilingual_permalinks_support_directory() {
	$structure = (string) get_option( 'permalink_structure' );

	return '' !== $structure && 0 !== strpos( $structure, '/index.php' );
}

/**
 * Returns the supported URL strategies.
 *
 * @since n.e.x.t
 *
 * @return string[]
 */
function multilingual_get_url_strategies() {
	return array( 'directory', 'domain', 'none' );
}

/**
 * Whether the default language has a prefix in URLs too.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function multilingual_prefix_default_language() {
	/**
	 * Filters whether the default language has a prefix in URLs.
	 *
	 * @since n.e.x.t
	 *
	 * @param bool $prefix Whether to add a prefix. Default false.
	 */
	return 'directory' === multilingual_get_url_strategy() && (bool) apply_filters( 'multilingual_url_prefix_default', (bool) get_option( 'multilingual_url_prefix_default', false ) );
}

/**
 * Whether URLs in a language have a prefix.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return bool
 */
function multilingual_language_has_prefix( $locale ) {
	return 'directory' === multilingual_get_url_strategy()
		&& multilingual_is_site_language( $locale )
		&& ( multilingual_get_default_language() !== $locale || multilingual_prefix_default_language() );
}

/**
 * Returns the URL slug of a language: the language code (`es` for `es_ES`),
 * or the lowercase language tag (`pt-br`) when two site languages share the
 * code.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return string
 */
function multilingual_get_language_slug( $locale ) {
	$code = strtok( $locale, '_' );
	$same = 0;

	foreach ( multilingual_get_languages() as $language ) {
		if ( strtok( $language, '_' ) === $code ) {
			++$same;
		}
	}

	$slug = $same > 1 ? strtolower( multilingual_locale_to_tag( $locale ) ) : $code;

	/**
	 * Filters the URL slug of a language.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $slug   Slug.
	 * @param string $locale Locale.
	 */
	return (string) apply_filters( 'multilingual_language_slug', $slug, $locale );
}

/**
 * Returns the URL slugs of the languages that have a prefix.
 *
 * @since n.e.x.t
 *
 * @return array<string, string> Locales keyed by slug.
 */
function multilingual_get_language_slugs() {
	$slugs = array();

	foreach ( multilingual_get_languages() as $locale ) {
		if ( multilingual_language_has_prefix( $locale ) ) {
			$slugs[ multilingual_get_language_slug( $locale ) ] = $locale;
		}
	}

	return $slugs;
}

/**
 * Returns the host of the home URL, as stored.
 *
 * @since n.e.x.t
 *
 * @return string Host, with the port when there is one.
 */
function multilingual_get_home_host() {
	$parts = wp_parse_url( get_option( 'home' ) );

	return strtolower( ( isset( $parts['host'] ) ? $parts['host'] : '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) );
}

/**
 * Sanitizes a domain: lowercase host, with an optional port.
 *
 * @since n.e.x.t
 *
 * @param mixed $domain Value, a domain or a URL.
 * @return string Domain, or an empty string when it is not valid.
 */
function multilingual_sanitize_domain( $domain ) {
	$domain = strtolower( trim( (string) $domain ) );

	if ( false !== strpos( $domain, '//' ) ) {
		$parts  = wp_parse_url( $domain );
		$domain = ( isset( $parts['host'] ) ? $parts['host'] : '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}

	$domain = rtrim( $domain, '/' );

	return 1 === preg_match( '/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?(?::\d{1,5})?$/', $domain ) ? $domain : '';
}

/**
 * Returns the domains of the additional languages, for the `domain` strategy.
 *
 * Languages without a domain, and the default language, use the home URL.
 *
 * @since n.e.x.t
 *
 * @return array<string, string> Domains keyed by locale.
 */
function multilingual_get_language_domains() {
	$option  = get_option( 'multilingual_domains', array() );
	$domains = array();
	$home    = multilingual_get_home_host();

	foreach ( array_slice( multilingual_get_languages(), 1 ) as $locale ) {
		$domain = is_array( $option ) && isset( $option[ $locale ] ) ? multilingual_sanitize_domain( $option[ $locale ] ) : '';

		if ( '' !== $domain && $home !== $domain && ! in_array( $domain, $domains, true ) ) {
			$domains[ $locale ] = $domain;
		}
	}

	/**
	 * Filters the domains of the additional languages.
	 *
	 * @since n.e.x.t
	 *
	 * @param array<string, string> $domains Domains keyed by locale.
	 */
	return (array) apply_filters( 'multilingual_language_domains', $domains );
}

/**
 * Returns the path of the home URL, as stored, with a trailing slash.
 *
 * @since n.e.x.t
 *
 * @return string
 */
function multilingual_get_home_path() {
	$path = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );

	return trailingslashit( is_string( $path ) ? $path : '' );
}

/**
 * Splits the language prefix off a path relative to the home path.
 *
 * @since n.e.x.t
 *
 * @param string $path Path, without the home path and without a leading slash.
 * @return array{0: string, 1: string} Locale (empty when the path has no prefix) and the rest of the path.
 */
function multilingual_split_language_prefix( $path ) {
	$slugs = multilingual_get_language_slugs();

	if ( preg_match( '#^([^/?]+)(/.*|\?.*)?$#', $path, $matches ) && isset( $slugs[ $matches[1] ] ) ) {
		return array( $slugs[ $matches[1] ], isset( $matches[2] ) ? ltrim( $matches[2], '/' ) : '' );
	}

	return array( '', $path );
}

/**
 * Returns the language in the URL of the current request.
 *
 * @since n.e.x.t
 *
 * @return string Locale, or an empty string when the URL has no language prefix.
 */
function multilingual_get_url_language() {
	$strategy = multilingual_get_url_strategy();

	if ( 'domain' === $strategy ) {
		if ( ! isset( $_SERVER['HTTP_HOST'] ) ) {
			return '';
		}

		$host   = multilingual_sanitize_domain( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) );
		$locale = array_search( $host, multilingual_get_language_domains(), true );

		return is_string( $locale ) ? $locale : '';
	}

	if ( 'directory' !== $strategy || ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return '';
	}

	$uri  = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
	$home = multilingual_get_home_path();

	if ( 0 !== strpos( trailingslashit( $uri ), $home ) ) {
		return '';
	}

	list( $locale ) = multilingual_split_language_prefix( (string) substr( $uri, strlen( $home ) ) );

	return $locale;
}

/**
 * Converts a URL of the site to the URL of the same path in another language.
 *
 * Removes any language from the URL and adds the one asked for, as a prefix,
 * a domain or a parameter.
 *
 * @since n.e.x.t
 *
 * @param string $url    URL.
 * @param string $locale Locale.
 * @return string
 */
function multilingual_get_url_for_language( $url, $locale ) {
	$strategy = multilingual_get_url_strategy();
	$url      = false === strpos( $url, 'lang=' ) ? $url : remove_query_arg( 'lang', $url );

	if ( 'domain' === $strategy ) {
		return multilingual_get_url_for_language_domain( $url, $locale );
	}

	if ( 'directory' !== $strategy ) {
		return multilingual_get_default_language() === $locale ? $url : add_query_arg( 'lang', multilingual_locale_to_tag( $locale ), $url );
	}

	$home = untrailingslashit( set_url_scheme( get_option( 'home' ), wp_parse_url( $url, PHP_URL_SCHEME ) ) );

	if ( 0 !== strpos( $url, $home ) ) {
		return $url;
	}

	$rest = (string) substr( $url, strlen( $home ) );

	if ( '' !== $rest && '/' !== $rest[0] && '?' !== $rest[0] && '#' !== $rest[0] ) {
		// Another site whose URL starts with this one: `example.com/blog2`.
		return $url;
	}

	list( , $path ) = multilingual_split_language_prefix( ltrim( $rest, '/' ) );

	$prefix = multilingual_language_has_prefix( $locale ) ? '/' . multilingual_get_language_slug( $locale ) : '';

	if ( '' === $path ) {
		// The home page of a language ends with a slash, like the site home.
		return $home . ( $prefix ? $prefix . '/' : ( '' === $rest ? '' : '/' ) );
	}

	$separator = '?' === $path[0] || '#' === $path[0] ? ( $prefix ? $prefix . '/' : '/' ) : $prefix . '/';

	return $home . $separator . $path;
}

/**
 * Moves a URL of the site to the domain of a language.
 *
 * @since n.e.x.t
 *
 * @param string $url    URL.
 * @param string $locale Locale.
 * @return string
 */
function multilingual_get_url_for_language_domain( $url, $locale ) {
	$parts = wp_parse_url( $url );

	if ( empty( $parts['host'] ) ) {
		return $url;
	}

	$domains = multilingual_get_language_domains();
	$home    = multilingual_get_home_host();
	$current = strtolower( $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) );

	if ( $current !== $home && ! in_array( $current, $domains, true ) ) {
		return $url;
	}

	$target = isset( $domains[ $locale ] ) ? $domains[ $locale ] : $home;

	if ( $target === $current ) {
		return $url;
	}

	$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '//';
	$start  = strpos( $url, $current, strlen( $scheme ) - 2 );

	return false === $start ? $url : substr_replace( $url, $target, $start, strlen( $current ) );
}

/**
 * Returns the URL of the current request.
 *
 * @since n.e.x.t
 *
 * @return string
 */
function multilingual_get_current_url() {
	$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : multilingual_get_home_host();
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';

	return set_url_scheme( 'http://' . $host . $uri );
}

/**
 * Adds the language to home_url(): the one of the URL, or the one set with multilingual_switch_language().
 *
 * WP::parse_request() strips the home path from the request, so this is what
 * routes `/es/…` to the same rewrite rules as `/…`. The `lang` parameter is
 * not added, because many callers append a path to home_url().
 *
 * @since n.e.x.t
 *
 * @param string $url  Home URL.
 * @param string $path Path relative to the home URL.
 * @return string
 */
function multilingual_filter_home_url( $url, $path ) {
	$strategy = multilingual_get_url_strategy();

	if ( 'none' === $strategy || ! multilingual_has_language_context() ) {
		return $url;
	}

	$stack  = multilingual_language_stack();
	$locale = $stack ? end( $stack ) : multilingual_get_url_language();

	if ( '' === $locale && multilingual_prefix_default_language() ) {
		$locale = multilingual_get_default_language();
	}

	if ( '' === $locale ) {
		return $url;
	}

	// With a directory, REST URLs keep no prefix. With a domain they stay on
	// the domain of the page, which avoids cross-origin requests.
	if ( 'directory' === $strategy && 0 === strpos( ltrim( (string) $path, '/' ), rest_get_url_prefix() ) ) {
		return $url;
	}

	return multilingual_get_url_for_language( $url, $locale );
}
add_filter( 'home_url', 'multilingual_filter_home_url', 10, 2 );

/**
 * Adds the current language to the links of archives.
 *
 * @since n.e.x.t
 *
 * @param string $url URL.
 * @return string
 */
function multilingual_filter_archive_link( $url ) {
	return multilingual_has_language_context() ? multilingual_get_url_for_language( $url, multilingual_get_current_language() ) : $url;
}
add_filter( 'term_link', 'multilingual_filter_archive_link' );
add_filter( 'author_link', 'multilingual_filter_archive_link' );
add_filter( 'post_type_archive_link', 'multilingual_filter_archive_link' );
add_filter( 'year_link', 'multilingual_filter_archive_link' );
add_filter( 'month_link', 'multilingual_filter_archive_link' );
add_filter( 'day_link', 'multilingual_filter_archive_link' );

/**
 * Loads the interface translations of the language in the URL on the front end.
 *
 * Runs before WordPress loads its translations, so core, theme and plugin
 * strings match the content.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return string
 */
function multilingual_filter_locale( $locale ) {
	if ( ! multilingual_has_language_context() || wp_doing_ajax() ) {
		return $locale;
	}

	$requested = multilingual_get_requested_language();

	// Documented in multilingual_switch_to_page_locale().
	return '' !== $requested && apply_filters( 'multilingual_switch_locale', true, $requested ) ? $requested : $locale;
}
add_filter( 'locale', 'multilingual_filter_locale' );

/**
 * Returns where to redirect a page requested in a language that it does not have.
 *
 * `/es/hello/`, for a post without a translation into Spanish, goes to
 * `/hello/`. `/hola/` goes to `/es/hola/`. `/hello/?lang=es-ES` goes to the
 * URL of the strategy.
 *
 * @since n.e.x.t
 *
 * @return string|null URL, or null when there is nothing to redirect.
 */
function multilingual_get_language_redirect_url() {
	if ( ! multilingual_has_language_context() || is_preview() || is_robots() || is_favicon() || get_query_var( 'sitemap' ) ) {
		return null;
	}

	if ( is_404() ) {
		return multilingual_get_not_found_redirect_url();
	}

	if ( 'none' === multilingual_get_url_strategy() ) {
		return null;
	}

	$locale = multilingual_get_current_language();
	$post   = multilingual_get_queried_translatable_post();
	$term   = multilingual_get_queried_translatable_term();

	// The front page exists in every language, translated or not.
	if ( $post && ! is_front_page() ) {
		// Drafts are shown where the user is logged in.
		if ( ! in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
			return null;
		}

		$locale = multilingual_get_displayed_post_language( $post );
	}

	$current = multilingual_get_current_url();
	$url     = multilingual_get_url_for_language( $current, $locale );

	// The source slug under another language: `/es/hello/` goes to `/es/hola/`.
	if ( $post && ! is_front_page() ) {
		$permalink = get_permalink( $post );
		$source    = multilingual_get_url_for_language( multilingual_get_post_permalink( $post, multilingual_get_post_language( $post ) ), $locale );

	} elseif ( $term ) {
		$permalink = multilingual_get_term_permalink( $term, $locale );
		$source    = multilingual_get_url_for_language( multilingual_get_term_permalink( $term, multilingual_get_term_language( $term ) ), $locale );
	}

	if ( isset( $permalink, $source ) && $source !== $permalink && 0 === strpos( $url, $source ) ) {
		$url = $permalink . substr( $url, strlen( $source ) );
	}

	return $url === $current ? null : $url;
}

/**
 * Finds the post of a request that was not found, by its slug in the other languages.
 *
 * @since n.e.x.t
 *
 * @return string|null URL, or null when no other language has it.
 */
function multilingual_get_not_found_redirect_url() {
	global $wp;

	$name      = isset( $wp->query_vars['name'] ) ? (string) $wp->query_vars['name'] : '';
	$post_type = isset( $wp->query_vars['post_type'] ) && is_string( $wp->query_vars['post_type'] ) ? $wp->query_vars['post_type'] : 'post';
	$searches  = array();

	if ( '' !== $name && multilingual_is_translatable_post_type( $post_type ) ) {
		$searches[ $post_type ] = $name;
	}

	if ( 'post' === $post_type && multilingual_is_translatable_post_type( 'page' ) ) {
		$searches['page'] = (string) $wp->request;
	}

	foreach ( array_diff( multilingual_get_languages(), array( multilingual_get_current_language() ) ) as $locale ) {
		foreach ( array_filter( $searches ) as $type => $path ) {
			$post = multilingual_get_post_by_path( $path, $locale, $type );

			if ( $post && 'publish' === $post->post_status ) {
				return multilingual_get_post_permalink( $post, $locale );
			}
		}
	}

	return multilingual_get_not_found_term_url();
}

/**
 * Redirects to the URL of the page in its language.
 *
 * It is a temporary redirect, because the translation can be added later.
 *
 * @since n.e.x.t
 */
function multilingual_redirect_to_language_url() {
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || ! in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) ) {
		return;
	}

	$url = multilingual_get_language_redirect_url();

	if ( $url && wp_safe_redirect( $url, 302, 'Multilingual' ) ) {
		exit;
	}
}
add_action( 'template_redirect', 'multilingual_redirect_to_language_url', 9 );

/**
 * Allows safe redirects to the language domains.
 *
 * @since n.e.x.t
 *
 * @param string[] $hosts Allowed hosts.
 * @return string[]
 */
function multilingual_allowed_redirect_hosts( $hosts ) {
	if ( 'domain' !== multilingual_get_url_strategy() ) {
		return $hosts;
	}

	// On a language domain, home_url() is that domain, so the site address
	// has to be added too.
	foreach ( array_merge( array( multilingual_get_home_host() ), multilingual_get_language_domains() ) as $domain ) {
		$hosts[] = (string) strtok( $domain, ':' );
	}

	return array_values( array_unique( $hosts ) );
}
add_filter( 'allowed_redirect_hosts', 'multilingual_allowed_redirect_hosts' );
