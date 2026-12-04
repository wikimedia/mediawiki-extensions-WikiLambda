/*!
 * WikiLambda unit test suite helper for the titles of the opted-in articles
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

/**
 * Enough of mw.Title and mw.util to tell an article title from the rest, and to link to it.
 */
const mockArticleTitles = () => {
	mw.util = { getUrl: vi.fn( ( title ) => `/wiki/${ title }` ) };
	mw.Title.newFromText = ( text ) => {
		const name = text.trim().replace( /_/g, ' ' );
		if ( !name || /[#<>[\]{}|]/.test( name ) ) {
			return null;
		}
		const normal = name.charAt( 0 ).toUpperCase() + name.slice( 1 );
		return {
			getNamespaceId: () => ( normal.startsWith( 'Talk:' ) ? 1 : 0 ),
			getPrefixedText: () => normal
		};
	};
};

export {
	mockArticleTitles
};
