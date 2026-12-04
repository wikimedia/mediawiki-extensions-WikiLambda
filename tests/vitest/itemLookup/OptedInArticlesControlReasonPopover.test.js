/*!
 * WikiLambda unit tests for the popover that asks why an opted-in article is removed.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { mount } from '@vue/test-utils';
import { CdxCheckbox, CdxPopover, CdxTextInput } from '@wikimedia/codex';

import OptedInArticlesControlReasonPopover from '../../../resources/ext.wikilambda.itemLookup/OptedInArticlesControlReasonPopover.vue';

function mountPopover() {
	return mount( OptedInArticlesControlReasonPopover, {
		props: { open: true, topicName: 'Douglas Adams' }
	} );
}

async function chooseReasons( wrapper, reasons ) {
	wrapper.findComponent( CdxCheckbox ).vm.$emit( 'update:modelValue', reasons );
	await wrapper.vm.$nextTick();
}

async function writeOtherReason( wrapper, text ) {
	await chooseReasons( wrapper, [ 'other' ] );
	const otherInput = wrapper.findComponent( CdxTextInput );
	expect( otherInput.props( 'disabled' ) ).toBe( false );
	otherInput.vm.$emit( 'update:modelValue', text );
	await wrapper.vm.$nextTick();
}

function remove( wrapper ) {
	wrapper.findComponent( CdxPopover ).vm.$emit( 'primary' );
	return wrapper.emitted( 'remove' )[ 0 ][ 0 ];
}

describe( 'OptedInArticlesControlReasonPopover', () => {
	it( 'asks why the article is removed, with each reason as a choice', () => {
		const wrapper = mountPopover();

		expect( wrapper.findComponent( CdxPopover ).props( 'title' ) )
			.toBe( 'Why remove "Douglas Adams"? (optional)' );
		expect( wrapper.findAllComponents( CdxCheckbox ).map( ( checkbox ) => checkbox.text() ) )
			.toEqual( [ 'Content is inaccurate or outdated', 'Other' ] );
	} );

	it( 'removes the article with the chosen reasons', async () => {
		const wrapper = mountPopover();
		await chooseReasons( wrapper, [ 'inaccurate' ] );

		expect( remove( wrapper ) ).toEqual( { reasons: [ 'inaccurate' ], other: '' } );
	} );

	it( 'removes the article with no reasons too', () => {
		const wrapper = mountPopover();

		expect( remove( wrapper ) ).toEqual( { reasons: [], other: '' } );
	} );

	it( 'gives the text of the other reason with that reason', async () => {
		const wrapper = mountPopover();
		await writeOtherReason( wrapper, 'Wrong birth date' );
		await chooseReasons( wrapper, [ 'inaccurate', 'other' ] );

		expect( remove( wrapper ) ).toEqual( {
			reasons: [ 'inaccurate', 'other' ],
			other: 'Wrong birth date'
		} );
	} );

	it( 'drops the text of the other reason once that reason is no longer chosen', async () => {
		const wrapper = mountPopover();
		await writeOtherReason( wrapper, 'Wrong birth date' );
		await chooseReasons( wrapper, [ 'inaccurate' ] );

		expect( wrapper.findComponent( CdxTextInput ).props( 'disabled' ) ).toBe( true );
		expect( remove( wrapper ) ).toEqual( { reasons: [ 'inaccurate' ], other: '' } );
	} );

	it( 'closes without removing when the user cancels', () => {
		const wrapper = mountPopover();

		wrapper.findComponent( CdxPopover ).vm.$emit( 'default' );

		expect( wrapper.emitted( 'update:open' ) ).toEqual( [ [ false ] ] );
		expect( wrapper.emitted( 'remove' ) ).toBeUndefined();
	} );

	it( 'asks afresh each time it opens', async () => {
		const wrapper = mountPopover();
		await writeOtherReason( wrapper, 'Wrong birth date' );

		await wrapper.setProps( { open: false } );
		await wrapper.setProps( { open: true } );

		expect( wrapper.findComponent( CdxTextInput ).props( 'modelValue' ) ).toBe( '' );
		expect( remove( wrapper ) ).toEqual( { reasons: [], other: '' } );
	} );
} );
