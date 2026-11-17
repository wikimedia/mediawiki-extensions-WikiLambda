<!--
	WikiLambda Vue component for the cards of a section in reorder mode.

	The user drags a card to another position. The dragged card follows the
	pointer and the other cards make room for it, as in the lists of a phone.
	The component changes only the order of the cards: the section moves the
	fragments when the user finishes.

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
				:style="getCardStyle( card.position )"
				@dragstart="startDrag( $event, card.position )"
				@holdstart="startDrag( $event, card.position, { hold: true } )"
			></wl-abstract-content-reorder-card>
		</div>
	</div>
</template>

<script>
const { computed, defineComponent, nextTick, ref, watch } = require( 'vue' );

const useFragmentDrag = require( '../../composables/useFragmentDrag.js' );

// Abstract components
const AbstractContentReorderCard = require( './AbstractContentReorderCard.vue' );

module.exports = exports = defineComponent( {
	name: 'wl-abstract-content-reorder-list',
	components: {
		'wl-abstract-content-reorder-card': AbstractContentReorderCard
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
			draggedIndex,
			getCardStyle,
			isDragging,
			listRef,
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

	.ext-wikilambda-app-abstract-content-reorder-list__card {
		margin-bottom: @spacing-50;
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
}
</style>
