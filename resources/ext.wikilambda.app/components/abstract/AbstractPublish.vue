<!--
	WikiLambda Vue component for publishing Abstract content.
	Shown only in edit mode. Contains the Publish button and dialogs.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<div class="ext-wikilambda-app-abstract-publish">
		<cdx-button
			class="ext-wikilambda-app-abstract-publish__publish"
			action="progressive"
			weight="primary"
			:disabled="( !isDirty && !revertToEdit ) || isReordering"
			@click.stop="waitAndHandlePublish"
		>
			{{ i18n( 'wikilambda-publishnew' ).text() }}
		</cdx-button>
		<wl-publish-dialog
			:show-dialog="showPublishDialog"
			:initial-summary="initialSummary"
			:custom-legal-text="i18n( 'wikimedia-copyrightwarning-ccbysa40only' ).parse()"
			:submit-action="submitAction"
			:success-callback="successCallback"
			:error-callback="errorCallback"
			@close-dialog="onClosePublishDialog"
			@before-exit="removeListeners"
		>
			<div ref="captchaContainer"></div>
		</wl-publish-dialog>
		<wl-leave-editor-dialog
			:show-dialog="showLeaveEditorDialog"
			:continue-callback="leaveEditorCallback"
			@close-dialog="closeLeaveDialog"
			@before-exit="removeListeners"
		></wl-leave-editor-dialog>
	</div>
</template>

<script>
const { computed, defineComponent, inject, ref } = require( 'vue' );
const { storeToRefs } = require( 'pinia' );

const Constants = require( '../../Constants.js' );
const useEventLog = require( '../../composables/useEventLog.js' );
const useLeaveEditorDialog = require( '../../composables/useLeaveEditorDialog.js' );
const usePublish = require( '../../composables/usePublish.js' );
const useMainStore = require( '../../store/index.js' );
const { getNestedProperty } = require( '../../utils/miscUtils.js' );
const ApiError = require( '../../store/classes/ApiError.js' );

// Dialog components
const LeaveEditorDialog = require( '../widgets/publish/LeaveEditorDialog.vue' );
const PublishDialog = require( '../widgets/publish/PublishDialog.vue' );
// Codex components
const { CdxButton } = require( '../../../codex.js' );

module.exports = exports = defineComponent( {
	name: 'wl-abstract-publish',
	components: {
		'cdx-button': CdxButton,
		'wl-leave-editor-dialog': LeaveEditorDialog,
		'wl-publish-dialog': PublishDialog
	},
	setup() {
		const i18n = inject( 'i18n' );
		const store = useMainStore();
		const { isDirty } = storeToRefs( store );
		const { submitInteraction } = useEventLog();

		// Leave editor dialog
		const {
			closeLeaveDialog,
			leaveEditorCallback,
			removeListeners,
			showLeaveEditorDialog
		} = useLeaveEditorDialog( {
			isDirty,
			onBeforeLeave: submitCancelInteraction
		} );

		/**
		 * Submit cancel interaction metric for event logging.
		 */
		function submitCancelInteraction() {
			submitInteraction( 'cancel', store.getInteractionData );
		}

		// In reorder mode, the new order is not in the store yet, so a publish
		// would save the old order
		const isReordering = computed( () => !!store.getReorderingSection );

		// Publish button and dialog state
		const {
			closePublishDialog,
			initialSummary,
			revertToEdit,
			showPublishDialog,
			waitAndHandlePublish
		} = usePublish( {
			validate: () => {
				// Clear global and validation (field) errors:
				store.clearErrors( Constants.STORED_OBJECTS.MAIN );
				store.clearValidationErrors( Constants.STORED_OBJECTS.ABSTRACT );
				return store.validateAbstractWikiContent();
			}
		} );

		// ConfirmEdit CAPTCHA, made only when the server asks for one
		const captchaContainer = ref( null );
		let captchaWidget = null;

		function onClosePublishDialog() {
			// The dialog removes the CAPTCHA container when it closes.
			captchaWidget = null;
			closePublishDialog();
		}

		async function submitAction( { summary } ) {
			const captcha = captchaWidget ?
				await captchaWidget.getCaptchaDataForSubmission() :
				undefined;
			return store.submitAbstractWikiContent( { summary, captcha } );
		}

		/**
		 * Shows the CAPTCHA that the server asks for, or gets a new token
		 * for the CAPTCHA that is already shown.
		 *
		 * @param {Object|undefined} captchaData The captcha data of the failed edit
		 * @return {Promise}
		 */
		async function updateCaptcha( captchaData ) {
			if ( !captchaWidget ) {
				if ( !captchaData ) {
					return;
				}
				await mw.loader.using( 'ext.confirmEdit.CaptchaWidget' );
				captchaWidget = new mw.libs.confirmEdit.CaptchaWidget( {
					container: captchaContainer.value,
					interfaceName: 'abstractwikipedia'
				} );
			}
			await captchaWidget.updateForFailure( captchaData );
			if ( !captchaWidget.captchaRendered ) {
				await captchaWidget.renderCaptcha();
			}
		}

		/**
		 * @param {string} errorType
		 * @param {string} errorMessage
		 */
		function setPublishError( errorType, errorMessage ) {
			store.setError( {
				errorId: Constants.STORED_OBJECTS.MAIN,
				errorType,
				errorMessage
			} );
		}

		/**
		 * @param {ApiError|Error} error
		 * @return {Promise}
		 */
		function errorCallback( error ) {
			store.clearErrors( Constants.STORED_OBJECTS.MAIN );
			const unknownErrorMessage = i18n( 'wikilambda-unknown-save-error-message' ).text();

			const captchaData = getNestedProperty( error.response, 'edit.captcha' );
			if ( !captchaData ) {
				// Show the message of the action=edit API, if it is not internal
				setPublishError(
					Constants.ERROR_TYPES.ERROR,
					error.isInternalApiError || !error.message ? unknownErrorMessage : error.message
				);
			}

			return updateCaptcha( captchaData ).then( () => {
				if ( captchaData ) {
					setPublishError(
						Constants.ERROR_TYPES.WARNING,
						i18n( 'hcaptcha-visual-editor-error-handler-warning' ).text()
					);
				}
			} ).catch( () => {
				captchaWidget = null;
				store.clearErrors( Constants.STORED_OBJECTS.MAIN );
				setPublishError( Constants.ERROR_TYPES.ERROR, unknownErrorMessage );
			} );
		}

		function successCallback( response ) {
			const pageUrl = new mw.Title( response.title ).getUrl();
			const linkUrl = new URL( pageUrl, window.location.origin );
			window.location.href = linkUrl;
		}

		return {
			captchaContainer,
			errorCallback,
			closeLeaveDialog,
			onClosePublishDialog,
			initialSummary,
			isDirty,
			isReordering,
			leaveEditorCallback,
			removeListeners,
			revertToEdit,
			showLeaveEditorDialog,
			showPublishDialog,
			submitAction,
			successCallback,
			waitAndHandlePublish,
			i18n
		};
	}
} );
</script>
