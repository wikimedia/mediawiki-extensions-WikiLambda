/*!
 * WikiLambda unit test suite for the AbstractCloneCreateNotice component.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { shallowMount } from '@vue/test-utils';
import useMainStore from '../../../../resources/ext.wikilambda.app/store/index.js';
import AbstractCloneCreateNotice from '../../../../resources/ext.wikilambda.app/components/abstract/AbstractCloneCreateNotice.vue';

describe( 'AbstractCloneCreateNotice', () => {
	let store;

	function renderAbstractCloneCreateNotice() {
		return shallowMount( AbstractCloneCreateNotice, {
			global: {
				stubs: {
					'cdx-message': false
				}
			}
		} );
	}

	beforeEach( () => {
		store = useMainStore();
		store.getAbstractWikipediaNamespace = 'Abstract Wikipedia';
		store.getAbstractCloneSource = undefined;
		store.getItemLabelData = vi.fn().mockImplementation( ( qid ) => ( {
			label: { Q90: 'Paris' }[ qid ] || qid
		} ) );
	} );

	it( 'shows nothing when the new article is not a copy', () => {
		const wrapper = renderAbstractCloneCreateNotice();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-clone-create-notice' ).exists() ).toBe( false );
	} );

	it( 'shows a notice that names the article to copy and its topic', () => {
		store.getAbstractCloneSource = 'Q90';

		const wrapper = renderAbstractCloneCreateNotice();

		const notice = wrapper.findComponent( { name: 'CdxMessage' } );
		expect( notice.exists() ).toBe( true );
		expect( notice.classes() ).toContain( 'ext-wikilambda-app-abstract-clone-create-notice' );
		expect( notice.props( 'type' ) ).toBe( 'notice' );
		expect( global.mw.message ).toHaveBeenCalledWith( 'wikilambda-abstract-special-create-clone-notice', [
			'Abstract Wikipedia:Q90', 'Paris'
		] );
	} );

	it( 'links to the create page without an article to copy', () => {
		store.getAbstractCloneSource = 'Q90';

		const wrapper = renderAbstractCloneCreateNotice();

		const emptyLink = wrapper.find( '.ext-wikilambda-app-abstract-clone-create-notice a' );
		expect( emptyLink.attributes( 'href' ) ).toBe( '/wiki/Special:CreateAbstract' );
		expect( emptyLink.text() ).toBe( 'Start with an empty article instead' );
	} );
} );
