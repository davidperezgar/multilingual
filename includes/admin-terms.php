<?php
/**
 * Admin screens of the terms: the translations in the Edit form, and a
 * Languages column in the list.
 *
 * @package Multilingual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the hooks of every translatable taxonomy.
 *
 * @since n.e.x.t
 */
function multilingual_admin_terms_init() {
	if ( count( multilingual_get_languages() ) < 2 ) {
		return;
	}

	foreach ( multilingual_get_translatable_taxonomies() as $taxonomy ) {
		add_action( "{$taxonomy}_edit_form_fields", 'multilingual_render_term_fields' );
		add_filter( "manage_edit-{$taxonomy}_columns", 'multilingual_add_term_languages_column' );
		add_filter( "manage_{$taxonomy}_custom_column", 'multilingual_render_term_languages_column', 10, 3 );
	}
}
add_action( 'admin_init', 'multilingual_admin_terms_init' );

/**
 * Renders the language of a term and its translations in the Edit form.
 *
 * @since n.e.x.t
 *
 * @param WP_Term $term Term.
 */
function multilingual_render_term_fields( $term ) {
	$language     = multilingual_get_term_language( $term );
	$translations = multilingual_get_term_translations( $term );
	$labels       = array(
		'name'        => __( 'Name', 'multilingual' ),
		'slug'        => __( 'Slug', 'multilingual' ),
		'description' => __( 'Description', 'multilingual' ),
	);

	?>
	<tr class="form-field term-multilingual-language-wrap">
		<th scope="row"><label for="multilingual-term-language"><?php esc_html_e( 'Language', 'multilingual' ); ?></label></th>
		<td>
			<select name="multilingual_term_language" id="multilingual-term-language">
				<?php foreach ( multilingual_get_languages() as $locale ) : ?>
					<option value="<?php echo esc_attr( $locale ); ?>" lang="<?php echo esc_attr( multilingual_locale_to_tag( $locale ) ); ?>" <?php selected( $locale, $language ); ?>><?php echo esc_html( multilingual_get_language_name( $locale ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description"><?php esc_html_e( 'The language of the fields above. The term is the same in every language, with these translations.', 'multilingual' ); ?></p>
		</td>
	</tr>
	<?php foreach ( array_diff( multilingual_get_languages(), array( $language ) ) as $locale ) : ?>
		<?php $tag = multilingual_locale_to_tag( $locale ); ?>
		<tr class="form-field term-multilingual-translation-wrap">
			<th scope="row"><?php echo esc_html( multilingual_get_language_name( $locale ) ); ?></th>
			<td>
				<?php foreach ( $labels as $field => $label ) : ?>
					<?php
					$id     = "multilingual-term-$locale-$field";
					$value  = isset( $translations[ $locale ] ) ? $translations[ $locale ][ $field ] : '';
					$value  = 'slug' === $field ? urldecode( $value ) : $value;
					$source = 'slug' === $field ? '' : $term->$field;
					?>
					<p>
						<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><br />
						<?php if ( 'description' === $field ) : ?>
							<textarea name="multilingual_term[<?php echo esc_attr( $locale ); ?>][description]" id="<?php echo esc_attr( $id ); ?>" rows="3" lang="<?php echo esc_attr( $tag ); ?>" placeholder="<?php echo esc_attr( $source ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
						<?php else : ?>
							<input type="text" name="multilingual_term[<?php echo esc_attr( $locale ); ?>][<?php echo esc_attr( $field ); ?>]" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" lang="<?php echo esc_attr( $tag ); ?>" placeholder="<?php echo esc_attr( $source ); ?>" />
						<?php endif; ?>
					</p>
				<?php endforeach; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	<?php
}

/**
 * Saves the language and the translations of a term from the Edit form.
 *
 * @since n.e.x.t
 *
 * @param int    $term_id  Term ID.
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy.
 */
function multilingual_save_term_fields( $term_id, $tt_id, $taxonomy ) {
	if (
		! isset( $_POST['multilingual_term_language'], $_POST['_wpnonce'], $_POST['tag_ID'] )
		|| (int) $_POST['tag_ID'] !== (int) $term_id
		|| ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ), 'update-tag_' . $term_id )
		|| ! multilingual_is_translatable_taxonomy( $taxonomy )
		|| ! current_user_can( 'edit_term', $term_id )
	) {
		return;
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized as the fields of a term.
	$translations = isset( $_POST['multilingual_term'] ) && is_array( $_POST['multilingual_term'] ) ? wp_unslash( $_POST['multilingual_term'] ) : array();
	$language     = sanitize_text_field( wp_unslash( $_POST['multilingual_term_language'] ) );

	foreach ( $translations as $locale => $fields ) {
		if ( multilingual_get_term_language( $term_id ) !== $locale && is_array( $fields ) ) {
			multilingual_update_term_translation( $term_id, (string) $locale, array_filter( $fields, 'is_string' ) );
		}
	}

	multilingual_set_term_language( $term_id, $language );
}
add_action( 'edited_term', 'multilingual_save_term_fields', 10, 3 );

/**
 * Adds the Languages column to the list of terms.
 *
 * @since n.e.x.t
 *
 * @param string[] $columns Columns.
 * @return string[]
 */
function multilingual_add_term_languages_column( $columns ) {
	$columns['multilingual_languages'] = __( 'Languages', 'multilingual' );

	return $columns;
}

/**
 * Renders the Languages column of the list of terms.
 *
 * @since n.e.x.t
 *
 * @param string $content Column content.
 * @param string $column  Column name.
 * @param int    $term_id Term ID.
 * @return string
 */
function multilingual_render_term_languages_column( $content, $column, $term_id ) {
	if ( 'multilingual_languages' !== $column ) {
		return $content;
	}

	$items = array();

	foreach ( array_keys( multilingual_get_term_translations( $term_id ) ) as $locale ) {
		$items[] = sprintf( '<abbr title="%s">%s</abbr>', esc_attr( multilingual_get_language_name( $locale ) ), esc_html( multilingual_locale_to_tag( $locale ) ) );
	}

	return implode( ', ', $items );
}
