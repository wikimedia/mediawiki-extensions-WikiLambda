/*!
 * WikiLambda unit test suite for the ext.wikilambda.references initialisation.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
vi.mock( 'ext.wikilambda.references.vue', () => ( {} ) );

const hookHandlers = {};

// The module does its work when it loads, so each test loads a fresh copy.
async function loadModule() {
	vi.resetModules();
	await import( '../../../resources/ext.wikilambda.references/init.js' );
}

function getButtonNames() {
	return Array.from( document.querySelectorAll( '.ext-wikilambda-reference__button' ) )
		.map( ( button ) => button.getAttribute( 'aria-label' ) );
}

describe( 'ext.wikilambda.references', () => {
	beforeEach( () => {
		mw.hook = ( name ) => ( {
			add: ( handler ) => {
				hookHandlers[ name ] = handler;
			}
		} );
	} );

	afterEach( () => {
		delete mw.hook;
	} );

	it( 'names each reference button with its number', async () => {
		document.body.innerHTML = '<p>Paris<sup class="ext-wikilambda-reference">Source A</sup>' +
			' is a city<span class="ext-wikilambda-reference">Source B</span>.</p>';
		await loadModule();

		expect( getButtonNames() ).toEqual( [ 'Reference 1', 'Reference 2' ] );
	} );

	it( 'renumbers the buttons when new content adds a reference before them', async () => {
		document.body.innerHTML = '<div class="new-content"></div>' +
			'<p>Paris<sup class="ext-wikilambda-reference">Source A</sup></p>';
		await loadModule();
		expect( getButtonNames() ).toEqual( [ 'Reference 1' ] );

		const container = document.querySelector( '.new-content' );
		container.innerHTML = '<sup class="ext-wikilambda-reference">Source B</sup>';
		hookHandlers[ 'wikilambda.references.content' ]( container );

		expect( container.querySelector( 'button' ).getAttribute( 'aria-label' ) ).toBe( 'Reference 1' );
		expect( getButtonNames() ).toEqual( [ 'Reference 1', 'Reference 2' ] );
	} );
} );
