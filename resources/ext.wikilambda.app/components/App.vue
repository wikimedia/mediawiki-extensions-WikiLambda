<!--
	WikiLambda Vue interface module for generic ZObject manipulation.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<div id="ext-wikilambda-app" class="ext-wikilambda-app">
		<cdx-toast-container></cdx-toast-container>
		<span class="ext-wikilambda-app__copy-status" aria-live="polite">{{ copyAnnouncement }}</span>
		<template v-if="isInitialized && isAppSetup">
			<!-- Append wl- prefix to the router current view, to help reference component correctly -->
			<component :is="`wl-${ getCurrentView }`"></component>
		</template>
		<!-- Provide a nice error message when fetching zids or initializing the page fails  -->
		<cdx-message v-else-if="hasError" type="warning">
			{{ i18n( 'wikilambda-initialize-error' ).text() }}<br>
			<span v-i18n-html:wikilambda-renderer-error-footer-project-chat></span>
		</cdx-message>
		<span v-else>
			<cdx-progress-indicator>{{ i18n( 'wikilambda-loading' ).text() }}</cdx-progress-indicator>
		</span>
	</div>
</template>

<script>
const { defineComponent, inject, onMounted, ref, onErrorCaptured } = require( 'vue' );
const { storeToRefs } = require( 'pinia' );

const useClipboardManager = require( '../composables/useClipboardManager.js' );
const useMainStore = require( '../store/index.js' );
const { removeHashFromURL } = require( '../utils/urlUtils.js' );

// Views:
const AbstractView = require( '../views/Abstract.vue' );
const FunctionEditorView = require( '../views/FunctionEditor.vue' );
const FunctionEvaluatorView = require( '../views/FunctionEvaluator.vue' );
const FunctionViewerView = require( '../views/FunctionViewer.vue' );
const DefaultView = require( '../views/Default.vue' );

// Codex components:
const { CdxMessage, CdxProgressIndicator, CdxToastContainer } = require( '../../codex.js' );

module.exports = exports = defineComponent( {
	name: 'app',
	components: {
		'wl-abstract-view': AbstractView,
		'wl-function-evaluator-view': FunctionEvaluatorView,
		'wl-function-editor-view': FunctionEditorView,
		'wl-function-viewer-view': FunctionViewerView,
		'wl-default-view': DefaultView,
		'cdx-message': CdxMessage,
		'cdx-progress-indicator': CdxProgressIndicator,
		'cdx-toast-container': CdxToastContainer
	},
	setup() {
		const i18n = inject( 'i18n' );
		const store = useMainStore();
		const { isInitialized, getCurrentView } = storeToRefs( store );

		// State
		const isAppSetup = ref( false );
		const hasError = ref( false );

		// Initialization
		// Set up global clipboard manager for copyable elements
		const { copyAnnouncement } = useClipboardManager( {
			classNames: [
				'ext-wikilambda-viewpage-header__zid',
				'ext-wikilambda-editpage-header__zid',
				'ext-wikilambda-viewpage-header__qid',
				'ext-wikilambda-editpage-header__qid'
			]
		} );

		// Actions
		/**
		 * Loads the shared data and the current page's object,
		 * then shows the view for the URL.
		 */
		async function setupApp() {
			try {
				await store.prefetchData();
				await store.initializeView();
				store.evaluateUri();
				isAppSetup.value = true;
			} catch ( e ) {
				hasError.value = true;
			}
		}

		// Lifecycle
		onMounted( () => {
			store.fetchUserRights();
			setupApp();

			window.onpopstate = function ( event ) {
				/**
				 * Prevent reinitializing the view when there is a hash in the URL,
				 * this is most likely when using a a11y SkipLink.
				 */
				if ( window.location.hash && event.state === null ) {
					event.preventDefault();
					// Remove hash from url so it does not persist after navigation
					removeHashFromURL();
					return false;
				}

				// Reinitialize zObject if current page/zObject is new and user changes route
				if ( store.isCreateNewPage ) {
					store.initializeView()
						.then( () => store.evaluateUri() )
						.catch( () => {
						// Do nothing
						} );
					return;
				}

				// Reevaluate Uri
				store.evaluateUri();
			};
		} );

		onErrorCaptured( ( err, instance, info ) => {
			// TODO: we should probably log the error somewhere so we can investigate it
			// eslint-disable-next-line no-console
			console.error( 'Captured error:', err, info );
			hasError.value = true;
			return false;
		} );

		return {
			// Reactive store data
			getCurrentView,
			isInitialized,
			// Other data
			copyAnnouncement,
			hasError,
			i18n,
			isAppSetup
		};
	}
} );
</script>

<style lang="less">
@import 'mediawiki.mixins.less';

// No-JS messages are now in <noscript> tags, so no CSS hiding needed

.ext-wikilambda-app__copy-status {
	.mixin-screen-reader-text();
}
</style>
