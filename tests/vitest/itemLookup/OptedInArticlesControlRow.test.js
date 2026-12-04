/*!
 * WikiLambda unit tests for one row of the CommunityConfiguration opted-in articles control.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { mount } from '@vue/test-utils';
import { CdxButton, CdxChipInput, CdxField, CdxLookup } from '@wikimedia/codex';

import OptedInArticlesControlRow from '../../../resources/ext.wikilambda.itemLookup/OptedInArticlesControlRow.vue';
import { mockArticleTitles } from '../helpers/articleTitleHelpers.js';

function mountRow( props = {} ) {
	return mount( OptedInArticlesControlRow, {
		props: Object.assign( {
			qid: 'Q42',
			titles: [ 'Douglas Adams' ],
			labels: { Q42: 'Douglas Adams' },
			takenQids: [],
			takenTitles: [],
			offline: false
		}, props )
	} );
}

const fieldStatus = ( wrapper, className ) => wrapper.findAllComponents( CdxField )
	.find( ( field ) => field.classes( className ) )
	.props( 'status' );

describe( 'OptedInArticlesControlRow', () => {
	beforeEach( () => {
		mockArticleTitles();
	} );

	describe( 'the topic', () => {
		it( 'shows the name of the topic once Wikidata has it', async () => {
			const wrapper = mountRow( { labels: {} } );
			expect( wrapper.findComponent( CdxLookup ).props( 'inputValue' ) ).toBe( 'Q42' );

			await wrapper.setProps( { labels: { Q42: 'Douglas Adams' } } );

			expect( wrapper.findComponent( CdxLookup ).props( 'inputValue' ) )
				.toBe( 'Douglas Adams (Q42)' );
		} );

		it( 'gives a newly chosen topic, and shows its name', async () => {
			const wrapper = mountRow( { qid: '' } );
			const lookup = wrapper.findComponent( CdxLookup );

			lookup.vm.$emit( 'update:input-value', 'doug' );
			lookup.vm.$emit( 'update:selected', 'Q42' );
			await wrapper.vm.$nextTick();

			expect( wrapper.emitted( 'update:qid' ) ).toEqual( [ [ 'Q42' ] ] );
			expect( lookup.props( 'inputValue' ) ).toBe( 'Douglas Adams (Q42)' );
		} );

		it( 'keeps the topic when the lookup clears its selection', () => {
			const wrapper = mountRow();

			// CdxLookup clears the selection as soon as the text stops matching an item, which
			// happens on every keystroke. That must not throw away the QID already stored.
			wrapper.findComponent( CdxLookup ).vm.$emit( 'update:selected', null );

			expect( wrapper.emitted( 'update:qid' ) ).toBeUndefined();
		} );

		describe( 'when there is none', () => {
			it( 'is not wrong before the sysop has been to the field', () => {
				const wrapper = mountRow( { qid: '' } );

				expect( fieldStatus( wrapper, 'ext-wikilambda-opted-in-articles-control-row__item' ) ).toBe( 'default' );
			} );

			it( 'is wrong once the sysop leaves the field, and right again with a topic', async () => {
				const wrapper = mountRow( { qid: '' } );

				wrapper.findComponent( CdxLookup ).vm.$emit( 'blur' );
				await wrapper.vm.$nextTick();
				expect( fieldStatus( wrapper, 'ext-wikilambda-opted-in-articles-control-row__item' ) ).toBe( 'error' );

				await wrapper.setProps( { qid: 'Q42' } );
				expect( fieldStatus( wrapper, 'ext-wikilambda-opted-in-articles-control-row__item' ) ).toBe( 'default' );
			} );
		} );
	} );

	describe( 'offering topics', () => {
		async function menuFor( props, value ) {
			const wrapper = mountRow( Object.assign( { qid: '' }, props ) );
			const lookup = wrapper.findComponent( CdxLookup );
			lookup.vm.$emit( 'update:input-value', value );
			await wrapper.vm.$nextTick();
			return lookup.props( 'menuItems' );
		}

		it( 'offers the allowed topics whose name matches, with their QID', async () => {
			expect( await menuFor( {}, 'doug' ) ).toEqual( [
				{ value: 'Q42', label: 'Douglas Adams (Q42)' }
			] );
		} );

		it( 'finds a topic by its QID, also when it has no name', async () => {
			expect( await menuFor( {}, 'q64' ) ).toEqual( [
				{ value: 'Q64', label: 'Q64' }
			] );
		} );

		it( 'offers nothing outside the allowed topics', async () => {
			expect( await menuFor( {}, 'Q90' ) ).toEqual( [] );
		} );

		it( 'offers nothing for an empty text', async () => {
			expect( await menuFor( {}, '' ) ).toEqual( [] );
		} );

		it( 'leaves out a topic that another row has', async () => {
			expect( await menuFor( { takenQids: [ 'Q42' ] }, 'q' ) ).toEqual( [
				{ value: 'Q64', label: 'Q64' }
			] );
		} );

		it( 'offers nothing in the offline client mode', async () => {
			expect( await menuFor( { offline: true }, 'doug' ) ).toEqual( [] );
		} );
	} );

	describe( 'the titles', () => {
		const validatorFor = ( props ) => mountRow( Object.assign( { titles: [] }, props ) )
			.findComponent( CdxChipInput ).props( 'chipValidator' );

		it( 'shows each title as a chip', () => {
			const wrapper = mountRow( { titles: [ 'Douglas Adams', 'Adams, Douglas' ] } );

			expect( wrapper.findComponent( CdxChipInput ).props( 'inputChips' ) ).toEqual( [
				{ value: 'Douglas Adams', label: 'Douglas Adams' },
				{ value: 'Adams, Douglas', label: 'Adams, Douglas' }
			] );
		} );

		it( 'accepts the title of an article', () => {
			expect( validatorFor()( 'Douglas Adams' ) ).toBe( true );
		} );

		it( 'does not mark an empty input as wrong', () => {
			expect( validatorFor()( '' ) ).toBe( true );
		} );

		it( 'refuses a title that cannot be a page', () => {
			expect( validatorFor()( 'Adams [writer]' ) ).toBe( false );
		} );

		it( 'refuses a page outside the main namespace', () => {
			expect( validatorFor()( 'Talk:Douglas Adams' ) ).toBe( false );
		} );

		it( 'refuses a title that a row already has, in any form', () => {
			expect( validatorFor( { takenTitles: [ 'Douglas Adams' ] } )( 'douglas_Adams' ) ).toBe( false );
		} );

		it( 'gives each title in its normal form', () => {
			const wrapper = mountRow( { titles: [] } );

			wrapper.findComponent( CdxChipInput ).vm.$emit( 'update:input-chips', [
				{ value: 'douglas_Adams', label: 'douglas_Adams' }
			] );

			expect( wrapper.emitted( 'update:titles' ) ).toEqual( [ [ [ 'Douglas Adams' ] ] ] );
		} );

		describe( 'when there are none', () => {
			const titlesStatus = ( wrapper ) => fieldStatus( wrapper, 'ext-wikilambda-opted-in-articles-control-row__titles' );

			it( 'is not wrong before the sysop has been to the field', () => {
				const wrapper = mountRow( { titles: [] } );

				expect( titlesStatus( wrapper ) ).toBe( 'default' );
			} );

			it( 'is wrong once the sysop leaves the field', async () => {
				const wrapper = mountRow( { titles: [] } );

				await wrapper.find( '.ext-wikilambda-opted-in-articles-control-row__titles input' ).trigger( 'focusout' );

				expect( titlesStatus( wrapper ) ).toBe( 'error' );
			} );

			it( 'is wrong once the last title goes, and right again with a new one', async () => {
				const wrapper = mountRow( { titles: [ 'A' ] } );

				wrapper.findComponent( CdxChipInput ).vm.$emit( 'update:input-chips', [] );
				await wrapper.setProps( { titles: [] } );
				expect( titlesStatus( wrapper ) ).toBe( 'error' );

				await wrapper.setProps( { titles: [ 'B' ] } );
				expect( titlesStatus( wrapper ) ).toBe( 'default' );
			} );
		} );
	} );

	describe( 'the links', () => {
		const links = ( wrapper ) => wrapper.findAll( 'a' );

		it( 'open the topic on Abstract Wikipedia and the first title, in a new tab', () => {
			const wrapper = mountRow( { titles: [ 'Douglas Adams', 'Adams, Douglas' ] } );

			expect( links( wrapper ).map( ( link ) => link.attributes( 'href' ) ) ).toEqual( [
				'https://abstract.example/wiki/Q42',
				'/wiki/Douglas Adams'
			] );
			links( wrapper ).forEach( ( link ) => {
				expect( link.attributes( 'target' ) ).toBe( '_blank' );
				expect( link.attributes( 'rel' ) ).toBe( 'noopener' );
			} );
		} );

		it( 'stay in place, disabled, while the row has no topic and no title', () => {
			const wrapper = mountRow( { qid: '', titles: [] } );

			expect( links( wrapper ) ).toHaveLength( 2 );
			links( wrapper ).forEach( ( link ) => {
				expect( link.attributes( 'href' ) ).toBeUndefined();
				expect( link.attributes( 'aria-disabled' ) ).toBe( 'true' );
				expect( link.classes() ).toContain( 'cdx-button--fake-button--disabled' );
			} );
		} );
	} );

	describe( 'the remove button', () => {
		// The chips have remove buttons of their own.
		const removeButtonOf = ( wrapper ) => wrapper.findAllComponents( CdxButton )
			.find( ( button ) => button.classes( 'ext-wikilambda-opted-in-articles-control-row__remove' ) );

		it( 'asks to remove the row, with itself for the popover to point at', async () => {
			const wrapper = mountRow();
			const removeButton = removeButtonOf( wrapper );

			await removeButton.trigger( 'click' );

			expect( wrapper.emitted( 'remove' ) ).toEqual( [ [ removeButton.vm ] ] );
		} );

		it( 'cannot be used in the offline client mode', () => {
			const wrapper = mountRow( { offline: true } );

			expect( removeButtonOf( wrapper ).element.disabled ).toBe( true );
		} );
	} );
} );
