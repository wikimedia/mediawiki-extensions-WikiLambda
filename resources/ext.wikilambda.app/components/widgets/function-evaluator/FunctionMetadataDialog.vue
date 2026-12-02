<!--
	WikiLambda Vue component for the Function Metadata Dialog.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<cdx-dialog
		class="ext-wikilambda-app-function-metadata-dialog"
		:title="i18n( 'wikilambda-functioncall-metadata-accessible-title' ).text()"
		:open="open"
		use-close-button
		@update:open="closeDialog"
	>
		<!-- Dialog Header -->
		<template #header>
			<wl-custom-dialog-header @close-dialog="closeDialog">
				{{ i18n( 'wikilambda-function-evaluator-result-details' ).text() }}
				<template v-if="headerText" #subtitle>
					<span :lang="headerText.langCode" :dir="headerText.langDir">
						{{ headerText.label }}
					</span>
				</template>
				<template #extra>
					<div class="ext-wikilambda-app-function-metadata-dialog__helplink">
						<cdx-icon :icon="iconHelpNotice"></cdx-icon>
						<a
							:title="i18n( 'wikilambda-helplink-tooltip' ).text()"
							:href="parsedMetaDataHelpLink"
							target="_blank">
							{{ i18n( 'wikilambda-helplink-button' ).text() }}
						</a>
					</div>
				</template>
			</wl-custom-dialog-header>
		</template>

		<!-- Dialog Body -->
		<div v-if="apiErrors.length > 0" class="ext-wikilambda-app-function-metadata-dialog__body">
			<cdx-message
				v-for="( error, index ) in apiErrors"
				:key="'dialog-error-' + index"
				class="ext-wikilambda-metadata-dialog-errors"
				:type="error.type"
			>
				<wl-safe-message :error="error"></wl-safe-message>
			</cdx-message>
		</div>
		<div v-else class="ext-wikilambda-app-function-metadata-dialog__body">
			<cdx-message v-if="hasMetadataErrors">
				<div v-i18n-html:wikilambda-functioncall-metadata-errors-debug-hint></div>
			</cdx-message>
			<cdx-field
				v-if="hasNestedMetadata"
				class="ext-wikilambda-app-function-metadata-dialog__select-block">
				<cdx-select
					:selected="selectedMetadataPath"
					class="ext-wikilambda-app-function-metadata-dialog__select"
					:class="selectedMenuItemClass"
					:menu-items="functionMenuItems"
					@update:selected="setSelectedMetadata"
				></cdx-select>
				<template #label>
					{{ i18n( 'wikilambda-functioncall-metadata-select-label' ).text() }}
				</template>
			</cdx-field>

			<cdx-accordion
				v-for="( section, sectionIndex ) in sections"
				:key="sectionIndex"
				:open="section.open"
			>
				<template #title>
					{{ section.title }}
				</template>
				<template #description>
					<!-- Description can be string, ErrorData, or LabelData -->
					<wl-safe-message
						v-if="isErrorData( section.description )"
						:error="section.description"
					></wl-safe-message>
					<span
						v-else-if="isLabelData( section.description )"
						:lang="section.description.langCode"
						:dir="section.description.langDir"
					>{{ section.description.labelOrUntitled }}</span>
					<!-- Isolate the value, so that a value such as "70 ms" keeps its order on RTL pages -->
					<bdi v-else>{{ section.description }}</bdi>
				</template>
				<template v-if="section.content.length">
					<ul class="ext-wikilambda-app-function-metadata-dialog__content">
						<wl-function-metadata-item
							v-for="( item, itemIndex ) in section.content"
							:key="`item-${ itemIndex }`"
							:key-string="`item-${ itemIndex }`"
							:item="item"
						></wl-function-metadata-item>
					</ul>
					<div
						v-if="section.action || section.link"
						class="ext-wikilambda-app-function-metadata-dialog__action"
					>
						<cdx-button
							v-if="section.action"
							class="ext-wikilambda-app-function-metadata-dialog__link"
							:action="section.action.action"
							:weight="section.action.weight"
							@click="section.action.callback"
						>
							{{ section.action.label }}
						</cdx-button>
						<a
							v-if="section.link"
							:href="section.link.url"
							target="_blank"
							class="ext-wikilambda-app-function-metadata-dialog__link"
						>
							{{ section.link.label }}
							<cdx-icon
								:icon="iconLinkExternal"
								class="ext-wikilambda-app-function-metadata-dialog__link-icon"
							></cdx-icon>
						</a>
					</div>
				</template>
			</cdx-accordion>
		</div>
	</cdx-dialog>
</template>

<script>
const { computed, defineComponent, inject, ref } = require( 'vue' );

const Constants = require( '../../../Constants.js' );
const { metadataKeys, getStringValue, toRelativeTime, getListOfIds } = require( '../../../utils/metadataUtils.js' );
const LabelData = require( '../../../store/classes/LabelData.js' );
const ErrorData = require( '../../../store/classes/ErrorData.js' );
const useMainStore = require( '../../../store/index.js' );
const { extractErrorData, extractWarningsData, escapeHtml } = require( '../../../utils/errorUtils.js' );
const { isGlobalKey, isValidZidFormat } = require( '../../../utils/typeUtils.js' );
const { extractZIDs } = require( '../../../utils/schemata.js' );
const urlUtils = require( '../../../utils/urlUtils.js' );
const icons = require( '../../../../lib/icons.json' );

// Widget components
const FunctionMetadataItem = require( './FunctionMetadataItem.vue' );
// Base components
const CustomDialogHeader = require( '../../base/CustomDialogHeader.vue' );
const SafeMessage = require( '../../base/SafeMessage.vue' );
// Codex components
const {
	CdxAccordion,
	CdxButton,
	CdxDialog,
	CdxField,
	CdxIcon,
	CdxMessage,
	CdxSelect
} = require( '../../../../codex.js' );

module.exports = exports = defineComponent( {
	name: 'wl-function-metadata-dialog',
	components: {
		'cdx-accordion': CdxAccordion,
		'cdx-button': CdxButton,
		'cdx-dialog': CdxDialog,
		'cdx-field': CdxField,
		'cdx-icon': CdxIcon,
		'cdx-message': CdxMessage,
		'cdx-select': CdxSelect,
		'wl-custom-dialog-header': CustomDialogHeader,
		'wl-function-metadata-item': FunctionMetadataItem,
		'wl-safe-message': SafeMessage
	},
	props: {
		open: {
			type: Boolean,
			required: true,
			default: false
		},
		headerText: {
			type: LabelData,
			required: false,
			default: undefined
		},
		metadata: {
			type: Object,
			required: false,
			default: undefined
		},
		errorId: {
			type: String,
			required: false,
			default: undefined
		},
		hasChosenImplementation: {
			type: Boolean,
			required: false,
			default: false
		},
		/**
		 * Whether the parent can run this test result again with the latest data, i.e. it is
		 * the result of a saved test against a saved implementation (T445800)
		 */
		canFreshenTest: {
			type: Boolean,
			required: false,
			default: false
		}
	},
	emits: [ 'close-dialog', 'freshen-result' ],
	setup( props, { emit } ) {
		const i18n = inject( 'i18n' );
		const store = useMainStore();

		// Constants
		const iconHelpNotice = icons.cdxIconHelpNotice;
		const iconLinkExternal = icons.cdxIconLinkExternal || icons.cdxIconLink;
		const stateIcons = {
			pass: icons.cdxIconSuccess,
			warn: icons.cdxIconAlert,
			fail: icons.cdxIconError
		};

		// State
		const selectedMetadataPath = ref( '0' );

		// Metadata
		/**
		 * Returns the available keys present in the given metadata object
		 *
		 * @param {Object} metadata
		 * @return {Map|undefined}
		 */
		function getKeyValues( metadata ) {
			// TODO (T368531) Checking typeof metadata as a safeguard;
			// metadata should always be an object.
			if ( !metadata || ( typeof metadata !== 'object' ) ) {
				return undefined;
			}

			const benjamin = metadata[ Constants.Z_TYPED_OBJECT_ELEMENT_1 ];
			// TODO (T368531) Checking benjamin as a safeguard;
			// benjamin should always exist and be a list.
			if ( !benjamin || !Array.isArray( benjamin ) ) {
				return undefined;
			}

			const items = benjamin.slice( 1 );
			return new Map( items.map( ( pair ) => [
				pair[ Constants.Z_TYPED_OBJECT_ELEMENT_1 ],
				pair[ Constants.Z_TYPED_OBJECT_ELEMENT_2 ]
			] ) );
		}

		/**
		 * Returns the metadata collection for the selected function
		 * call metadata Id.
		 *
		 * @param {Object} metadata
		 * @param {string} selectedPath
		 * @param {number} index
		 * @param {Array} path
		 * @return {Object|undefined}
		 */
		function findMetadata( metadata, selectedPath, index = 0, path = [] ) {
			const metadataKeyValues = getKeyValues( metadata );
			// TODO (T368531) Checking keyValues as a safeguard;
			// 1. keyValues should always exist
			// 2. keyValues should not only contain a zObjectKey and no other metadata (T369625)
			if ( !metadataKeyValues || metadataKeyValues.size === 1 && metadataKeyValues.has( 'zObjectKey' ) ) {
				return undefined;
			}

			let nestedMetadata = metadataKeyValues.get( 'nestedMetadata' );

			path.push( index );
			const uniqueId = path.join( '-' );

			if ( uniqueId === selectedPath ) {
				return metadata;
			}

			if ( nestedMetadata ) {
				nestedMetadata = nestedMetadata.slice( 1 );
				for ( const i in nestedMetadata ) {
					const child = nestedMetadata[ i ];
					const found = findMetadata( child, selectedPath, i, path.slice() );
					if ( found ) {
						return found;
					}
				}
			}

			return undefined;
		}
		/**
		 * Returns whether the root level metadata object has
		 * nested metadata children.
		 *
		 * @return {boolean}
		 */
		const hasNestedMetadata = computed( () => {
			const metadataKeyValues = getKeyValues( props.metadata );
			return metadataKeyValues ? metadataKeyValues.has( 'nestedMetadata' ) : false;
		} );

		/**
		 * Returns the selected metadata collection given the
		 * currently selected function Call Id that identifies it.
		 * If no collection matches the Id, the parent metadata object
		 * is returned.
		 *
		 * @return {Object}
		 */
		const selectedMetadata = computed( () => {
			let selected;
			if ( hasNestedMetadata.value ) {
				selected = findMetadata( props.metadata, selectedMetadataPath.value );
			}
			return selected || props.metadata;
		} );

		/**
		 * Returns the available keys present in the metadata object
		 *
		 * @return {Map|undefined}
		 */
		const keyValues = computed( () => getKeyValues( selectedMetadata.value ) );

		// Help link
		/**
		 * Returns the parsed help link from the Metadata dialog
		 *
		 * @return {string}
		 */
		const parsedMetaDataHelpLink = computed( () => {
			const unformattedLink = i18n( 'wikilambda-metadata-help-link' ).text();
			return mw.internalWikiUrlencode( unformattedLink );
		} );

		// Errors
		/**
		 * Returns all api errors saved in the store by the errorId passed
		 * as a property. If none or errorId is undefined, returns emtpy array.
		 *
		 * @return {Array}
		 */
		const apiErrors = computed( () => props.errorId !== undefined ? store.getErrors( props.errorId ) : [] );

		/**
		 * Returns if there are any errors in the metadata
		 *
		 * @return {boolean}
		 */
		const hasMetadataErrors = computed( () => hasExplicitErrors( keyValues.value ) ||
			hasTestFailure( keyValues.value ) );

		/**
		 * Returns if there are explicit errors in the metadata
		 *
		 * @param {Map} kv The keyValues map to check
		 * @return {boolean}
		 */
		function hasExplicitErrors( kv ) {
			return !!kv.get( 'errors' );
		}

		/**
		 * Returns if there's a test failure (expected vs actual results differ)
		 *
		 * @param {Map} kv The keyValues map to check
		 * @return {boolean}
		 */
		function hasTestFailure( kv ) {
			const expectedResult = kv.get( 'expectedTestResult' );
			const actualResult = kv.get( 'actualTestResult' );

			if ( expectedResult && actualResult ) {
				const expectedValue = getStringValue( expectedResult );
				const actualValue = getStringValue( actualResult );
				return expectedValue !== actualValue;
			}

			return false;
		}

		/**
		 * Returns if there are any warnings in the metadata
		 *
		 * @param {Map} kv The keyValues map to check
		 * @return {boolean}
		 */
		function hasWarnings( kv ) {
			return extractWarningsData( kv.get( 'warnings' ) ).length > 0;
		}

		// Menu items
		/**
		 * Returns the state of the function call that the given metadata
		 * describes: 'fail' if it has errors, 'warn' if it only raised
		 * warnings, or else 'pass'.
		 *
		 * @param {Map} kv The keyValues map to check
		 * @return {string}
		 */
		function getCallState( kv ) {
			if ( hasExplicitErrors( kv ) || hasTestFailure( kv ) ) {
				return 'fail';
			}
			if ( hasWarnings( kv ) ) {
				return 'warn';
			}
			return 'pass';
		}

		/**
		 * Returns the array of menu items to feed the CdxSelect
		 * component. Each menu item identifies the metadata collection
		 * for a particular function call. The value that identifies
		 * the function call metadata Ids is created with the
		 * functionCall string and the orchestration start time, to
		 * distinguish between two function calls with the same name
		 * and arguments.
		 *
		 * @param {Object} metadata
		 * @param {number} depth
		 * @param {number} index
		 * @param {Array} path
		 * @return {Array}
		 */
		function generateFunctionMenuItems( metadata, depth = 1, index = 0, path = [] ) {
			const metadataKeyValues = getKeyValues( metadata );
			// TODO (T368531) Checking keyValues as a safeguard;
			// 1. keyValues should always exist.
			// 2. keyValues should not only contain a zObjectKey and no other metadata (T369625)
			if ( !metadataKeyValues || metadataKeyValues.size === 1 && metadataKeyValues.has( 'zObjectKey' ) ) {
				return [];
			}

			let functionCall = metadataKeyValues.get( 'zObjectKey' );
			let labelizedFunctionCall = i18n( 'wikilambda-editor-default-name' ).text();

			// If zObjectKey is not present, extract function Zid from implementationId
			if ( !functionCall ) {
				let implementationId = metadataKeyValues.get( 'implementationId' );
				implementationId = getStringValue( implementationId );
				functionCall = store.getFunctionZidOfImplementation( implementationId );
			}

			// If functionCall has any values, transform into human-readable labels
			if ( functionCall ) {
				const zids = extractZIDs( functionCall, true );
				labelizedFunctionCall = addSpacing( functionCall );
				zids.forEach( ( zid ) => {
					labelizedFunctionCall = labelizedFunctionCall.split( zid ).join( store.getLabelData( zid ).label );
				} );
			}

			path.push( index );
			const uniqueId = path.join( '-' );

			const nestedMetadata = metadataKeyValues.get( 'nestedMetadata' );
			const state = getCallState( metadataKeyValues );

			const menuItems = [ {
				label: labelizedFunctionCall,
				value: uniqueId,
				style: `--menuItemLevel: ${ depth };`,
				class: 'ext-wikilambda-app-function-metadata-dialog__menu-item ' +
					`ext-wikilambda-app-function-metadata-dialog__menu-item--${ state }`,
				icon: stateIcons[ state ],
				state
			} ];

			// Recursively create child menu items
			if ( nestedMetadata ) {
				nestedMetadata.slice( 1 ).forEach( ( child, i ) => {
					const childMenuItems = generateFunctionMenuItems( child, depth + 1, i, path.slice() );
					menuItems.push( ...childMenuItems );
				} );
			}

			return menuItems;
		}

		/**
		 * Adds spacing to function call strings for better readability
		 *
		 * @param {string} functionCall
		 * @return {string}
		 */
		function addSpacing( functionCall ) {
			let spaced = functionCall.split( '(' ).join( ' (' );
			spaced = spaced.split( ',' ).join( ', ' );
			return spaced;
		}

		/**
		 * @return {Array}
		 */
		const sections = computed( () => {
			if ( !props.open || !keyValues.value ) {
				return [];
			}
			return compileSections( metadataKeys );
		} );

		/**
		 * Returns the parent-level menuItems array for the dialog selector.
		 *
		 * @return {Array}
		 */
		const functionMenuItems = computed( () => ( hasNestedMetadata.value ?
			generateFunctionMenuItems( props.metadata ) : [] ) );

		/**
		 * Returns the class of the selected menuItem,
		 * to identify its passing/failing state.
		 *
		 * @return {string}
		 */
		const selectedMenuItemClass = computed( () => {
			const selectedMenuItem = functionMenuItems.value
				.find( ( menuItem ) => menuItem.value === selectedMetadataPath.value );
			return selectedMenuItem ?
				`ext-wikilambda-app-function-metadata-dialog__selected--${ selectedMenuItem.state }` :
				'';
		} );

		// Helpers
		/**
		 * Returns the URL for a given ZID
		 *
		 * @param {string} zid
		 * @return {string}
		 */
		function getUrl( zid ) {
			return urlUtils.generateViewUrl( { langCode: store.getUserLangCode, zid } );
		}

		/**
		 * Checks if the payload is an instance of ErrorData
		 *
		 * @param {*} payload
		 * @return {boolean}
		 */
		function isErrorData( payload ) {
			return payload instanceof ErrorData;
		}

		/**
		 * Checks if the payload is an instance of LabelData
		 *
		 * @param {*} payload
		 * @return {boolean}
		 */
		function isLabelData( payload ) {
			return payload instanceof LabelData;
		}

		/**
		 * Returns the error section summary. For explicit errors, this is
		 * the labelized error type. The full error message is in the body
		 * of the section, because links in the accordion header do not
		 * work (T439423).
		 *
		 * @return {ErrorData|string}
		 */
		function getErrorSummary() {
			// Check for explicit errors first
			if ( hasExplicitErrors( keyValues.value ) ) {
				const errorData = extractErrorData( keyValues.value.get( 'errors' ) );
				return errorData ? store.getLabelData( errorData.errorType ).label : '';
			}

			// Check for test failure
			if ( hasTestFailure( keyValues.value ) ) {
				return ErrorData.buildErrorData( {
					errorMessageKey: 'wikilambda-functioncall-metadata-test-failure'
				} );
			}

			// Return None if there are no errors
			return ErrorData.buildErrorData( {
				errorMessageKey: 'wikilambda-functioncall-metadata-errors-none'
			} );
		}

		/**
		 * Returns an ad-hoc error message, which consists on the labelized
		 * error type, followed by the string arguments (if any) in parenthesis:
		 * <Error type label> (<1st arg label>: "<value>", ..., <nth arg label>: "<value>")
		 *
		 * E.g. 'Bad input format (expected format: "dd/m/yyyy", current value: "boo")'
		 *
		 * @param {Object} errorData
		 * @return {string}
		 */
		function buildDefaultErrorMessage( errorData ) {
			const colon = i18n( 'colon-separator' ).text();
			const comma = i18n( 'comma-separator' ).text();

			// Return labelized parent error type
			const title = store.getLabelData( errorData.errorType ).label;
			const args = [];
			for ( const arg of errorData.stringArgs ) {
				const key = store.getLabelData( arg.key ).label;
				// Keep plain text here; this message is rendered via Vue text interpolation,
				// so escaping now causes entity text (e.g. "&lt;") to appear to users.
				const value = i18n( 'quotation-marks', arg.value ).text();
				args.push( `${ key }${ colon }${ value }` );
			}
			const argblock = i18n( 'parentheses', args.join( comma ) ).text();
			return `${ title } ${ argblock }`;
		}

		/**
		 * Returns the warning section summary, which consists of the
		 * labelized type of every raised warning:
		 * <1st warning type label>, ..., <nth warning type label>
		 *
		 * @return {string}
		 */
		function getWarningsSummary() {
			const comma = i18n( 'comma-separator' ).text();
			return extractWarningsData( keyValues.value.get( 'warnings' ) )
				.map( ( warning ) => store.getLabelData( warning.errorType ).label )
				.join( comma );
		}

		/**
		 * Returns the implementation section summary
		 *
		 * @return {LabelData|string}
		 */
		function getImplementationSummary() {
			const implementationId = keyValues.value.get( 'implementationId' );
			const zid = getStringValue( implementationId );
			return isValidZidFormat( zid ) ? store.getLabelData( zid ) : '';
		}

		/**
		 * Returns the function calls section summary, e.g. "3104 calls, 40 Functions".
		 * Includes the call total and the Function count, each only if present.
		 *
		 * @return {string}
		 */
		function getFunctionCallsSummary() {
			const comma = i18n( 'comma-separator' ).text();
			const total = keyValues.value.get( 'functionCallTotal' );
			const distinctFunctions = keyValues.value.get( 'functionCallDistinctFunctions' );
			const summaryParts = [];
			if ( total !== undefined ) {
				summaryParts.push( i18n(
					'wikilambda-functioncall-metadata-function-calls-summary-calls',
					getStringValue( total )
				).text() );
			}
			if ( distinctFunctions !== undefined ) {
				summaryParts.push( i18n(
					'wikilambda-functioncall-metadata-function-calls-summary-functions',
					getStringValue( distinctFunctions )
				).text() );
			}
			return summaryParts.join( comma );
		}

		/**
		 * Returns the summary for the caching info section:
		 * * The call is fresh (functionCallFreshResult key is present)
		 * * The call is fresh, but it used cached Wikidata entities (cachedWikidataEntities
		 *   key is present, and no key with a cache timestamp is present) (T440536)
		 * * Else, the call result came from the cache
		 *
		 * Test metadata does not have the functionCallCachedOn and functionCallFreshResult keys,
		 * so we also check the keys with the test cache and freshness timestamps. A test result
		 * is fresh only when both its calls were newly generated with the latest data (T445782).
		 *
		 * @return {string}
		 */
		function getCachingSummary() {
			if ( keyValues.value.has( 'functionCallFreshResult' ) ) {
				return i18n( 'wikilambda-functioncall-metadata-fresh' ).text();
			}
			const cachedOnKeys = [
				'functionCallCachedOn',
				'testCallCachedOn',
				'validationCallCachedOn',
				'testResultCachedOn'
			];
			const isCachedResult = cachedOnKeys.some( ( key ) => keyValues.value.has( key ) );
			if ( !isCachedResult && keyValues.value.has( 'cachedWikidataEntities' ) ) {
				return i18n( 'wikilambda-functioncall-metadata-fresh-cached-entities' ).text();
			}
			const isFreshTestResult = keyValues.value.has( 'testCallFreshResult' ) &&
				keyValues.value.has( 'validationCallFreshResult' );
			if ( !isCachedResult && isFreshTestResult ) {
				return i18n( 'wikilambda-functioncall-metadata-fresh' ).text();
			}
			return i18n( 'wikilambda-functioncall-metadata-cached' ).text();
		}

		/**
		 * Returns the duration section summary
		 *
		 * @return {string}
		 */
		function getDurationSummary() {
			return keyValues.value.get( 'orchestrationDuration' );
		}

		/**
		 * Returns the CPU usage section summary
		 *
		 * @return {string}
		 */
		function getCpuUsageSummary() {
			return sumValuesWithUnit( [
				keyValues.value.get( 'orchestrationCpuUsage' ),
				keyValues.value.get( 'evaluationCpuUsage' )
			], 'ms' );
		}

		/**
		 * Returns the memory usage section summary
		 *
		 * @return {string}
		 */
		function getMemoryUsageSummary() {
			return sumValuesWithUnit( [
				keyValues.value.get( 'orchestrationMemoryUsage' ),
				keyValues.value.get( 'evaluationMemoryUsage' ),
				keyValues.value.get( 'executionMemoryUsage' )
			], 'MiB' );
		}

		/**
		 * Helper function to sum an array of values which
		 * are stringified numbers followed by their unit
		 *
		 * @param {Array} values
		 * @param {string} unit
		 * @return {string}
		 */
		function sumValuesWithUnit( values, unit ) {
			let total = 0;
			for ( let value of values ) {
				try {
					value = parseFloat( value.split( ' ' )[ 0 ] );
				} catch ( e ) {
					value = 0;
				}
				total += value;
			}
			return `${ total.toPrecision( 4 ) } ${ unit }`;
		}

		// Transform functions

		/**
		 * Transform method.
		 * Given an array of logs, return a renderable list.
		 *
		 * @param {Array} logs
		 * @return {string}
		 */
		function getDebugLogs( logs ) {
			if ( typeof logs === 'string' ) {
				return {
					type: Constants.METADATA_CONTENT_TYPE.TEXT,
					value: logs
				};
			}
			if ( Array.isArray( logs ) ) {
				const list = [];
				for ( const log of logs.slice( 1 ) ) {
					// TODO (T385176) Enable representation of non-string values
					const safeLog = escapeHtml( getStringValue( log ) );
					list.push( `<li>${ safeLog }</li>` );
					getStringValue( log );
				}
				return {
					type: Constants.METADATA_CONTENT_TYPE.HTML,
					value: `<ul>${ list.join( '' ) }</ul>`
				};
			}
			return undefined;
		}
		/**
		 * Transform method.
		 * Returns the linked label of the root error from the given
		 * key ('errors' or 'validateErrors'). Returns an object with
		 * the properties value and url, for the template to render a link.
		 *
		 * @param {Mixed} value
		 * @return {Object | undefined}
		 */
		function getErrorType( value ) {
			const data = extractErrorData( value );
			if ( data ) {
				const errorType = data.errorType;
				const errorLabelData = store.getLabelData( errorType );
				return {
					type: Constants.METADATA_CONTENT_TYPE.LINK,
					value: errorLabelData.label,
					lang: errorLabelData.langCode,
					dir: errorLabelData.langDir,
					url: getUrl( errorType )
				};
			}
			return undefined;
		}

		/**
		 * Transform method.
		 * Returns the error message of the root error. If the error type
		 * has a message (Z50K3), the error arguments replace its parameters.
		 * The message can contain HTML, so the template renders it with
		 * SafeMessage. Else, returns an ad-hoc message with the error type
		 * label and the error arguments.
		 *
		 * @param {Mixed} value
		 * @return {Object | undefined}
		 */
		function getErrorMessage( value ) {
			const data = extractErrorData( value );
			if ( !data ) {
				return undefined;
			}
			const parsedMessage = store.getHtmlErrorMessage( data.errorType, value );
			if ( parsedMessage ) {
				return {
					type: Constants.METADATA_CONTENT_TYPE.ERROR_MESSAGE,
					value: ErrorData.buildErrorData( { errorMessage: parsedMessage } )
				};
			}
			return {
				type: Constants.METADATA_CONTENT_TYPE.TEXT,
				value: buildDefaultErrorMessage( data )
			};
		}

		/**
		 * Transform method.
		 * Returns a safe HTML fragment with the content for the error
		 * string arguments. If there are any, the returned html will
		 * contain an unnumbered list, where each item contains the
		 * labelized key, followed by the value.
		 * If there are no string arguments to list, returns undefined.
		 *
		 * @param {Mixed} value
		 * @return {Object | undefined}
		 */
		function getErrorStringArgs( value ) {
			const data = extractErrorData( value );
			if ( data && data.stringArgs && data.stringArgs.length ) {
				const list = buildStringArgItems( data.stringArgs );
				return {
					type: Constants.METADATA_CONTENT_TYPE.HTML,
					value: `<ul>${ list.join( '' ) }</ul>`
				};
			}
			return undefined;
		}

		/**
		 * Returns the safe HTML list items for the given error or warning
		 * string arguments. Each item contains the labelized key, followed
		 * by the quoted value.
		 *
		 * @param {Array} stringArgs
		 * @return {Array}
		 */
		function buildStringArgItems( stringArgs ) {
			const list = [];
			const colon = i18n( 'colon-separator' ).text();
			for ( const arg of stringArgs ) {
				const key = store.getLabelData( arg.key );
				// SECURITY: Escape any HTML in the argument label
				const escapedLabel = escapeHtml( key.labelOrUntitled );
				const keySpan = `<span dir="${ key.langDir }" lang="${ key.langCode }">${ escapedLabel }</span>`;
				// SECURITY: Escape any HTML in the argument value
				const escapedArg = escapeHtml( arg.value );
				const quotedArg = i18n( 'quotation-marks', escapedArg ).text();
				list.push( `<li>${ keySpan }${ colon }${ quotedArg }</li>` );
			}
			return list;
		}

		/**
		 * Transform method.
		 * Returns a safe HTML fragment with the content for the sub-errors.
		 * If there are any, the returned html will contain an unnumbered
		 * list, where each item contains the labelized sub-error type.
		 * If there are no sub-errors to list, returns undefined.
		 *
		 * @param {Mixed} value
		 * @return {Object | undefined}
		 */
		function getErrorChildren( value ) {
			const data = extractErrorData( value );
			if ( data && data.children && data.children.length ) {
				const children = [];
				for ( const child of data.children ) {
					const e = store.getLabelData( child.errorType );
					// SECURITY: Escape any HTML in the error type label
					const escapedLabel = escapeHtml( e.label );
					const langAttrs = `dir="${ e.langDir }" lang="${ e.langCode }"`;
					// Only link the error type if it identifies a page
					const type = isValidZidFormat( child.errorType ) ?
						`<a href="${ getUrl( child.errorType ) }" ${ langAttrs }>${ escapedLabel }</a>` :
						`<span ${ langAttrs }>${ escapedLabel }</span>`;
					children.push( `<li>${ type }</li>` );
				}
				return {
					type: Constants.METADATA_CONTENT_TYPE.HTML,
					value: `<ul>${ children.join( '' ) }</ul>`
				};
			}
			return undefined;
		}

		/**
		 * Transform method.
		 * Returns a safe HTML fragment with the content for the raised
		 * warnings. If there are any, the returned html will contain an
		 * unnumbered list, where each item contains the labelized warning
		 * type, linked to its page, followed by the list of its string
		 * arguments (if any).
		 * If there are no warnings to list, returns undefined.
		 *
		 * @param {Mixed} value
		 * @return {Object | undefined}
		 */
		function getWarningsList( value ) {
			const items = [];
			for ( const warning of extractWarningsData( value ) ) {
				const labelData = store.getLabelData( warning.errorType );
				// SECURITY: Escape any HTML in the warning type label
				const escapedLabel = escapeHtml( labelData.label );
				const langAttrs = `dir="${ labelData.langDir }" lang="${ labelData.langCode }"`;
				// Only link the warning type if it identifies a page
				const type = isValidZidFormat( warning.errorType ) ?
					`<a href="${ getUrl( warning.errorType ) }" ${ langAttrs }>${ escapedLabel }</a>` :
					`<span ${ langAttrs }>${ escapedLabel }</span>`;
				const args = buildStringArgItems( warning.stringArgs );
				const argList = args.length ? `<ul>${ args.join( '' ) }</ul>` : '';
				items.push( `<li>${ type }${ argList }</li>` );
			}
			if ( !items.length ) {
				return undefined;
			}
			return {
				type: Constants.METADATA_CONTENT_TYPE.HTML,
				value: `<ul>${ items.join( '' ) }</ul>`
			};
		}

		/**
		 * Transform method.
		 * Given the value of implementationId, returns the name of that
		 * implementation Id and its Url.
		 * If the implementationId is invalid, returns undefined.
		 *
		 * @param {Mixed} value
		 * @return {Object | undefined}
		 */
		function getImplementationLink( value ) {
			const zid = getStringValue( value );
			if ( isValidZidFormat( zid ) ) {
				const labelData = store.getLabelData( zid );
				return {
					type: Constants.METADATA_CONTENT_TYPE.LINK,
					value: labelData.labelOrUntitled,
					lang: labelData.langCode,
					dir: labelData.langDir,
					url: getUrl( zid )
				};
			}
			return undefined;
		}

		/**
		 * Transform method.
		 * Given the value of implementationType, the Z14 key of the
		 * implementation content (e.g. Z14K2), returns its label.
		 * Results cached before the orchestrator sent keys hold an
		 * English word instead, which is returned unchanged.
		 *
		 * @param {Mixed} value
		 * @return {Object|string}
		 */
		function getImplementationType( value ) {
			const key = getStringValue( value );
			if ( !isGlobalKey( key ) ) {
				return key;
			}
			const labelData = store.getLabelData( key );
			return {
				type: Constants.METADATA_CONTENT_TYPE.TEXT,
				value: labelData.label,
				lang: labelData.langCode,
				dir: labelData.langDir
			};
		}

		/**
		 * Transform method.
		 * Returns the raw zobject value for test results (expected/actual)
		 * with a special type flag to render it with the toggle component.
		 *
		 * @param {Mixed} value
		 * @return {Object}
		 */
		function getTestResultValue( value ) {
			return {
				type: Constants.METADATA_CONTENT_TYPE.ZOBJECT,
				value
			};
		}

		/**
		 * Transform method.
		 * Returns an HTML span with the function, implementation and test zids
		 * and the revision IDs used to generate the given test response.
		 *
		 * @param {string} key
		 * @return {Object}
		 */
		function getLinksOfTestKey( key ) {
			const links = key.split( ':' ).map( ( part ) => {
				const [ zid, revision ] = part.split( '#' );
				// SECURITY: Escape any HTML in the zid and the revision Id
				const text = escapeHtml( `${ zid } (revision ${ revision })` );
				// Only link the part if the zid identifies a page
				if ( !isValidZidFormat( zid ) ) {
					return `<span>${ text }</span>`;
				}
				const href = `${ getUrl( zid ) }?oldid=${ encodeURIComponent( revision ) }`;
				return `<a href="${ href }" target="_blank">${ text }</a>`;
			} );
			return {
				type: Constants.METADATA_CONTENT_TYPE.HTML,
				value: `<span>${ links.join( ', ' ) }</span>`
			};
		}

		/**
		 * Transform method.
		 * Returns a list of Wikidata item Qids, linked to their Wikidata pages.
		 *
		 * @param {Array} value
		 * @return {Object|string}
		 */
		function getListOfWikidataIds( value ) {
			return getListOfIds( value, {
				Q: store.getItemUrl,
				L: store.getLexemeUrl,
				P: store.getPropertyUrl,
				LF: store.getLexemeFormUrl,
				LS: store.getLexemeSenseUrl
			} );
		}

		const transforms = {
			getDebugLogs,
			getErrorChildren,
			getErrorMessage,
			getErrorStringArgs,
			getErrorType,
			getImplementationLink,
			getImplementationType,
			getLinksOfTestKey,
			getListOfWikidataIds,
			getStringValue,
			getTestResultValue,
			getWarningsList,
			toRelativeTime
		};

		/**
		 * Transforms metadata values based on the transform method specified
		 *
		 * @param {Object} item
		 * @return {Object|undefined}
		 */
		function getTransformedValue( item ) {
			let value = keyValues.value.get( item.key );

			if ( item.transform && transforms[ item.transform ] ) {
				value = transforms[ item.transform ]( value );
			}

			if ( !value ) {
				return undefined;
			}

			// Wrap in text object if value is still a string
			return ( typeof value === 'string' ) ?
				{ type: Constants.METADATA_CONTENT_TYPE.TEXT, value } :
				value;
		}

		/**
		 * Returns link configuration object for the implementation section.
		 *
		 * @return {Object|undefined}
		 */
		function getImplementationHelpLink() {
			if ( !props.hasChosenImplementation ) {
				return undefined;
			}
			return {
				type: 'link',
				label: i18n( 'wikilambda-functioncall-metadata-implementation-how-chosen' ).text(),
				url: i18n( 'wikilambda-functioncall-metadata-implementation-how-chosen-link' ).text()
			};
		}

		/**
		 * Returns help link configuration for the caching section
		 *
		 * @return {Object}
		 */
		function getFreshenHelpLink() {
			return {
				type: 'link',
				label: i18n( 'wikilambda-functioncall-metadata-cache-help-label' ).text(),
				url: i18n( 'wikilambda-functioncall-metadata-cache-help-link' ).text()
			};
		}

		/**
		 * Returns button configuration for the caching section.
		 *
		 * Freshen call to action must be shown when:
		 * * User has the appropriate rights (wikilambda-request-fresh-result)
		 * * There's cached content:
		 *   * either call result was retrieved from the cache (functionCallCachedOn key is present)
		 *   * or call was executed with cached wikidata items (cachedWikidataEntities key is present)
		 * * For a test result (T445800): the parent can run it again (canFreshenTest), and
		 *   it is not completely newly generated: its result was stored, or one of its calls
		 *   came from the cache, used cached Wikidata entities or was not stamped as fresh
		 *
		 * @return {Object|undefined}
		 */
		function getFreshenResultButton() {
			// Don't show freshen button if user has no rights
			if ( !store.userHasRight( 'wikilambda-request-fresh-result' ) ) {
				return undefined;
			}
			// Don't show freshen button if the metadata indicates the call was fresh
			if ( keyValues.value.has( 'functionCallFreshResult' ) ) {
				return undefined;
			}
			// For a test result, only when it can be run again, and it is not fresh already
			const testResultKeys = [
				'testCallCachedOn',
				'validationCallCachedOn',
				'testResultCachedOn',
				'testCallFreshResult',
				'validationCallFreshResult'
			];
			if ( testResultKeys.some( ( key ) => keyValues.value.has( key ) ) ) {
				const isNewlyGenerated = keyValues.value.has( 'testCallFreshResult' ) &&
					keyValues.value.has( 'validationCallFreshResult' ) &&
					[ 'testCallCachedOn', 'validationCallCachedOn', 'testResultCachedOn', 'cachedWikidataEntities' ]
						.every( ( key ) => !keyValues.value.has( key ) );
				if ( !props.canFreshenTest || isNewlyGenerated ) {
					return undefined;
				}
			}
			return {
				type: 'button',
				action: 'progressive',
				weight: 'quiet',
				label: i18n( 'wikilambda-functioncall-metadata-cache-freshen-button' ).text(),
				callback: freshenResult
			};
		}

		/**
		 * Emits event to execute the function call egain without
		 * returning or using cached data.
		 */
		function freshenResult() {
			emit( 'freshen-result' );
		}

		// Section compilation
		const descriptionMethods = {
			getErrorSummary,
			getWarningsSummary,
			getImplementationSummary,
			getFunctionCallsSummary,
			getCachingSummary,
			getDurationSummary,
			getCpuUsageSummary,
			getMemoryUsageSummary
		};

		const actionMethods = {
			getImplementationHelpLink,
			getFreshenHelpLink,
			getFreshenResultButton
		};

		/**
		 * Returns the compiled metadata sections. Each item in the
		 * array contains the following properties:
		 * * title: the section title
		 * * description (optional): the method name that returns the description
		 * * sections (optional): the array of subsections, or
		 * * keys (optional): the array of terminal keys
		 *
		 * @param {Array} sectionsConfig
		 * @return {Array}
		 */
		function compileSections( sectionsConfig ) {
			const metadata = [];
			for ( const key in sectionsConfig ) {
				const value = sectionsConfig[ key ];
				// Build section
				const section = {
					// possible message keys:
					// * wikilambda-functioncall-metadata-errors
					// * wikilambda-functioncall-metadata-warnings
					// * wikilambda-functioncall-metadata-implementation
					// * wikilambda-functioncall-metadata-function-calls
					// * wikilambda-functioncall-metadata-duration
					// * wikilambda-functioncall-metadata-orchestration
					// * wikilambda-functioncall-metadata-evaluation
					// * wikilambda-functioncall-metadata-cpu-usage
					// * wikilambda-functioncall-metadata-memory-usage
					// * wikilambda-functioncall-metadata-hostname
					// * wikilambda-functioncall-metadata-programming-langua
					title: i18n( value.title ).text(),
					content: ( 'sections' in value ) ?
						compileSections( value.sections ) :
						compileKeys( value.keys ),
					open: value.open || false,
					action: actionMethods[ value.action ] ? actionMethods[ value.action ]() : null,
					link: actionMethods[ value.link ] ? actionMethods[ value.link ]() : null
				};

				// We add section only if it has content
				if ( section.content.length > 0 ) {
					// Compute description if needed and description function is available
					const descriptionMethod = descriptionMethods[ value.description ];
					if ( descriptionMethod ) {
						section.description = descriptionMethod();
					}
					metadata.push( section );
				}
			}
			return metadata;
		}

		/**
		 * Returns the compiled terminal key-values for the metadata sections
		 * given an array of key specifications. Each item in the array contains
		 * the following properties:
		 * * title: the key title,
		 * * key: mapping to the key identifier from the metadata array
		 * * transform (optional): method name to transform the value
		 *
		 * @param {Array} keys
		 * @return {Array}
		 */
		function compileKeys( keys ) {
			const metadata = [];
			for ( const value of keys ) {
				if ( keyValues.value.has( value.key ) ) {
					const item = {
						// possible message keys:
						// * wikilambda-functioncall-metadata-errors-summary
						// * wikilambda-functioncall-metadata-errors-message
						// * wikilambda-functioncall-metadata-validator-errors-summary
						// * wikilambda-functioncall-metadata-expected-result
						// * wikilambda-functioncall-metadata-actual-result
						// * wikilambda-functioncall-metadata-execution-debug-logs
						// * wikilambda-functioncall-metadata-warnings-list
						// * wikilambda-functioncall-metadata-implementation-name
						// * wikilambda-functioncall-metadata-implementation-id
						// * wikilambda-functioncall-metadata-implementation-type
						// * wikilambda-functioncall-metadata-function-calls-most-called
						// * wikilambda-functioncall-metadata-function-calls-pairs
						// * wikilambda-functioncall-metadata-function-calls-total
						// * wikilambda-functioncall-metadata-function-calls-distinct-functions
						// * wikilambda-functioncall-metadata-duration
						// * wikilambda-functioncall-metadata-start-time
						// * wikilambda-functioncall-metadata-end-time
						// * wikilambda-functioncall-metadata-orchestration
						// * wikilambda-functioncall-metadata-evaluation
						// * wikilambda-functioncall-metadata-execution
						// * wikilambda-functioncall-metadata-programming-language-version
						title: i18n( value.title ).text(),
						data: getTransformedValue( value )
					};

					// If the data is available, add to metadata
					if ( item.data ) {
						metadata.push( item );
					}
				}
			}
			return metadata;
		}

		// Dialog actions
		/**
		 * Sets the selected metadata path
		 *
		 * @param {string} value
		 */
		function setSelectedMetadata( value ) {
			selectedMetadataPath.value = value;
		}

		/**
		 * Closes the dialog
		 */
		function closeDialog() {
			selectedMetadataPath.value = '0';
			emit( 'close-dialog' );
		}

		return {
			apiErrors,
			closeDialog,
			functionMenuItems,
			hasMetadataErrors,
			hasNestedMetadata,
			iconHelpNotice,
			iconLinkExternal,
			isErrorData,
			isLabelData,
			parsedMetaDataHelpLink,
			sections,
			selectedMetadataPath,
			selectedMenuItemClass,
			setSelectedMetadata,
			i18n
		};
	}
} );
</script>

<style lang="less">
@import '../../../ext.wikilambda.app.variables.less';

.ext-wikilambda-app-function-metadata-dialog {
	.ext-wikilambda-app-function-metadata-dialog__helplink {
		display: flex;
		align-items: center;
		gap: @spacing-25;
	}

	.ext-wikilambda-app-function-metadata-dialog__body {
		color: @color-base;
	}

	.ext-wikilambda-app-function-metadata-dialog__content {
		padding: 0;
		list-style-position: inside;
	}

	.ext-wikilambda-app-function-metadata-dialog__select-block {
		padding-bottom: @spacing-100;
	}

	.ext-wikilambda-app-function-metadata-dialog__select {
		width: 100%;
	}

	.ext-wikilambda-app-function-metadata-dialog__selected {
		&--pass {
			.cdx-icon {
				color: @color-success;
			}
		}

		&--warn {
			.cdx-icon {
				color: @color-warning;
			}
		}

		&--fail {
			.cdx-icon {
				color: @color-destructive;
			}
		}
	}

	.ext-wikilambda-app-function-metadata-dialog__menu-item {
		--spacing-75: @spacing-75;
		padding-left: ~'calc( var(--spacing-75) * var(--menuItemLevel) )';

		&--pass {
			.cdx-icon {
				color: @color-success;
			}
		}

		&--warn {
			.cdx-icon {
				color: @color-warning;
			}
		}

		&--fail {
			.cdx-icon {
				color: @color-destructive;
			}
		}
	}

	.ext-wikilambda-app-function-metadata-dialog__action {
		display: inline-flex;
		align-items: center;
		gap: @spacing-100;
		margin-top: @spacing-50;
	}

	.ext-wikilambda-app-function-metadata-dialog__link {
		display: inline-flex;
		align-items: center;
		gap: @spacing-25;
		margin-top: @spacing-50;
	}

	.ext-wikilambda-app-function-metadata-dialog__link-icon {
		color: inherit;
	}
}
</style>
