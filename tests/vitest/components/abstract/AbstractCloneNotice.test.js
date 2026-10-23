/*!
 * WikiLambda unit test suite for the AbstractCloneNotice component.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { shallowMount } from '@vue/test-utils';
import useMainStore from '../../../../resources/ext.wikilambda.app/store/index.js';
import AbstractCloneNotice from '../../../../resources/ext.wikilambda.app/components/abstract/AbstractCloneNotice.vue';

describe( 'AbstractCloneNotice', () => {
	let store;

	function renderAbstractCloneNotice() {
		return shallowMount( AbstractCloneNotice, {
			global: {
				stubs: {
					'cdx-message': false
				}
			}
		} );
	}

	beforeEach( () => {
		store = useMainStore();
		store.getAbstractWikiId = 'Q319';
		store.getAbstractWikipediaNamespace = 'Abstract Wikipedia';
		store.getAbstractCloneSource = undefined;
		store.getItemLabelData = vi.fn().mockImplementation( ( qid ) => ( {
			label: { Q42: 'Douglas Adams', Q319: 'Jupiter' }[ qid ] || qid
		} ) );
	} );

	it( 'shows nothing when the article is not a copy', () => {
		const wrapper = renderAbstractCloneNotice();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-clone-notice' ).exists() ).toBe( false );
	} );

	it( 'shows a warning that the user cannot dismiss, when the article is a copy', () => {
		store.getAbstractCloneSource = 'Q42';

		const wrapper = renderAbstractCloneNotice();

		const notice = wrapper.findComponent( { name: 'CdxMessage' } );
		expect( notice.exists() ).toBe( true );
		expect( notice.classes() ).toContain( 'ext-wikilambda-app-abstract-clone-notice' );
		expect( notice.props( 'type' ) ).toBe( 'warning' );
		expect( notice.props( 'allowUserDismiss' ) ).toBe( false );
	} );

	it( 'names the copied article and the new topic', () => {
		store.getAbstractCloneSource = 'Q42';

		renderAbstractCloneNotice();

		expect( global.mw.message ).toHaveBeenCalledWith( 'wikilambda-abstract-clone-notice', [
			'Abstract Wikipedia:Q42', 'Douglas Adams', 'Jupiter'
		] );
	} );
} );
