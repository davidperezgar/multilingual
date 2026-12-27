/**
 * Languages in the block editor: fields of the post.
 *
 * - Language selector in the top bar.
 * - Translate button in each field, visible on hover, that opens a dialog with
 *   the field in every language.
 * - The title in the content and the summary panel, in the language being
 *   edited.
 *
 * Core has no slots next to the title and the summary fields, so these are
 * rendered in the nodes of core. If a node is not there, nothing is shown.
 *
 * Plain script on the wp.* globals, no build step yet.
 */
( function ( wp, multilingual ) {
	if ( ! multilingual ) {
		return;
	}

	const settings = window.multilingualEditorSettings;
	const el = wp.element.createElement;
	const { Fragment, createPortal, useEffect, useMemo, useState } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const { Button, CheckboxControl, Dropdown, Fill, MenuGroup, MenuItemsChoice, Modal, SelectControl, TextControl, TextareaControl } = wp.components;
	const { PlainText } = wp.blockEditor;
	const { cloneBlock } = wp.blocks;
	const { PluginDocumentSettingPanel } = wp.editor;
	const { addQueryArgs } = wp.url;
	const { __, _n, sprintf } = wp.i18n;
	const { ALL, BLOCKS, EDITOR, STORE } = multilingual;

	const translateIcon = multilingual.translateIcon;

	/**
	 * Returns the fields of the current post, with their values in each language.
	 */
	function useFields() {
		const { source } = multilingual.useLanguages();
		const key = useSelect(
			( select ) =>
				JSON.stringify(
					multilingual.getFields( select( EDITOR ).getCurrentPostType() ).map( ( field ) =>
						Object.assign( {}, field, {
							values: Object.fromEntries( multilingual.languages.map( ( { locale } ) => [ locale, multilingual.getFieldValue( select, field, locale, source ) ] ) ),
						} )
					)
				),
			[ source ]
		);

		return useMemo( () => JSON.parse( key ), [ key ] );
	}

	/**
	 * Returns the languages without a translation of a field.
	 */
	const getMissing = ( field, source ) =>
		field.values[ source ] ? multilingual.languages.filter( ( { locale } ) => locale !== source && ! field.values[ locale ] ) : [];

	function useSaveField( field ) {
		const { source } = multilingual.useLanguages();
		const { editPost } = useDispatch( EDITOR );

		return ( values ) => editPost( multilingual.getFieldEdits( field, values, source ) );
	}

	/**
	 * Dialog with a field in every language.
	 */
	function TranslateDialog( { field, onClose } ) {
		const { source } = multilingual.useLanguages();
		const saveField = useSaveField( field );
		const [ values, setValues ] = useState( field.values );
		const sorted = multilingual.languages.filter( ( { locale } ) => locale === source ).concat( multilingual.languages.filter( ( { locale } ) => locale !== source ) );

		return el(
			Modal,
			{ title: field.title, onRequestClose: onClose, size: 'medium', className: 'multilingual-dialog' },
			el(
				'form',
				{
					onSubmit: ( event ) => {
						event.preventDefault();
						saveField( Object.fromEntries( Object.entries( values ).filter( ( [ locale, value ] ) => value !== field.values[ locale ] ) ) );
						onClose();
					},
				},
				sorted.map( ( { locale, name } ) => {
					const note = locale === source ? __( 'Original', 'multilingual' ) : ! values[ locale ] && values[ source ] ? __( 'Not translated', 'multilingual' ) : '';

					return el( TextareaControl, {
						key: locale,
						__nextHasNoMarginBottom: true,
						className: 'multilingual-dialog__field',
						rows: field.isLong ? 3 : 1,
						label: el( Fragment, null, el( 'span', { lang: multilingual.tag( locale ) }, name ), note && el( 'span', { className: 'multilingual-dialog__note' }, note ) ),
						lang: multilingual.tag( locale ),
						placeholder: locale === source ? undefined : values[ source ],
						value: values[ locale ],
						onChange: ( value ) => setValues( Object.assign( {}, values, { [ locale ]: field.isLong ? value : value.replace( /[\r\n]+/g, ' ' ) } ) ),
					} );
				} ),
				el(
					'p',
					{ className: 'multilingual-dialog__help' },
					'post_name' === field.id
						? __( 'If a language is left empty, its slug is made from its title.', 'multilingual' )
						: /* translators: %s: Language name. */
						  sprintf( __( 'If a language is left empty, the site shows the %s text.', 'multilingual' ), multilingual.languageName( source ) )
				),
				el(
					'div',
					{ className: 'multilingual-dialog__actions' },
					el( Button, { __next40pxDefaultSize: true, variant: 'tertiary', onClick: onClose }, __( 'Cancel', 'multilingual' ) ),
					el( Button, { __next40pxDefaultSize: true, variant: 'primary', type: 'submit' }, __( 'Apply', 'multilingual' ) )
				)
			)
		);
	}

	/**
	 * Translate button of a field.
	 */
	function TranslateButton( { field, size, className } ) {
		const { source } = multilingual.useLanguages();
		const [ isOpen, setIsOpen ] = useState( false );
		const missing = getMissing( field, source ).map( ( { name } ) => name );
		const label = missing.length
			? /* translators: 1: Action, such as "Translate title". 2: List of languages. */
			  sprintf( __( '%1$s (missing %2$s)', 'multilingual' ), field.title, missing.join( ', ' ) )
			: field.title;

		return el(
			Fragment,
			null,
			el(
				'button',
				{
					type: 'button',
					className: 'multilingual-translate-button ' + ( className || '' ),
					style: { '--multilingual-icon-size': ( size || 16 ) + 'px' },
					'aria-label': label,
					title: label,
					'aria-haspopup': 'dialog',
					onClick: () => setIsOpen( true ),
				},
				translateIcon
			),
			isOpen && el( TranslateDialog, { field, onClose: () => setIsOpen( false ) } )
		);
	}

	/**
	 * Language selector of the top bar.
	 */
	function LanguageSelector( { fields } ) {
		const { source, edited, isAll, hasFields } = multilingual.useLanguages();
		const isTranslating = useSelect( ( select ) => select( STORE ).isTranslating(), [] );
		const { blocks, drafts, unreviewed, link, isSaved } = useSelect( ( select ) => {
			const meta = select( EDITOR ).getEditedPostAttribute( 'meta' ) || {};

			return {
				blocks: select( BLOCKS ).getBlocks(),
				drafts: multilingual.languages
					.map( ( { locale } ) => locale )
					.filter( ( locale ) => 'draft' === meta[ multilingual.metaKey( locale, 'post_status' ) ] )
					.join(),
				unreviewed: multilingual.languages
					.map( ( { locale } ) => locale )
					.filter( ( locale ) => 'pending' === meta[ multilingual.metaKey( locale, 'post_review' ) ] )
					.join(),
				link: select( EDITOR ).getCurrentPostAttribute( 'link' ),
				isSaved: ! select( EDITOR ).isEditedPostNew(),
			};
		}, [] );
		const { setEditedLanguage } = useDispatch( STORE );
		const { editPost } = useDispatch( EDITOR );

		const missing = useMemo(
			() =>
				Object.fromEntries(
					multilingual.languages
						.filter( ( { locale } ) => locale !== source )
						.map( ( { locale } ) => [
							locale,
							// The slug is made from the title.
							fields.filter( ( { id, values } ) => 'post_name' !== id && values[ source ] && ! values[ locale ] ).length +
								multilingual.countMissing( blocks, locale, source ),
						] )
				),
			[ blocks, fields, source ]
		);
		const hidden = useMemo( () => ( isAll ? 0 : multilingual.countHidden( blocks, edited ) ), [ blocks, edited, isAll ] );
		const isTranslated = ( locale ) => fields.some( ( { values } ) => values[ locale ] );
		const name = isAll ? __( 'All languages', 'multilingual' ) : multilingual.languageName( edited );

		function getNote( locale ) {
			if ( locale === source ) {
				return __( 'Original', 'multilingual' );
			}

			if ( drafts.split( ',' ).includes( locale ) && isTranslated( locale ) ) {
				return __( 'Draft', 'multilingual' );
			}

			return missing[ locale ]
				? /* translators: %d: Number of texts without a translation. */
				  sprintf( _n( '%d missing', '%d missing', missing[ locale ], 'multilingual' ), missing[ locale ] )
				: __( 'Complete', 'multilingual' );
		}

		const choices = [ { value: ALL, label: __( 'All languages', 'multilingual' ) } ].concat(
			multilingual.languages.map( ( item ) => ( {
				value: item.locale,
				label: el(
					'span',
					{ className: 'multilingual-selector__item' },
					el( 'span', { lang: multilingual.tag( item.locale ) }, item.name ),
					el( 'span', { className: 'multilingual-selector__note' }, getNote( item.locale ) )
				),
			} ) )
		);

		return el(
			Fill,
			{ name: 'PinnedItems/core' },
			el( Dropdown, {
				className: 'multilingual-selector',
				contentClassName: 'multilingual-selector__popover',
				popoverProps: { placement: 'bottom-end' },
				renderToggle: ( { isOpen, onToggle } ) =>
					el(
						Button,
						{
							size: 'compact',
							icon: translateIcon,
							isBusy: isTranslating,
							onClick: onToggle,
							'aria-expanded': isOpen,
							'aria-haspopup': 'true',
							/* translators: %s: Language name. */
							'aria-label': sprintf( __( 'Editing language: %s', 'multilingual' ), name ),
						},
						isAll ? __( 'All', 'multilingual' ) : multilingual.languageCode( edited )
					),
				renderContent: ( { onClose } ) =>
					el(
						Fragment,
						null,
						el(
							MenuGroup,
							{ label: __( 'Editing language', 'multilingual' ) },
							el( MenuItemsChoice, {
								choices,
								value: isAll ? ALL : edited,
								onSelect: ( value ) => {
									setEditedLanguage( value === source ? '' : value );
									onClose();
								},
							} )
						),
						hidden > 0 &&
							el(
								'p',
								{ className: 'multilingual-selector__hidden' },
								sprintf(
									/* translators: 1: Number of blocks. 2: Language name. */
									_n( '%1$d block does not appear in %2$s.', '%1$d blocks do not appear in %2$s.', hidden, 'multilingual' ),
									hidden,
									name
								)
							),
						settings.translator &&
							! isAll &&
							missing[ edited ] > 0 &&
							el(
								'div',
								{ className: 'multilingual-selector__settings' },
								el(
									Button,
									{
										size: 'compact',
										variant: 'secondary',
										disabled: isTranslating,
										accessibleWhenDisabled: true,
										onClick: () => translateMissing( fields, edited, source, ! isTranslated( edited ) ),
									},
									isTranslating
										? __( 'Translating…', 'multilingual' )
										: /* translators: %s: Name of a translation service, or "AI". */
										  sprintf( __( 'Translate the rest with %s', 'multilingual' ), settings.translator.name )
								)
							),
						hasFields && el(
							'div',
							{ className: 'multilingual-selector__settings' },
							el( SelectControl, {
								__nextHasNoMarginBottom: true,
								label: __( 'Original language', 'multilingual' ),
								value: source,
								options: multilingual.languages.map( ( item ) => ( {
									value: item.locale,
									label: item.name,
									disabled: item.locale !== source && isTranslated( item.locale ),
								} ) ),
								onChange: ( value ) => {
									setEditedLanguage( '' );
									editPost( { meta: { [ settings.metaKey ]: value } } );
								},
							} ),
							! isAll &&
								edited !== source &&
								el( CheckboxControl, {
									__nextHasNoMarginBottom: true,
									/* translators: %s: Language name. */
									label: sprintf( __( 'Keep %s as a draft', 'multilingual' ), name ),
									help: __( 'Visitors see the original until you publish the translation.', 'multilingual' ),
									checked: drafts.split( ',' ).includes( edited ),
									onChange: ( value ) => editPost( { meta: { [ multilingual.metaKey( edited, 'post_status' ) ]: value ? 'draft' : '' } } ),
								} ),
							! isAll &&
								edited !== source &&
								unreviewed.split( ',' ).includes( edited ) &&
								el(
									Button,
									{
										size: 'compact',
										variant: 'secondary',
										onClick: () => editPost( { meta: { [ multilingual.metaKey( edited, 'post_review' ) ]: '' } } ),
									},
									__( 'Mark as reviewed', 'multilingual' )
								),
							! isAll &&
								edited !== source &&
								isSaved &&
								el(
									Button,
									{
										size: 'compact',
										variant: 'tertiary',
										href: addQueryArgs( link, { lang: multilingual.tag( edited ), preview: 'true' } ),
										target: '_blank',
									},
									/* translators: %s: Language name. */
									sprintf( __( 'Preview in %s', 'multilingual' ), name )
								),
							! isAll &&
								edited !== source &&
								el(
									Button,
									{
										size: 'compact',
										variant: 'tertiary',
										isDestructive: true,
										onClick: () => {
											removeTranslation( fields, edited, source );
											setEditedLanguage( '' );
											onClose();
										},
									},
									/* translators: %s: Language name. */
									sprintf( __( 'Remove %s translation', 'multilingual' ), name )
								)
						)
					),
			} )
		);
	}

	/**
	 * Translates what is not translated into a language, with the translator of the site.
	 *
	 * What is written meanwhile is kept. Nothing is saved until the post is.
	 *
	 * @param {Object[]} fields Fields of the post.
	 * @param {string}   locale Language to translate into.
	 * @param {string}   source Source language of the post.
	 * @param {boolean}  isNew  Whether the post had no translation in that language.
	 */
	async function translateMissing( fields, locale, source, isNew ) {
		const { select, dispatch } = wp.data;
		const { createErrorNotice, createSuccessNotice } = dispatch( 'core/notices' );
		const { batch, origin } = settings.translator;
		const id = select( EDITOR ).getCurrentPostId();
		const hasFields = multilingual.getLanguages( select ).hasFields;
		const pending = fields
			.filter( ( field ) => 'post_name' !== field.id && field.values[ source ] && ! field.values[ locale ] )
			.map( ( field ) => ( { field, text: field.values[ source ] } ) )
			.concat( multilingual.getMissingTexts( select( BLOCKS ).getBlocks(), locale, source ) );
		const chunks = [];
		let error = null;
		let done = 0;

		while ( pending.length ) {
			chunks.push( pending.splice( 0, batch ) );
		}

		function save( item, text ) {
			if ( item.field ) {
				if ( ! multilingual.getFieldValue( select, item.field, locale, source ) ) {
					dispatch( EDITOR ).editPost( multilingual.getFieldEdits( item.field, { [ locale ]: text }, source ) );
				}
				return;
			}

			const attributes = select( BLOCKS ).getBlockAttributes( item.clientId );

			// The original changed, or somebody has translated it.
			if ( attributes && multilingual.toText( attributes[ item.key ] ) === item.text && ! multilingual.getStoredValue( attributes, item.key, locale ) ) {
				dispatch( BLOCKS ).updateBlockAttributes( item.clientId, multilingual.translateAttributes( item.name, attributes, locale, { [ item.key ]: text } ) );
			}
		}

		async function work() {
			while ( chunks.length && ! error ) {
				const chunk = chunks.shift();

				try {
					const texts = await wp.apiFetch( {
						path: `/multilingual/v1/posts/${ id }/translate`,
						method: 'POST',
						data: { locale, texts: chunk.map( ( { text } ) => text ) },
					} );

					multilingual.batch( () => {
						// Marked before the first text, so it is never saved without the mark.
						if ( ! done && hasFields ) {
							dispatch( EDITOR ).editPost( {
								meta: Object.assign(
									{ [ multilingual.metaKey( locale, 'post_origin' ) ]: origin, [ multilingual.metaKey( locale, 'post_review' ) ]: 'pending' },
									isNew ? { [ multilingual.metaKey( locale, 'post_status' ) ]: 'draft' } : {}
								),
							} );
						}

						chunk.forEach( ( item, index ) => save( item, texts[ index ] ) );
					} );
					done += chunk.length;
				} catch ( reason ) {
					error = reason;
				}
			}
		}

		dispatch( STORE ).setIsTranslating( true );
		await Promise.all( [ work(), work(), work() ] );
		dispatch( STORE ).setIsTranslating( false );

		if ( error ) {
			createErrorNotice( error.message || __( 'The translation failed.', 'multilingual' ), { type: 'snackbar' } );
		} else {
			createSuccessNotice(
				/* translators: %d: Number of texts. */
				sprintf( _n( '%d text translated. Review it before you publish it.', '%d texts translated. Review them before you publish them.', done, 'multilingual' ), done ),
				{ type: 'snackbar' }
			);
		}
	}

	/**
	 * Removes a language from the fields and the blocks of the post. It is one step to undo.
	 */
	function removeTranslation( fields, locale, source ) {
		const editor = wp.data.select( BLOCKS );
		const { removeBlock, replaceBlock, updateBlockAttributes } = wp.data.dispatch( BLOCKS );

		multilingual.batch( () => {
			wp.data.dispatch( EDITOR ).editPost( { meta: Object.assign( Object.fromEntries( [ 'post_status', 'post_origin', 'post_review' ].map( ( key ) => [ multilingual.metaKey( locale, key ), '' ] ) ), ...fields.map( ( field ) => multilingual.getFieldEdits( field, { [ locale ]: '' }, source ).meta ) ) } );

			editor.getClientIdsWithDescendants().forEach( ( clientId ) => {
				const block = editor.getBlock( clientId );

				// Its container is not there any more.
				if ( ! block ) {
					return;
				}

				const only = multilingual.getOnlyLanguages( block.attributes );

				if ( 'multilingual/variants' === block.name ) {
					const others = block.innerBlocks.filter( ( variant ) => variant.attributes.locale !== locale );

					if ( others.length === block.innerBlocks.length ) {
						return;
					}

					if ( 1 === others.length ) {
						// Only one language left: the blocks are shared again.
						replaceBlock( clientId, others[ 0 ].innerBlocks.map( ( inner ) => cloneBlock( inner ) ) );
					} else {
						removeBlock( block.innerBlocks.find( ( variant ) => variant.attributes.locale === locale ).clientId, false );
					}
				} else if ( 1 === only.length && locale === only[ 0 ] ) {
					removeBlock( clientId, false );
				} else if ( only.includes( locale ) ) {
					updateBlockAttributes( clientId, multilingual.changeMode( block.name, block.attributes, source, 'only', only.filter( ( item ) => item !== locale ) ) );
				} else if ( Object.values( ( block.attributes.metadata || {} ).bindings || {} ).some( ( binding ) => multilingual.SOURCE === binding.source ) ) {
					updateBlockAttributes( clientId, multilingual.removeValues( block.name, block.attributes, ( item ) => item === locale ) );
				}
			} );
		} );
	}

	/**
	 * Goes from the title to the first block that is on screen.
	 */
	function focusFirstBlock( locale ) {
		const editor = wp.data.select( BLOCKS );
		const { insertDefaultBlock, selectBlock } = wp.data.dispatch( BLOCKS );
		const first = editor.getBlockOrder().find( ( clientId ) => multilingual.isInLanguage( editor.getBlockAttributes( clientId ), locale ) );

		if ( first ) {
			selectBlock( first );
		} else {
			insertDefaultBlock( {}, undefined, 0 );
		}
	}

	/**
	 * Title in the content: the translate button and, in a translation, its own field over the one of core.
	 */
	function CanvasTitle( { field } ) {
		const { source, edited } = multilingual.useLanguages();
		const saveField = useSaveField( field );
		const canvas = multilingual.useContentDocument();
		const wrapper = multilingual.useElement( () => canvas && canvas.querySelector( '.editor-visual-editor__post-title-wrapper' ), canvas );
		const isTranslation = edited !== source;

		useEffect( () => {
			if ( ! wrapper ) {
				return undefined;
			}

			wrapper.classList.add( 'multilingual-title' );
			wrapper.classList.toggle( 'is-multilingual-translation', isTranslation );

			return () => wrapper.classList.remove( 'multilingual-title', 'is-multilingual-translation' );
		}, [ wrapper, isTranslation ] );

		if ( ! wrapper ) {
			return null;
		}

		return createPortal(
			el(
				Fragment,
				null,
				isTranslation &&
					el(
						'h1',
						{ className: 'wp-block wp-block-post-title editor-post-title multilingual-title__translation' },
						el( PlainText, {
							className: 'multilingual-title__input',
							lang: multilingual.tag( edited ),
							'aria-label': sprintf(
								/* translators: %s: Language name. */
								__( 'Title in %s', 'multilingual' ),
								multilingual.languageName( edited )
							),
							placeholder: field.values[ source ] || __( 'Add title', 'multilingual' ),
							value: field.values[ edited ],
							onChange: ( value ) => saveField( { [ edited ]: value.replace( /[\r\n]+/g, ' ' ) } ),
							onFocus: () => wp.data.dispatch( BLOCKS ).clearSelectedBlock(),
							onKeyDown: ( event ) => {
								if ( 'Enter' === event.key && ! event.nativeEvent.isComposing ) {
									event.preventDefault();
									focusFirstBlock( edited );
								}
							},
						} )
					),
				el(
					'div',
					{ className: 'wp-block multilingual-title__tools', contentEditable: false, suppressContentEditableWarning: true },
					el( TranslateButton, { field, size: 18, className: 'is-large' } )
				)
			),
			wrapper
		);
	}

	/**
	 * Finds the row of a field in the summary panel, by its label.
	 */
	function findSummaryRow( label ) {
		const labels = document.querySelectorAll( '.editor-post-summary .dataforms-layouts-panel__field-label, .editor-post-summary .editor-post-panel__row-label' );
		const node = Array.from( labels ).find( ( item ) => item.textContent.trim() === label );

		return node ? node.closest( '.dataforms-layouts-panel__field-trigger, .editor-post-panel__row' ) : null;
	}

	/**
	 * Field in the summary panel: the translate button and, in a translation, the translated value.
	 */
	function SummaryField( { field, find, isTitle } ) {
		const { source, edited } = multilingual.useLanguages();
		const [ isOpen, setIsOpen ] = useState( false );
		const row = multilingual.useElement( find );
		const isTranslation = edited !== source;

		useEffect( () => {
			if ( ! row ) {
				return undefined;
			}

			row.classList.add( 'multilingual-summary-field' );
			row.classList.toggle( 'is-multilingual-translation', isTranslation );

			return () => row.classList.remove( 'multilingual-summary-field', 'is-multilingual-translation' );
		}, [ row, isTranslation ] );

		if ( ! row || ! ( field.values[ source ] || field.values[ edited ] ) ) {
			return null;
		}

		const value = field.values[ edited ];

		return createPortal(
			el(
				Fragment,
				null,
				isTranslation &&
					el(
						'button',
						{
							type: 'button',
							className: 'multilingual-summary-field__value' + ( value ? '' : ' is-missing' ) + ( isTitle ? ' is-title' : '' ),
							lang: value ? multilingual.tag( edited ) : undefined,
							onClick: () => setIsOpen( true ),
						},
						value || field.values[ source ]
					),
				isOpen && el( TranslateDialog, { field, onClose: () => setIsOpen( false ) } ),
				el( TranslateButton, { field, size: isTitle ? 18 : 16 } )
			),
			row
		);
	}

	/**
	 * Post meta registered as translatable.
	 */
	function MetaField( { field } ) {
		const { source, edited } = multilingual.useLanguages();
		const saveField = useSaveField( field );

		return el(
			'div',
			{ className: 'multilingual-meta-field' },
			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: field.label,
				lang: multilingual.tag( edited ),
				placeholder: edited === source ? undefined : field.values[ source ],
				value: field.values[ edited ],
				onChange: ( value ) => saveField( { [ edited ]: value } ),
			} ),
			el( TranslateButton, { field } )
		);
	}

	const findCard = () => document.querySelector( '.editor-post-summary .editor-post-card-panel__header' );
	// The labels of core, in its own text domain.
	/* eslint-disable @wordpress/i18n-text-domain */
	const findExcerpt = () => findSummaryRow( __( 'Excerpt' ) );
	const findSlug = () => findSummaryRow( __( 'Slug' ) );
	/* eslint-enable @wordpress/i18n-text-domain */

	/**
	 * Gives a new page the language of its parent when the parent is chosen.
	 */
	function useParentLanguage() {
		const { source } = multilingual.useLanguages();
		const { editPost } = useDispatch( EDITOR );
		const { createInfoNotice } = useDispatch( 'core/notices' );
		const { parent, language } = useSelect( ( select ) => {
			const editor = select( EDITOR );
			const id = editor.isEditedPostNew() ? editor.getEditedPostAttribute( 'parent' ) : 0;
			const record = id && select( 'core' ).getEntityRecord( 'postType', editor.getCurrentPostType(), id );

			return { parent: id, language: record ? record.language : undefined };
		}, [] );

		useEffect( () => {
			if ( language && language !== source && multilingual.languages.some( ( { locale } ) => locale === language ) ) {
				editPost( { meta: { [ settings.metaKey ]: language } } );
				createInfoNotice(
					/* translators: %s: Language name. */
					sprintf( __( 'The original language is now %s, like the parent page.', 'multilingual' ), multilingual.languageName( language ) ),
					{ type: 'snackbar' }
				);
			}
			// Only when the parent changes: the language can be changed later.
		}, [ parent, language ] );
	}

	const noFields = [];

	function Fields() {
		useParentLanguage();

		const fields = useFields().map( ( field ) =>
			field.isMeta
				? Object.assign( field, {
						/* translators: %s: Name of a field. */
						title: sprintf( __( 'Translate %s', 'multilingual' ), field.label ),
				  } )
				: field
		);
		const byId = ( id ) => fields.find( ( field ) => id === field.id );
		const metaFields = fields.filter( ( field ) => field.isMeta );

		return el(
			Fragment,
			null,
			el( LanguageSelector, { fields } ),
			el( CanvasTitle, { field: byId( 'post_title' ) } ),
			el( SummaryField, { field: byId( 'post_title' ), find: findCard, isTitle: true } ),
			el( SummaryField, { field: byId( 'post_excerpt' ), find: findExcerpt } ),
			el( SummaryField, { field: byId( 'post_name' ), find: findSlug } ),
			metaFields.length > 0 &&
				el(
					PluginDocumentSettingPanel,
					{ name: 'multilingual-meta', title: __( 'Meta fields', 'multilingual' ) },
					metaFields.map( ( field ) => el( MetaField, { key: field.id, field } ) )
				)
		);
	}

	wp.plugins.registerPlugin( 'multilingual-fields', {
		render() {
			const { isActive, hasFields } = multilingual.useLanguages();

			if ( ! isActive || multilingual.languages.length < 2 ) {
				return null;
			}

			return hasFields ? el( Fields ) : el( LanguageSelector, { fields: noFields } );
		},
	} );
} )( window.wp, window.multilingualEditor );
