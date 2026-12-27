<?php
/**
 * Languages in the admin lists of posts.
 *
 * - A view per language, "All languages | English (12) | Español (4)", after
 *   the views of the status. With many languages, a dropdown.
 * - A filter with the posts that are not translated into a language.
 * - A column with the languages of each post, that open them in the editor.
 * - Bulk actions that change the original language, also of a whole section.
 *
 * @package Multilingual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the hooks of every translatable post type.
 *
 * @since n.e.x.t
 */
function multilingual_admin_lists_init() {
	if ( count( multilingual_get_languages() ) < 2 ) {
		return;
	}

	foreach ( multilingual_get_translatable_post_types() as $post_type ) {
		add_filter( "views_edit-{$post_type}", 'multilingual_add_language_views' );
		add_filter( "manage_{$post_type}_posts_columns", 'multilingual_add_languages_column' );
		add_action( "manage_{$post_type}_posts_custom_column", 'multilingual_render_languages_column', 10, 2 );
		add_filter( "bulk_actions-edit-{$post_type}", 'multilingual_add_bulk_actions' );
		add_filter( "handle_bulk_actions-edit-{$post_type}", 'multilingual_handle_bulk_actions', 10, 3 );
	}
}
add_action( 'admin_init', 'multilingual_admin_lists_init' );

/**
 * Whether the current screen is the list of a translatable post type.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function multilingual_is_post_list_screen() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	return $screen && 'edit' === $screen->base && multilingual_is_translatable_post_type( $screen->post_type );
}

/**
 * Returns a language of the filters of the list.
 *
 * @since n.e.x.t
 *
 * @param string $name Name of the filter: `lang` or `multilingual_missing`.
 * @return string Locale, or an empty string without a filter.
 */
function multilingual_get_list_filter( $name = 'lang' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	return isset( $_GET[ $name ] ) ? multilingual_get_language_from_tag( sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) ) : '';
}

/**
 * Applies the filters to the query of the list.
 *
 * @since n.e.x.t
 *
 * @param WP_Query $query Query.
 */
function multilingual_filter_post_list( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || ! multilingual_is_post_list_screen() ) {
		return;
	}

	foreach ( array( 'lang', 'multilingual_missing' ) as $name ) {
		if ( multilingual_get_list_filter( $name ) ) {
			$query->set( $name, multilingual_get_list_filter( $name ) );
		}
	}

	if ( multilingual_is_review_list() ) {
		$query->set( 'multilingual_review', true );
	}
}
add_action( 'pre_get_posts', 'multilingual_filter_post_list' );

/**
 * Whether the list has only the posts with translations that nobody has reviewed.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function multilingual_is_review_list() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	return ! empty( $_GET['multilingual_review'] );
}

/**
 * Shows the titles in the language of the list.
 *
 * @since n.e.x.t
 *
 * @param string $title   Title.
 * @param int    $post_id Post ID.
 * @return string
 */
function multilingual_filter_list_title( $title, $post_id = 0 ) {
	$locale = $post_id && multilingual_is_post_list_screen() ? multilingual_get_list_filter() : '';

	if ( ! $locale || ! multilingual_is_translatable_post_type( get_post_type( $post_id ) ) || multilingual_get_post_language( $post_id ) === $locale ) {
		return $title;
	}

	$translation = multilingual_get_post_translation( $post_id, $locale );

	return $translation && '' !== $translation['title'] ? $translation['title'] : $title;
}

/**
 * Adds the filter of the titles only in the list.
 *
 * @since n.e.x.t
 */
function multilingual_load_post_list() {
	add_filter( 'the_title', 'multilingual_filter_list_title', 5, 2 );
}
add_action( 'load-edit.php', 'multilingual_load_post_list' );

/**
 * Whether the list has a dropdown instead of a view per language.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function multilingual_use_language_dropdown() {
	/**
	 * Filters the number of languages up to which the lists have a view per language.
	 *
	 * With more languages, they have a dropdown.
	 *
	 * @since n.e.x.t
	 *
	 * @param int $limit Number of languages. Default 5.
	 */
	return count( multilingual_get_languages() ) > (int) apply_filters( 'multilingual_admin_language_views_limit', 5 );
}

/**
 * Returns the number of posts of the list in each language.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type.
 * @param string $status    Status of the list, or an empty string for all.
 * @return array<string, int> Counts keyed by locale.
 */
function multilingual_get_language_counts( $post_type, $status = '' ) {
	$statuses = $status && 'all' !== $status ? array( $status ) : get_post_stati( array( 'show_in_admin_all_list' => true ) );
	$stored   = multilingual_count_posts( $post_type );
	$counts   = array();

	foreach ( multilingual_get_languages() as $locale ) {
		$counts[ $locale ] = isset( $stored[ $locale ] ) ? array_sum( array_intersect_key( $stored[ $locale ], array_flip( $statuses ) ) ) : 0;
	}

	return $counts;
}

/**
 * Returns the status selected in the list.
 *
 * @since n.e.x.t
 *
 * @return string
 */
function multilingual_get_list_status() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	return isset( $_GET['post_status'] ) && is_string( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
}

/**
 * Adds the views of the languages. The views of the status keep the language.
 *
 * @since n.e.x.t
 *
 * @param string[] $views Links keyed by view.
 * @return string[]
 */
function multilingual_add_language_views( $views ) {
	$current   = multilingual_get_list_filter();
	$post_type = get_current_screen()->post_type;
	$status    = multilingual_get_list_status();

	if ( $current ) {
		foreach ( $views as $key => $view ) {
			$processor = new WP_HTML_Tag_Processor( $view );

			if ( $processor->next_tag( 'a' ) && is_string( $processor->get_attribute( 'href' ) ) ) {
				$processor->set_attribute( 'href', add_query_arg( 'lang', multilingual_locale_to_tag( $current ), $processor->get_attribute( 'href' ) ) );
				$views[ $key ] = $processor->get_updated_html();
			}
		}
	}

	$views += multilingual_get_review_view( $post_type );

	if ( multilingual_use_language_dropdown() ) {
		return $views;
	}

	$url   = add_query_arg(
		array_filter(
			array(
				'post_type'   => $post_type,
				'post_status' => $status,
			)
		),
		admin_url( 'edit.php' )
	);
	$items = array( '' => esc_html__( 'All languages', 'multilingual' ) );

	foreach ( multilingual_get_language_counts( $post_type, $status ) as $locale => $count ) {
		$items[ $locale ] = sprintf( '%s <span class="count">(%s)</span>', esc_html( multilingual_get_short_language_name( $locale ) ), number_format_i18n( $count ) );
	}

	foreach ( $items as $locale => $label ) {
		$tag = multilingual_locale_to_tag( $locale );

		$views[ 'multilingual-' . ( $locale ? strtolower( $tag ) : 'all' ) ] = sprintf(
			'<a href="%s"%s>%s</a>',
			esc_url( $locale ? add_query_arg( 'lang', $tag, $url ) : $url ),
			$locale === $current ? ' class="current" aria-current="page"' : '',
			$label
		);
	}

	return $views;
}

/**
 * Returns the view of the translations that nobody has reviewed, if there are any.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type.
 * @return string[]
 */
function multilingual_get_review_view( $post_type ) {
	$query = new WP_Query(
		array(
			'post_type'              => $post_type,
			'post_status'            => array_values( get_post_stati( array( 'show_in_admin_all_list' => true ) ) ),
			'lang'                   => multilingual_get_list_filter(),
			'multilingual_review'    => true,
			'fields'                 => 'ids',
			'posts_per_page'         => 1,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);

	if ( ! $query->found_posts && ! multilingual_is_review_list() ) {
		return array();
	}

	$current = multilingual_get_list_filter();
	$args    = array(
		'post_type'           => $post_type,
		'lang'                => $current ? multilingual_locale_to_tag( $current ) : false,
		'multilingual_review' => 1,
	);

	return array(
		'multilingual-review' => sprintf(
			'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
			esc_url( add_query_arg( $args, admin_url( 'edit.php' ) ) ),
			multilingual_is_review_list() ? ' class="current" aria-current="page"' : '',
			esc_html__( 'Not reviewed', 'multilingual' ),
			number_format_i18n( $query->found_posts )
		),
	);
}

/**
 * Adds the dropdowns to the filters of the list.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type.
 * @param string $which     Position: `top` or `bottom`.
 */
function multilingual_render_list_filters( $post_type, $which = 'top' ) {
	if ( 'top' !== $which || ! multilingual_is_translatable_post_type( $post_type ) || count( multilingual_get_languages() ) < 2 ) {
		return;
	}

	$current = multilingual_get_list_filter();

	if ( multilingual_use_language_dropdown() ) {
		$options = array();

		foreach ( multilingual_get_language_counts( $post_type, multilingual_get_list_status() ) as $locale => $count ) {
			$options[ $locale ] = sprintf( '%s (%s)', multilingual_get_short_language_name( $locale ), number_format_i18n( $count ) );
		}

		multilingual_render_list_filter( 'lang', __( 'Filter by language', 'multilingual' ), __( 'All languages', 'multilingual' ), $options );
	} elseif ( $current ) {
		// The other filters keep the language of the view.
		printf( '<input type="hidden" name="lang" value="%s" />', esc_attr( multilingual_locale_to_tag( $current ) ) );
	}

	$options = array();

	foreach ( multilingual_get_languages() as $locale ) {
		/* translators: %s: Language name. */
		$options[ $locale ] = sprintf( __( 'Not in %s', 'multilingual' ), multilingual_get_short_language_name( $locale ) );
	}

	multilingual_render_list_filter( 'multilingual_missing', __( 'Filter by missing translation', 'multilingual' ), __( 'All translations', 'multilingual' ), $options );
}
add_action( 'restrict_manage_posts', 'multilingual_render_list_filters', 10, 2 );

/**
 * Renders a dropdown of the filters of the list.
 *
 * @since n.e.x.t
 *
 * @param string   $name    Name of the filter.
 * @param string   $label   Label for screen readers.
 * @param string   $all     Text of the option without a filter.
 * @param string[] $options Texts keyed by locale.
 */
function multilingual_render_list_filter( $name, $label, $all, $options ) {
	$current = multilingual_get_list_filter( $name );
	$id      = 'filter-by-' . str_replace( '_', '-', $name );

	printf( '<label for="%1$s" class="screen-reader-text">%2$s</label><select name="%3$s" id="%1$s"><option value="">%4$s</option>', esc_attr( $id ), esc_html( $label ), esc_attr( $name ), esc_html( $all ) );

	foreach ( $options as $locale => $text ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( multilingual_locale_to_tag( $locale ) ), selected( $locale, $current, false ), esc_html( $text ) );
	}

	echo '</select>';
}

/**
 * Adds the Languages column, before the comments and the date.
 *
 * @since n.e.x.t
 *
 * @param string[] $columns Titles keyed by column.
 * @return string[]
 */
function multilingual_add_languages_column( $columns ) {
	$position = count( $columns );

	foreach ( array( 'comments', 'date' ) as $column ) {
		$found    = array_search( $column, array_keys( $columns ), true );
		$position = false === $found ? $position : min( $position, $found );
	}

	return array_slice( $columns, 0, $position, true ) + array( 'multilingual_languages' => __( 'Languages', 'multilingual' ) ) + $columns;
}

/**
 * Renders the languages of a post. Each one opens the editor in that language.
 *
 * @since n.e.x.t
 *
 * @param string $column  Column name.
 * @param int    $post_id Post ID.
 */
function multilingual_render_languages_column( $column, $post_id ) {
	if ( 'multilingual_languages' !== $column ) {
		return;
	}

	$source       = multilingual_get_post_language( $post_id );
	$translations = multilingual_get_post_translations( $post_id );
	$edit_link    = 'trash' === get_post_status( $post_id ) ? null : get_edit_post_link( $post_id, 'raw' );
	$items        = array();

	foreach ( array_unique( array_merge( multilingual_get_languages(), array( $source ) ) ) as $locale ) {
		$name = multilingual_get_short_language_name( $locale );

		if ( $locale === $source ) {
			$state = 'source';
			/* translators: %s: Language name. */
			$title = sprintf( __( '%s: original', 'multilingual' ), $name );
		} elseif ( ! isset( $translations[ $locale ] ) ) {
			$state = 'missing';
			/* translators: %s: Language name. */
			$title = sprintf( __( '%s: not translated', 'multilingual' ), $name );
		} elseif ( multilingual_is_translation_draft( $post_id, $locale ) ) {
			$state = 'draft';
			/* translators: %s: Language name. */
			$title = multilingual_is_translation_reviewed( $post_id, $locale ) ? sprintf( __( '%s: draft', 'multilingual' ), $name ) : sprintf( __( '%s: draft, not reviewed', 'multilingual' ), $name );
		} elseif ( ! multilingual_is_translation_reviewed( $post_id, $locale ) ) {
			$state = 'unreviewed';
			/* translators: %s: Language name. */
			$title = sprintf( __( '%s: not reviewed', 'multilingual' ), $name );
		} else {
			$state = 'translated';
			/* translators: %s: Language name. */
			$title = sprintf( __( '%s: translated', 'multilingual' ), $name );
		}

		$items[] = sprintf(
			$edit_link ? '<a class="multilingual-language is-%1$s" title="%2$s" aria-label="%2$s" href="%4$s">%3$s</a>' : '<span class="multilingual-language is-%1$s" title="%2$s"><span aria-hidden="true">%3$s</span><span class="screen-reader-text">%2$s</span></span>',
			$state,
			esc_attr( $title ),
			esc_html( multilingual_get_language_code( $locale ) ),
			esc_url( $edit_link ? add_query_arg( 'lang', multilingual_locale_to_tag( $locale ), $edit_link ) : '' )
		);
	}

	echo implode( ' ', $items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
}

/**
 * Returns the short code of a site language: `ES`, or `ES-MX` when other one has the same.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return string
 */
function multilingual_get_language_code( $locale ) {
	$code = strtok( $locale, '_' );

	foreach ( multilingual_get_languages() as $other ) {
		if ( $other !== $locale && strtok( $other, '_' ) === $code ) {
			$code = multilingual_locale_to_tag( $locale );
			break;
		}
	}

	return strtoupper( $code );
}

/**
 * Adds the bulk actions that change the original language.
 *
 * @since n.e.x.t
 *
 * @param array $actions Bulk actions.
 * @return array
 */
function multilingual_add_bulk_actions( $actions ) {
	if ( 'trash' === multilingual_get_list_status() ) {
		return $actions;
	}

	$post  = array();
	$group = array();

	foreach ( multilingual_get_languages() as $locale ) {
		$post[ 'multilingual_source:' . $locale ]   = multilingual_get_short_language_name( $locale );
		$group[ 'multilingual_section:' . $locale ] = multilingual_get_short_language_name( $locale );
	}

	$actions[ __( 'Set original language', 'multilingual' ) ] = $post;

	if ( is_post_type_hierarchical( get_current_screen()->post_type ) ) {
		$actions[ __( 'Set original language, with child pages', 'multilingual' ) ] = $group;
	}

	return $actions;
}

/**
 * Changes the original language of the selected posts.
 *
 * @since n.e.x.t
 *
 * @param string $url      URL to go back to.
 * @param string $action   Bulk action.
 * @param int[]  $post_ids Post IDs.
 * @return string
 */
function multilingual_handle_bulk_actions( $url, $action, $post_ids ) {
	if ( ! preg_match( '/^multilingual_(source|section):(.+)$/', $action, $matches ) || ! multilingual_is_site_language( $matches[2] ) ) {
		return $url;
	}

	$post_ids = array_map( 'intval', (array) $post_ids );

	if ( 'section' === $matches[1] ) {
		$post_ids = multilingual_get_section_posts( $post_ids );
	}

	$changed = 0;
	$skipped = 0;

	foreach ( $post_ids as $post_id ) {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			++$skipped;
		} elseif ( multilingual_get_post_language( $post_id ) !== $matches[2] ) {
			$result = multilingual_set_post_language( $post_id, $matches[2] );

			if ( is_wp_error( $result ) ) {
				++$skipped;
			} else {
				++$changed;
			}
		}
	}

	return add_query_arg(
		array(
			'multilingual_changed' => $changed,
			'multilingual_skipped' => $skipped,
		),
		$url
	);
}

/**
 * Shows the result of the bulk actions.
 *
 * @since n.e.x.t
 */
function multilingual_render_bulk_notice() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only shows a message.
	if ( ! multilingual_is_post_list_screen() || ! isset( $_GET['multilingual_changed'], $_GET['multilingual_skipped'] ) ) {
		return;
	}

	$changed = absint( $_GET['multilingual_changed'] );
	$skipped = absint( $_GET['multilingual_skipped'] );
	// phpcs:enable

	/* translators: %s: Number of posts. */
	$message = sprintf( _n( 'Original language changed in %s item.', 'Original language changed in %s items.', $changed, 'multilingual' ), number_format_i18n( $changed ) );

	if ( $skipped ) {
		/* translators: %s: Number of posts. */
		$message .= ' ' . sprintf( _n( '%s item was not changed, because it already has a translation in that language or you cannot edit it.', '%s items were not changed, because they already have a translation in that language or you cannot edit them.', $skipped, 'multilingual' ), number_format_i18n( $skipped ) );
	}

	wp_admin_notice(
		esc_html( $message ),
		array(
			'type'        => $skipped ? 'warning' : 'success',
			'dismissible' => true,
		)
	);
}
add_action( 'admin_notices', 'multilingual_render_bulk_notice' );

/**
 * Removes the result of the bulk actions from the URL.
 *
 * @since n.e.x.t
 *
 * @param string[] $args Query parameters.
 * @return string[]
 */
function multilingual_add_removable_query_args( $args ) {
	return array_merge( $args, array( 'multilingual_changed', 'multilingual_skipped' ) );
}
add_filter( 'removable_query_args', 'multilingual_add_removable_query_args' );

/**
 * Adds the styles of the column and the views.
 *
 * @since n.e.x.t
 */
function multilingual_add_list_styles() {
	if ( multilingual_is_post_list_screen() ) {
		wp_add_inline_style(
			'list-tables',
			'.subsubsub .multilingual-all{margin-left:.5em;padding-left:.75em;border-left:1px solid #c3c4c7}'
			. '.fixed .column-multilingual_languages{width:10%}'
			. '.multilingual-language{display:inline-block;margin-right:4px}'
			. '.multilingual-language.is-source{font-weight:600}'
			. '.multilingual-language.is-draft{font-style:italic;text-decoration:underline dotted}'
			. '.multilingual-language.is-unreviewed{text-decoration:underline dotted}'
			. '.multilingual-language.is-missing:not(:hover,:focus){color:#757575}'
		);
	}
}
add_action( 'admin_enqueue_scripts', 'multilingual_add_list_styles' );
