/*!
 * WikiLambda unit test suite for the useCloneSource composable.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import loadComposable from '../helpers/loadComposable.js';
import useCloneSource from '../../../resources/ext.wikilambda.app/composables/useCloneSource.js';
import useMainStore from '../../../resources/ext.wikilambda.app/store/index.js';

describe( 'useCloneSource', () => {
	let store;

	beforeEach( () => {
		store = useMainStore();
		store.getAbstractWikipediaNamespace = 'Abstract Wikipedia';
		store.getAbstractCloneSource = undefined;
		store.getItemLabelData = vi.fn().mockImplementation( ( qid ) => (
			qid === 'Q90' ? { label: 'Paris' } : undefined
		) );
	} );

	it( 'gives no clone source when the new article is not a copy', () => {
		const [ { cloneSource } ] = loadComposable( () => useCloneSource() );

		expect( cloneSource.value ).toBeUndefined();
	} );

	it( 'gives the topic, page title and label of the copied article', () => {
		store.getAbstractCloneSource = 'Q90';

		const [ { cloneSource, cloneSourceTitle, cloneSourceLabel } ] = loadComposable( () => useCloneSource() );

		expect( cloneSource.value ).toBe( 'Q90' );
		expect( cloneSourceTitle.value ).toBe( 'Abstract Wikipedia:Q90' );
		expect( cloneSourceLabel.value ).toBe( 'Paris' );
	} );

	it( 'gives an empty label when there is no label data', () => {
		store.getAbstractCloneSource = 'Q64';

		const [ { cloneSourceLabel } ] = loadComposable( () => useCloneSource() );

		expect( cloneSourceLabel.value ).toBe( '' );
	} );
} );
