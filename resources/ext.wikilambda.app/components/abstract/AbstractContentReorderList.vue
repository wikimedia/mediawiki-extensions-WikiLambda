<!--
	WikiLambda Vue component for the cards of a section in reorder mode.

	The user drags a card to another position. The dragged card follows the
	pointer and the other cards make room for it, as in the lists of a phone.
	The user can also select a card and move it with buttons, for example
	with the keyboard. The component changes only the order of the cards: the
	section moves the fragments when the user finishes.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<div class="ext-wikilambda-app-abstract-content-reorder-list">
		<div
			ref="listRef"
			class="ext-wikilambda-app-abstract-content-reorder-list__cards"
			:class="{ 'ext-wikilambda-app-abstract-content-reorder-list__cards--dragging': isDragging }"
		>
			<wl-abstract-content-reorder-card
				v-for="card in cards"
				:key="card.fragmentIndex"
				class="ext-wikilambda-app-abstract-content-reorder-list__card"
				:key-path="`${ section.fragmentsPath }.${ card.fragmentIndex }`"
				:fragment="section.fragments[ card.fragmentIndex ]"
				:fragment-hash="fragmentHashes[ card.fragmentIndex - 1 ]"
				:dragged="isDragging && draggedIndex === card.position"
				:selected="selectedFragmentIndex === card.fragmentIndex"
				:style="getCardStyle( card.position )"
				@dragstart="startDrag( $event, card.position )"
				@holdstart="startDrag( $event, card.position, { hold: true } )"
				@select="selectCard( card.fragmentIndex )"
			></wl-abstract-content-reorder-card>
		</div>
		<!-- Buttons that move the selected card, at the bottom of the screen -->
		<div class="ext-wikilambda-app-abstract-content-reorder-list__move-bar">
			<div class="ext-wikilambda-app-abstract-content-reorder-list__move-buttons">
				<cdx-button
					ref="moveUpRef"
					class="ext-wikilambda-app-abstract-content-reorder-list__move-button"
					:disabled="!canMoveUp"
					@click="moveSelectedCard( -1 )"
				>
					<cdx-icon :icon="iconMoveUp"></cdx-icon>
					{{ i18n( 'wikilambda-abstract-reorder-move-up' ).text() }}
				</cdx-button>
				<cdx-button
					ref="moveDownRef"
					class="ext-wikilambda-app-abstract-content-reorder-list__move-button"
					:disabled="!canMoveDown"
					@click="moveSelectedCard( 1 )"
				>
					<cdx-icon :icon="iconMoveDown"></cdx-icon>
					{{ i18n( 'wikilambda-abstract-reorder-move-down' ).text() }}
				</cdx-button>
			</div>
			<!-- A tap on a card selects it, so the retry of a card is here -->
			<cdx-button
				v-if="canRetrySelectedCard"
				ref="retryRef"
				class="ext-wikilambda-app-abstract-content-reorder-list__retry-button"
				@click="retrySelectedCard"
			>
				<cdx-icon :icon="iconRetry"></cdx-icon>
				{{ i18n( 'wikilambda-abstract-reorder-retry' ).text() }}
			</cdx-button>
			<span
				class="ext-wikilambda-app-abstract-content-reorder-list__move-status"
				aria-live="polite"
			>{{ moveStatus }}</span>
		</div>
	</div>
</template>

<script>
const { computed, defineComponent, inject, nextTick, ref, watch } = require( 'vue' );

const useFragmentDrag = require( '../../composables/useFragmentDrag.js' );
const useFragmentPreview = require( '../../composables/useFragmentPreview.js' );
const useMainStore = require( '../../store/index.js' );
const icons = require( '../../../lib/icons.json' );

// Abstract components
const AbstractContentReorderCard = require( './AbstractContentReorderCard.vue' );
// Codex components
const { CdxButton, CdxIcon } = require( '../../../codex.js' );

module.exports = exports = defineComponent( {
	name: 'wl-abstract-content-reorder-list',
	components: {
		'wl-abstract-content-reorder-card': AbstractContentReorderCard,
		'cdx-button': CdxButton,
		'cdx-icon': CdxIcon
	},
	props: {
		section: {
			type: Object,
			required: true
		},
		fragmentHashes: {
			type: Array,
			required: true
		},
		cardOrder: {
			type: Array,
			required: true
		}
	},
	emits: [ 'update:cardOrder' ],
	setup( props, { emit } ) {
		const i18n = inject( 'i18n' );
		const store = useMainStore();

		const iconMoveUp = icons.cdxIconArrowUp;
		const iconMoveDown = icons.cdxIconArrowDown;
		const iconRetry = icons.cdxIconReload;

		// The cards in order, each with the index of its fragment in the
		// store. A position counts from 1, as the drag counts the fragments
		// after the benjamin item.
		const cards = computed( () => props.cardOrder.map( ( fragmentIndex, index ) => ( {
			fragmentIndex,
			position: index + 1
		} ) ) );

		const listRef = ref( null );

		/**
		 * Returns the elements of the cards, in order.
		 *
		 * @return {Array<HTMLElement>}
		 */
		function getCardElements() {
			return listRef.value ? Array.from( listRef.value.children ) : [];
		}

		/**
		 * Move a card to another position.
		 *
		 * @param {number} from - Position of the card, from 1
		 * @param {number} to - New position of the card, from 1
		 */
		function moveCard( from, to ) {
			const order = props.cardOrder.slice();
			const [ moved ] = order.splice( from - 1, 1 );
			order.splice( to - 1, 0, moved );
			emit( 'update:cardOrder', order );
		}

		// Card selection
		// ==============

		// Index in the store of the fragment of the selected card, or null
		const selectedFragmentIndex = ref( null );
		// What the last move did, for screen readers
		const moveStatus = ref( '' );

		// Position of the selected card, from 1, or 0 without a selection
		const selectedPosition = computed( () => props.cardOrder.indexOf( selectedFragmentIndex.value ) + 1 );
		const canMoveUp = computed( () => selectedPosition.value > 1 );
		const canMoveDown = computed( () => selectedPosition.value > 0 &&
			selectedPosition.value < props.cardOrder.length );

		/**
		 * Select a card, or clear the selection when it is the selected card.
		 *
		 * @param {number} fragmentIndex - Index of its fragment in the store
		 */
		function selectCard( fragmentIndex ) {
			selectedFragmentIndex.value = selectedFragmentIndex.value === fragmentIndex ? null : fragmentIndex;
		}

		const moveUpRef = ref( null );
		const moveDownRef = ref( null );

		/**
		 * Move the selected card one position up or down, tell screen readers
		 * its new position, and keep it in view. At the end of the list, the
		 * button that the user pressed is disabled and loses the focus, so the
		 * other button takes it.
		 *
		 * @param {number} step - -1 for up, 1 for down
		 */
		function moveSelectedCard( step ) {
			const to = selectedPosition.value + step;
			const pressedButton = ( step < 0 ? moveUpRef : moveDownRef ).value;
			const otherButton = ( step < 0 ? moveDownRef : moveUpRef ).value;
			const hadFocus = !!pressedButton && document.activeElement === pressedButton.$el;
			moveCard( selectedPosition.value, to );
			nextTick( () => {
				// Screen readers read a change of the text only. A message that
				// is the same as the last one gets a different end.
				const message = i18n( 'wikilambda-abstract-reorder-moved', to, props.cardOrder.length ).text();
				moveStatus.value = message === moveStatus.value ? `${ message }\u00A0` : message;
				const card = getCardElements()[ to - 1 ];
				if ( card && card.scrollIntoView ) {
					card.scrollIntoView( { block: 'nearest' } );
				}
				const atEnd = to === 1 || to === props.cardOrder.length;
				const otherElement = otherButton && otherButton.$el;
				if ( hadFocus && atEnd && otherElement ) {
					otherElement.focus();
				}
			} );
		}

		// Retry of the selected card
		// ==========================

		const selectedFragmentHash = computed( () => ( selectedFragmentIndex.value === null ?
			null :
			props.fragmentHashes[ selectedFragmentIndex.value - 1 ] ) );
		const { canRetry } = useFragmentPreview(
			() => `${ props.section.fragmentsPath }.${ selectedFragmentIndex.value }`,
			() => selectedFragmentHash.value
		);
		// A new fragment has no hash, and nothing to render yet
		const canRetrySelectedCard = computed( () => !!selectedFragmentHash.value && canRetry.value );

		const retryRef = ref( null );

		/**
		 * Render the fragment of the selected card again, as the retry button
		 * under a fragment does. The button goes away while the fragment
		 * loads, so the focus goes to the card.
		 */
		function retrySelectedCard() {
			const hadFocus = !!retryRef.value && document.activeElement === retryRef.value.$el;
			store.renderFragmentPreview( {
				fragment: props.section.fragments[ selectedFragmentIndex.value ],
				fragmentHash: selectedFragmentHash.value
			} );
			nextTick( () => {
				const card = getCardElements()[ selectedPosition.value - 1 ];
				const cardButton = card &&
					card.querySelector( '.ext-wikilambda-app-abstract-content-reorder-card__summary' );
				if ( hadFocus && !canRetrySelectedCard.value && cardButton ) {
					cardButton.focus();
				}
			} );
		}

		// Card dragging
		// =============

		/**
		 * Returns the places of the cards in the viewport, without the moves of
		 * a drag: a card that follows the pointer or makes room keeps its place
		 * in the list.
		 *
		 * @return {Array<Object>}
		 */
		function getCardRects() {
			if ( !listRef.value ) {
				return [];
			}
			const listRect = listRef.value.getBoundingClientRect();
			return getCardElements().map( ( card ) => {
				const left = listRect.left + card.offsetLeft;
				return {
					top: listRect.top + card.offsetTop,
					left,
					right: left + card.offsetWidth,
					height: card.offsetHeight
				};
			} );
		}

		const { isDragging, draggedIndex, getFollowShift, startDrag } = useFragmentDrag( {
			getListRect: () => listRef.value ? listRef.value.getBoundingClientRect() : null,
			getFragmentRects: getCardRects,
			followsPointer: true,
			onDrop: moveCard
		} );

		/**
		 * Returns the style of a card during a drag: the dragged card follows
		 * the pointer, and the other cards make room for it.
		 *
		 * @param {number} position - Position of the card, from 1
		 * @return {Object|undefined}
		 */
		function getCardStyle( position ) {
			const shift = getFollowShift( position );
			return shift ? { transform: `translateY( ${ shift }px )` } : undefined;
		}

		/**
		 * Slide a card from where the pointer left it to its place in the list.
		 *
		 * @param {HTMLElement} card
		 * @param {number} fromTop - Top of the card in the viewport before the drop
		 */
		function settleCard( card, fromTop ) {
			const shift = fromTop - card.getBoundingClientRect().top;
			if ( !shift ) {
				return;
			}
			card.style.transform = `translateY( ${ shift }px )`;
			// Read the layout, so that the browser draws the card at the start
			// of the slide before the transition starts
			// eslint-disable-next-line no-unused-expressions
			card.offsetHeight;
			card.classList.add( 'ext-wikilambda-app-abstract-content-reorder-list__card--settling' );
			card.style.transform = '';
			card.addEventListener( 'transitionend', () => {
				card.classList.remove( 'ext-wikilambda-app-abstract-content-reorder-list__card--settling' );
			}, { once: true } );
		}

		// The card that the user drags, to settle it in its place after the drop
		let liftedCard = null;

		// Before the page draws the end of a drag, keep the place of the dragged
		// card, and slide it to its new place after
		watch( isDragging, ( dragging ) => {
			if ( dragging ) {
				liftedCard = getCardElements()[ draggedIndex.value - 1 ];
				return;
			}
			const card = liftedCard;
			liftedCard = null;
			if ( card ) {
				const fromTop = card.getBoundingClientRect().top;
				nextTick( () => settleCard( card, fromTop ) );
			}
		} );

		return {
			cards,
			canMoveDown,
			canMoveUp,
			canRetrySelectedCard,
			draggedIndex,
			getCardStyle,
			i18n,
			iconMoveDown,
			iconMoveUp,
			iconRetry,
			isDragging,
			listRef,
			moveDownRef,
			moveSelectedCard,
			moveUpRef,
			moveStatus,
			retryRef,
			retrySelectedCard,
			selectCard,
			selectedFragmentIndex,
			startDrag
		};
	}
} );
</script>

<style lang="less">
@import '../../ext.wikilambda.app.variables.less';
@import 'mediawiki.mixins.less';

.ext-wikilambda-app-abstract-content-reorder-list {
	// The cards measure their places from the list
	.ext-wikilambda-app-abstract-content-reorder-list__cards {
		position: relative;
	}

	// A card that moves into view stays clear of the heading of the section
	// at the top and of the move bar at the bottom. The move bar has two
	// rows of buttons when Retry goes to a line of its own.
	.ext-wikilambda-app-abstract-content-reorder-list__card {
		@move-bar-height: ( 2 * @min-size-interactive-pointer + @spacing-50 + 2 * @spacing-75 );
		margin-bottom: @spacing-50;
		scroll-margin: ( @wl-abstract-reorder-heading-height + @spacing-50 ) 0 ( @move-bar-height + @spacing-50 );
	}

	// During a drag, the pointer moves the card: the cards must not react to
	// it, and the whole list shows the grabbing cursor
	.ext-wikilambda-app-abstract-content-reorder-list__cards--dragging {
		cursor: @cursor-grabbing;
		.user-select( none );

		> .ext-wikilambda-app-abstract-content-reorder-list__card {
			pointer-events: none;
		}
	}

	// The cards slide to make room for the dragged card, which follows the
	// pointer at once, and it slides to its place after the drop
	@media ( prefers-reduced-motion: no-preference ) {
		.ext-wikilambda-app-abstract-content-reorder-list__cards--dragging {
			> .ext-wikilambda-app-abstract-content-reorder-list__card {
				transition: transform @transition-duration-medium @transition-timing-function-system;

				&.ext-wikilambda-app-abstract-content-reorder-card--dragged {
					transition: none;
				}
			}
		}

		.ext-wikilambda-app-abstract-content-reorder-list__card--settling {
			transition: transform @transition-duration-medium @transition-timing-function-system;
		}
	}

	.ext-wikilambda-app-abstract-content-reorder-list__move-bar {
		position: sticky;
		bottom: 0;
		z-index: @z-index-sticky;
		display: flex;
		// Retry goes to a line of its own when the labels do not fit
		flex-wrap: wrap;
		gap: @spacing-50;
		padding: @spacing-75 0;
		background-color: @background-color-base;
		border-top: @border-width-base @border-style-base @border-color-subtle;
	}

	// Move up and Move down stay on one line, with the same width. The
	// width of the longer label sets where the bar wraps.
	.ext-wikilambda-app-abstract-content-reorder-list__move-buttons {
		display: grid;
		flex: 1 1 auto;
		grid-template-columns: repeat( 2, minmax( 0, 1fr ) );
		gap: @spacing-50;
		min-width: 0;
	}

	.ext-wikilambda-app-abstract-content-reorder-list__move-button.cdx-button,
	.ext-wikilambda-app-abstract-content-reorder-list__retry-button.cdx-button {
		max-width: none;
	}

	.ext-wikilambda-app-abstract-content-reorder-list__retry-button.cdx-button {
		flex: 1 1 auto;
	}

	.ext-wikilambda-app-abstract-content-reorder-list__move-status {
		.mixin-screen-reader-text();
	}
}
</style>
