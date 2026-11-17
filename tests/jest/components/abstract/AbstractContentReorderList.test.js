/*!
 * WikiLambda unit test suite for the AbstractContentReorderList component.
 *
 * @copyright 2020–
 * @license MIT
 */
'use strict';

const { shallowMount } = require( '@vue/test-utils' );
const { reactive } = require( 'vue' );
const useMainStore = require( '../../../../resources/ext.wikilambda.app/store/index.js' );
const AbstractContentReorderList = require( '../../../../resources/ext.wikilambda.app/components/abstract/AbstractContentReorderList.vue' );

const benjaminType = { Z1K1: 'Z9', Z9K1: 'Z89' };
const fragmentCall = {
	Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
	Z7K1: { Z1K1: 'Z9', Z9K1: 'Z444' }
};
const section = {
	qid: 'Q8776414',
	fragments: [ benjaminType, fragmentCall, fragmentCall, fragmentCall ],
	fragmentsPath: 'abstractwiki.sections.Q8776414.fragments'
};

describe( 'AbstractContentReorderList', () => {
	let store;

	// The stored render of each fragment, by hash
	let previews;

	beforeEach( () => {
		store = useMainStore();
		previews = reactive( {} );
		store.getFragmentPreview = jest.fn().mockImplementation( ( hash ) => previews[ hash ] );
		store.getPreviewLanguageZid = 'Z1002';
		store.getHtmlErrorMessage = jest.fn().mockReturnValue( null );
		store.getFunctionCallLink = jest.fn().mockReturnValue( null );
		store.renderFragmentPreview = jest.fn();
	} );

	function renderList( mountOptions = {} ) {
		const wrapper = shallowMount( AbstractContentReorderList, {
			attachTo: mountOptions.attachTo,
			props: {
				section,
				fragmentHashes: [ 'one#', 'two#', 'three#' ],
				cardOrder: [ 1, 2, 3 ],
				'onUpdate:cardOrder': ( cardOrder ) => wrapper.setProps( { cardOrder } )
			},
			global: {
				renderStubDefaultSlot: true,
				stubs: mountOptions.stubs
			}
		} );
		return wrapper;
	}

	/**
	 * @param {Object} wrapper
	 * @return {Array<Object>} the cards, in order
	 */
	function getCards( wrapper ) {
		return wrapper.findAllComponents( { name: 'wl-abstract-content-reorder-card' } );
	}

	/**
	 * @param {Object} wrapper
	 * @return {Array<string>} the keyPaths of the cards, in order
	 */
	function getCardKeyPaths( wrapper ) {
		return getCards( wrapper ).map( ( card ) => card.props( 'keyPath' ) );
	}

	/**
	 * Give the list and the cards a layout, because jsdom draws nothing.
	 * Three cards, each 20px high, from y=100 to y=160.
	 *
	 * @param {Object} wrapper
	 */
	function setLayout( wrapper ) {
		const list = wrapper.vm.listRef;
		list.getBoundingClientRect = () => ( { top: 100, left: 0, right: 200, height: 60 } );
		Array.from( list.children ).forEach( ( card, position ) => {
			Object.defineProperties( card, {
				offsetTop: { value: position * 20, configurable: true },
				offsetLeft: { value: 0, configurable: true },
				offsetWidth: { value: 200, configurable: true },
				offsetHeight: { value: 20, configurable: true }
			} );
		} );
	}

	/**
	 * Dispatch a pointer event on the window, as the browser does during a drag.
	 *
	 * @param {string} type
	 * @param {Object} properties
	 */
	function firePointer( type, properties = {} ) {
		const event = new Event( type, { bubbles: true, cancelable: true } );
		Object.assign( event, { pointerId: 1, clientX: 0, clientY: 0 }, properties );
		window.dispatchEvent( event );
	}

	it( 'shows a card for each fragment, in the order of the cards', async () => {
		const wrapper = renderList();
		await wrapper.setProps( { cardOrder: [ 3, 1, 2 ] } );

		expect( getCardKeyPaths( wrapper ) ).toEqual( [
			`${ section.fragmentsPath }.3`,
			`${ section.fragmentsPath }.1`,
			`${ section.fragmentsPath }.2`
		] );
		expect( getCards( wrapper )[ 0 ].props( 'fragmentHash' ) ).toBe( 'three#' );
	} );

	it( 'moves a card when the user drags it', async () => {
		const wrapper = renderList();
		setLayout( wrapper );

		getCards( wrapper )[ 2 ].vm.$emit( 'dragstart', { pointerId: 1, button: 0, clientX: 50, clientY: 150 } );
		firePointer( 'pointermove', { clientX: 50, clientY: 102 } );
		firePointer( 'pointerup', { clientX: 50, clientY: 102 } );
		await wrapper.vm.$nextTick();

		expect( wrapper.emitted( 'update:cardOrder' ) ).toEqual( [ [ [ 3, 1, 2 ] ] ] );
	} );

	it( 'moves the dragged card with the pointer, and the other cards make room for it', async () => {
		const wrapper = renderList();
		setLayout( wrapper );

		const cards = getCards( wrapper );
		cards[ 2 ].vm.$emit( 'dragstart', { pointerId: 1, button: 0, clientX: 50, clientY: 150 } );
		// The top of the last card passes the middle of the second card
		firePointer( 'pointermove', { clientX: 50, clientY: 125 } );
		await wrapper.vm.$nextTick();

		expect( cards[ 2 ].props( 'dragged' ) ).toBe( true );
		expect( cards[ 2 ].attributes( 'style' ) ).toContain( 'translateY( -25px )' );
		expect( cards[ 1 ].attributes( 'style' ) ).toContain( 'translateY( 20px )' );
		expect( cards[ 0 ].attributes( 'style' ) ).toBeUndefined();

		firePointer( 'pointercancel' );
	} );

	it( 'keeps the dragged card inside the list', async () => {
		const wrapper = renderList();
		setLayout( wrapper );

		const cards = getCards( wrapper );
		cards[ 0 ].vm.$emit( 'dragstart', { pointerId: 1, button: 0, clientX: 50, clientY: 110 } );
		// The pointer goes far below the list, to the move buttons
		firePointer( 'pointermove', { clientX: 50, clientY: 400 } );
		await wrapper.vm.$nextTick();

		// The card stops at the bottom of the last card
		expect( cards[ 0 ].attributes( 'style' ) ).toContain( 'translateY( 40px )' );

		firePointer( 'pointercancel' );
	} );

	it( 'measures the cards at their places, not where the drag moved them', async () => {
		const wrapper = renderList();
		setLayout( wrapper );
		const cards = getCards( wrapper );
		// The browser draws the dragged card where the first move took it
		cards[ 0 ].element.getBoundingClientRect = () => ( { top: 108, left: 0, right: 200, height: 20 } );

		cards[ 0 ].vm.$emit( 'dragstart', { pointerId: 1, button: 0, clientX: 50, clientY: 110 } );
		firePointer( 'pointermove', { clientX: 50, clientY: 118 } );
		await wrapper.vm.$nextTick();
		firePointer( 'pointermove', { clientX: 50, clientY: 400 } );
		await wrapper.vm.$nextTick();

		// The card stops at the bottom of the list, not 8px before it
		expect( cards[ 0 ].attributes( 'style' ) ).toContain( 'translateY( 40px )' );

		firePointer( 'pointercancel' );
	} );

	it( 'slides the dropped card from the pointer to its place', async () => {
		const wrapper = renderList();
		setLayout( wrapper );

		const cards = getCards( wrapper );
		cards[ 2 ].vm.$emit( 'dragstart', { pointerId: 1, button: 0, clientX: 50, clientY: 150 } );
		firePointer( 'pointermove', { clientX: 50, clientY: 106 } );
		await wrapper.vm.$nextTick();

		// The pointer left the card at 96px, and its place is at 100px
		const card = cards[ 2 ].element;
		card.getBoundingClientRect = jest.fn()
			.mockReturnValueOnce( { top: 96, height: 20 } )
			.mockReturnValue( { top: 100, height: 20 } );
		firePointer( 'pointerup', { clientX: 50, clientY: 106 } );
		await wrapper.vm.$nextTick();
		await wrapper.vm.$nextTick();

		expect( card.classList ).toContain( 'ext-wikilambda-app-abstract-content-reorder-list__card--settling' );
		expect( card.style.transform ).toBe( '' );

		card.dispatchEvent( new Event( 'transitionend' ) );
		expect( card.classList ).not.toContain( 'ext-wikilambda-app-abstract-content-reorder-list__card--settling' );
	} );

	it( 'starts a drag when the user holds a card', async () => {
		jest.useFakeTimers();
		const wrapper = renderList();
		setLayout( wrapper );

		getCards( wrapper )[ 0 ].vm.$emit( 'holdstart', { pointerId: 1, button: 0, pointerType: 'touch', clientX: 50, clientY: 110 } );
		jest.advanceTimersByTime( 300 );
		firePointer( 'pointermove', { clientX: 50, clientY: 155 } );
		firePointer( 'pointerup', { clientX: 50, clientY: 155 } );
		jest.runOnlyPendingTimers();
		jest.useRealTimers();
		await wrapper.vm.$nextTick();

		expect( wrapper.emitted( 'update:cardOrder' ) ).toEqual( [ [ [ 2, 3, 1 ] ] ] );
	} );

	describe( 'move buttons', () => {
		/**
		 * @param {Object} wrapper
		 * @return {Array<Object>} the Move up and Move down buttons
		 */
		function getMoveButtons( wrapper ) {
			return wrapper.findAllComponents( { name: 'CdxButton' } )
				.filter( ( button ) => button.classes( 'ext-wikilambda-app-abstract-content-reorder-list__move-button' ) );
		}

		/**
		 * @param {Object} wrapper
		 * @return {Array<boolean>} whether Move up and Move down are disabled
		 */
		function getDisabled( wrapper ) {
			return getMoveButtons( wrapper ).map( ( button ) => button.attributes( 'disabled' ) === 'true' );
		}

		/**
		 * @param {Object} wrapper
		 * @param {number} position - of the card, from 0
		 */
		async function selectCard( wrapper, position ) {
			getCards( wrapper )[ position ].vm.$emit( 'select' );
			await wrapper.vm.$nextTick();
		}

		it( 'disables the move buttons until the user selects a card', async () => {
			const wrapper = renderList();

			expect( getDisabled( wrapper ) ).toEqual( [ true, true ] );

			await selectCard( wrapper, 1 );

			expect( getDisabled( wrapper ) ).toEqual( [ false, false ] );
			expect( getCards( wrapper )[ 1 ].props( 'selected' ) ).toBe( true );
		} );

		it( 'clears the selection when the user taps the selected card again', async () => {
			const wrapper = renderList();

			await selectCard( wrapper, 1 );
			await selectCard( wrapper, 1 );

			expect( getCards( wrapper )[ 1 ].props( 'selected' ) ).toBe( false );
		} );

		it( 'moves the selected card up, and tells screen readers its new position', async () => {
			const wrapper = renderList();
			await selectCard( wrapper, 2 );

			getMoveButtons( wrapper )[ 0 ].vm.$emit( 'click' );
			await wrapper.vm.$nextTick();
			await wrapper.vm.$nextTick();

			expect( getCardKeyPaths( wrapper ) ).toEqual( [
				`${ section.fragmentsPath }.1`,
				`${ section.fragmentsPath }.3`,
				`${ section.fragmentsPath }.2`
			] );
			expect( wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-list__move-status' ).text() )
				.toBe( 'Moved to position 2 of 3.' );
		} );

		it( 'tells screen readers a move again, also with the same message', async () => {
			const wrapper = renderList();
			await selectCard( wrapper, 2 );
			getMoveButtons( wrapper )[ 0 ].vm.$emit( 'click' );
			await wrapper.vm.$nextTick();
			await wrapper.vm.$nextTick();
			const firstStatus = wrapper.vm.moveStatus;

			// The other card is now at position 3, and moves to position 2 too
			await selectCard( wrapper, 2 );
			getMoveButtons( wrapper )[ 0 ].vm.$emit( 'click' );
			await wrapper.vm.$nextTick();
			await wrapper.vm.$nextTick();

			expect( firstStatus ).toBe( 'Moved to position 2 of 3.' );
			expect( wrapper.vm.moveStatus ).not.toBe( firstStatus );
			expect( wrapper.vm.moveStatus.trim() ).toBe( firstStatus );
		} );

		it( 'gives the focus to the other button when the card reaches the end of the list', async () => {
			const wrapper = renderList( { attachTo: document.body, stubs: { 'cdx-button': false } } );
			await selectCard( wrapper, 1 );
			const [ moveUp, moveDown ] = getMoveButtons( wrapper );
			moveUp.element.focus();

			moveUp.vm.$emit( 'click' );
			await wrapper.vm.$nextTick();
			await wrapper.vm.$nextTick();

			expect( moveUp.attributes( 'disabled' ) ).toBeDefined();
			expect( document.activeElement ).toBe( moveDown.element );
			wrapper.unmount();
		} );

		it( 'moves the selected card down', async () => {
			const wrapper = renderList();
			await selectCard( wrapper, 0 );

			getMoveButtons( wrapper )[ 1 ].vm.$emit( 'click' );
			await wrapper.vm.$nextTick();

			expect( getCardKeyPaths( wrapper ) ).toEqual( [
				`${ section.fragmentsPath }.2`,
				`${ section.fragmentsPath }.1`,
				`${ section.fragmentsPath }.3`
			] );
		} );

		it( 'cannot move the first card up or the last card down', async () => {
			const wrapper = renderList();

			await selectCard( wrapper, 0 );
			expect( getDisabled( wrapper ) ).toEqual( [ true, false ] );

			await selectCard( wrapper, 2 );
			expect( getDisabled( wrapper ) ).toEqual( [ false, true ] );
		} );

		it( 'keeps the selected card in view after a move', async () => {
			const wrapper = renderList();
			await selectCard( wrapper, 2 );
			const scrollIntoView = jest.fn();
			Array.from( wrapper.vm.listRef.children ).forEach( ( card ) => {
				card.scrollIntoView = scrollIntoView;
			} );

			getMoveButtons( wrapper )[ 0 ].vm.$emit( 'click' );
			await wrapper.vm.$nextTick();
			await wrapper.vm.$nextTick();

			expect( scrollIntoView ).toHaveBeenCalledWith( { block: 'nearest' } );
		} );
	} );

	describe( 'retry button', () => {
		const pending = { isLoading: false, isPending: true };

		/**
		 * @param {Object} wrapper
		 * @return {Object} the Retry button
		 */
		function getRetryButton( wrapper ) {
			return wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-list__retry-button' );
		}

		/**
		 * @param {Object} wrapper
		 * @param {number} position - of the card, from 0
		 */
		async function selectCard( wrapper, position ) {
			getCards( wrapper )[ position ].vm.$emit( 'select' );
			await wrapper.vm.$nextTick();
		}

		it( 'shows no retry button until the user selects a card', () => {
			previews[ 'two#' ] = pending;

			const wrapper = renderList();

			expect( getRetryButton( wrapper ).exists() ).toBe( false );
		} );

		it( 'shows a retry button when the selected card is pending', async () => {
			previews[ 'two#' ] = pending;
			const wrapper = renderList();

			await selectCard( wrapper, 1 );

			expect( getRetryButton( wrapper ).exists() ).toBe( true );
		} );

		it( 'shows a retry button when the selected card failed with an error that can be retried', async () => {
			previews[ 'two#' ] = { isLoading: false, hasError: true, error: { text: 'Server error', retry: true } };
			const wrapper = renderList();

			await selectCard( wrapper, 1 );

			expect( getRetryButton( wrapper ).exists() ).toBe( true );
		} );

		it( 'shows no retry button when the selected card waits for a busy rendering service', async () => {
			previews[ 'two#' ] = {
				isLoading: false,
				hasError: true,
				isUnavailable: true,
				error: { text: 'The service is busy', type: 'notice', retry: false }
			};
			const wrapper = renderList();

			await selectCard( wrapper, 1 );

			expect( getRetryButton( wrapper ).exists() ).toBe( false );
		} );

		it( 'shows no retry button when the selected card has generated text', async () => {
			previews[ 'two#' ] = { isLoading: false, hasError: false, html: '<p>Paris</p>' };
			const wrapper = renderList();

			await selectCard( wrapper, 1 );

			expect( getRetryButton( wrapper ).exists() ).toBe( false );
		} );

		it( 'shows no retry button when the selected card is a new fragment without a hash', async () => {
			const wrapper = renderList();
			await wrapper.setProps( { fragmentHashes: [ 'one#', null, 'three#' ] } );

			await selectCard( wrapper, 1 );

			expect( getRetryButton( wrapper ).exists() ).toBe( false );
		} );

		it( 'renders the fragment of the selected card again', async () => {
			previews[ 'two#' ] = pending;
			const wrapper = renderList();
			await selectCard( wrapper, 1 );

			wrapper.findComponent( '.ext-wikilambda-app-abstract-content-reorder-list__retry-button' ).vm.$emit( 'click' );

			expect( store.renderFragmentPreview ).toHaveBeenCalledWith( {
				fragment: fragmentCall,
				fragmentHash: 'two#'
			} );
		} );

		it( 'gives the focus to the card when the retry button goes away', async () => {
			previews[ 'two#' ] = pending;
			store.renderFragmentPreview = jest.fn().mockImplementation( () => {
				previews[ 'two#' ] = { isLoading: true };
			} );
			const cardStub = {
				name: 'wl-abstract-content-reorder-card',
				template: '<div><button class="ext-wikilambda-app-abstract-content-reorder-card__summary"></button></div>'
			};
			const wrapper = renderList( {
				attachTo: document.body,
				stubs: { 'cdx-button': false, 'wl-abstract-content-reorder-card': cardStub }
			} );
			await selectCard( wrapper, 1 );
			const retryButton = wrapper.findComponent( '.ext-wikilambda-app-abstract-content-reorder-list__retry-button' );
			retryButton.element.focus();

			retryButton.vm.$emit( 'click' );
			await wrapper.vm.$nextTick();

			expect( getRetryButton( wrapper ).exists() ).toBe( false );
			expect( document.activeElement ).toBe( wrapper.vm.listRef.children[ 1 ].firstElementChild );
			wrapper.unmount();
		} );
	} );
} );
