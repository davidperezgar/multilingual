/**
 * Languages in the block editor: blocks.
 *
 * - In the view of a language, the texts of the blocks are read from and
 *   written to its translations. A text without a translation is empty and
 *   shows the original in gray.
 * - "Block languages" button in the block toolbar.
 * - `multilingual/variants` and `multilingual/variant` blocks: other blocks in each language.
 *
 * Plain script on the wp.* globals, no build step yet.
 */
( function ( wp, multilingual ) {
	if ( ! multilingual ) {
		return;
	}

	const el = wp.element.createElement;
	const { Fragment, useEffect } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const { CheckboxControl, Dropdown, MenuGroup, MenuItemsChoice, ToolbarButton, ToolbarGroup } = wp.components;
	const { BlockControls, InnerBlocks, RichText, useBlockEditingMode, useBlockProps, useInnerBlocksProps } = wp.blockEditor;
	const { cloneBlock, createBlock, getDefaultBlockName, registerBlockType } = wp.blocks;
	const { create, slice, toHTMLString, insert, join } = wp.richText;
	const { __, sprintf } = wp.i18n;
	const { BLOCKS, toText } = multilingual;

	const copyBlocks = ( blocks ) => blocks.map( ( block ) => cloneBlock( block ) );
	const isVariantBlock = ( name ) => 'multilingual/variants' === name || 'multilingual/variant' === name;

	/**
	 * Text of a value, without its HTML, as a CSS string.
	 */
	function toCssString( html ) {
		const text = create( { html } ).text.replace( /\s+/g, ' ' );

		return '"' + text.replace( /["\\]/g, '\\$&' ) + '"';
	}

	/**
	 * In the wrapper of each block: hides it in the languages where it does not exist, and gives the original text to
	 * the placeholder.
	 */
	addFilter(
		'editor.BlockListBlock',
		'multilingual/block-languages',
		createHigherOrderComponent(
			( BlockListBlock ) =>
				function MultilingualBlockListBlock( props ) {
					const { clientId, name } = props;
					const { source, edited, isAll, isActive } = multilingual.useLanguages();
					const { attributes, inVariant } = useSelect(
						( select ) => ( {
							attributes: select( BLOCKS ).getBlockAttributes( clientId ),
							inVariant: multilingual.isInVariant( select, clientId ),
						} ),
						[ clientId ]
					);

					if ( ! isActive || ! attributes ) {
						return el( BlockListBlock, props );
					}

					const text = multilingual.getTextAttribute( name, attributes );
					const wrapperProps = Object.assign( {}, props.wrapperProps );
					const style = Object.assign( {}, wrapperProps.style );

					if ( ! isAll && ! multilingual.isInLanguage( attributes, edited ) ) {
						style.display = 'none';
					}

					if ( text ) {
						const isEmpty =
							! isAll &&
							! inVariant &&
							multilingual.isTranslated( name, attributes, edited, source ) &&
							undefined === multilingual.getStoredValue( attributes, text, edited ) &&
							'' !== toText( attributes[ text ] );

						// "initial" so that a block does not get the one of its parent.
						style[ '--multilingual-original' ] = isEmpty ? toCssString( toText( attributes[ text ] ) ) : 'initial';
						wrapperProps[ 'data-multilingual-text' ] = '';
					}

					if ( isAll && ! inVariant && ! isVariantBlock( name ) ) {
						const badge = getBadge( name, attributes, source );

						if ( badge ) {
							wrapperProps[ 'data-multilingual-badge' ] = badge;
						}
					}

					wrapperProps.style = style;

					return el( BlockListBlock, Object.assign( {}, props, { wrapperProps } ) );
				},
			'withBlockLanguages'
		)
	);

	/**
	 * Returns the badge of a block in the view of all the languages.
	 */
	function getBadge( name, attributes, source ) {
		const mode = multilingual.getMode( name, attributes );

		if ( 'only' === mode ) {
			return onlyLabel( attributes );
		}

		if ( 'each' === mode ) {
			return multilingual.languageCode( source );
		}

		// Not in a block that only holds others: each one of them has its own.
		return [ 'core/list', 'core/buttons', 'core/columns', 'core/column', 'core/group' ].includes( name ) ? '' : __( 'Shared', 'multilingual' );
	}

	const onlyLabel = ( attributes ) =>
		/* translators: %s: List of language codes. */
		sprintf( __( 'Only %s', 'multilingual' ), multilingual.getOnlyLanguages( attributes ).map( multilingual.languageCode ).join( ', ' ) );

	/**
	 * In the view of a language, a block reads and writes its translations.
	 */
	addFilter(
		'editor.BlockEdit',
		'multilingual/block-translations',
		createHigherOrderComponent(
			( BlockEdit ) =>
				function MultilingualBlockEdit( props ) {
					const { clientId, name, isSelected } = props;
					const { source, edited, isAll, isActive } = multilingual.useLanguages();
					const { attributes, inVariant } = useSelect(
						( select ) => ( {
							attributes: select( BLOCKS ).getBlockAttributes( clientId ) || props.attributes,
							inVariant: multilingual.isInVariant( select, clientId ),
						} ),
						[ clientId ]
					);
					const { insertBlocks, updateBlockAttributes } = useDispatch( BLOCKS );

					if ( ! isActive ) {
						return el( BlockEdit, props );
					}

					const isTranslated = ! inVariant && multilingual.isTranslated( name, attributes, edited, source );
					let editProps = props;

					if ( isTranslated ) {
						const keys = multilingual.getTranslatableAttributes( name, attributes );

						editProps = Object.assign( {}, props, {
							attributes: Object.assign( {}, props.attributes, multilingual.getTranslatedAttributes( name, attributes, edited ) ),
							setAttributes( next ) {
								const values = 'function' === typeof next ? next( editProps.attributes ) : next;
								const isOwn = ( [ key ] ) => keys.includes( key );
								const changes = Object.entries( values ).filter( isOwn );
								const others = Object.entries( values ).filter( ( entry ) => ! isOwn( entry ) );

								if ( others.length ) {
									props.setAttributes( Object.fromEntries( others ) );
								}

								if ( changes.length ) {
									const current = wp.data.select( BLOCKS ).getBlockAttributes( clientId );

									updateBlockAttributes( clientId, multilingual.translateAttributes( name, current, edited, Object.fromEntries( changes ) ) );
								}
							},
							// These would change the block in every language.
							mergeBlocks: undefined,
							onRemove: undefined,
							onReplace( blocks ) {
								const text = multilingual.getTextAttribute( name, attributes );
								const editor = wp.data.select( BLOCKS );

								if ( text ) {
									updateBlockAttributes( clientId, multilingual.translateAttributes( name, editor.getBlockAttributes( clientId ), edited, { [ text ]: '' } ) );
								}

								insertBlocks(
									[].concat( blocks ).filter( Boolean ).map( ( block ) => onlyIn( block, edited ) ),
									editor.getBlockIndex( clientId ) + 1,
									editor.getBlockRootClientId( clientId )
								);
							},
						} );
					}

					return el(
						Fragment,
						null,
						el( BlockEdit, editProps ),
						isSelected && ! isVariantBlock( name ) && el( BlockLanguages, { clientId } ),
						isAll && ! inVariant && el( Translations, { name, attributes, source } )
					);
				},
			'withBlockTranslations'
		)
	);

	const onlyIn = ( block, locale ) =>
		cloneBlock( block, { metadata: Object.assign( {}, block.attributes.metadata, { languages: [ locale ] } ) } );

	/**
	 * The translations of a text, below it, in the view of all the languages.
	 */
	function Translations( { name, attributes, source } ) {
		const { setEditedLanguage } = useDispatch( multilingual.STORE );
		const text = multilingual.getTextAttribute( name, attributes );

		if ( ! text || 'shared' === multilingual.getMode( name, attributes ) || ! toText( attributes[ text ] ) ) {
			return null;
		}

		const markup = multilingual.getMarkupLanguage( attributes, source );
		const isHeading = 'core/heading' === name;

		return multilingual.languages
			.filter( ( { locale } ) => locale !== markup && multilingual.isInLanguage( attributes, locale ) )
			.map( ( { locale, name: languageName, code } ) => {
				const value = multilingual.getStoredValue( attributes, text, locale );

				return el(
					isHeading ? 'h' + ( attributes.level || 2 ) : 'div',
					{
						key: locale,
						className: 'wp-block multilingual-translation' + ( isHeading ? ' wp-block-heading' : '' ) + ( undefined === value ? ' is-missing' : '' ),
						'data-multilingual-badge': code,
						contentEditable: false,
						suppressContentEditableWarning: true,
						lang: undefined === value ? undefined : multilingual.tag( locale ),
						/* translators: %s: Language name. */
						title: sprintf( __( 'Edit in %s', 'multilingual' ), languageName ),
						onClick: ( event ) => {
							event.preventDefault();
							setEditedLanguage( locale );
						},
					},
					el( RichText.Content, { tagName: 'span', value: toText( undefined === value ? attributes[ text ] : value ) } )
				);
			} );
	}

	/**
	 * Returns the container of variants of a block, or null.
	 */
	const getContainer = ( select, clientId ) =>
		'multilingual/variants' === select( BLOCKS ).getBlockName( clientId )
			? clientId
			: select( BLOCKS ).getBlockParentsByBlockName( clientId, 'multilingual/variants', true )[ 0 ] || null;

	const translateIcon = el(
		'svg',
		{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', width: 24, height: 24, fill: 'none', stroke: 'currentColor', strokeWidth: 1.5, 'aria-hidden': true },
		el( 'path', {
			d: 'M3 6H9.5M16 6H13.5M9.5 6V3M9.5 6H13.5M13.5 6C13.0477 7.24386 11.7361 9.79194 9.44037 12.5512M5.5 16.5C7.04336 15.2139 8.35238 13.8588 9.44037 12.5512M6.5 8C6.9232 8.9522 7.93743 10.7507 9.44037 12.5512M12.5 15.5C11.3314 14.6235 10.305 13.587 9.44037 12.5512',
			fill: 'none',
		} ),
		el( 'path', { d: 'M13.75 20V19.75L14.6667 17M14.6667 17L16.75 10.75H17.25L19.3333 17L20.25 19.75V20M19.3333 17H14.6667', fill: 'none' } )
	);
	multilingual.translateIcon = translateIcon;

	/**
	 * Button in the block toolbar to choose the languages of a block.
	 */
	function BlockLanguages( { clientId } ) {
		const { source, edited } = multilingual.useLanguages();
		const { target, block, canWrap } = useSelect(
			( select ) => {
				const editor = select( BLOCKS );
				const id = getContainer( select, clientId ) || clientId;

				return {
					target: id,
					block: editor.getBlock( id ),
					canWrap:
						! editor.getClientIdsOfDescendants( id ).some( ( child ) => 'multilingual/variants' === editor.getBlockName( child ) ) &&
						editor.canInsertBlockType( 'multilingual/variants', editor.getBlockRootClientId( id ) ),
				};
			},
			[ clientId ]
		);
		const { replaceBlock, updateBlockAttributes } = useDispatch( BLOCKS );

		if ( ! block || multilingual.languages.length < 2 ) {
			return null;
		}

		const { name, attributes } = block;
		const isContainer = 'multilingual/variants' === name;
		const mode = multilingual.getMode( name, attributes );
		const only = multilingual.getOnlyLanguages( attributes );
		const canBind = multilingual.getTranslatableAttributes( name, attributes ).length > 0;
		const labels = { shared: __( 'All languages', 'multilingual' ), each: __( 'Per language', 'multilingual' ), only: onlyLabel( attributes ) };

		function setMode( next, list ) {
			if ( isContainer && 'shared' === next ) {
				replaceBlock( target, copyBlocks( multilingual.pickVariant( block.innerBlocks, source, source ).innerBlocks ) );
			} else if ( 'each' === next && ! isContainer && ! canBind ) {
				const plain = cloneBlock( block, multilingual.changeMode( name, attributes, source, 'shared' ) );

				// The other languages show the source until someone translates it.
				replaceBlock(
					target,
					createBlock( 'multilingual/variants', {}, Array.from( new Set( [ source, edited ] ) ).map( ( locale ) => createBlock( 'multilingual/variant', { locale }, [ cloneBlock( plain ) ] ) ) )
				);
			} else {
				updateBlockAttributes( target, multilingual.changeMode( name, attributes, source, next, list || [ edited ] ) );
			}
		}

		const choices = [
			{
				value: 'shared',
				label: __( 'Shared by all languages', 'multilingual' ),
				info: __( 'The same block in every language. Typical for images.', 'multilingual' ),
			},
			( isContainer || canBind || canWrap ) && {
				value: 'each',
				label: __( 'One version per language', 'multilingual' ),
				info: __( 'Same position, with different content in each language.', 'multilingual' ),
			},
			! isContainer && {
				value: 'only',
				label: __( 'Only in some languages', 'multilingual' ),
				info: __( 'The block does not appear in the other languages.', 'multilingual' ),
			},
		].filter( Boolean );

		return el(
			BlockControls,
			{ group: 'other' },
			el( Dropdown, {
				popoverProps: { placement: 'bottom-start' },
				contentClassName: 'multilingual-block-languages',
				renderToggle: ( { isOpen, onToggle } ) =>
					el(
						ToolbarButton,
						{
							icon: translateIcon,
							onClick: onToggle,
							'aria-expanded': isOpen,
							'aria-haspopup': 'true',
							/* translators: %s: Languages of the block. */
							label: sprintf( __( 'Block languages: %s', 'multilingual' ), labels[ mode ] ),
						},
						el( 'span', { className: 'multilingual-block-languages__label' }, labels[ mode ] )
					),
				renderContent: () =>
					el(
						Fragment,
						null,
						el(
							MenuGroup,
							{ label: __( 'Block languages', 'multilingual' ) },
							el( MenuItemsChoice, { choices, value: mode, onSelect: ( next ) => next !== mode && setMode( next ) } )
						),
						'only' === mode &&
							el(
								'div',
								{ className: 'multilingual-block-languages__list' },
								multilingual.languages.map( ( item ) =>
									el( CheckboxControl, {
										key: item.locale,
										__nextHasNoMarginBottom: true,
										label: item.name,
										checked: only.includes( item.locale ),
										// At least one.
										disabled: 1 === only.length && only.includes( item.locale ),
										onChange: ( checked ) =>
											setMode( 'only', checked ? only.concat( item.locale ) : only.filter( ( locale ) => locale !== item.locale ) ),
									} )
								)
							)
					),
			} )
		);
	}

	/**
	 * Container with one `multilingual/variant` block per language.
	 */
	function VariantsEdit( { clientId, isSelected } ) {
		const { source, edited, isAll } = multilingual.useLanguages();
		const { variants, isActive } = useSelect(
			( select ) => ( {
				variants: select( BLOCKS ).getBlocks( clientId ),
				isActive: isSelected || select( BLOCKS ).hasSelectedInnerBlock( clientId, true ),
			} ),
			[ clientId, isSelected ]
		);
		const { insertBlock } = useDispatch( BLOCKS );
		const shown = multilingual.pickVariant( variants, edited, source );
		const { children, ...innerBlocksProps } = useInnerBlocksProps( useBlockProps(), {
			allowedBlocks: [ 'multilingual/variant' ],
			renderAppender: false,
			templateLock: false,
		} );

		return el(
			Fragment,
			null,
			isSelected && el( BlockLanguages, { clientId } ),
			isActive &&
				! isAll &&
				shown &&
				shown.attributes.locale !== edited &&
				el(
					BlockControls,
					null,
					el(
						ToolbarGroup,
						null,
						el(
							ToolbarButton,
							{
								onClick: () =>
									insertBlock( createBlock( 'multilingual/variant', { locale: edited }, copyBlocks( shown.innerBlocks ) ), variants.length, clientId, false ),
							},
							/* translators: %s: Language name. */
							sprintf( __( 'Translate into %s', 'multilingual' ), multilingual.languageName( edited ) )
						)
					)
				),
			el( 'div', innerBlocksProps, children )
		);
	}

	/**
	 * Content in one language. Hidden while another language is edited.
	 */
	function VariantEdit( { clientId, attributes } ) {
		const { source, edited, isAll } = multilingual.useLanguages();
		const { locale } = attributes;
		const isShown = useSelect(
			( select ) => {
				const editor = select( BLOCKS );
				const shown = multilingual.pickVariant( editor.getBlocks( editor.getBlockRootClientId( clientId ) ), edited, source );

				return isAll || ! shown || shown.clientId === clientId;
			},
			[ clientId, edited, source, isAll ]
		);

		// In a language without its own variant, the one in the source language is only shown.
		useBlockEditingMode( ! isAll && isShown && locale !== edited ? 'disabled' : undefined );

		const blockProps = useBlockProps( {
			className: isAll || locale === edited ? undefined : 'multilingual-variant-missing',
			'data-multilingual-badge': isAll && locale ? multilingual.languageCode( locale ) : undefined,
			lang: locale ? multilingual.tag( locale ) : undefined,
			style: isShown ? undefined : { display: 'none' },
		} );

		return el( 'div', useInnerBlocksProps( blockProps, { templateLock: false } ) );
	}

	const save = () => el( InnerBlocks.Content );

	// The rest of the settings come from the server.
	registerBlockType( 'multilingual/variants', { edit: VariantsEdit, save } );
	registerBlockType( 'multilingual/variant', {
		edit: VariantEdit,
		save,
		__experimentalLabel: ( { locale } ) => ( locale ? multilingual.languageName( locale ) : undefined ),
	} );

	/**
	 * Keeps the languages and the translations of a block that is transformed into another type.
	 */
	addFilter( 'blocks.switchToBlockType.transformedBlock', 'multilingual/transform', ( transformed, blocks ) => {
		const originals = [].concat( blocks );
		const first = originals[ 0 ];
		const only = 1 === originals.length ? multilingual.getOnlyLanguages( first.attributes ) : [];

		const keep = ( block ) => {
			const text = multilingual.getTextAttribute( block.name, block.attributes );
			const hasBinding = block.attributes.metadata && block.attributes.metadata.bindings;
			const original =
				text &&
				! hasBinding &&
				originals.find( ( { name, attributes } ) => {
					const key = multilingual.getTextAttribute( name, attributes );
					return key && toText( attributes[ key ] ) && toText( attributes[ key ] ) === toText( block.attributes[ text ] );
				} );
			const binding = original && ( ( original.attributes.metadata || {} ).bindings || {} )[ multilingual.getTextAttribute( original.name, original.attributes ) ];
			const next = Object.assign( {}, block, { innerBlocks: block.innerBlocks.map( keep ) } );

			if ( binding ) {
				next.attributes = Object.assign( {}, block.attributes, {
					metadata: Object.assign( {}, block.attributes.metadata, { bindings: { [ text ]: binding } } ),
				} );
			}

			return next;
		};
		const next = keep( transformed );

		return only.length
			? Object.assign( {}, next, {
					attributes: Object.assign( {}, next.attributes, {
						metadata: Object.assign( {}, next.attributes.metadata, { languages: only } ),
					} ),
			  } )
			: next;
	} );

	// Keyboard. Core splits and merges the markup of the blocks, which is not the text on screen.

	/**
	 * Returns the text field that has the caret, or null.
	 */
	function getField( select ) {
		const editor = select( BLOCKS );
		const { clientId, attributeKey, offset } = editor.getSelectionStart();
		const end = editor.getSelectionEnd();

		if ( ! clientId || clientId !== end.clientId || undefined === offset || undefined === end.offset || multilingual.isInVariant( select, clientId ) ) {
			return null;
		}

		const name = editor.getBlockName( clientId );
		const attributes = editor.getBlockAttributes( clientId );

		if ( ! name || attributeKey !== multilingual.getTextAttribute( name, attributes ) ) {
			return null;
		}

		const { edited } = multilingual.getLanguages( select );
		const isTranslated = multilingual.isBlockTranslated( select, clientId );
		const html = isTranslated ? multilingual.getTranslatedAttributes( name, attributes, edited )[ attributeKey ] : attributes[ attributeKey ];

		return {
			clientId,
			name,
			attributes,
			key: attributeKey,
			isTranslated,
			value: create( { html: toText( html ) } ),
			start: Math.min( offset, end.offset ),
			end: Math.max( offset, end.offset ),
		};
	}

	/**
	 * Enter in a translation: the text after the caret goes to a new block, only in that language.
	 */
	function splitTranslation( field, edited ) {
		const editor = wp.data.select( BLOCKS );
		const { insertBlock, updateBlockAttributes, selectionChange } = wp.data.dispatch( BLOCKS );
		const root = editor.getBlockRootClientId( field.clientId );
		const name = [ getDefaultBlockName(), field.name ].find( ( candidate ) => editor.canInsertBlockType( candidate, root ) );
		const text = name && multilingual.getTextAttribute( name, {} );

		if ( ! text || 'core/button' === field.name ) {
			return;
		}

		const block = createBlock( name, {
			[ text ]: toHTMLString( { value: slice( field.value, field.end, field.value.text.length ) } ),
			metadata: { languages: [ edited ] },
		} );

		multilingual.batch( () => {
			if ( field.start < field.value.text.length ) {
				const head = toHTMLString( { value: slice( field.value, 0, field.start ) } );

				updateBlockAttributes( field.clientId, multilingual.translateAttributes( field.name, field.attributes, edited, { [ field.key ]: head } ) );
			}

			insertBlock( block, editor.getBlockIndex( field.clientId ) + 1, root );
			selectionChange( block.clientId, text, 0, 0 );
		} );
	}

	/**
	 * Backspace at the start of a text, or Delete at the end: joins it with the one next to it on screen.
	 *
	 * @return {boolean} Whether core has to do it.
	 */
	function joinTexts( field, isForward ) {
		const select = wp.data.select;
		const editor = select( BLOCKS );
		const { source, edited } = multilingual.getLanguages( select );
		const order = editor.getBlockOrder( editor.getBlockRootClientId( field.clientId ) );
		const step = isForward ? 1 : -1;
		const index = order.indexOf( field.clientId );
		let next = index + step;

		while ( order[ next ] && ! multilingual.isInLanguage( editor.getBlockAttributes( order[ next ] ), edited ) ) {
			next += step;
		}

		const hasLanguages = ( clientId ) => {
			const metadata = editor.getBlockAttributes( clientId ).metadata || {};
			return !! metadata.languages || Object.values( metadata.bindings || {} ).some( ( { source: name } ) => multilingual.SOURCE === name );
		};

		if ( ! order[ next ] ) {
			return ! field.isTranslated;
		}

		// Nothing is translated here, so there is nothing to keep.
		if ( edited === source && next === index + step && ! hasLanguages( field.clientId ) && ! hasLanguages( order[ next ] ) ) {
			return true;
		}

		const [ first, second ] = ( isForward ? [ field.clientId, order[ next ] ] : [ order[ next ], field.clientId ] ).map( ( clientId ) => editor.getBlock( clientId ) );
		const { removeBlock, updateBlockAttributes, selectBlock, selectionChange } = wp.data.dispatch( BLOCKS );
		const firstKey = multilingual.getTextAttribute( first.name, first.attributes );
		const secondKey = multilingual.getTextAttribute( second.name, second.attributes );
		const secondOnly = multilingual.getOnlyLanguages( second.attributes );
		const textIn = ( block, key, locale ) =>
			locale === multilingual.getMarkupLanguage( block.attributes, source )
				? toText( block.attributes[ key ] )
				: toText( multilingual.getStoredValue( block.attributes, key, locale ) );

		// The second block is removed, so it cannot have a text in a language that the first one, or this view, does not show.
		const locales = multilingual.languages.map( ( { locale } ) => locale ).filter( ( locale ) => multilingual.isInLanguage( second.attributes, locale ) );
		const canRemove =
			secondKey &&
			! second.innerBlocks.length &&
			( edited === source ? locales.every( ( locale ) => multilingual.isInLanguage( first.attributes, locale ) || ! textIn( second, secondKey, locale ) ) : 1 === secondOnly.length );

		if ( ! canRemove ) {
			return false;
		}

		if ( ! firstKey ) {
			if ( locales.every( ( locale ) => ! textIn( second, secondKey, locale ) ) ) {
				removeBlock( second.clientId, false );
				selectBlock( first.clientId );
			}

			return false;
		}

		const offset = create( { html: textIn( first, firstKey, edited ) } ).text.length;

		multilingual.batch( () => {
			locales
				.filter( ( locale ) => textIn( second, secondKey, locale ) )
				.forEach( ( locale ) => {
					const attributes = editor.getBlockAttributes( first.clientId );
					const value = toHTMLString( {
						value: join( [ create( { html: textIn( { attributes }, firstKey, locale ) } ), create( { html: textIn( second, secondKey, locale ) } ) ], '' ),
					} );

					updateBlockAttributes(
						first.clientId,
						locale === multilingual.getMarkupLanguage( attributes, source )
							? { [ firstKey ]: value }
							: multilingual.translateAttributes( first.name, attributes, locale, { [ firstKey ]: value } )
					);
				} );
			removeBlock( second.clientId, false );
			selectionChange( first.clientId, firstKey, offset, offset );
		} );

		return false;
	}

	function stop( event ) {
		event.preventDefault();
		event.stopImmediatePropagation();
	}

	/**
	 * Whether the selection goes through several texts and one of them is a translation.
	 */
	function isAcrossTranslations( select ) {
		const editor = select( BLOCKS );
		const start = editor.getSelectionStart();

		return (
			editor.hasMultiSelection() &&
			undefined !== start.offset &&
			! editor.__unstableIsFullySelected() &&
			editor.getMultiSelectedBlockClientIds().some( ( clientId ) => multilingual.isBlockTranslated( select, clientId ) )
		);
	}

	function onKeyDown( event ) {
		const { select } = wp.data;
		const isDelete = 'Backspace' === event.key || 'Delete' === event.key;

		if ( event.isComposing || event.defaultPrevented || ! multilingual.getLanguages( select ).isActive ) {
			return;
		}

		if ( isAcrossTranslations( select ) ) {
			if ( isDelete || 'Enter' === event.key || ( 1 === event.key.length && ! event.ctrlKey && ! event.metaKey ) ) {
				stop( event );
			}
			return;
		}

		if ( ! isDelete && 'Enter' !== event.key ) {
			return;
		}

		const field = getField( select );

		if ( ! field ) {
			return;
		}

		if ( isDelete ) {
			const limit = 'Delete' === event.key ? field.value.text.length : 0;

			if ( field.start === field.end && field.start === limit && ! joinTexts( field, 'Delete' === event.key ) ) {
				stop( event );
			}
		} else if ( field.isTranslated && ! event.shiftKey && ! document.querySelector( '.components-autocomplete__popover' ) ) {
			stop( event );
			splitTranslation( field, multilingual.getLanguages( select ).edited );
		}
	}

	function onCut( event ) {
		if ( isAcrossTranslations( wp.data.select ) ) {
			stop( event );
		}
	}

	/**
	 * Pastes text in a translation. Several blocks would replace the shared one.
	 */
	function onPaste( event ) {
		const { select, dispatch } = wp.data;

		if ( ! multilingual.getLanguages( select ).isActive ) {
			return;
		}

		if ( isAcrossTranslations( select ) ) {
			stop( event );
			return;
		}

		const field = getField( select );

		if ( ! field || ! field.isTranslated || ! event.clipboardData ) {
			return;
		}

		const plainText = event.clipboardData.getData( 'text/plain' );
		const isUrl = field.start !== field.end && /^https?:\/\/\S+$/.test( plainText.trim() );

		// Core makes a link of the selected text.
		if ( isUrl ) {
			return;
		}

		stop( event );

		const html = wp.blocks.pasteHandler( { HTML: event.clipboardData.getData( 'text/html' ), plainText, mode: 'INLINE' } );
		const pasted = create( { html: toText( html ) } );
		const value = insert( field.value, pasted, field.start, field.end );
		const offset = field.start + pasted.text.length;

		dispatch( BLOCKS ).updateBlockAttributes(
			field.clientId,
			multilingual.translateAttributes( field.name, field.attributes, multilingual.getLanguages( select ).edited, { [ field.key ]: toHTMLString( { value } ) } )
		);
		dispatch( BLOCKS ).selectionChange( field.clientId, field.key, offset, offset );
	}

	/**
	 * Listens in the document of the content, which can be in an iframe, before core does.
	 */
	function ContentEvents() {
		const canvas = multilingual.useContentDocument();
		const registry = wp.data.useRegistry();
		const { edited, isAll } = multilingual.useLanguages();

		// The selected block may not exist in the new language.
		useEffect( () => {
			const editor = registry.select( BLOCKS );
			const selected = editor.getSelectedBlockClientId();
			const isHidden = ( clientId ) => {
				const attributes = editor.getBlockAttributes( clientId );

				return 'multilingual/variant' === editor.getBlockName( clientId ) ? attributes.locale !== edited : ! multilingual.isInLanguage( attributes, edited );
			};

			if ( ! isAll && selected && [ selected ].concat( editor.getBlockParents( selected ) ).some( isHidden ) ) {
				registry.dispatch( BLOCKS ).clearSelectedBlock();
			}
		}, [ registry, edited, isAll ] );

		// Several changes in one step. There is no global function for it.
		multilingual.batch = ( callback ) => registry.batch( callback );

		useEffect( () => {
			const defaultView = canvas && canvas.defaultView;

			if ( ! defaultView ) {
				return undefined;
			}

			const listeners = { keydown: onKeyDown, cut: onCut, paste: onPaste };

			Object.entries( listeners ).forEach( ( [ type, listener ] ) => defaultView.addEventListener( type, listener, true ) );

			return () => Object.entries( listeners ).forEach( ( [ type, listener ] ) => defaultView.removeEventListener( type, listener, true ) );
		}, [ canvas ] );

		return null;
	}

	/**
	 * Returns the document of the content. Changes when the editor makes another iframe.
	 */
	multilingual.useContentDocument = function () {
		return multilingual.useElement( () => {
			const iframe = document.querySelector( 'iframe[name="editor-canvas"]' );

			const canvas = iframe ? iframe.contentDocument : document;

			// Null while the iframe loads.
			return canvas && canvas.defaultView && canvas.body ? canvas : null;
		} );
	};

	/**
	 * Returns a node that core renders, and finds it again when it changes.
	 *
	 * @param {Function} find Returns the node.
	 * @param {Document} root Document to watch.
	 * @return {Node|null} Node.
	 */
	multilingual.useElement = function ( find, root ) {
		const [ node, setNode ] = wp.element.useState( null );

		useEffect( () => {
			const watched = root || document;

			if ( ! watched.body ) {
				return undefined;
			}

			const update = () => setNode( find() || null );
			const observer = new window.MutationObserver( update );

			update();
			observer.observe( watched.body, { childList: true, subtree: true } );
			// The document of an iframe changes when it loads.
			watched.addEventListener( 'load', update, true );

			return () => {
				observer.disconnect();
				watched.removeEventListener( 'load', update, true );
			};
			// eslint-disable-next-line react-hooks/exhaustive-deps
		}, [ root ] );

		return node;
	};

	wp.plugins.registerPlugin( 'multilingual-blocks', { render: ContentEvents } );
} )( window.wp, window.multilingualEditor );
