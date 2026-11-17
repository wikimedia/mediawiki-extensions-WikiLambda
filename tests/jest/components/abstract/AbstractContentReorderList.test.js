/*!
 * WikiLambda unit test suite for the AbstractContentReorderList component.
 *
 * @copyright 2020–
 * @license MIT
 */
'use strict';

const { shallowMount } = require( '@vue/test-utils' );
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
	function renderList() {
		const wrapper = shallowMount( AbstractContentReorderList, {
			props: {
				section,
				fragmentHashes: [ 'one#', 'two#', 'three#' ],
				cardOrder: [ 1, 2, 3 ],
				'onUpdate:cardOrder': ( cardOrder ) => wrapper.setProps( { cardOrder } )
			},
			global: {
				renderStubDefaultSlot: true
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
		// The pointer goes far below the list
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
} );
