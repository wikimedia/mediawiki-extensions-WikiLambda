<!--
	WikiLambda Vue component for a fragment in the reorder mode of an Abstract
	Content section: a compact card with the generated text or the state of its
	render, the function call of the fragment on one line, and a large drag
	handle. A tap on the card selects it, so that the section can move it with
	buttons. A long press on the card also starts a drag, so that a swipe on it
	still scrolls the page.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<div
		class="ext-wikilambda-app-abstract-content-reorder-card"
		:class="{
			'ext-wikilambda-app-abstract-content-reorder-card--dragged': dragged,
			'ext-wikilambda-app-abstract-content-reorder-card--selected': selected
		}"
	>
		<button
			type="button"
			class="ext-wikilambda-app-button-reset
				ext-wikilambda-app-abstract-content-reorder-card__summary"
			:aria-pressed="selected ? 'true' : 'false'"
			@click="$emit( 'select' )"
			@pointerdown="$emit( 'holdstart', $event )"
		>
			<img
				v-if="thumbnailSrc"
				class="ext-wikilambda-app-abstract-content-reorder-card__thumbnail"
				:src="thumbnailSrc"
				alt=""
				draggable="false"
			>
			<div class="ext-wikilambda-app-abstract-content-reorder-card__text">
				<span
					v-if="status === 'html' && title"
					class="ext-wikilambda-app-abstract-content-reorder-card__title"
					:lang="titleLanguage.langCode"
					:dir="titleLanguage.langDir"
				>{{ title }}</span>
				<span
					v-else-if="status === 'missing'"
					class="ext-wikilambda-app-abstract-content-reorder-card__missing"
				>{{ missingLabel }}</span>
				<cdx-progress-indicator
					v-else-if="status === 'loading'"
					class="ext-wikilambda-app-abstract-content-reorder-card__loading"
				>
					{{ i18n( 'wikilambda-loading' ).text() }}
				</cdx-progress-indicator>
				<!-- The card takes the tap, so the message shows as plain text. A
				message is not always an error: a busy rendering service is a
				notice. -->
				<span
					v-else-if="status === 'error'"
					class="ext-wikilambda-app-abstract-content-reorder-card__message"
					:class="`ext-wikilambda-app-abstract-content-reorder-card__message--${ fragmentError.type }`"
				>
					<cdx-icon :icon="messageIcon" size="small"></cdx-icon>
					<span
						class="ext-wikilambda-app-abstract-content-reorder-card__message-text"
					>{{ messageText }}</span>
				</span>
				<span class="ext-wikilambda-app-abstract-content-reorder-card__function">
					<wl-z-object-to-string
						:key-path="keyPath"
						:object-value="fragment"
						:edit="false"
						:plain="true"
					></wl-z-object-to-string>
				</span>
			</div>
		</button>
		<!-- The handle needs no accessible name: the move buttons of the
		section give the same moves to the keyboard. Safari on iOS starts a
		text selection on a long press, unless the touch start stops it. -->
		<span
			class="ext-wikilambda-app-abstract-content-reorder-card__handle"
			aria-hidden="true"
			@pointerdown="$emit( 'dragstart', $event )"
			@touchstart.prevent
		>
			<cdx-icon :icon="iconDrag"></cdx-icon>
		</span>
	</div>
</template>

<script>
const { computed, defineComponent, inject } = require( 'vue' );

const Constants = require( '../../Constants.js' );
const useFragmentPreview = require( '../../composables/useFragmentPreview.js' );
const useMainStore = require( '../../store/index.js' );
const icons = require( '../../../lib/icons.json' );

// Type components
const ZObjectToString = require( '../types/ZObjectToString.vue' );
// Codex components
const { CdxIcon, CdxProgressIndicator } = require( '../../../codex.js' );

module.exports = exports = defineComponent( {
	name: 'wl-abstract-content-reorder-card',
	components: {
		'wl-z-object-to-string': ZObjectToString,
		'cdx-icon': CdxIcon,
		'cdx-progress-indicator': CdxProgressIndicator
	},
	props: {
		keyPath: {
			type: String,
			required: true
		},
		fragment: {
			type: Object,
			required: true
		},
		fragmentHash: {
			type: String,
			required: false,
			default: null
		},
		dragged: {
			type: Boolean,
			required: false,
			default: false
		},
		selected: {
			type: Boolean,
			required: false,
			default: false
		}
	},
	emits: [ 'dragstart', 'holdstart', 'select' ],
	setup( props ) {
		const i18n = inject( 'i18n' );
		const store = useMainStore();

		const { status, fragmentPreview, missingLabel, fragmentError } = useFragmentPreview(
			() => props.keyPath,
			() => props.fragmentHash
		);

		// The generated text as a document that shows nothing and runs nothing,
		// to read its text and its first image
		const generatedDocument = computed( () => {
			const html = fragmentPreview.value.html;
			return html ? new DOMParser().parseFromString( html, 'text/html' ) : null;
		} );

		// The text without the notes of its references, which the page shows
		// in a popover
		const generatedText = computed( () => {
			if ( !generatedDocument.value ) {
				return '';
			}
			const body = generatedDocument.value.body.cloneNode( true );
			for ( const reference of body.querySelectorAll( '.ext-wikilambda-reference' ) ) {
				reference.remove();
			}
			return body.textContent.trim();
		} );

		const thumbnailSrc = computed( () => {
			const image = generatedDocument.value && generatedDocument.value.querySelector( 'img[src]' );
			return image ? image.getAttribute( 'src' ) : null;
		} );

		// The text that the fragment generates, else "Image", else nothing,
		// for example for a sentence separator
		const title = computed( () => {
			if ( generatedText.value ) {
				return generatedText.value;
			}
			return thumbnailSrc.value ? i18n( 'wikilambda-abstract-reorder-card-image' ).text() : '';
		} );

		// Generated text is in the preview language. "Image" is in the
		// language of the interface, as the rest of the card.
		const titleLanguage = computed( () => ( generatedText.value ?
			store.getLabelDataForLangCode( store.getPreviewLanguageZid ) :
			{} ) );

		// The message without its markup and its links
		const messageText = computed( () => {
			const html = fragmentError.value ? fragmentError.value.message.errorMessage : '';
			return html ? new DOMParser().parseFromString( html, 'text/html' ).body.textContent : '';
		} );

		const messageIcon = computed( () => {
			const type = fragmentError.value && fragmentError.value.type;
			if ( type === Constants.ERROR_TYPES.NOTICE ) {
				return icons.cdxIconInfo;
			}
			return type === Constants.ERROR_TYPES.WARNING ? icons.cdxIconAlert : icons.cdxIconError;
		} );

		return {
			fragmentError,
			i18n,
			iconDrag: icons.cdxIconDraggable,
			messageIcon,
			messageText,
			missingLabel,
			status,
			thumbnailSrc,
			title,
			titleLanguage
		};
	}
} );
</script>

<style lang="less">
@import '../../ext.wikilambda.app.variables.less';
@import 'mediawiki.mixins.less';

// A card is a control, not text to read: a long press must not select its
// text or open the menu of its image, because the user holds a card to drag it
.ext-wikilambda-app-abstract-content-reorder-card {
	display: flex;
	align-items: stretch;
	-webkit-touch-callout: none;
	.user-select( none );
	box-sizing: border-box;
	min-height: @size-400;
	background-color: @background-color-base;
	border: @border-width-base @border-style-base @border-color-subtle;
	border-radius: @border-radius-base;

	// The dragged card lifts above the other cards, which slide under it
	&.ext-wikilambda-app-abstract-content-reorder-card--dragged {
		position: relative;
		z-index: @z-index-above-content;
		box-shadow: @box-shadow-large;
	}

	&.ext-wikilambda-app-abstract-content-reorder-card--selected {
		background-color: @background-color-progressive-subtle;
		border-color: @border-color-progressive;
		box-shadow: inset 0 0 0 @border-width-base @border-color-progressive;
	}

	.ext-wikilambda-app-abstract-content-reorder-card__summary {
		display: flex;
		flex: 1;
		align-items: center;
		gap: @spacing-75;
		min-width: 0;
		padding: @spacing-50 @spacing-50 @spacing-50 @spacing-75;
		color: @color-base;
		text-align: left;
		cursor: @cursor-base--hover;

		// The function call stays on one line. Its own styles let its tokens
		// wrap, with selectors that need the summary to beat them.
		.ext-wikilambda-app-abstract-content-reorder-card__function .ext-wikilambda-app-object-to-string {
			span,
			a {
				white-space: nowrap;
			}
		}
	}

	.ext-wikilambda-app-abstract-content-reorder-card__thumbnail {
		flex: none;
		width: @size-300;
		height: @size-250;
		object-fit: cover;
		border: @border-width-base @border-style-base @border-color-subtle;
	}

	.ext-wikilambda-app-abstract-content-reorder-card__text {
		display: flex;
		flex-direction: column;
		min-width: 0;
	}

	.ext-wikilambda-app-abstract-content-reorder-card__title,
	.ext-wikilambda-app-abstract-content-reorder-card__function,
	.ext-wikilambda-app-abstract-content-reorder-card__message-text {
		overflow: hidden;
		white-space: nowrap;
		text-overflow: ellipsis;
	}

	.ext-wikilambda-app-abstract-content-reorder-card__function {
		color: @color-subtle;
	}

	// The same chip as under a fragment in the list, without its retry button
	.ext-wikilambda-app-abstract-content-reorder-card__missing {
		align-self: flex-start;
		padding: 0 @spacing-35;
		background-color: @background-color-neutral;
		border: @border-width-base @border-style-base @border-color-muted;
		border-radius: @border-radius-base;
		color: @color-subtle;
	}

	// The colors of a Codex message of the same type
	.ext-wikilambda-app-abstract-content-reorder-card__message {
		display: flex;
		align-items: center;
		gap: @spacing-25;
		min-width: 0;

		.cdx-icon {
			flex: none;
			color: @color-icon-notice;
		}

		&--warning .cdx-icon {
			color: @color-icon-warning;
		}

		&--error {
			color: @color-error;

			.cdx-icon {
				color: @color-icon-error;
			}
		}
	}

	// Touch size. The pointer must drag the card, not scroll the page.
	.ext-wikilambda-app-abstract-content-reorder-card__handle {
		display: flex;
		flex: none;
		align-items: center;
		justify-content: center;
		width: @min-size-interactive-touch;
		border-left: @border-width-base @border-style-base @border-color-subtle;
		cursor: @cursor-grab;
		touch-action: none;
	}
}
</style>
