<?php
/**
 * Classic editor: a box with the translations of the post.
 *
 * Shown for the posts that are not edited with blocks. The block editor has
 * its own interface.
 *
 * @package Multilingual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the box.
 *
 * @since n.e.x.t
 *
 * @param string  $post_type Post type.
 * @param WP_Post $post      Post.
 */
function multilingual_add_translations_meta_box( $post_type, $post ) {
	if ( ! $post instanceof WP_Post || ! multilingual_is_translatable_post_type( $post_type ) || use_block_editor_for_post( $post ) || count( multilingual_get_languages() ) < 2 ) {
		return;
	}

	add_meta_box( 'multilingual-translations', __( 'Translations', 'multilingual' ), 'multilingual_render_translations_meta_box', $post_type, 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'multilingual_add_translations_meta_box', 10, 2 );

/**
 * Renders the box.
 *
 * @since n.e.x.t
 *
 * @param WP_Post $post Post.
 */
function multilingual_render_translations_meta_box( $post ) {
	$source       = multilingual_get_post_language( $post );
	$translations = multilingual_get_post_translations( $post );
	$provider     = multilingual_get_provider( $post );

	wp_nonce_field( 'multilingual_save_translations_' . $post->ID, 'multilingual_translations_nonce' );
	?>
	<p>
		<label for="multilingual-source"><?php esc_html_e( 'Original language:', 'multilingual' ); ?></label>
		<select name="multilingual_source" id="multilingual-source">
			<?php foreach ( multilingual_get_languages() as $locale ) : ?>
				<option value="<?php echo esc_attr( $locale ); ?>" <?php selected( $locale, $source ); ?> <?php disabled( $locale !== $source && isset( $translations[ $locale ] ) ); ?>><?php echo esc_html( multilingual_get_language_name( $locale ) ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<?php
	foreach ( array_diff( multilingual_get_languages(), array( $source ) ) as $locale ) :
		$translation = isset( $translations[ $locale ] ) ? $translations[ $locale ] : null;
		$is_draft    = multilingual_is_translation_draft( $post, $locale );
		$id          = 'multilingual-' . strtolower( multilingual_locale_to_tag( $locale ) );
		$name        = "multilingual_translations[$locale]";
		$content     = $provider->get_content( $post, $locale );
		$note        = $translation ? __( 'Translated', 'multilingual' ) : __( 'Not translated', 'multilingual' );
		$note        = $translation && $is_draft ? __( 'Draft', 'multilingual' ) : $note;
		?>
		<details lang="<?php echo esc_attr( multilingual_locale_to_tag( $locale ) ); ?>"<?php echo multilingual_get_list_filter() === $locale ? ' open' : ''; ?>>
			<summary style="padding: 8px 0; cursor: pointer;">
				<strong><?php echo esc_html( multilingual_get_language_name( $locale ) ); ?></strong>
				<span class="description"><?php echo esc_html( $note ); ?></span>
			</summary>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>-title"><?php esc_html_e( 'Title', 'multilingual' ); ?></label>
				<input type="text" class="widefat" id="<?php echo esc_attr( $id ); ?>-title" name="<?php echo esc_attr( $name ); ?>[title]" value="<?php echo esc_attr( $translation ? $translation['title'] : '' ); ?>" placeholder="<?php echo esc_attr( $post->post_title ); ?>" />
			</p>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>-slug"><?php esc_html_e( 'Slug', 'multilingual' ); ?></label>
				<input type="text" class="widefat" id="<?php echo esc_attr( $id ); ?>-slug" name="<?php echo esc_attr( $name ); ?>[slug]" value="<?php echo esc_attr( $translation ? urldecode( $translation['slug'] ) : '' ); ?>" />
			</p>
			<?php
			// The content with blocks is translated in the block editor.
			if ( post_type_supports( $post->post_type, 'editor' ) && ! has_blocks( $post->post_content ) ) {
				wp_editor(
					$content === $post->post_content ? '' : $content,
					// Letters and underscores only.
					'multilingual_content_' . strtolower( $locale ),
					array(
						'textarea_name' => $name . '[content]',
						'textarea_rows' => 12,
						'tinymce'       => false,
					)
				);
			}
			?>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>-excerpt"><?php esc_html_e( 'Excerpt', 'multilingual' ); ?></label>
				<textarea class="widefat" rows="2" id="<?php echo esc_attr( $id ); ?>-excerpt" name="<?php echo esc_attr( $name ); ?>[excerpt]"><?php echo esc_textarea( $translation ? $translation['excerpt'] : '' ); ?></textarea>
			</p>
			<p>
				<label>
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>[status]" value="publish" />
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[status]" value="draft" <?php checked( $is_draft ); ?> />
					<?php esc_html_e( 'Keep as a draft', 'multilingual' ); ?>
				</label>
				<?php if ( $translation && 'auto-draft' !== $post->post_status ) : ?>
					&nbsp; <a href="<?php echo esc_url( multilingual_get_translation_preview_link( $post, $locale ) ); ?>" target="_blank"><?php esc_html_e( 'Preview', 'multilingual' ); ?></a>
				<?php endif; ?>
			</p>
		</details>
	<?php endforeach; ?>
	<p class="description"><?php esc_html_e( 'What is left empty is shown in the original language.', 'multilingual' ); ?></p>
	<?php
}

/**
 * Saves the box.
 *
 * @since n.e.x.t
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function multilingual_save_translations_meta_box( $post_id, $post ) {
	if ( ! isset( $_POST['multilingual_translations_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['multilingual_translations_nonce'] ), 'multilingual_save_translations_' . $post_id ) ) {
		return;
	}

	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! multilingual_is_translatable_post_type( $post->post_type ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// Saving the content of a translation can save the post again.
	remove_action( 'save_post', 'multilingual_save_translations_meta_box' );

	if ( isset( $_POST['multilingual_source'] ) ) {
		$source = sanitize_text_field( wp_unslash( $_POST['multilingual_source'] ) );

		if ( multilingual_get_post_language( $post_id ) !== $source ) {
			multilingual_set_post_language( $post_id, $source );
		}
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each meta key has its sanitize callback.
	$submitted = isset( $_POST['multilingual_translations'] ) && is_array( $_POST['multilingual_translations'] ) ? wp_unslash( $_POST['multilingual_translations'] ) : array();

	foreach ( $submitted as $locale => $data ) {
		if ( ! is_array( $data ) || ! multilingual_is_site_language( $locale ) || multilingual_get_post_language( $post_id ) === $locale ) {
			continue;
		}

		$data     = multilingual_get_translation_data( array_filter( $data, 'is_string' ) );
		$is_empty = '' === trim( implode( '', array_diff_key( $data, array( 'status' => '' ) ) ) );

		if ( ! $is_empty ) {
			multilingual_update_translation( $post_id, $locale, $data );
		} elseif ( multilingual_get_post_translation( $post_id, $locale ) && isset( $data['content'] ) ) {
			multilingual_delete_translation( $post_id, $locale );
		}
	}

	add_action( 'save_post', 'multilingual_save_translations_meta_box', 10, 2 );
}
add_action( 'save_post', 'multilingual_save_translations_meta_box', 10, 2 );
