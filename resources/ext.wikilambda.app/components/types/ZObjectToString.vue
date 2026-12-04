<!--
	WikiLambda Vue component to represent ZObjects as a string.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<span v-if="isWikidataStatement && !isValueRendered" class="ext-wikilambda-app-object-to-string">
		<template
			v-for="( statementKey, index ) in statementKeys"
			:key="statementKey"
		><wl-z-object-to-string
			:key-path="`${ keyPath }.${ statementKey }`"
			:object-value="objectValue[ statementKey ]"
			:edit="edit"
			:plain="plain"
			@expand="expand"
		></wl-z-object-to-string><span
			v-if="index + 1 < statementKeys.length"
			class="ext-wikilambda-app-object-to-string__statement-separator"
		>{{ statementSeparator }}</span></template>
	</span>
	<span v-else class="ext-wikilambda-app-object-to-string">
		<span class="ext-wikilambda-app-object-to-string ext-wikilambda-app-object-to-string__parent">
			<!-- The Wikidata ID title is on the wrapper, so Page Previews ignores the link -->
			<span
				class="ext-wikilambda-app-object-to-string__base-token"
				:class="classNames"
				:title="isWikidataType && showLink ? labelData.zid : undefined"
			>
				<cdx-icon
					v-if="icon"
					:icon="icon"
					class="ext-wikilambda-app-object-to-string__icon"
					:icon-label="labelData.label"
				></cdx-icon><!--
				--><wl-z-object-to-string
					v-if="!isValueTerminal"
					:key-path="`${ keyPath }.${ valueKey }`"
					:object-value="objectValue[ valueKey ]"
					:edit="edit"
					:plain="plain"
					@expand="expand"
				></wl-z-object-to-string>
				<template v-else><!--
					--><button
						v-if="isValueUnset && !plain"
						type="button"
						class="ext-wikilambda-app-object-to-string__blank is-red-link"
						:lang="labelData.langCode"
						:dir="labelData.langDir"
						data-testid="object-to-string-link"
						@click="expand"
					>{{ labelData.label }}</button>
					<a
						v-else-if="showLink && !plain"
						:href="link"
						:lang="labelData.langCode"
						:dir="labelData.langDir"
						data-testid="object-to-string-link"
					>{{ labelData.label }}</a>
					<!-- Plain text has the colors of the link and the button -->
					<span
						v-else-if="isValueUnset || showLink"
						class="ext-wikilambda-app-object-to-string__label"
						:class="{ 'ext-wikilambda-app-object-to-string__label--blank': isValueUnset }"
						:lang="labelData.langCode"
						:dir="labelData.langDir"
						data-testid="object-to-string-text"
					>{{ labelData.label }}</span>
					<span
						v-else
						class="ext-wikilambda-app-object-to-string__text"
						data-testid="object-to-string-text"
					>{{ textValue }}</span><!--
				--></template>
			</span>
		</span><!-- Children
		--><span
			v-if="childKeys.length"
			class="ext-wikilambda-app-object-to-string__children">
				<span class="ext-wikilambda-app-object-to-string__open-paren">{{ openParenToken }}</span><!--
				--><template
					v-for="( childKey, index ) in childKeys"
					:key="childKey"
					>
					<span class="ext-wikilambda-app-object-to-string__argument-token"
						><wl-z-object-to-string
							:key-path="`${ keyPath }.${ childKey }`"
							:object-value="objectValue[ childKey ]"
							:edit="edit"
							:plain="plain"
							class="ext-wikilambda-app-object-to-string__child"
							@expand="expand"
						></wl-z-object-to-string
					></span><span
						v-if="hasComma( index )"
						class="ext-wikilambda-app-object-to-string__comma-token"
					>{{ commaSeparator }}</span>
				</template><!--
				--><span class="ext-wikilambda-app-object-to-string__close-paren">{{ closeParenToken }}</span>
		</span>
	</span>
</template>

<script>
const { computed, defineComponent, inject, onMounted, ref, watch } = require( 'vue' );

const wikidataIconSvg = require( './wikidata/wikidataIconSvg.js' );
const wikifunctionsIconSvg = require( '../visualeditor/wikifunctionsIconSvg.js' );
const Constants = require( '../../Constants.js' );
const useError = require( '../../composables/useError.js' );
const useType = require( '../../composables/useType.js' );
const useZObject = require( '../../composables/useZObject.js' );
const useMainStore = require( '../../store/index.js' );
const LabelData = require( '../../store/classes/LabelData.js' );
const { hybridToCanonical } = require( '../../utils/schemata.js' );
const urlUtils = require( '../../utils/urlUtils.js' );
const icons = require( '../../../lib/icons.json' );

// Codex components
const { CdxIcon } = require( '../../../codex.js' );

module.exports = exports = defineComponent( {
	name: 'wl-z-object-to-string',
	components: {
		'cdx-icon': CdxIcon,
		'wl-z-object-to-string': this
	},
	props: {
		keyPath: {
			type: String,
			required: true
		},
		objectValue: {
			type: [ String, Object ],
			required: true
		},
		edit: {
			type: Boolean,
			required: true
		},
		plain: {
			type: Boolean,
			required: false,
			default: false
		}
	},
	emits: [ 'mounted', 'expand' ],
	setup( props, { emit } ) {
		const i18n = inject( 'i18n' );
		const { hasChildErrors } = useError( { keyPath: () => props.keyPath } );
		const {
			getCommonsMediaId,
			getWikifunctionsReferenceId,
			getWikidataEntityId,
			getWikidataEntityReference,
			getZArgumentReferenceTerminalValue,
			getZFunctionCallArgumentKeys,
			getZFunctionCallFunctionId,
			getZObjectType,
			getZReferenceTerminalValue,
			getZStringTerminalValue,
			isWikidataEntity,
			isWikidataFetch,
			key
		} = useZObject( { keyPath: () => props.keyPath } );
		const { isValidZidFormat, typeToString } = useType();
		const store = useMainStore();

		// Renderer state
		const renderedValue = ref( '' );
		const rendererRunning = ref( false );
		const rendererError = ref( false );

		// Type data
		/*
		 * This component template adapts to all types and includes special
		 * behaviors for some of them. When adding special rendering rules
		 * for new types, add any special cases (if needed) in the properties:
		 * * isValueTerminal: whether the object can be represented by a link or
		 *   a text, or should fallback to another z-object-to-string instance.
		 * * isValueUnset: whether the object has a set value or is blank.
		 * * childKeys: if the object name should be followed with a collection of
		 *   comma-separated arguments in parenthesis, this will contain all the keys.
		 * * icon: icon that precedes the object value
		 * * link: link for the object value
		 * * labelData: the LabelData object with the label, its langCode and langDir
		 *
		 * Some of the ad-hoc types are:
		 *
		 * Z6/String:
		 * * isValueTerminal: true
		 * * isValueUnset: false
		 * * childKeys: []
		 * * icon: undefined
		 * * link: undefined
		 * * labelData: LabelData.fromString( object.Z6K1 )
		 *
		 * Z9/Reference:
		 * * isValueTerminal: true
		 * * isValueUnset: hasValue( object.Z9K1 )
		 * * childKeys: []
		 * * icon: undefined
		 * * link: getLinkTo( object.Z9K1 )
		 * * labelData: store.getLabelData( object.Z9K1 )
		 *
		 * Z18/Argument reference:
		 * * isValueTerminal: true
		 * * isValueUnset: hasValue( object.Z18K1 )
		 * * childKeys: []
		 * * icon: cdxIconFunctionArgument
		 * * link: undefined
		 * * labelData: store.getLabelData( object.Z18K1 )
		 *
		 * Z7/Function call
		 * * isValueTerminal: false
		 * * isValueUnset: false
		 * * childKeys: getZFunctionArguments( object )
		 * * icon: undefined
		 * * link: undefined
		 * * labelData: undefined
		 *
		 * Z6003/Wikidata statement with no rendered value has its own template
		 * branch, which reads "subject - predicate - value" like its expanded
		 * component.
		 */
		/**
		 * Canonical representation of the object type/Z1K1
		 *
		 * @return {string}
		 */
		const type = computed( () => typeToString( getZObjectType( props.objectValue ), true ) );

		/**
		 * Returns whether the object is a literal Wikidata statement (Z6003).
		 *
		 * @return {boolean}
		 */
		const isWikidataStatement = computed( () => type.value === Constants.Z_WIKIDATA_STATEMENT );

		/**
		 * Returns the keys of the statement parts that make its summary.
		 *
		 * @return {Array}
		 */
		const statementKeys = computed( () => [
			Constants.Z_WIKIDATA_STATEMENT_SUBJECT,
			Constants.Z_WIKIDATA_STATEMENT_PREDICATE,
			Constants.Z_WIKIDATA_STATEMENT_VALUE
		].filter( ( statementKey ) => statementKey in props.objectValue ) );

		/**
		 * Returns whether the object is a Wikidata entity.
		 * A statement is listed with the Wikidata types, but has no entity ID.
		 *
		 * @return {boolean}
		 */
		const isWikidataType = computed( () => !isWikidataStatement.value && isWikidataEntity( props.objectValue ) );

		/**
		 * Returns whether the object is a Commons Image Data Reference (Z310).
		 *
		 * @return {boolean}
		 */
		const isCommonsType = computed( () => type.value === Constants.Z_COMMONS_MEDIA_REFERENCE );

		/**
		 * Returns whether the object is a Wikifunctions object reference (Z96).
		 *
		 * @return {boolean}
		 */
		const isWikifunctionsReference = computed( () => type.value === Constants.Z_WIKIFUNCTIONS_REFERENCE );

		/**
		 * Returns the ZID referenced by a Z96 object, or an empty string if unset.
		 * Returns undefined if the object is not a Z96, or if its ZID is not a
		 * terminal string (e.g. it is returned by a function call).
		 *
		 * @return {string|undefined}
		 */
		const wikifunctionsReferenceZid = computed( () => ( isWikifunctionsReference.value ?
			getWikifunctionsReferenceId( props.objectValue ) :
			undefined
		) );

		// Commons data

		/**
		 * Returns the M-ID string from a Z310 object (Z310K1),
		 * or empty string if unset or the type is not Commons.
		 *
		 * @return {string}
		 */
		const commonsMediaId = computed( () => isCommonsType.value ?
			getCommonsMediaId( props.objectValue ) :
			undefined
		);

		// Wikidata data
		/**
		 * Returns the Wikidata type for the object represented
		 * in this component, or undefined if it is not a Wikidata type.
		 *
		 * @return {string|undefined}
		 */
		const wikidataType = computed( () => {
			const wdType = isWikidataFetch( props.objectValue ) ?
				getZFunctionCallFunctionId( props.objectValue ) :
				type.value;
			return Constants.WIKIDATA_SIMPLIFIED_TYPES[ wdType ];
		} );

		/**
		 * Returns the terminal Wikidata entity ID for the object represented
		 * in this component. E.g. 'L313289'
		 * * If not a Wikidata type, returns undefined.
		 * * If the Wikidata entity ID is not terminal, returns undefined.
		 * * If the terminal wikidata entity ID is unset, returns empty string.
		 *
		 * @return {string|undefined}
		 */
		const wikidataEntityId = computed( () => (
			isWikidataType.value ?
				getWikidataEntityId( props.objectValue, wikidataType.value ) :
				undefined
		) );

		/**
		 * Returns whether the Wikidata entity ID is a terminal string
		 * or is represented by a resolver object instead (E.g. a Z7 or a Z18)
		 *
		 * @return {boolean}
		 */
		const isWikidataTerminal = computed( () => typeof wikidataEntityId.value === 'string' );

		/**
		 * Returns the resolver object (E.g. a Z7 or a Z18) that returns a
		 * Wikidata Reference or a Wikidata Reference string value, so that
		 * it can be rendered recursively by z-object-to-string.
		 * If it is not a Wikidata type, or the Wikidata entity has a terminal
		 * ID, it exits early returning undefined.
		 *
		 * @return {Object|undefined}
		 */
		const wikidataResolver = computed( () => {
			// Not a wikidata type, exit early
			if ( !isWikidataType.value ) {
				return;
			}
			// Wikidata reference has terminal value, exit early
			if ( isWikidataTerminal.value ) {
				return;
			}
			// Return the resolver object (either Z7 or Z18)
			const refType = Constants.WIKIDATA_REFERENCE_TYPES[ wikidataType.value ];
			const refValueKey = `${ refType }K1`;
			const refObj = getWikidataEntityReference( props.objectValue, wikidataType.value );
			return refValueKey in refObj ? refObj[ refValueKey ] : refObj;
		} );

		/**
		 * Returns the label data for the Wikidata entity represented
		 * in this component.
		 *
		 * @return {LabelData|undefined}
		 */
		const wikidataLabelData = computed( () => store.getWikidataEntityLabelData(
			wikidataType.value,
			wikidataEntityId.value
		) );

		/**
		 * Fetch the Wikidata entity data depending on the type of the entity
		 *
		 * @return {Promise | undefined}
		 */
		function fetchWikidataEntity() {
			store.fetchZids( { zids: [ wikidataType.value ] } );
			if ( wikidataEntityId.value ) {
				store.fetchWikidataEntitiesByType( { type: wikidataType.value, ids: [ wikidataEntityId.value ] } );
			}
		}

		// Value data
		/**
		 * Returns the value to represent in string format depending
		 * on the type:
		 * * In the case of function call, returns the Zid of the function.
		 * * In the case of terminal object, returns its terminal value.
		 * * In the case of any other object, returns its type.
		 * * For any items with unselected values, returns undefined
		 *
		 * @return {string|Object|undefined}
		 */
		const value = computed( () => {
			if ( type.value === Constants.Z_STRING ) {
				return getZStringTerminalValue( props.objectValue );
			}

			if ( type.value === Constants.Z_REFERENCE ) {
				return getZReferenceTerminalValue( props.objectValue ) || undefined;
			}

			if ( type.value === Constants.Z_ARGUMENT_REFERENCE ) {
				return getZArgumentReferenceTerminalValue( props.objectValue ) || undefined;
			}

			if ( isWikidataType.value ) {
				return isWikidataTerminal.value ?
					wikidataEntityId.value || undefined :
					wikidataResolver.value;
			}

			if ( isCommonsType.value ) {
				return commonsMediaId.value || undefined;
			}

			// A Z96 shows its ZID, or what returns the ZID (e.g. a function call)
			if ( isWikifunctionsReference.value ) {
				return typeof wikifunctionsReferenceZid.value === 'string' ?
					wikifunctionsReferenceZid.value || undefined :
					props.objectValue[ Constants.Z_WIKIFUNCTIONS_REFERENCE_ID ];
			}

			if ( type.value === Constants.Z_FUNCTION_CALL ) {
				return props.objectValue[ Constants.Z_FUNCTION_CALL_FUNCTION ];
			}

			// If type is empty string, return undefined value
			return type.value || undefined;
		} );

		/**
		 * Returns whether the value for this object is terminal
		 *
		 * @return {boolean}
		 */
		const isValueTerminal = computed( () => typeof value.value !== 'object' );

		/**
		 * Returns whether the value for this object is unset.
		 *
		 * @return {boolean}
		 */
		const isValueUnset = computed( () => value.value === undefined );

		/**
		 * If the value of this object is not terminal, returns
		 * the key to build the recursive z-object-to-string.
		 *
		 * @return {string|undefined}
		 */
		const valueKey = computed( () => {
			if ( type.value === Constants.Z_FUNCTION_CALL ) {
				return Constants.Z_FUNCTION_CALL_FUNCTION;
			}
			if ( isWikifunctionsReference.value ) {
				return Constants.Z_WIKIFUNCTIONS_REFERENCE_ID;
			}
			return Constants.Z_OBJECT_TYPE;
		} );

		// Renderer data
		/**
		 * Return the renderer function Zid, if any.
		 * Else returns undefined.
		 * A Z96 shows the label of its object instead, without
		 * a call to its renderer.
		 *
		 * @return {string|undefined}
		 */
		const rendererZid = computed( () => ( isWikifunctionsReference.value ?
			undefined :
			store.getRendererZid( type.value )
		) );

		/**
		 * Returns whether the value for this object is a string
		 * successfully rendered with a render/display function.
		 *
		 * @return {boolean}
		 */
		const isValueRendered = computed( () => rendererZid.value && !rendererError.value );

		/**
		 * Trigger the call to the Renderer function for this type
		 * passing the current object values, and set the returned string
		 * in the local renderedValue variable.
		 */
		const generateRenderedValue = async () => {
			if ( !rendererZid.value ) {
				return;
			}

			rendererRunning.value = true;
			rendererError.value = false;
			renderedValue.value = i18n( 'wikilambda-string-renderer-running' ).text();

			try {
				const data = await store.runRenderer( {
					rendererZid: rendererZid.value,
					zobject: hybridToCanonical( props.objectValue ),
					zlang: store.getUserLangZid
				} );
				const response = data.response[ Constants.Z_RESPONSEENVELOPE_VALUE ];
				if ( response === Constants.Z_VOID || getZObjectType( response ) !== Constants.Z_STRING ) {
					rendererError.value = true;
				} else {
					renderedValue.value = response;
					rendererError.value = false;
				}
			} catch ( e ) {
				rendererError.value = true;
			} finally {
				rendererRunning.value = false;
			}
		};

		// Children data
		/**
		 * If the represented object has children, returns the keys
		 * so that we can render one z-object-to-string component
		 * for each one. Children are listed after the main object
		 * value, in parenthesis, and separated with a comma between
		 * them.
		 * We render children in two cases:
		 * * It is a function call. E.g. function_name( input_one, input_two )
		 * * It is a type wiht no ad-hoc rendering. E.g. type_name( key_one, key_two )
		 *
		 * @return {Array}
		 */
		const childKeys = computed( () => {
			const isTerminalType = [
				Constants.Z_ARGUMENT_REFERENCE,
				Constants.Z_HTML_FRAGMENT,
				Constants.Z_REFERENCE,
				Constants.Z_STRING
			].includes( type.value );

			// It will have no children in parenthesis when either:
			// * The object is one of these types: string, reference, arg reference or html
			// * The object is a wikidata entity
			// * The object is a commons media or a wikifunctions object reference
			// * The object has a successfully rendered value
			if (
				isTerminalType ||
				isWikidataTerminal.value ||
				isCommonsType.value ||
				isWikifunctionsReference.value ||
				isValueRendered.value
			) {
				return [];
			}

			// Function calls have their arguments as children:
			if ( type.value === Constants.Z_FUNCTION_CALL ) {
				return getZFunctionCallArgumentKeys( props.objectValue );
			}

			// Everything else will be nested down their object keys (except Z1K1):
			return Object.keys( props.objectValue )
				.filter( ( k ) => ( k !== Constants.Z_OBJECT_TYPE ) );
		} );

		// Display data
		// Bind the tokens, because ResourceLoader trims spaces in template elements.
		const commaSeparator = ', ';
		const openParenToken = '\u00A0( ';
		const closeParenToken = '\u00A0)';
		const statementSeparator = ' - ';

		/**
		 * Whether a ZObject child needs a trailing comma given its index
		 *
		 * @param {number} index
		 * @return {boolean}
		 */
		const hasComma = ( index ) => ( index + 1 ) < childKeys.value.length;

		/**
		 * Returns the icon that precedes the object value, if any.
		 * Else, returns undefined.
		 *
		 * @return {string|undefined}
		 */
		const icon = computed( () => {
			if ( isWikidataType.value ) {
				return wikidataIconSvg;
			}
			if ( isCommonsType.value ) {
				return icons.cdxIconImage;
			}
			if ( isWikifunctionsReference.value ) {
				return wikifunctionsIconSvg;
			}
			if ( type.value === Constants.Z_ARGUMENT_REFERENCE ) {
				return icons.cdxIconFunctionArgument;
			}
			if ( type.value === Constants.Z_HTML_FRAGMENT ) {
				return icons.cdxIconMarkup;
			}
			return undefined;
		} );

		/**
		 * Returns the link to the object if it has any.
		 *
		 * @return {string|undefined}
		 */
		const link = computed( () => {
			if ( !isValueTerminal.value ) {
				// If non terminal value, exit early
				return;
			}

			if ( isWikidataType.value ) {
				return store.getWikidataEntityUrl( wikidataType.value, wikidataEntityId.value );
			}

			if ( isCommonsType.value ) {
				return store.getCommonsMediaDescriptionUrl( commonsMediaId.value );
			}

			if ( isWikifunctionsReference.value && !isValidZidFormat( wikifunctionsReferenceZid.value ) ) {
				return;
			}

			return urlUtils.generateViewUrl( {
				langCode: store.getUserLangCode,
				zid: value.value
			} );
		} );

		/**
		 * Returns whether the object represented should link to somewhere
		 * or not. Only non-blank terminal strings don't have a link.
		 *
		 * @return {boolean|undefined}
		 */
		const showLink = computed( () => {
			if ( !isValueTerminal.value ) {
				// If non terminal value, exit early
				return;
			}

			return (
				!!link.value &&
				type.value !== Constants.Z_STRING &&
				type.value !== Constants.Z_ARGUMENT_REFERENCE &&
				!isValueRendered.value
			);
		} );

		/**
		 * Returns a type-dependent placeholder to be printed in
		 * cases of undefined values.
		 * * In edit mode: shows call to action "Select <Type>"
		 * * In read mode: shows the name of the type "<Type>"
		 *
		 * @return {string|undefined}
		 */
		const placeholder = computed( () => {
			if ( !isValueTerminal.value ) {
				// If non terminal value, exit early
				return;
			}

			let missingType = type.value;
			if ( missingType === Constants.Z_FUNCTION_CALL ) {
				missingType = Constants.Z_FUNCTION;
			}
			if ( Constants.RESOLVER_TYPES.includes( missingType ) ) {
				missingType = store.getExpectedTypeOfKey( key.value );
			}
			if ( isWikidataType.value ) {
				missingType = wikidataType.value;
			}
			if ( isCommonsType.value ) {
				missingType = Constants.Z_COMMONS_MEDIA_REFERENCE;
			}

			const data = store.getLabelData( missingType || Constants.Z_OBJECT );
			const ctaMessage = i18n( 'wikilambda-zobject-to-string-select-object', data.label ).text();
			return props.edit ? LabelData.fromString( ctaMessage ) : data;
		} );

		/**
		 * Returns the LabelData object for this object:
		 * * When value is unset, we generate a placeholder (edit or view)
		 * * When value is a set wikidata entity, we build the label for the wikidata Id
		 * * Else, we generate the label for the value
		 * We must make sure that labelData is always set
		 *
		 * @return {LabelData}
		 */
		const labelData = computed( () => {
			let data;

			if ( isValueUnset.value ) {
				data = placeholder.value;
			} else if ( isWikidataType.value && !!wikidataEntityId.value ) {
				data = wikidataLabelData.value;
			} else if ( isCommonsType.value && !!commonsMediaId.value ) {
				const commonsTitle = store.getCommonsMediaTitle( commonsMediaId.value );
				data = commonsTitle ? LabelData.fromString( commonsTitle ) : undefined;
			} else if ( isValueTerminal.value ) {
				data = store.getLabelData( value.value );
			}

			return data || store.getLabelData( type.value );
		} );

		/**
		 * Returns the text value to render when there's no link to show.
		 *
		 * @return {string|undefined}
		 */
		const textValue = computed( () => {
			if ( type.value === Constants.Z_STRING ) {
				return i18n( 'quotation-marks', value.value ).text();
			}
			if ( rendererRunning.value ) {
				return i18n( 'wikilambda-string-renderer-running' ).text();
			}
			return renderedValue.value || labelData.value.label;
		} );

		/**
		 * Returns special class names for:
		 * * Text value showing ongoing rendering label
		 * * Label that contains an icon component
		 *
		 * @return {Object}
		 */
		const classNames = computed( () => ( {
			'ext-wikilambda-app-object-to-string__base-token--rendering': rendererRunning.value,
			'ext-wikilambda-app-object-to-string__base-token--with-icon': icon.value
		} ) );

		// Actions
		/**
		 * Emits event 'expand' when an unselected value is clicked.
		 * This will propagate the event till the nearest ZObjectKeyValue
		 * parent, who will set the expansion flag to true.
		 */
		function expand() {
			emit( 'expand', true );
		}

		// Watch
		/**
		 * Watch the rendererZid and whenever it's updated, generate the
		 * rendered value, in case the initial generateRenderedValue call
		 * is called before the rendererZid has been fetched.
		 */
		watch( rendererZid, () => {
			generateRenderedValue();
		} );

		/**
		 * Watch the hasChildErrors computed property from the errorMixin
		 * and throw an expand event if a child field of the function call
		 * failed validation.
		 */
		watch( hasChildErrors, ( newValue, oldValue ) => {
			if ( oldValue === false && newValue === true ) {
				emit( 'expand', true );
			}
		} );

		/**
		 * Fetch the label of the object a Z96 references, also when
		 * the referenced ZID changes.
		 */
		watch( wikifunctionsReferenceZid, ( zid ) => {
			if ( isValidZidFormat( zid ) ) {
				store.fetchZids( { zids: [ zid ] } );
			}
		}, { immediate: true } );

		// Lifecycle
		onMounted( () => {
			generateRenderedValue();
			if ( isWikidataType.value ) {
				fetchWikidataEntity();
			}
			if ( isCommonsType.value && commonsMediaId.value ) {
				store.fetchCommonsMedia( { ids: [ commonsMediaId.value ] } );
			}
		} );

		// Return all properties and methods for the template
		return {
			childKeys,
			classNames,
			expand,
			hasComma,
			icon,
			isValueRendered,
			isValueTerminal,
			isValueUnset,
			isWikidataStatement,
			isWikidataType,
			labelData,
			link,
			commaSeparator,
			openParenToken,
			closeParenToken,
			showLink,
			statementKeys,
			statementSeparator,
			textValue,
			valueKey
		};
	}
} );
</script>

<style lang="less">
@import '../../ext.wikilambda.app.variables.less';

.ext-wikilambda-app-object-to-string {
	display: inline;

	.ext-wikilambda-app-object-to-string__label {
		color: @color-link;

		&--blank {
			color: @color-link-red;
		}
	}

	.ext-wikilambda-app-object-to-string__parent a,
	.ext-wikilambda-app-object-to-string__parent .ext-wikilambda-app-object-to-string__label,
	.ext-wikilambda-app-object-to-string__parent .ext-wikilambda-app-object-to-string__text {
		overflow-wrap: anywhere;
		word-break: normal;
		white-space: normal;
	}

	.ext-wikilambda-app-object-to-string__base-token {
		white-space: normal;

		// When the function token has an icon, we want to wrap the text normally
		// but the icon should be inline with the text.
		&--with-icon {
			white-space: nowrap;

			> span,
			> a {
				white-space: normal;
			}
		}

		&--rendering {
			color: @color-placeholder;
		}
	}

	.ext-wikilambda-app-object-to-string__open-paren,
	.ext-wikilambda-app-object-to-string__close-paren {
		color: @color-subtle;
		white-space: nowrap;
	}

	.ext-wikilambda-app-object-to-string__comma-token,
	.ext-wikilambda-app-object-to-string__statement-separator {
		color: @color-subtle;
		white-space: normal;
	}

	.ext-wikilambda-app-object-to-string__argument-token {
		display: inline;
	}

	.ext-wikilambda-app-object-to-string__blank {
		.cdx-mixin-link();
		border: 0;
		padding: 0;
		background: none;
		font-size: inherit;
	}

	.ext-wikilambda-app-object-to-string__icon.cdx-icon {
		padding-inline-end: @spacing-25;
		position: relative;
		top: -1px;
		vertical-align: middle;
	}
}

// In RTL UI, mixed-direction function labels and punctuation can reorder
// unexpectedly. Isolate each object-to-string run so neutral separators
// (commas/parentheses) stay with their local token sequence.
// This also makes sure param names of function calls stay in their natural direction.
[ dir='rtl' ] {
	.ext-wikilambda-app-object-to-string {
		unicode-bidi: isolate;
	}
}
</style>
