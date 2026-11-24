/*!
 * WikiLambda unit test suite for the Abstract Wiki Pinia store
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { setActivePinia, createPinia } from 'pinia';
import Constants from '../../../../resources/ext.wikilambda.app/Constants.js';
import useMainStore from '../../../../resources/ext.wikilambda.app/store/index.js';
import ApiError from '../../../../resources/ext.wikilambda.app/store/classes/ApiError.js';

const mockLang = 'Z1002';
const mockQid = 'Q96807071';
const ledeQid = 'Q8776414';

const mockEmptyAbstractContent = {
	qid: mockQid,
	sections: {
		Q8776414: {
			index: 0,
			fragments: [ 'Z89' ]
		}
	}
};

const fragmentsOf = ( content ) => content.sections[ ledeQid ].fragments;

const mockAbstractContent = {
	qid: mockQid,
	sections: {
		Q8776414: {
			index: 0,
			fragments: [
				'Z89',
				{ Z1K1: 'Z7', Z7K1: 'Z444', Z444K1: 'some composition' }
			]
		}
	}
};
const mockAbstractContentHybrid = {
	qid: mockQid,
	sections: {
		Q8776414: {
			index: 0,
			fragments: [
				{ Z1K1: 'Z9', Z9K1: 'Z89' },
				{
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z444' },
					Z444K1: { Z1K1: 'Z6', Z6K1: 'some composition' }
				}
			]
		}
	}
};

describe( 'abstractWiki Pinia store', () => {
	let store;

	beforeEach( () => {
		setActivePinia( createPinia() );
		store = useMainStore();
		store.jsonObject = { abstractwiki: {} };

		store.fragments = {};
		store.fragmentPromises = new Map();
		store.sectionHashes = {};
		store.qid = undefined;
		store.revisionId = undefined;
		store.highlight = undefined;
		store.previewLanguageZid = mockLang;

		// Every action here runs on an abstract page, where the interaction
		// events carry the topic Qid and the abstract content model
		Object.defineProperty( store, 'isAbstractContent', {
			value: vi.fn().mockReturnValue( true )
		} );
		Object.defineProperty( store, 'getUserLangZid', { value: 'Z1003' } );
		Object.defineProperty( store, 'getItemLabelData', {
			value: vi.fn().mockReturnValue( { label: 'Abstract Wikipedia' } )
		} );
	} );

	describe( 'Getters', () => {
		describe( 'getAbstractWikiId', () => {
			it( 'returns undefined when qid is not set', () => {
				store.qid = undefined;
				expect( store.getAbstractWikiId ).toBeUndefined();
			} );

			it( 'returns the qid when it is set', () => {
				store.qid = mockQid;
				expect( store.getAbstractWikiId ).toBe( mockQid );
			} );
		} );

		describe( 'getAbstractWikiRevisionId', () => {
			it( 'returns undefined when revisionId is not set', () => {
				store.revisionId = undefined;
				expect( store.getAbstractWikiRevisionId ).toBeUndefined();
			} );

			it( 'returns the revisionId when it is set', () => {
				store.revisionId = 100;
				expect( store.getAbstractWikiRevisionId ).toBe( 100 );
			} );
		} );

		describe( 'getAbstractCloneSource', () => {
			it( 'returns undefined when the new article is not a copy', () => {
				expect( store.getAbstractCloneSource ).toBeUndefined();
			} );

			it( 'returns the qid of the copied article when it is set', () => {
				store.cloneSource = 'Q42';
				expect( store.getAbstractCloneSource ).toBe( 'Q42' );
			} );
		} );

		describe( 'getAbstractEditSummary', () => {
			const cloneConfig = {
				cloneSummary: 'Copied from [[Abstract Wikipedia:Q42]]',
				cloneSummaryWithComment: '$2; copied from [[Abstract Wikipedia:Q42]]'
			};

			beforeEach( () => {
				Object.defineProperty( store, 'getWikilambdaConfig', {
					value: cloneConfig,
					configurable: true
				} );
			} );

			it( 'returns the summary of the user when the article is not a copy', () => {
				expect( store.getAbstractEditSummary( 'Add the lede' ) ).toBe( 'Add the lede' );
			} );

			it( 'returns the link to the copied article, from the server, when the user gives no summary', () => {
				store.cloneSource = 'Q42';
				expect( store.getAbstractEditSummary( '  ' ) ).toBe( 'Copied from [[Abstract Wikipedia:Q42]]' );
			} );

			it( 'adds the link to the copied article after the summary of the user', () => {
				store.cloneSource = 'Q42';
				expect( store.getAbstractEditSummary( ' Add the $1 lede ' ) )
					.toBe( 'Add the $1 lede; copied from [[Abstract Wikipedia:Q42]]' );
			} );

			it( 'shortens a long summary of the user, so that the link fits', () => {
				store.cloneSource = 'Q42';
				const summary = store.getAbstractEditSummary( 'a'.repeat( 600 ) );
				expect( summary.length ).toBe( Constants.EDIT_SUMMARY_CHARS_MAX );
				expect( summary.endsWith( 'a…; copied from [[Abstract Wikipedia:Q42]]' ) ).toBe( true );
			} );
		} );

		describe( 'getAbstractContentSections', () => {
			it( 'returns undefined if there is not abstract content', () => {
				expect( store.getAbstractContentSections ).toBeUndefined();
			} );

			it( 'returns an empty string if there are no sections', () => {
				store.jsonObject.abstractwiki = { qid: mockQid, sections: {} };
				expect( store.getAbstractContentSections ).toEqual( [] );
			} );

			it( 'returns data for each section', () => {
				store.jsonObject.abstractwiki = mockEmptyAbstractContent;
				const expected = [ {
					index: 0,
					fragments: [ 'Z89' ],
					fragmentsPath: 'abstractwiki.sections.Q8776414.fragments',
					isLede: true,
					labelData: { label: 'Abstract Wikipedia' },
					qid: 'Q8776414'
				} ];
				expect( store.getAbstractContentSections ).toEqual( expected );
			} );
		} );

		describe( 'getAbstractSectionHashes', () => {
			it( 'returns empty array if section has no hashes', () => {
				store.sectionHashes = {};
				expect( store.getAbstractSectionHashes( ledeQid ) ).toEqual( [] );
			} );

			it( 'returns the hashes for a given section', () => {
				store.sectionHashes = {
					[ ledeQid ]: [ 'hash1', 'hash2', 'hash3' ]
				};
				expect( store.getAbstractSectionHashes( ledeQid ) ).toEqual( [ 'hash1', 'hash2', 'hash3' ] );
			} );

			it( 'returns empty array for an unknown section', () => {
				store.sectionHashes = {
					[ ledeQid ]: [ 'hash1', 'hash2' ]
				};
				expect( store.getAbstractSectionHashes( 'Q9999' ) ).toEqual( [] );
			} );
		} );

		describe( 'getAbstractWikipediaNamespace', () => {
			it( 'returns the value of wgWikiLambdaAbstractPrimaryNamespace', () => {
				expect( store.getAbstractWikipediaNamespace ).toEqual( 'Abstract_Wikipedia' );
			} );
		} );

		describe( 'getPreviewLanguageZid', () => {
			it( 'returns getUserLangZid when previewLanguageZid is not set', () => {
				store.previewLanguageZid = undefined;
				Object.defineProperty( store, 'getUserLangZid', { value: 'Z1004' } );
				expect( store.getPreviewLanguageZid ).toBe( 'Z1004' );
			} );

			it( 'returns previewLanguageZid when set', () => {
				store.previewLanguageZid = 'Z1003';
				expect( store.getPreviewLanguageZid ).toBe( 'Z1003' );
			} );
		} );

		describe( 'getFragmentPreview', () => {
			it( 'returns undefined if the fragment is not stored', () => {
				expect( store.getFragmentPreview( 'hash', 'Z1002' ) ).toBeUndefined();
			} );

			it( 'returns the stored fragment preview for a given language', () => {
				const fragmentPreview = {
					hasError: false,
					isDirty: false,
					isLoading: false,
					error: null,
					html: '<b>Preview</b>'
				};
				store.fragments = {
					'some-hash:Z1002': fragmentPreview
				};
				expect( store.getFragmentPreview( 'some-hash', 'Z1002' ) ).toEqual( fragmentPreview );
			} );
		} );

		describe( 'getFunctionCallLink', () => {
			const fragmentPath = 'abstractwiki.sections.Q8776414.fragments.1';

			function setFragment( fragment ) {
				store.jsonObject.abstractwiki = {
					qid: mockQid,
					sections: {
						Q8776414: {
							index: 0,
							fragments: [ { Z1K1: 'Z9', Z9K1: 'Z89' }, fragment ]
						}
					}
				};
			}

			function getCall( url ) {
				const params = new URLSearchParams( url.split( '?' )[ 1 ] );
				return JSON.parse( params.get( 'call' ) );
			}

			function argumentReference( key ) {
				return {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' },
					Z18K1: { Z1K1: 'Z6', Z6K1: key }
				};
			}

			// A hybrid function call to Z10001 with arguments for the topic and the language
			const innerCall = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
				Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10001' },
				Z10001K1: argumentReference( 'Z825K1' ),
				Z10001K2: argumentReference( 'Z825K2' )
			};

			beforeEach( () => {
				store.qid = mockQid;
				Object.defineProperty( store, 'getUserLangCode', { value: 'en' } );
			} );

			afterEach( () => {
				vi.useRealTimers();
			} );

			it( 'returns a link to the function page with the article context replaced', () => {
				vi.useFakeTimers();
				vi.setSystemTime( new Date( '2026-08-31T12:00:00Z' ) );
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' },
					Z10000K1: { Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' }, Z18K1: { Z1K1: 'Z6', Z6K1: 'Z825K1' } },
					Z10000K2: { Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' }, Z18K1: { Z1K1: 'Z6', Z6K1: 'Z825K2' } },
					Z10000K3: { Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' }, Z18K1: { Z1K1: 'Z6', Z6K1: 'Z825K3' } }
				} );

				const url = store.getFunctionCallLink( fragmentPath );

				expect( url.startsWith( '/view/en/Z10000?' ) ).toBe( true );
				expect( getCall( url ) ).toEqual( {
					Z1K1: 'Z7',
					Z7K1: 'Z10000',
					Z10000K1: { Z1K1: 'Z6091', Z6091K1: mockQid },
					Z10000K2: mockLang,
					Z10000K3: {
						Z1K1: 'Z7',
						Z7K1: 'Z20808',
						Z20808K1: '2026-08-31',
						Z20808K2: mockLang
					}
				} );
			} );

			it( 'returns null when the fragment has an empty function reference', () => {
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: '' }
				} );

				expect( store.getFunctionCallLink( fragmentPath ) ).toBeNull();
			} );

			it( 'returns null when the function is an empty string', () => {
				setFragment( { Z1K1: 'Z7', Z7K1: '' } );

				expect( store.getFunctionCallLink( fragmentPath ) ).toBeNull();
			} );

			it( 'returns null when the function is not a reference', () => {
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10001' }
					}
				} );

				expect( store.getFunctionCallLink( fragmentPath ) ).toBeNull();
			} );

			it( 'returns null when the fragment is not an object', () => {
				setFragment( { Z1K1: 'Z9', Z9K1: 'Z89' } );

				expect( store.getFunctionCallLink( fragmentPath ) ).toBeNull();
			} );

			it( 'returns null when there is no fragment at the key path', () => {
				setFragment( { Z1K1: 'Z9', Z9K1: 'Z89' } );

				expect( store.getFunctionCallLink( 'abstractwiki.sections.Q8776414.fragments.5' ) ).toBeNull();
			} );

			it( 'returns the link when the URL is close to the limit', () => {
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' },
					Z10000K1: { Z1K1: 'Z6', Z6K1: 'a'.repeat( Constants.URL_CHARS_MAX - 200 ) }
				} );

				const url = store.getFunctionCallLink( fragmentPath );

				expect( url.length ).toBeGreaterThan( Constants.URL_CHARS_MAX - 200 );
				expect( url.length ).toBeLessThanOrEqual( Constants.URL_CHARS_MAX );
			} );

			it( 'returns null when the encoded URL is longer than the limit', () => {
				// Each 'é' is encoded as '%C3%A9': the call is short,
				// but the encoded URL is longer than the limit.
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' },
					Z10000K1: { Z1K1: 'Z6', Z6K1: 'é'.repeat( Math.ceil( Constants.URL_CHARS_MAX / 6 ) ) }
				} );

				expect( store.getFunctionCallLink( fragmentPath ) ).toBeNull();
			} );

			it( 'returns a link for a function call in an argument of a fragment', () => {
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' },
					Z10000K1: innerCall
				} );

				const url = store.getFunctionCallLink( `${ fragmentPath }.Z10000K1` );

				expect( url.startsWith( '/view/en/Z10001?' ) ).toBe( true );
				expect( getCall( url ) ).toEqual( {
					Z1K1: 'Z7',
					Z7K1: 'Z10001',
					Z10001K1: { Z1K1: 'Z6091', Z6091K1: mockQid },
					Z10001K2: mockLang
				} );
			} );

			it( 'returns a link for a function call in a typed list item of a fragment', () => {
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' },
					Z10000K1: [ { Z1K1: 'Z9', Z9K1: 'Z1' }, innerCall ]
				} );

				const url = store.getFunctionCallLink( `${ fragmentPath }.Z10000K1.1` );

				expect( url.startsWith( '/view/en/Z10001?' ) ).toBe( true );
				expect( getCall( url ) ).toEqual( {
					Z1K1: 'Z7',
					Z7K1: 'Z10001',
					Z10001K1: { Z1K1: 'Z6091', Z6091K1: mockQid },
					Z10001K2: mockLang
				} );
			} );

			it( 'returns null when the function call has an empty argument reference', () => {
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' },
					Z10000K1: argumentReference( '' )
				} );

				expect( store.getFunctionCallLink( fragmentPath ) ).toBeNull();
			} );

			it( 'returns null when the function call has an argument reference that Wikifunctions cannot resolve', () => {
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' },
					Z10000K1: argumentReference( 'Z10000K1' )
				} );

				expect( store.getFunctionCallLink( fragmentPath ) ).toBeNull();
			} );

			it( 'returns null when a function call at a lower level has an empty argument reference', () => {
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' },
					Z10000K1: {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10001' },
						Z10001K1: argumentReference( 'Z825K1' ),
						Z10001K2: {
							Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
							Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10002' },
							Z10002K1: argumentReference( '' )
						}
					}
				} );

				expect( store.getFunctionCallLink( fragmentPath ) ).toBeNull();
			} );

			it( 'returns null when the object is not a function call', () => {
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z10000' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10001' }
				} );

				expect( store.getFunctionCallLink( fragmentPath ) ).toBeNull();
			} );

			it( 'returns null when the function is not a valid function reference', () => {
				setFragment( {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z0' }
				} );

				expect( store.getFunctionCallLink( fragmentPath ) ).toBeNull();
			} );
		} );

		describe( 'getHighlightedFragment', () => {
			it( 'returns undefined if no highlighted fragment', () => {
				expect( store.getHighlightedFragment ).toBeUndefined();
			} );

			it( 'returns the keyPath of the highlighted fragment', () => {
				const keyPath = 'abstractwiki.sections.Q8776414.fragments.1';
				store.highlight = keyPath;
				expect( store.getHighlightedFragment ).toBe( keyPath );
			} );
		} );

		describe( 'getSelectedFragment', () => {
			it( 'returns undefined if no selected fragment', () => {
				expect( store.getSelectedFragment ).toBeUndefined();
			} );

			it( 'returns the keyPath of the selected fragment', () => {
				const keyPath = 'abstractwiki.sections.Q8776414.fragments.1';
				store.selection = keyPath;
				expect( store.getSelectedFragment ).toBe( keyPath );
			} );
		} );

		describe( 'getProvenanceFragment', () => {
			it( 'returns undefined if no provenance popover is open', () => {
				expect( store.getProvenanceFragment ).toBeUndefined();
			} );

			it( 'returns the keyPath of the fragment whose provenance popover is open', () => {
				const keyPath = 'abstractwiki.sections.Q8776414.fragments.1';
				store.provenance = keyPath;
				expect( store.getProvenanceFragment ).toBe( keyPath );
			} );
		} );

		describe( 'getReorderingSection', () => {
			it( 'returns undefined if no section is in reorder mode', () => {
				expect( store.getReorderingSection ).toBeUndefined();
			} );

			it( 'returns the path of the fragments of the section in reorder mode', () => {
				store.reorderingSection = 'abstractwiki.sections.Q8776414.fragments';
				expect( store.getReorderingSection ).toBe( 'abstractwiki.sections.Q8776414.fragments' );
			} );
		} );

		describe( 'getFreshRequest', () => {
			it( 'returns a request that is not running and has no error, by default', () => {
				expect( store.getFreshRequest( 'suchgood#', 'Z1002' ) ).toEqual( { isLoading: false, error: null } );
			} );

			it( 'returns the state of the request for a fragment and language', () => {
				store.freshRequests = { 'suchgood#:Z1002': { isLoading: true, error: null } };
				expect( store.getFreshRequest( 'suchgood#', 'Z1002' ) ).toEqual( { isLoading: true, error: null } );
				expect( store.getFreshRequest( 'suchgood#', 'Z1003' ) ).toEqual( { isLoading: false, error: null } );
			} );
		} );

		describe( 'hasFragmentProvenance', () => {
			const fragmentKeyPath = 'abstractwiki.sections.Q8776414.fragments.2';
			const previewKey = `hash2:${ mockLang }`;

			beforeEach( () => {
				store.sectionHashes = { Q8776414: [ 'hash1', 'hash2' ] };
			} );

			it( 'returns false when the fragment has no hash or no preview', () => {
				store.sectionHashes = {};
				expect( store.hasFragmentProvenance( fragmentKeyPath ) ).toBe( false );

				store.sectionHashes = { Q8776414: [ 'hash1', 'hash2' ] };
				expect( store.hasFragmentProvenance( fragmentKeyPath ) ).toBe( false );
			} );

			it( 'returns false when the preview has nothing to show, e.g. while it loads', () => {
				store.fragments = { [ previewKey ]: { isLoading: true, metadata: {} } };
				expect( store.hasFragmentProvenance( fragmentKeyPath ) ).toBe( false );
			} );

			it( 'returns true when the preview came from the fragment store', () => {
				store.fragments = { [ previewKey ]: { html: '<p>text</p>', fromFragmentStore: true } };
				expect( store.hasFragmentProvenance( fragmentKeyPath ) ).toBe( true );
			} );

			it( 'returns true when the preview has a render date', () => {
				store.fragments = { [ previewKey ]: { error: {}, renderDate: '20261105120000' } };
				expect( store.hasFragmentProvenance( fragmentKeyPath ) ).toBe( true );
			} );

			it( 'returns true when the preview has freshness metadata', () => {
				store.fragments = {
					[ previewKey ]: { html: '<p>text</p>', metadata: { functionCallFreshResult: 'true' } }
				};
				expect( store.hasFragmentProvenance( fragmentKeyPath ) ).toBe( true );
			} );

			it( 'reads the preview in the preview language', () => {
				store.fragments = { 'hash2:Z1787': { html: '<p>text</p>', fromFragmentStore: true } };
				expect( store.hasFragmentProvenance( fragmentKeyPath ) ).toBe( false );
			} );
		} );

		describe( 'getSuggestedHtmlFunctions', () => {
			it( 'returns empty list if nothing set', () => {
				expect( store.getSuggestedHtmlFunctions ).toEqual( [] );
			} );

			it( 'returns the list of suggested function zids', () => {
				store.suggestedHtmlFunctions = [ 'Z10001', 'Z10002' ];
				expect( store.getSuggestedHtmlFunctions ).toEqual( [ 'Z10001', 'Z10002' ] );
			} );
		} );

		describe( 'getPendingCount', () => {
			it( 'returns false if section has no hashes', () => {
				store.sectionHashes = {};
				expect( store.getPendingCount( 'Q101', 'Z1002' ) ).toBe( false );
			} );

			it( 'returns 0 if all fragments are rendered', () => {
				store.sectionHashes = {
					Q101: [ 'hash1', 'hash2' ]
				};
				store.fragments = {
					'hash1:Z1002': { isPending: false, html: 'rendered' },
					'hash2:Z1002': { isPending: false, html: 'rendered' }
				};
				expect( store.getPendingCount( 'Q101', 'Z1002' ) ).toBe( 0 );
			} );

			it( 'returns count of missing fragments', () => {
				store.sectionHashes = {
					Q101: [ 'hash1', 'hash2', 'hash3' ]
				};
				store.fragments = {
					'hash1:Z1002': { isPending: false, html: 'rendered' }
				};
				expect( store.getPendingCount( 'Q101', 'Z1002' ) ).toBe( 2 );
			} );

			it( 'returns count of pending fragments', () => {
				store.sectionHashes = {
					Q101: [ 'hash1', 'hash2', 'hash3' ]
				};
				store.fragments = {
					'hash1:Z1002': { isPending: false, html: 'rendered' },
					'hash2:Z1002': { isPending: true },
					'hash3:Z1002': { isPending: true }
				};
				expect( store.getPendingCount( 'Q101', 'Z1002' ) ).toBe( 2 );
			} );

			it( 'returns count of both missing and pending fragments', () => {
				store.sectionHashes = {
					Q101: [ 'hash1', 'hash2' ]
				};
				store.fragments = {
					'hash1:Z1002': { isPending: false, html: 'rendered' },
					'hash2:Z1002': { isPending: false, html: 'rendered' },
					'hash1:Z1003': { isPending: true }
				};
				expect( store.getPendingCount( 'Q101', 'Z1003' ) ).toBe( 2 );
			} );
		} );

		describe( 'isSectionPending', () => {
			it( 'returns false if getPendingCount returns 0', () => {
				Object.defineProperty( store, 'getPendingCount', {
					value: vi.fn( () => 0 )
				} );
				expect( store.isSectionPending( 'Q101', 'Z1002' ) ).toBe( false );
			} );

			it( 'returns true if getPendingCount returns a positive number', () => {
				Object.defineProperty( store, 'getPendingCount', {
					value: vi.fn( () => 2 )
				} );
				expect( store.isSectionPending( 'Q101', 'Z1002' ) ).toBe( true );
			} );
		} );

		describe( 'isLanguageSeen', () => {
			it( 'returns false if fragments is empty', () => {
				store.fragments = {};
				expect( store.isLanguageSeen( 'Z1002' ) ).toBe( false );
			} );

			it( 'returns true if language is present in fragments', () => {
				store.fragments = {
					'hash1:Z1002': { isPending: false, html: 'rendered' }
				};
				expect( store.isLanguageSeen( 'Z1002' ) ).toBe( true );
			} );

			it( 'returns false if language is not present in fragments', () => {
				store.fragments = {
					'hash1:Z1002': { isPending: false, html: 'rendered' }
				};
				expect( store.isLanguageSeen( 'Z1003' ) ).toBe( false );
			} );

			it( 'returns true if language is present among multiple languages', () => {
				store.fragments = {
					'hash1:Z1002': { isPending: false, html: 'rendered' },
					'hash1:Z1003': { isPending: false, html: 'rendered' },
					'hash2:Z1002': { isPending: false, html: 'rendered' }
				};
				expect( store.isLanguageSeen( 'Z1003' ) ).toBe( true );
			} );
		} );
	} );

	describe( 'Actions', () => {
		describe( 'setAbstractWikiId', () => {
			beforeEach( () => {
				store.jsonObject = { abstractwiki: {} };
			} );

			it( 'sets the qid in the state', () => {
				store.setAbstractWikiId( mockQid );
				expect( store.qid ).toBe( mockQid );
			} );

			it( 'sets the qid in the abstract content json', () => {
				store.setAbstractWikiId( mockQid );
				expect(
					store.jsonObject[ Constants.STORED_OBJECTS.ABSTRACT ][ Constants.ABSTRACT_WIKI_QID ]
				).toBe( mockQid );
			} );
		} );

		describe( 'setAbstractWikiRevisionId', () => {
			it( 'sets the revisionId in the state', () => {
				store.setAbstractWikiRevisionId( 100 );
				expect( store.revisionId ).toBe( 100 );
			} );
		} );

		describe( 'setAbstractSectionHashes', () => {
			beforeEach( () => {
				store.sectionHashes = {};
			} );

			it( 'sets the array of hashes for a given qid', () => {
				store.setAbstractSectionHashes( 'Q101', [ 'hash1', 'hash2', 'hash3' ] );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash1', 'hash2', 'hash3' ] );
			} );

			it( 'overwrites existing data only for the given hash', () => {
				store.sectionHashes = { Q101: [ 'oldhash' ], Q102: [ 'goodhash' ] };

				store.setAbstractSectionHashes( 'Q101', [ 'hash1', 'hash2', 'hash3' ] );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash1', 'hash2', 'hash3' ] );
				expect( store.sectionHashes.Q102 ).toEqual( [ 'goodhash' ] );
			} );
		} );

		describe( 'setAbstractFragmentHash', () => {
			beforeEach( () => {
				store.sectionHashes = {};
			} );

			it( 'initializes the section and sets the hash if section did not exist', () => {
				store.setAbstractFragmentHash( 'Q101', 0, 'hash1' );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash1' ] );
			} );

			it( 'sets the hash at the given index for an existing section', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2', 'hash3' ] };
				store.setAbstractFragmentHash( 'Q101', 1, 'newhash' );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash1', 'newhash', 'hash3' ] );
			} );

			it( 'does not overwrite other sections', () => {
				store.sectionHashes = { Q101: [ 'hash1' ], Q102: [ 'goodhash' ] };
				store.setAbstractFragmentHash( 'Q101', 0, 'newhash' );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'newhash' ] );
				expect( store.sectionHashes.Q102 ).toEqual( [ 'goodhash' ] );
			} );
		} );

		describe( 'initializeAbstractWikiContent', () => {
			const mockRevisions = {};

			afterEach( () => {
				delete mockRevisions.displayed;
				delete mockRevisions.current;
			} );

			beforeEach( () => {
				// Mock WikiLambdaConfig
				Object.defineProperty( store, 'getWikilambdaConfig', {
					value: {
						title: mockQid,
						content: JSON.stringify( mockAbstractContent )
					}
				} );
				// Mock user language
				Object.defineProperty( store, 'getUserLangCode', { value: 'en' } );
				Object.defineProperty( store, 'getUserLangZid', { value: mockLang } );
				// Mock store actions
				store.setAbstractWikiId = vi.fn();
				store.setJsonObject = vi.fn();
				store.fetchZids = vi.fn();
				store.fetchItems = vi.fn();
				store.setInitialized = vi.fn();
				store.setSuggestedHtmlFunctions = vi.fn();
				// Mock mw.config.get to inject the suggested-Wikifunctions list
				// that ClientHooks::onMakeGlobalVariablesScript would emit at runtime.
				const originalConfigGet = global.mw.config.get.getMockImplementation();
				global.mw.config.get.mockImplementation( ( key ) => {
					if ( key === 'wgWikiLambdaAbstractSuggestions' ) {
						return [ 'Z10001', 'badzid', 'Z10002' ];
					}
					if ( key === 'wgRevisionId' ) {
						return mockRevisions.displayed;
					}
					if ( key === 'wgCurRevisionId' ) {
						return mockRevisions.current;
					}
					return originalConfigGet ? originalConfigGet( key ) : null;
				} );
			} );

			it( 'sets the revisionId when displaying an old revision', async () => {
				mockRevisions.displayed = 100;
				mockRevisions.current = 200;

				await store.initializeAbstractWikiContent();

				expect( store.getAbstractWikiRevisionId ).toBe( 100 );
			} );

			it( 'does not set the revisionId when displaying the latest revision', async () => {
				mockRevisions.displayed = 200;
				mockRevisions.current = 200;

				await store.initializeAbstractWikiContent();

				expect( store.getAbstractWikiRevisionId ).toBeUndefined();
			} );

			it( 'initializes the Abstract Wiki content', async () => {
				// Call initialize and await for resolution
				await store.initializeAbstractWikiContent();

				// Content is transformed to hybrid and stored
				const transformedContent = {
					namespace: 'abstractwiki',
					zobject: mockAbstractContentHybrid
				};
				expect( store.setJsonObject ).toHaveBeenCalledWith( transformedContent );

				// Qid is set from title
				expect( store.setAbstractWikiId ).toHaveBeenCalledWith( mockQid );

				// Suggested functions are initialized
				expect( store.setSuggestedHtmlFunctions ).toHaveBeenCalledWith( [ 'Z10001', 'Z10002' ] );

				// Zids are extracted and fetched
				const extractedZids = { zids: [ 'Z1', 'Z9', 'Z89', 'Z7', 'Z444', 'Z6', 'Z10001', 'Z10002' ] };
				expect( store.fetchZids ).toHaveBeenCalledWith( extractedZids );

				// Qids are extracted from content
				const extractedQids = { ids: [ mockQid, ledeQid ] };
				expect( store.fetchItems ).toHaveBeenCalledWith( extractedQids );

				// Preview language set from fallback chain
				expect( store.previewLanguageZid ).toBe( mockLang );

				// Set page as initialized
				expect( store.setInitialized ).toHaveBeenCalledWith( true );

				// Fragment hashes for each section are initialized
				expect( store.sectionHashes ).toHaveProperty( 'Q8776414' );
				expect( store.sectionHashes.Q8776414.length ).toBe( 1 );
			} );

			it( 'also prefetches the page title qid when creating a new Abstract Article', async () => {
				// Override WikiLambdaConfig for "new page" case (qid placeholder)
				Object.defineProperty( store, 'getWikilambdaConfig', {
					value: {
						title: mockQid,
						content: JSON.stringify( {
							...mockEmptyAbstractContent,
							qid: Constants.ABSTRACT_WIKI_NEW_QID_PLACEHOLDER
						} )
					}
				} );

				await store.initializeAbstractWikiContent();

				// Qids from content plus the title qid are fetched
				const extractedQidsNew = { ids: [ ledeQid, mockQid ] };
				expect( store.fetchItems ).toHaveBeenCalledWith( extractedQidsNew );
			} );

			it( 'sets the abstract wiki Id in the content when creating new content', async () => {
				// Override WikiLambdaConfig for "new page" case (qid placeholder)
				Object.defineProperty( store, 'getWikilambdaConfig', {
					value: {
						title: mockQid,
						content: JSON.stringify( {
							...mockEmptyAbstractContent,
							qid: Constants.ABSTRACT_WIKI_NEW_QID_PLACEHOLDER
						} )
					}
				} );

				// Call initialize and await for resolution
				await store.initializeAbstractWikiContent();

				expect( store.setJsonObject ).toHaveBeenCalled();
				expect( store.setAbstractWikiId ).toHaveBeenCalledWith( mockQid );

				const setJsonObjectOrder = store.setJsonObject.mock.invocationCallOrder[ 0 ];
				const setAbstractWikiIdOrder = store.setAbstractWikiId.mock.invocationCallOrder[ 0 ];

				expect( setJsonObjectOrder ).toBeLessThan( setAbstractWikiIdOrder );
			} );

			describe( 'when the new article is a copy of another article', () => {
				const sourceQid = 'Q42';
				const otherQid = 'Q5';
				const mockSourceContent = {
					qid: sourceQid,
					sections: {
						Q8776414: {
							index: 0,
							fragments: [
								'Z89',
								{ Z1K1: 'Z7', Z7K1: 'Z444', Z444K1: { Z1K1: 'Z18', Z18K1: 'Z825K1' } },
								{
									Z1K1: 'Z7',
									Z7K1: 'Z445',
									Z445K1: { Z1K1: 'Z6091', Z6091K1: sourceQid },
									Z445K2: { Z1K1: 'Z6091', Z6091K1: otherQid }
								}
							]
						}
					}
				};

				beforeEach( () => {
					store.setDirty = vi.fn();
				} );

				it( 'sets the clone source when the new topic is not known yet', async () => {
					Object.defineProperty( store, 'getWikilambdaConfig', {
						value: {
							title: '',
							cloneFrom: sourceQid,
							content: JSON.stringify( mockSourceContent )
						}
					} );

					await store.initializeAbstractWikiContent();

					expect( store.getAbstractCloneSource ).toBe( sourceQid );
					expect( store.setDirty ).not.toHaveBeenCalled();
				} );

				it( 'changes the topic in the fragments and sets the page as changed when the new topic is known', async () => {
					Object.defineProperty( store, 'getWikilambdaConfig', {
						value: {
							title: mockQid,
							cloneFrom: sourceQid,
							content: JSON.stringify( mockSourceContent )
						}
					} );

					await store.initializeAbstractWikiContent();

					expect( store.getAbstractCloneSource ).toBe( sourceQid );
					const storedContent = store.setJsonObject.mock.calls[ 0 ][ 0 ].zobject;
					// An argument reference to the topic does not change
					expect( fragmentsOf( storedContent )[ 1 ].Z444K1 ).toEqual( {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' },
						Z18K1: { Z1K1: 'Z6', Z6K1: 'Z825K1' }
					} );
					// The old topic changes to the new topic; other items do not change
					expect( fragmentsOf( storedContent )[ 2 ].Z445K1 ).toEqual( {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6091' },
						Z6091K1: { Z1K1: 'Z6', Z6K1: mockQid }
					} );
					expect( fragmentsOf( storedContent )[ 2 ].Z445K2 ).toEqual( {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6091' },
						Z6091K1: { Z1K1: 'Z6', Z6K1: otherQid }
					} );
					expect( store.setAbstractWikiId ).toHaveBeenCalledWith( mockQid );
					expect( store.setDirty ).toHaveBeenCalled();
					// The labels of both topics are fetched
					expect( store.fetchItems ).toHaveBeenCalledWith( {
						ids: [ sourceQid, ledeQid, mockQid, otherQid ]
					} );
				} );

				it( 'ignores a clone source that is not a valid qid', async () => {
					Object.defineProperty( store, 'getWikilambdaConfig', {
						value: {
							title: mockQid,
							cloneFrom: 'not a qid',
							content: JSON.stringify( mockSourceContent )
						}
					} );

					await store.initializeAbstractWikiContent();

					expect( store.getAbstractCloneSource ).toBeUndefined();
					expect( store.setDirty ).not.toHaveBeenCalled();
				} );
			} );
		} );

		describe( 'setAbstractCloneSource', () => {
			it( 'sets the qid of the copied article in the state', () => {
				store.setAbstractCloneSource( 'Q42' );
				expect( store.cloneSource ).toBe( 'Q42' );
			} );
		} );

		describe( 'setAbstractCloneTopic', () => {
			const itemReference = ( qid ) => ( {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6091' },
				Z6091K1: { Z1K1: 'Z6', Z6K1: qid }
			} );

			beforeEach( () => {
				store.cloneSource = 'Q42';
				store.jsonObject[ Constants.STORED_OBJECTS.ABSTRACT ] = {
					qid: '',
					sections: {
						[ ledeQid ]: {
							index: { Z1K1: 'Z6', Z6K1: '0' },
							fragments: [
								{ Z1K1: 'Z9', Z9K1: 'Z89' },
								{
									Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
									Z7K1: { Z1K1: 'Z9', Z9K1: 'Z445' },
									Z445K1: itemReference( 'Q42' ),
									Z445K2: itemReference( 'Q5' )
								}
							]
						}
					}
				};
				store.setDirty = vi.fn();
			} );

			it( 'changes the references to the old topic in the fragments to the new topic', async () => {
				await store.setAbstractCloneTopic( mockQid );

				const fragment = fragmentsOf( store.jsonObject[ Constants.STORED_OBJECTS.ABSTRACT ] )[ 1 ];
				expect( fragment.Z445K1 ).toEqual( itemReference( mockQid ) );
				expect( fragment.Z445K2 ).toEqual( itemReference( 'Q5' ) );
			} );

			it( 'sets the page as changed', async () => {
				await store.setAbstractCloneTopic( mockQid );

				expect( store.setDirty ).toHaveBeenCalled();
			} );

			it( 'rebuilds the hashes of the fragments', async () => {
				store.setAbstractSectionHashes( ledeQid, [ 'old hash' ] );

				await store.setAbstractCloneTopic( mockQid );

				const hashes = store.sectionHashes[ ledeQid ];
				expect( hashes.length ).toBe( 1 );
				expect( hashes[ 0 ] ).not.toBe( 'old hash' );
			} );
		} );

		describe( 'setPreviewLanguageZid', () => {
			it( 'sets the preview language ZID', () => {
				store.setPreviewLanguageZid( 'Z1004' );
				expect( store.previewLanguageZid ).toBe( 'Z1004' );
			} );
		} );

		describe( 'validateAbstractWikiContent', () => {
			beforeEach( () => {
				store.setError = vi.fn();
			} );

			it( 'returns true when there are no empty references', () => {
				Object.defineProperty( store, 'getEmptyReferencesKeyPaths', {
					value: vi.fn().mockReturnValue( [] ),
					configurable: true
				} );

				const result = store.validateAbstractWikiContent();

				expect( result ).toBe( true );
				expect( store.setError ).not.toHaveBeenCalled();
			} );

			it( 'returns true and sets errors when there are empty references', () => {
				const emptyRefs = [
					'abstractwiki.sections.Q8776414.fragments.2.Z400',
					'abstractwiki.sections.Q8776414.fragments.3.Z7K1.Z801K1.Z1K1'
				];
				Object.defineProperty( store, 'getEmptyReferencesKeyPaths', {
					value: vi.fn().mockReturnValue( emptyRefs ),
					configurable: true
				} );

				const result = store.validateAbstractWikiContent();

				expect( result ).toBe( true );
				expect( store.setError ).toHaveBeenCalledTimes( 2 );
				expect( store.setError ).toHaveBeenCalledWith( {
					errorId: 'abstractwiki.sections.Q8776414.fragments.2.Z400',
					errorMessageKey: 'wikilambda-empty-reference-warning',
					errorType: Constants.ERROR_TYPES.ERROR
				} );
				expect( store.setError ).toHaveBeenCalledWith( {
					errorId: 'abstractwiki.sections.Q8776414.fragments.3.Z7K1.Z801K1.Z1K1',
					errorMessageKey: 'wikilambda-empty-reference-warning',
					errorType: Constants.ERROR_TYPES.ERROR
				} );
			} );
		} );

		describe( 'submitAbstractWikiContent', () => {
			let postWithEditTokenMock;

			beforeEach( () => {
				store.qid = mockQid;
				store.jsonObject = { abstractwiki: mockAbstractContentHybrid };

				// Mock mw.Api.postWithEditToken
				postWithEditTokenMock = vi.fn( () => new Promise( ( resolve ) => {
					resolve( { edit: { result: 'Success', pageid: 1, title: mockQid } } );
				} ) );
				mw.Api = vi.fn( function () {
					return {
						postWithEditToken: postWithEditTokenMock
					};
				} );
			} );

			it( 'submits a new Abstract Wiki object to create', async () => {
				await store.submitAbstractWikiContent( { summary: 'some summary' } );

				expect( postWithEditTokenMock ).toHaveBeenCalledWith( {
					action: 'edit',
					format: 'json',
					formatversion: '2',
					summary: 'some summary',
					title: `Abstract_Wikipedia:${ mockQid }`,
					text: JSON.stringify( mockAbstractContent, null, 4 )
				}, { signal: undefined } );
			} );

			it( 'adds the link to the copied article to the summary of a copy', async () => {
				store.cloneSource = 'Q42';
				Object.defineProperty( store, 'getWikilambdaConfig', {
					value: {
						cloneSummary: 'Copied from [[Abstract Wikipedia:Q42]]',
						cloneSummaryWithComment: '$2; copied from [[Abstract Wikipedia:Q42]]'
					},
					configurable: true
				} );

				await store.submitAbstractWikiContent( { summary: 'some summary' } );

				expect( postWithEditTokenMock ).toHaveBeenCalledWith(
					expect.objectContaining( { summary: 'some summary; copied from [[Abstract Wikipedia:Q42]]' } ),
					{ signal: undefined }
				);
			} );

			it( 'gives the copied article to the server, to tag the copy', async () => {
				store.cloneSource = 'Q42';

				await store.submitAbstractWikiContent( { summary: 'some summary' } );

				expect( postWithEditTokenMock ).toHaveBeenCalledWith(
					expect.objectContaining( { abstractwikiclonefrom: 'Abstract_Wikipedia:Q42' } ),
					{ signal: undefined }
				);
			} );

			it( 'does not give a copied article to the server when the article is not a copy', async () => {
				await store.submitAbstractWikiContent( { summary: 'some summary' } );

				expect( postWithEditTokenMock.mock.calls[ 0 ][ 0 ] ).not.toHaveProperty( 'abstractwikiclonefrom' );
			} );

			it( 'submits an unchanged undo as an undo', async () => {
				Object.defineProperty( store, 'getWikilambdaConfig', {
					value: {
						content: JSON.stringify( mockAbstractContent ),
						undo: { rev: 12345, after: 12344 }
					},
					configurable: true
				} );

				await store.submitAbstractWikiContent( { summary: 'some summary' } );

				expect( postWithEditTokenMock ).toHaveBeenCalledWith( {
					action: 'edit',
					format: 'json',
					formatversion: '2',
					summary: 'some summary',
					title: `Abstract_Wikipedia:${ mockQid }`,
					undo: 12345,
					undoafter: 12344
				}, { signal: undefined } );
			} );

			it( 'submits a changed undo as a normal edit', async () => {
				Object.defineProperty( store, 'getWikilambdaConfig', {
					value: {
						content: JSON.stringify( Object.assign( {}, mockAbstractContent, { sections: {} } ) ),
						undo: { rev: 12345, after: 12344 }
					},
					configurable: true
				} );

				await store.submitAbstractWikiContent( { summary: 'some summary' } );

				const params = postWithEditTokenMock.mock.calls[ 0 ][ 0 ];
				expect( params.text ).toBe( JSON.stringify( mockAbstractContent, null, 4 ) );
				expect( params.undo ).toBeUndefined();
				expect( params.undoafter ).toBeUndefined();
			} );

			it( 'sends the CAPTCHA fields with the edit', async () => {
				await store.submitAbstractWikiContent( {
					summary: 'some summary',
					captcha: { captchaid: '', captchaword: 'token' }
				} );

				expect( postWithEditTokenMock ).toHaveBeenCalledWith(
					expect.objectContaining( { captchaid: '', captchaword: 'token' } ),
					{ signal: undefined }
				);
			} );

			it( 'rejects with the response when the server asks for a CAPTCHA', async () => {
				const response = { edit: { result: 'Failure', captcha: { type: 'hcaptcha' } } };
				postWithEditTokenMock.mockResolvedValue( response );

				const error = await store.submitAbstractWikiContent( { summary: 'some summary' } )
					.catch( ( e ) => e );

				expect( error ).toBeInstanceOf( ApiError );
				expect( error.response ).toEqual( response );
			} );
		} );

		describe( 'onlyNeededFragments', () => {
			const keys = [
				'hash1:Z1002',
				'hash2:Z1002',
				'hash3:Z1002'
			];
			const fragments = [
				{ Z1K1: 'Z7', Z7K1: 'Z401' },
				{ Z1K1: 'Z7', Z7K1: 'Z402' },
				{ Z1K1: 'Z7', Z7K1: 'Z403' }
			];

			beforeEach( () => {
				Object.defineProperty( store, 'getViewMode', { value: false, configurable: true } );
			} );

			it( 'in view mode returns all keys and undefined fragments', () => {
				Object.defineProperty( store, 'getViewMode', { value: true, configurable: true } );
				const [ neededKeys, neededFragments ] = store.onlyNeededFragments( keys, fragments, 'Z1002' );
				expect( neededKeys ).toEqual( keys );
				expect( neededFragments ).toBeUndefined();
			} );

			it( 'returns all keys and canonicalized fragments if language was never seen', () => {
				store.fragments = {};
				const [ neededKeys, neededFragments ] = store.onlyNeededFragments( keys, fragments, 'Z1002' );
				expect( neededKeys ).toEqual( keys );
				expect( neededFragments ).toHaveLength( 3 );
			} );

			it( 'returns missing and pending fragments if language was seen', () => {
				store.fragments = {
					'hash1:Z1002': { isPending: false, html: 'rendered' },
					'hash2:Z1002': { isPending: true }
					/* hash3 missing */
				};
				const [ neededKeys, neededFragments ] = store.onlyNeededFragments( keys, fragments, 'Z1002' );
				expect( neededKeys ).toEqual( [ 'hash2:Z1002', 'hash3:Z1002' ] );
				expect( neededFragments ).toHaveLength( 2 );
			} );

			it( 'returns empty arrays if all fragments are rendered', () => {
				store.fragments = {
					'hash1:Z1002': { isPending: false, html: 'rendered' },
					'hash2:Z1002': { isPending: false, html: 'rendered' },
					'hash3:Z1002': { isPending: false, html: 'rendered' }
				};
				const [ neededKeys, neededFragments ] = store.onlyNeededFragments( keys, fragments, 'Z1002' );
				expect( neededKeys ).toEqual( [] );
				expect( neededFragments ).toEqual( [] );
			} );
		} );

		describe( 'fetchSectionPreview', () => {
			const fragments = [
				{ Z1K1: 'Z7', Z7K1: 'Z401' },
				{ Z1K1: 'Z7', Z7K1: 'Z402' }
			];
			const fragmentHashes = [ 'hash1', 'hash2' ];

			let postMock;
			let getMock;
			let getTokenMock;

			beforeEach( () => {
				store.qid = mockQid;
				store.fragments = {};
				store.fragmentPromises = new Map();

				store.setError = vi.fn();
				store.processFragmentResponse = vi.fn();

				Object.defineProperty( store, 'getViewMode', { value: false, configurable: true } );

				const response = {
					abstractwiki_fetch_section: {
						[ ledeQid ]: [
							{ success: true, value: '<p>Fragment 1</p>' },
							{ success: true, value: '<p>Fragment 2</p>' }
						]
					}
				};
				postMock = vi.fn().mockResolvedValue( response );
				getMock = vi.fn().mockResolvedValue( response );
				getTokenMock = vi.fn().mockResolvedValue( 'csrf-token' );
				mw.Api = vi.fn( function () {
					return {
						get: getMock,
						getToken: getTokenMock,
						post: postMock
					};
				} );
			} );

			it( 'does nothing if view mode, language seen and section not pending', async () => {
				Object.defineProperty( store, 'getViewMode', { value: true } );
				Object.defineProperty( store, 'isSectionPending', { value: vi.fn( () => false ) } );

				store.fragments = { [ `hash1:${ mockLang }` ]: { isPending: false, html: 'rendered' } };

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( postMock ).not.toHaveBeenCalled();
			} );

			it( 'does nothing if all requested fragments are already available', async () => {
				store.fragments = {
					[ `hash1:${ mockLang }` ]: { isPending: false, html: 'rendered' },
					[ `hash2:${ mockLang }` ]: { isPending: false, html: 'rendered' }
				};

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( postMock ).not.toHaveBeenCalled();
			} );

			it( 'sets fragments as loading before the request', async () => {
				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( store.fragments[ `hash1:${ mockLang }` ] ).toHaveProperty( 'isLoading' );
				expect( store.fragments[ `hash2:${ mockLang }` ] ).toHaveProperty( 'isLoading' );
			} );

			it( 'makes the API call as a GET with no fragments in view mode', async () => {
				Object.defineProperty( store, 'getViewMode', { value: true } );

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				// The persisted-fragment read is idempotent, so it is issued as a
				// cacheable GET rather than a POST.
				expect( postMock ).not.toHaveBeenCalled();
				expect( getMock ).toHaveBeenCalledWith( {
					action: 'abstractwiki_fetch_section',
					format: 'json',
					formatversion: '2',
					abstractwiki_fetch_section_topic: mockQid,
					abstractwiki_fetch_section_section: ledeQid,
					abstractwiki_fetch_section_language: mockLang
				}, { signal: undefined } );
			} );

			it( 'sends the stored revision in view mode', async () => {
				Object.defineProperty( store, 'getViewMode', { value: true } );
				store.revisionId = 100;

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( getMock ).toHaveBeenCalledWith( {
					action: 'abstractwiki_fetch_section',
					format: 'json',
					formatversion: '2',
					abstractwiki_fetch_section_topic: mockQid,
					abstractwiki_fetch_section_section: ledeQid,
					abstractwiki_fetch_section_language: mockLang,
					abstractwiki_fetch_section_revision: 100
				}, { signal: undefined } );
			} );

			it( 'does not request a revision in edit mode', async () => {
				store.revisionId = 100;

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( postMock ).toHaveBeenCalled();
				expect( postMock.mock.calls[ 0 ][ 0 ].abstractwiki_fetch_section_revision ).toBeUndefined();
			} );

			it( 'makes the API call as a POST with a fragments array in edit mode', async () => {
				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				const expectedFragments = JSON.stringify( fragments );

				// Rendering unsaved fragments is a write under an elevated right, so
				// it stays a POST rather than the read path's GET.
				expect( getMock ).not.toHaveBeenCalled();
				expect( postMock ).toHaveBeenCalledWith( {
					action: 'abstractwiki_fetch_section',
					format: 'json',
					formatversion: '2',
					abstractwiki_fetch_section_topic: mockQid,
					abstractwiki_fetch_section_section: ledeQid,
					abstractwiki_fetch_section_language: mockLang,
					abstractwiki_fetch_section_token: 'csrf-token',
					abstractwiki_fetch_section_fragments: expectedFragments
				}, { signal: undefined } );
			} );

			it( 'makes the API call with a filtered fragments array in edit mode', async () => {
				store.fragments = {
					[ `hash1:${ mockLang }` ]: { isPending: false, html: 'rendered' },
					[ `hash2:${ mockLang }` ]: { isPending: true }
				};

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				// hash1 fragment is ready, hash2 fragment will be requested
				const expectedFragments = JSON.stringify( [ fragments[ 1 ] ] );

				expect( postMock ).toHaveBeenCalledWith( {
					action: 'abstractwiki_fetch_section',
					format: 'json',
					formatversion: '2',
					abstractwiki_fetch_section_topic: mockQid,
					abstractwiki_fetch_section_section: ledeQid,
					abstractwiki_fetch_section_language: mockLang,
					abstractwiki_fetch_section_token: 'csrf-token',
					abstractwiki_fetch_section_fragments: expectedFragments
				}, { signal: undefined } );
			} );

			it( 'processes each fragmnet response on success', async () => {
				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( store.processFragmentResponse ).toHaveBeenCalledTimes( 2 );
				expect( store.processFragmentResponse ).toHaveBeenCalledWith(
					`hash1:${ mockLang }`,
					{ success: true, value: '<p>Fragment 1</p>' }
				);
				expect( store.processFragmentResponse ).toHaveBeenCalledWith(
					`hash2:${ mockLang }`,
					{ success: true, value: '<p>Fragment 2</p>' }
				);
			} );

			it( 'sets error if response length does not match requested fragment count (fragmentKeys)', async () => {
				postMock = vi.fn().mockResolvedValue( {
					[ ledeQid ]: [ { success: true, value: '<p>Fragment 1</p>' } ]
				} );
				mw.Api = vi.fn( function () {
					return { post: postMock, getToken: getTokenMock };
				} );

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( store.setError ).toHaveBeenCalled();
				expect( store.processFragmentResponse ).not.toHaveBeenCalled();
			} );

			it( 'sets error on API failure', async () => {
				postMock = vi.fn().mockRejectedValue( new ApiError( 'error-code', { error: { message: 'error!' } } ) );
				mw.Api = vi.fn( function () {
					return { post: postMock, getToken: getTokenMock };
				} );

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( store.setError ).toHaveBeenCalled();
			} );

			it( 'sets the fragments of a failed request as pending', async () => {
				postMock = vi.fn().mockRejectedValue( new ApiError( 'error-code', { error: { message: 'error!' } } ) );
				mw.Api = vi.fn( function () {
					return { post: postMock, getToken: getTokenMock };
				} );

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( store.fragments[ `hash1:${ mockLang }` ] ).toEqual( expect.objectContaining( {
					isLoading: false,
					isPending: true
				} ) );
				expect( store.fragments[ `hash2:${ mockLang }` ].isPending ).toBe( true );
			} );

			it( 'sets the fragments as pending if the response length does not match', async () => {
				postMock = vi.fn().mockResolvedValue( {
					[ ledeQid ]: [ { success: true, value: '<p>Fragment 1</p>' } ]
				} );
				mw.Api = vi.fn( function () {
					return { post: postMock, getToken: getTokenMock };
				} );

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( store.fragments[ `hash1:${ mockLang }` ].isPending ).toBe( true );
				expect( store.fragments[ `hash2:${ mockLang }` ].isPending ).toBe( true );
			} );

			it( 'requests the fragments of a failed request again', async () => {
				postMock.mockRejectedValueOnce( new ApiError( 'error-code', { error: { message: 'error!' } } ) );
				const payload = {
					section: ledeQid,
					fragments,
					fragmentHashes
				};

				await store.fetchSectionPreview( payload );
				await store.fetchSectionPreview( payload );

				expect( postMock ).toHaveBeenCalledTimes( 2 );
				expect( store.processFragmentResponse ).toHaveBeenCalledTimes( 2 );
			} );

			it( 'holds a promise for every requested fragment while the request runs', () => {
				const promise = store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( store.fragmentPromises.has( `hash1:${ mockLang }` ) ).toBe( true );
				expect( store.fragmentPromises.has( `hash2:${ mockLang }` ) ).toBe( true );

				return promise;
			} );

			it( 'clears loading state and promises in finally', async () => {
				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( store.fragments[ `hash1:${ mockLang }` ].isLoading ).toBe( false );
				expect( store.fragments[ `hash2:${ mockLang }` ].isLoading ).toBe( false );
				expect( store.fragmentPromises.has( `hash1:${ mockLang }` ) ).toBe( false );
				expect( store.fragmentPromises.has( `hash2:${ mockLang }` ) ).toBe( false );
			} );

			it( 'sends one request when two calls ask for the same pending fragments', async () => {
				// A pending fragment always counts as needed, so without the
				// in-flight map the second call would ask for it again
				store.fragments = {
					[ `hash1:${ mockLang }` ]: { isPending: true },
					[ `hash2:${ mockLang }` ]: { isPending: true }
				};

				const first = store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );
				const second = store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				await Promise.all( [ first, second ] );

				expect( postMock ).toHaveBeenCalledTimes( 1 );
			} );

			it( 'processes every fragment of the section in view mode when a key repeats', async () => {
				Object.defineProperty( store, 'getViewMode', { value: true } );
				const rendered = [
					{ success: true, value: '<p>Fragment 1</p>' },
					{ success: true, value: '<p>Fragment 2</p>' },
					{ success: true, value: '<p>Fragment 1</p>' }
				];
				getMock.mockResolvedValue( { abstractwiki_fetch_section: { [ ledeQid ]: rendered } } );

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments: [ ...fragments, fragments[ 0 ] ],
					fragmentHashes: [ ...fragmentHashes, 'hash1' ]
				} );

				expect( store.setError ).not.toHaveBeenCalled();
				expect( store.processFragmentResponse ).toHaveBeenCalledTimes( 3 );
				expect( store.processFragmentResponse ).toHaveBeenNthCalledWith( 3, `hash1:${ mockLang }`, rendered[ 2 ] );
			} );

			it( 'processes every fragment of the section in view mode when another section fetches a key', async () => {
				Object.defineProperty( store, 'getViewMode', { value: true } );
				store.fragmentPromises.set( `hash1:${ mockLang }`, Promise.resolve() );

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments,
					fragmentHashes
				} );

				expect( store.setError ).not.toHaveBeenCalled();
				expect( store.processFragmentResponse ).toHaveBeenCalledTimes( 2 );
				expect( store.processFragmentResponse ).toHaveBeenNthCalledWith(
					2, `hash2:${ mockLang }`, { success: true, value: '<p>Fragment 2</p>' }
				);
			} );
		} );

		describe( 'processFragmentResponse', () => {
			const fragmentKey = `hash1:${ mockLang }`;

			beforeEach( () => {
				store.fragments = {
					[ fragmentKey ]: {
						isPending: false,
						isLoading: false,
						hasError: false,
						html: 'old fragment',
						retryCount: 0,
						unavailableRetryCount: 0
					}
				};

				store.setRenderedFragment = vi.fn();
				store.enqueueFragmentPreview = vi.fn();
				store.fetchZids = vi.fn();

				vi.useFakeTimers();
			} );

			afterEach( () => {
				vi.useRealTimers();
			} );

			it( 'processes a successful fragment and calls the setter', () => {
				const result = { success: true, value: '<p>rendered</p>' };

				store.processFragmentResponse( fragmentKey, result );

				expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, {
					language: mockLang,
					html: '<p>rendered</p>',
					isPending: false,
					metadata: null,
					renderDate: null,
					fromFragmentStore: false
				} );
			} );

			it( 'keeps the metadata and render date of a successful fragment', () => {
				const metadata = {
					functionCallCachedOn: '2026-10-24T00:47:20Z',
					cachedWikidataEntities: [ 'Z6', 'Q42' ]
				};
				const result = {
					success: true,
					value: '<p>rendered</p>',
					metadata,
					renderDate: '20261024004720'
				};

				store.processFragmentResponse( fragmentKey, result );

				expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, {
					language: mockLang,
					html: '<p>rendered</p>',
					isPending: false,
					metadata,
					renderDate: '20261024004720',
					fromFragmentStore: false
				} );
			} );

			it( 'processes a pending fragment and calls the setter (if no retry)', () => {
				const result = { success: true, pending: true };

				store.processFragmentResponse( fragmentKey, result );

				expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, {
					language: mockLang,
					isPending: true
				} );

				// Also make sure there's no retries
				expect( store.enqueueFragmentPreview ).not.toHaveBeenCalled();
			} );

			it( 'processes a pending fragment and enqueues retry job if under max retries', () => {
				const result = { success: true, pending: true };
				const job = vi.fn();

				store.processFragmentResponse( fragmentKey, result, job );

				expect( store.fragments[ fragmentKey ].retryCount ).toBe( 1 );
				expect( store.setRenderedFragment ).not.toHaveBeenCalled();

				// Assert that a job has been enqueued after the first-retry backoff
				// delay (INITIAL_RETRY_DELAY = 2000ms for retryCount === 1).
				vi.advanceTimersByTime( 2100 );

				expect( store.enqueueFragmentPreview ).toHaveBeenCalledTimes( 1 );
				store.enqueueFragmentPreview.mock.calls[ 0 ][ 0 ]();
				expect( job ).toHaveBeenCalled();
			} );

			it( 'sets fragment as pending if max retries reached', () => {
				store.fragments[ fragmentKey ].retryCount = 2;
				const result = { success: true, pending: true };
				const job = vi.fn();

				store.processFragmentResponse( fragmentKey, result, job );

				expect( store.fragments[ fragmentKey ].retryCount ).toBe( 3 );
				expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, {
					language: mockLang,
					isPending: true
				} );

				// Advance the counter 2000 * 2^(retryCount-1) = 8000 to make sure that
				// no job is retried after the timer with the back off factor goes off
				vi.advanceTimersByTime( 8100 );
				expect( store.enqueueFragmentPreview ).not.toHaveBeenCalled();
			} );

			it( 'sets error with code and zid when failed fragment contains zerror', () => {
				const result = {
					success: false,
					value: {
						msg: 'apierror-abstractwiki_run_fragment-returned-zerror',
						httpStatusCode: 400,
						zerror: { Z1K1: 'Z5' },
						params: [ 'Z500' ]
					}
				};

				store.processFragmentResponse( fragmentKey, result );

				// Check that we asynchronously fetch the error zid for its label
				expect( store.fetchZids ).toHaveBeenCalledWith( { zids: [ 'Z500' ] } );

				expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, {
					language: mockLang,
					error: {
						type: Constants.ERROR_TYPES.ERROR,
						retry: false,
						code: 'apierror-abstractwiki_run_fragment-returned-zerror',
						zid: 'Z500',
						zerror: { Z1K1: 'Z5' }
					},
					metadata: null,
					renderDate: null,
					fromFragmentStore: false
				} );
			} );

			describe( 'fragment that waits for a busy rendering service', () => {
				const unavailable = {
					success: false,
					value: {
						msg: 'apierror-abstractwiki_run_fragment-service-unavailable',
						httpStatusCode: 503,
						zerror: null,
						params: []
					}
				};
				const unavailableNotice = {
					language: mockLang,
					isUnavailable: true,
					error: {
						type: Constants.ERROR_TYPES.NOTICE,
						code: 'wikilambda-abstract-preview-fragment-unavailable',
						params: [ '2' ],
						retry: false
					}
				};
				const unavailableError = {
					language: mockLang,
					error: {
						type: Constants.ERROR_TYPES.ERROR,
						retry: false,
						code: 'apierror-abstractwiki_run_fragment-service-unavailable',
						zid: '',
						zerror: null
					},
					metadata: null,
					renderDate: null,
					fromFragmentStore: false
				};

				it( 'shows a notice, and sets no timer', () => {
					// E.g. a fragment from a section request, which has no job
					store.processFragmentResponse( fragmentKey, unavailable );

					expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, unavailableNotice );
					// The fragment component requests the fragment again, not the store
					expect( store.fragments[ fragmentKey ].unavailableRetryCount ).toBe( 0 );
					expect( vi.getTimerCount() ).toBe( 0 );
				} );

				it( 'keeps the notice if the fragment is still pending, without the back-off', () => {
					store.fragments[ fragmentKey ].isUnavailable = true;

					store.processFragmentResponse( fragmentKey, { success: true, pending: true }, vi.fn() );

					expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, unavailableNotice );
					expect( store.fragments[ fragmentKey ].retryCount ).toBe( 0 );
					expect( vi.getTimerCount() ).toBe( 0 );
				} );

				it( 'does not handle a pending fragment that does not wait for the service', () => {
					store.processFragmentResponse( fragmentKey, { success: true, pending: true } );

					expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, {
						language: mockLang,
						isPending: true
					} );
				} );

				it( 'sets the error if the fragment has no retry count', () => {
					store.fragments[ fragmentKey ].unavailableRetryCount = undefined;

					store.processFragmentResponse( fragmentKey, unavailable );

					expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, unavailableError );
				} );

				it( 'sets the error if max retries reached', () => {
					store.fragments[ fragmentKey ].unavailableRetryCount = 10;

					store.processFragmentResponse( fragmentKey, unavailable );

					expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, unavailableError );
				} );

				describe( 'fragment that Wikifunctions rate-limited', () => {
					const rateLimited = {
						success: false,
						value: {
							msg: 'apierror-abstractwiki_run_fragment-rate-limited',
							httpStatusCode: 429,
							zerror: null,
							params: []
						}
					};
					const rateLimitedNotice = {
						language: mockLang,
						isUnavailable: true,
						error: {
							type: Constants.ERROR_TYPES.NOTICE,
							code: 'wikilambda-abstract-preview-fragment-rate-limited',
							params: [ '2' ],
							retry: false
						}
					};

					it( 'shows the rate limit notice, not the busy one', () => {
						store.processFragmentResponse( fragmentKey, rateLimited );

						expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, rateLimitedNotice );
					} );

					it( 'keeps the rate limit notice if the fragment is still pending', () => {
						store.fragments[ fragmentKey ].isUnavailable = true;
						store.fragments[ fragmentKey ].error = rateLimitedNotice.error;

						store.processFragmentResponse( fragmentKey, { success: true, pending: true }, vi.fn() );

						expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, rateLimitedNotice );
					} );

					it( 'shows the rate limit error at the retry limit', () => {
						store.fragments[ fragmentKey ].isUnavailable = true;
						store.fragments[ fragmentKey ].unavailableRetryCount = 2;

						store.processFragmentResponse( fragmentKey, rateLimited );

						expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, {
							language: mockLang,
							error: {
								type: Constants.ERROR_TYPES.ERROR,
								code: 'wikilambda-abstract-preview-fragment-rate-limited-failed',
								params: [],
								retry: true
							}
						} );
					} );
				} );

				describe( 'at the retry limit, while the fragment waits', () => {
					const retriesFailedError = {
						language: mockLang,
						error: {
							type: Constants.ERROR_TYPES.ERROR,
							code: 'wikilambda-abstract-preview-fragment-retries-failed',
							params: [],
							retry: true
						}
					};

					beforeEach( () => {
						store.fragments[ fragmentKey ].isUnavailable = true;
						store.fragments[ fragmentKey ].unavailableRetryCount = 2;
					} );

					it( 'shows the retries-failed error for a pending result, without the back-off', () => {
						store.processFragmentResponse( fragmentKey, { success: true, pending: true }, vi.fn() );

						expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, retriesFailedError );
						expect( store.fragments[ fragmentKey ].retryCount ).toBe( 0 );
						vi.advanceTimersByTime( 10000 );
						expect( store.enqueueFragmentPreview ).not.toHaveBeenCalled();
					} );

					it( 'shows the retries-failed error for a failure from the busy service', () => {
						store.processFragmentResponse( fragmentKey, unavailable );

						expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, retriesFailedError );
					} );

					it( 'starts the retries again when the user retries', () => {
						store.processFragmentResponse( fragmentKey, unavailable );
						// The error does not wait for the service
						store.fragments[ fragmentKey ].isUnavailable = false;

						store.processFragmentResponse( fragmentKey, unavailable );

						expect( store.setRenderedFragment ).toHaveBeenLastCalledWith( fragmentKey, unavailableNotice );
					} );

					it( 'shows a content error as it is', () => {
						store.processFragmentResponse( fragmentKey, {
							success: false,
							value: { msg: 'apierror-abstractwiki_run_fragment-returned-zerror', httpStatusCode: 422, params: [ 'Z570' ] }
						} );

						expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, expect.objectContaining( {
							error: expect.objectContaining( { code: 'apierror-abstractwiki_run_fragment-returned-zerror', zid: 'Z570' } )
						} ) );
					} );
				} );
			} );

			it( 'keeps whether a fragment came from the fragment store', () => {
				store.processFragmentResponse( fragmentKey, {
					success: true,
					value: '<p>rendered</p>',
					fromFragmentStore: true
				} );
				store.processFragmentResponse( fragmentKey, {
					success: false,
					value: { info: 'some unpredictable error structure' },
					fromFragmentStore: true
				} );

				expect( store.setRenderedFragment.mock.calls[ 0 ][ 1 ].fromFragmentStore ).toBe( true );
				expect( store.setRenderedFragment.mock.calls[ 1 ][ 1 ].fromFragmentStore ).toBe( true );
			} );

			it( 'keeps the render date and metadata of a failed fragment', () => {
				const metadata = { cachedWikidataEntities: [ 'Z6', 'L1-F2' ] };
				const result = {
					success: false,
					value: { info: 'some unpredictable error structure' },
					metadata,
					renderDate: '20261024004720'
				};

				store.processFragmentResponse( fragmentKey, result );

				expect( store.setRenderedFragment.mock.calls[ 0 ][ 1 ].renderDate ).toBe( '20261024004720' );
				expect( store.setRenderedFragment.mock.calls[ 0 ][ 1 ].metadata ).toEqual( metadata );
			} );

			it( 'sets fragment with unknown error', () => {
				const result = {
					success: false,
					value: { info: 'some unpredictable error structure' }
				};

				store.processFragmentResponse( fragmentKey, result );

				expect( store.setRenderedFragment ).toHaveBeenCalledWith( fragmentKey, {
					language: mockLang,
					error: {
						type: Constants.ERROR_TYPES.ERROR,
						retry: false,
						text: 'Unable to render this fragment due to an unknown error.'
					},
					metadata: null,
					renderDate: null,
					fromFragmentStore: false
				} );
			} );
		} );

		describe( 'Event logging', () => {
			const fragmentKey = `hash1:${ mockLang }`;
			const identity = {
				zobjectid: mockQid,
				zobjecttype: 'abstractwiki',
				zlang: 'Z1003',
				action_source: 'abstractwiki'
			};

			beforeEach( () => {
				store.qid = mockQid;
				store.fragments = {};
				store.setError = vi.fn();
				store.setRenderedFragment = vi.fn();
				store.enqueueFragmentPreview = vi.fn();
				store.fetchZids = vi.fn();
			} );

			it( 'emits one preview event for each section render that reaches the API', async () => {
				const response = {
					abstractwiki_fetch_section: {
						[ ledeQid ]: [ { success: true, value: '<p>Fragment</p>' } ]
					}
				};
				mw.Api = vi.fn( function () {
					return {
						get: vi.fn().mockResolvedValue( response ),
						getToken: vi.fn().mockResolvedValue( 'csrf-token' ),
						post: vi.fn().mockResolvedValue( response )
					};
				} );
				Object.defineProperty( store, 'getViewMode', { value: false, configurable: true } );

				await store.fetchSectionPreview( {
					section: ledeQid,
					fragments: [ { Z1K1: 'Z7', Z7K1: 'Z401' } ],
					fragmentHashes: [ 'hash1' ]
				} );

				expect( mw.testKitchen.getInstrument().send ).toHaveBeenCalledWith(
					'preview',
					Object.assign( {}, identity, { action_subtype: 'section_render' } )
				);
			} );

			it( 'emits a preview event with the failing function when a fragment fails', () => {
				store.processFragmentResponse( fragmentKey, {
					success: false,
					value: { msg: 'apierror-abstractwiki_run_fragment-returned-zerror', params: [ 'Z528' ] }
				} );

				expect( mw.testKitchen.getInstrument().send ).toHaveBeenCalledWith(
					'preview',
					Object.assign( {}, identity, {
						selectedfunctionzid: 'Z528',
						action_subtype: 'fragment_failure'
					} )
				);
			} );

			it( 'emits a preview event when a fragment stays pending', () => {
				store.processFragmentResponse( fragmentKey, { success: true, pending: true } );

				expect( mw.testKitchen.getInstrument().send ).toHaveBeenCalledWith(
					'preview',
					Object.assign( {}, identity, { action_subtype: 'fragment_pending' } )
				);
			} );

			it( 'emits a preview event when a single fragment render is asked for', () => {
				store.renderFragmentPreview( {
					fragmentHash: 'hash2',
					qid: mockQid,
					language: mockLang,
					fragment: { Z1K1: 'Z7', Z7K1: 'Z401' }
				} );

				expect( mw.testKitchen.getInstrument().send ).toHaveBeenCalledWith(
					'preview',
					Object.assign( {}, identity, { action_subtype: 'fragment_render' } )
				);
			} );
		} );

		describe( 'enqueueFragmentPreview', () => {
			beforeEach( () => {
				store.fragmentQueue = [];
				store.processFragmentQueue = vi.fn();
			} );

			it( 'adds a new job to the queue', () => {
				const mockJob = vi.fn().mockReturnValue( 'the right job!' );

				store.enqueueFragmentPreview( mockJob );

				expect( store.fragmentQueue.length ).toBe( 1 );
				expect( store.fragmentQueue[ 0 ]() ).toBe( 'the right job!' );
				expect( store.processFragmentQueue ).toHaveBeenCalled();
			} );
		} );

		describe( 'processFragmentQueue', () => {
			beforeEach( () => {
				vi.useFakeTimers();

				store.queueRunning = false;
				store.fragmentQueue = [];
			} );

			afterEach( () => {
				vi.useRealTimers();
			} );

			it( 'does nothing if queue is already running', () => {
				store.queueRunning = true;

				const job = vi.fn();
				store.fragmentQueue.push( job );

				store.processFragmentQueue();

				expect( job ).not.toHaveBeenCalled();
			} );

			it( 'runs the first job immediately', () => {
				const job = vi.fn();
				store.fragmentQueue.push( job );

				store.processFragmentQueue();

				expect( job ).toHaveBeenCalledTimes( 1 );
				expect( store.queueRunning ).toBe( true );
			} );

			it( 'processes multiple jobs sequentially', () => {
				const job1 = vi.fn();
				const job2 = vi.fn();
				store.fragmentQueue.push( job1, job2 );

				store.processFragmentQueue();

				expect( job1 ).toHaveBeenCalledTimes( 1 );
				expect( job2 ).not.toHaveBeenCalled();

				vi.advanceTimersByTime( 2500 );

				expect( job2 ).toHaveBeenCalledTimes( 1 );
			} );

			it( 'stops when queue becomes empty', () => {
				const job = vi.fn();
				store.fragmentQueue.push( job );

				store.processFragmentQueue();

				expect( store.queueRunning ).toBe( true );

				vi.advanceTimersByTime( 2500 );

				expect( store.queueRunning ).toBe( false );
			} );
		} );

		describe( 'renderFragmentPreview', () => {
			const fragmentKey = `suchgood#:${ mockLang }`;
			const payload = {
				fragmentHash: 'suchgood#',
				fragment: fragmentsOf( mockAbstractContentHybrid )[ 1 ]
			};

			beforeEach( () => {
				store.qid = mockQid;
				store.fragments = {
					[ fragmentKey ]: {
						hasError: false,
						isLoading: false,
						error: null,
						html: 'old fragment'
					}
				};

				store.requestFragmentPreview = vi.fn();
				store.enqueueFragmentPreview = vi.fn();
			} );

			it( 'does not render again if there is a request in flight', async () => {
				store.fragmentPromises.set( fragmentKey, Promise.resolve() );

				await store.renderFragmentPreview( payload );

				expect( store.enqueueFragmentPreview ).not.toHaveBeenCalled();
			} );

			it( 'does not render again if fragment is loading', async () => {
				store.fragments[ fragmentKey ].isLoading = true;

				await store.renderFragmentPreview( payload );

				expect( store.enqueueFragmentPreview ).not.toHaveBeenCalled();
			} );

			it( 'sets loading state when ongoing render call', () => {
				store.fragments[ fragmentKey ].isLoading = undefined;

				store.renderFragmentPreview( payload );

				expect( store.enqueueFragmentPreview ).toHaveBeenCalled();
				expect( store.fragments[ fragmentKey ].isLoading ).toBe( true );
			} );

			it( 'adds new request job to the queue', () => {
				store.renderFragmentPreview( payload );

				expect( store.enqueueFragmentPreview ).toHaveBeenCalledTimes( 1 );

				const job = store.enqueueFragmentPreview.mock.calls[ 0 ][ 0 ];
				job();

				expect( store.requestFragmentPreview ).toHaveBeenCalledWith(
					Object.assign( { qid: mockQid, language: mockLang }, payload ),
					job
				);
			} );

			it( 'renders in the preview language of the request, also when it changes in the queue', () => {
				store.renderFragmentPreview( payload );
				store.previewLanguageZid = 'Z1001';

				const job = store.enqueueFragmentPreview.mock.calls[ 0 ][ 0 ];
				job();

				expect( store.requestFragmentPreview ).toHaveBeenCalledWith(
					expect.objectContaining( { language: mockLang } ),
					job
				);
			} );
		} );

		describe( 'requestFreshFragmentPreview', () => {
			let postMock;
			let getTokenMock;

			const fragmentKey = `suchgood#:${ mockLang }`;
			const payload = {
				fragmentHash: 'suchgood#',
				fragment: fragmentsOf( mockAbstractContentHybrid )[ 1 ]
			};

			/**
			 * @param {Object} result value of abstractwiki_run_fragment
			 */
			function respondWith( result ) {
				postMock.mockResolvedValue( { abstractwiki_run_fragment: result } );
			}

			beforeEach( () => {
				store.qid = mockQid;
				store.freshRequests = {};
				store.processFragmentResponse = vi.fn();

				postMock = vi.fn();
				getTokenMock = vi.fn().mockResolvedValue( 'csrf-token' );
				mw.Api = vi.fn( function () {
					return {
						post: postMock,
						getToken: getTokenMock
					};
				} );
			} );

			it( 'asks for a fresh render, and shows the new render', async () => {
				const result = { success: true, value: 'fresh render', metadata: { functionCallFreshResult: 'now' } };
				respondWith( result );

				const request = store.requestFreshFragmentPreview( payload );
				// The current render stays shown while the request runs
				expect( store.freshRequests[ fragmentKey ] ).toEqual( { isLoading: true, error: null } );
				await request;

				expect( postMock ).toHaveBeenCalledWith( expect.objectContaining( {
					action: 'abstractwiki_run_fragment',
					abstractwiki_run_fragment_qid: mockQid,
					abstractwiki_run_fragment_language: mockLang,
					abstractwiki_run_fragment_fresh: true,
					abstractwiki_run_fragment_token: 'csrf-token'
				} ), { signal: undefined } );
				expect( store.processFragmentResponse ).toHaveBeenCalledWith( fragmentKey, result );
				expect( store.freshRequests[ fragmentKey ] ).toEqual( { isLoading: false, error: null } );
			} );

			it( 'shows a failure caused by the content in place of the render, as the server stores it', async () => {
				const result = {
					success: false,
					value: { msg: 'apierror-abstractwiki_run_fragment-returned-zerror', httpStatusCode: 400, params: [ 'Z507' ] }
				};
				respondWith( result );

				await store.requestFreshFragmentPreview( payload );

				expect( store.processFragmentResponse ).toHaveBeenCalledWith( fragmentKey, result );
				expect( store.freshRequests[ fragmentKey ] ).toEqual( { isLoading: false, error: null } );
			} );

			it( 'keeps the render after any other failure, and keeps its message', async () => {
				// e.g. Wikifunctions refused the fresh result
				respondWith( {
					success: false,
					value: { msg: 'apierror-abstractwiki_run_fragment-forbidden', httpStatusCode: 403, params: [] }
				} );

				await store.requestFreshFragmentPreview( payload );

				expect( store.processFragmentResponse ).not.toHaveBeenCalled();
				expect( store.freshRequests[ fragmentKey ].isLoading ).toBe( false );
				expect( store.freshRequests[ fragmentKey ].error ).toBe(
					'You do not have the necessary permissions to render this fragment.'
				);
			} );

			it( 'shows the unknown error message when the failure has a message key that is not a message', async () => {
				respondWith( {
					success: false,
					value: { msg: 'not-a-message-key', httpStatusCode: 500, params: [] }
				} );

				await store.requestFreshFragmentPreview( payload );

				expect( store.freshRequests[ fragmentKey ].error ).toBe(
					mw.message( 'apierror-abstractwiki_run_fragment-unknown-error' ).text()
				);
			} );

			it( 'keeps the render when the request fails, e.g. at the rate limit, and keeps its message', async () => {
				postMock.mockRejectedValue( 'ratelimited' );

				await store.requestFreshFragmentPreview( payload );

				expect( store.processFragmentResponse ).not.toHaveBeenCalled();
				expect( store.freshRequests[ fragmentKey ].isLoading ).toBe( false );
				expect( store.freshRequests[ fragmentKey ].error ).toBeTruthy();
			} );

			it( 'sends one request at a time for a fragment', async () => {
				store.freshRequests[ fragmentKey ] = { isLoading: true, error: null };

				await store.requestFreshFragmentPreview( payload );

				expect( postMock ).not.toHaveBeenCalled();
			} );
		} );

		describe( 'clearFreshRequestError', () => {
			it( 'forgets the message of a failed request', () => {
				store.freshRequests = { 'suchgood#:Z1002': { isLoading: false, error: 'Rate limited' } };

				store.clearFreshRequestError( 'suchgood#', 'Z1002' );

				expect( store.freshRequests[ 'suchgood#:Z1002' ] ).toEqual( { isLoading: false, error: null } );
			} );
		} );

		describe( 'requestFragmentPreview', () => {
			let getMock;
			let retryJob;

			const fragmentKey = `suchgood#:${ mockLang }`;
			const payload = {
				fragmentHash: 'suchgood#',
				qid: mockQid,
				language: mockLang,
				fragment: fragmentsOf( mockAbstractContentHybrid )[ 1 ]
			};

			beforeEach( () => {
				store.fragments = {
					[ fragmentKey ]: {
						hasError: false,
						isDirty: true,
						isLoading: false,
						retryCount: 0,
						error: null,
						html: 'old fragment'
					}
				};

				retryJob = vi.fn();
				store.setRenderedFragment = vi.fn();
				store.processFragmentResponse = vi.fn();

				// Mock Api GET abstractwiki_run_fragment
				getMock = vi.fn().mockResolvedValue( {
					abstractwiki_run_fragment: { success: true, value: 'rendered fragment' }
				} );
				mw.Api = vi.fn( function () {
					return {
						get: getMock
					};
				} );
			} );

			it( 'runs run fragment and stores successful response', async () => {
				await store.requestFragmentPreview( payload, retryJob );

				// Not a retry of a fragment that waits for a busy service: no count
				expect( store.fragments[ fragmentKey ].unavailableRetryCount ).toBeUndefined();
				expect( getMock ).toHaveBeenCalledWith( {
					action: 'abstractwiki_run_fragment',
					format: 'json',
					formatversion: '2',
					abstractwiki_run_fragment_qid: mockQid,
					abstractwiki_run_fragment_language: mockLang,
					abstractwiki_run_fragment_fragment: JSON.stringify( fragmentsOf( mockAbstractContent )[ 1 ] )
				}, { signal: undefined } );

				expect( store.processFragmentResponse ).toHaveBeenCalledWith(
					fragmentKey,
					{ success: true, value: 'rendered fragment' },
					retryJob
				);
			} );

			it( 'only reads the fragment (async), and counts a retry, while it waits for a busy service', async () => {
				store.fragments[ fragmentKey ].isUnavailable = true;
				store.fragments[ fragmentKey ].unavailableRetryCount = 0;

				await store.requestFragmentPreview( payload, retryJob );

				expect( store.fragments[ fragmentKey ].unavailableRetryCount ).toBe( 1 );
				expect( getMock ).toHaveBeenCalledWith( {
					action: 'abstractwiki_run_fragment',
					format: 'json',
					formatversion: '2',
					abstractwiki_run_fragment_qid: mockQid,
					abstractwiki_run_fragment_language: mockLang,
					abstractwiki_run_fragment_fragment: JSON.stringify( fragmentsOf( mockAbstractContent )[ 1 ] ),
					abstractwiki_run_fragment_async: true
				}, { signal: undefined } );
			} );

			it( 'runs render fragment and stores failed unknown response (no retry)', async () => {
				getMock = vi.fn().mockRejectedValue( new ApiError( 'http', { error: { message: 'error!' } }, 400 ) );
				mw.Api = vi.fn( function () {
					return { get: getMock };
				} );

				await store.requestFragmentPreview( payload, retryJob );

				expect( getMock ).toHaveBeenCalledWith( {
					action: 'abstractwiki_run_fragment',
					format: 'json',
					formatversion: '2',
					abstractwiki_run_fragment_qid: mockQid,
					abstractwiki_run_fragment_language: mockLang,
					abstractwiki_run_fragment_fragment: JSON.stringify( fragmentsOf( mockAbstractContent )[ 1 ] )
				}, { signal: undefined } );

				expect( store.setRenderedFragment ).toHaveBeenCalledWith(
					fragmentKey,
					{ error: { retry: false, text: 'error!', type: 'error' } }
				);
			} );

			it( 'runs render fragment and stores failed unknown response (show retry)', async () => {
				getMock = vi.fn().mockRejectedValue( new ApiError( 'http', { error: { message: 'error!' } }, 503 ) );
				mw.Api = vi.fn( function () {
					return { get: getMock };
				} );

				await store.requestFragmentPreview( payload, retryJob );

				expect( getMock ).toHaveBeenCalledWith( {
					action: 'abstractwiki_run_fragment',
					format: 'json',
					formatversion: '2',
					abstractwiki_run_fragment_qid: mockQid,
					abstractwiki_run_fragment_language: mockLang,
					abstractwiki_run_fragment_fragment: JSON.stringify( fragmentsOf( mockAbstractContent )[ 1 ] )
				}, { signal: undefined } );

				expect( store.setRenderedFragment ).toHaveBeenCalledWith(
					fragmentKey,
					{ error: { retry: true, text: 'error!', type: 'error' } }
				);
			} );
		} );

		describe( 'setRenderedFragment', () => {
			const fragmentKey = `suchgood#:${ mockLang }`;

			beforeEach( () => {
				store.fragments = {
					[ fragmentKey ]: {
						retryCount: 0,
						html: 'old fragment'
					}
				};
			} );

			it( 'sets successful rendered fragment', () => {
				store.setRenderedFragment( fragmentKey, {
					html: 'some rendered fragment'
				} );

				expect( store.fragments[ fragmentKey ] ).toEqual( {
					hasError: false,
					isLoading: false,
					isPending: false,
					isUnavailable: false,
					retryCount: 0,
					error: null,
					html: 'some rendered fragment',
					metadata: null,
					renderDate: null,
					fromFragmentStore: false
				} );
			} );

			it( 'sets the metadata and render date of a rendered fragment', () => {
				const metadata = { functionCallFreshResult: '2026-10-24T00:47:20Z' };
				store.setRenderedFragment( fragmentKey, {
					html: 'some rendered fragment',
					metadata,
					renderDate: '20261024004720'
				} );

				expect( store.fragments[ fragmentKey ].metadata ).toEqual( metadata );
				expect( store.fragments[ fragmentKey ].renderDate ).toBe( '20261024004720' );
			} );

			it( 'sets whether the fragment came from the fragment store', () => {
				store.setRenderedFragment( fragmentKey, {
					html: 'some rendered fragment',
					fromFragmentStore: true
				} );

				expect( store.fragments[ fragmentKey ].fromFragmentStore ).toBe( true );
			} );

			it( 'keeps the metadata of a failed fragment', () => {
				// A failure that Wikifunctions answered says how fresh it was too (T441583)
				store.setRenderedFragment( fragmentKey, {
					error: { text: 'Some error message' },
					metadata: { functionCallFreshResult: '2026-10-24T00:47:20Z' },
					renderDate: '20261024004720'
				} );

				expect( store.fragments[ fragmentKey ].metadata ).toEqual( {
					functionCallFreshResult: '2026-10-24T00:47:20Z'
				} );
				expect( store.fragments[ fragmentKey ].renderDate ).toBe( '20261024004720' );
			} );

			it( 'sets failed rendered fragment with error text', () => {
				store.setRenderedFragment( fragmentKey, {
					error: {
						text: 'Some error message'
					}
				} );

				expect( store.fragments[ fragmentKey ] ).toEqual( {
					hasError: true,
					isLoading: false,
					isPending: false,
					isUnavailable: false,
					retryCount: 0,
					error: {
						text: 'Some error message'
					},
					html: '',
					metadata: null,
					renderDate: null,
					fromFragmentStore: false
				} );
			} );

			it( 'sets failed rendered fragment with zerror', () => {
				store.setRenderedFragment( fragmentKey, {
					error: {
						code: 'error-code',
						zid: 'Z555'
					}
				} );

				expect( store.fragments[ fragmentKey ] ).toEqual( {
					hasError: true,
					isLoading: false,
					isPending: false,
					isUnavailable: false,
					retryCount: 0,
					error: {
						code: 'error-code',
						zid: 'Z555'
					},
					html: '',
					metadata: null,
					renderDate: null,
					fromFragmentStore: false
				} );
			} );

			it( 'sets new fragment', () => {
				const unseenKey = `better#:${ mockLang }`;

				store.setRenderedFragment( unseenKey, {
					html: 'some unseen fragment'
				} );

				expect( store.fragments[ unseenKey ] ).toEqual( {
					hasError: false,
					isLoading: false,
					isPending: false,
					isUnavailable: false,
					retryCount: 0,
					unavailableRetryCount: 0,
					error: null,
					html: 'some unseen fragment',
					metadata: null,
					renderDate: null,
					fromFragmentStore: false
				} );
			} );

			it( 'sets new language for an existing fragment', () => {
				const unseenKey = 'suchgood#:Z1003';

				store.setRenderedFragment( unseenKey, {
					html: 'same fragment in new language'
				} );

				expect( store.fragments[ unseenKey ] ).toEqual( {
					hasError: false,
					isLoading: false,
					isPending: false,
					isUnavailable: false,
					retryCount: 0,
					unavailableRetryCount: 0,
					error: null,
					html: 'same fragment in new language',
					metadata: null,
					renderDate: null,
					fromFragmentStore: false
				} );
			} );
		} );

		describe( 'insertHashAtKeyPath', () => {
			beforeEach( () => {
				store.sectionHashes = {};
			} );

			it( 'initializes the section and inserts hash if section did not exist', () => {
				store.insertHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1', 'hash1' );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash1' ] );
			} );

			it( 'inserts hash at the beginning of the list', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2' ] };
				store.insertHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1', 'newhash' );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'newhash', 'hash1', 'hash2' ] );
			} );

			it( 'inserts hash in the middle of the list', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2', 'hash3' ] };
				store.insertHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.2', 'newhash' );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash1', 'newhash', 'hash2', 'hash3' ] );
			} );

			it( 'inserts null hash if no hash is given', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2' ] };
				store.insertHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1' );
				expect( store.sectionHashes.Q101 ).toEqual( [ null, 'hash1', 'hash2' ] );
			} );

			it( 'does not affect other sections', () => {
				store.sectionHashes = { Q101: [ 'hash1' ], Q102: [ 'goodhash' ] };
				store.insertHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1', 'newhash' );
				expect( store.sectionHashes.Q102 ).toEqual( [ 'goodhash' ] );
			} );
		} );

		describe( 'deleteHashAtKeyPath', () => {
			beforeEach( () => {
				store.sectionHashes = {};
			} );

			it( 'does nothing if section does not exist', () => {
				store.deleteHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1' );
				expect( store.sectionHashes.Q101 ).toBeUndefined();
			} );

			it( 'removes hash at the beginning of the list', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2', 'hash3' ] };
				store.deleteHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1' );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash2', 'hash3' ] );
			} );

			it( 'removes hash in the middle of the list', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2', 'hash3' ] };
				store.deleteHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.2' );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash1', 'hash3' ] );
			} );

			it( 'removes hash at the end of the list', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2', 'hash3' ] };
				store.deleteHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.3' );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash1', 'hash2' ] );
			} );

			it( 'does not affect other sections', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2' ], Q102: [ 'goodhash' ] };
				store.deleteHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1' );
				expect( store.sectionHashes.Q102 ).toEqual( [ 'goodhash' ] );
			} );
		} );

		describe( 'moveHashAtKeyPath', () => {
			beforeEach( () => {
				store.sectionHashes = {};
			} );

			it( 'does nothing if section does not exist', () => {
				store.moveHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1', 2 );
				expect( store.sectionHashes.Q101 ).toBeUndefined();
			} );

			it( 'pads the hashes when the new position has no hash yet', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2' ] };
				store.moveHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1', 3 );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash2', null, 'hash1' ] );
			} );

			it( 'pads the hashes when the moved fragment has no hash yet', () => {
				// Fragments 3 and 4 are new, so they have no hash
				store.sectionHashes = { Q101: [ 'hash1', 'hash2' ] };
				store.moveHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.4', 1 );
				expect( store.sectionHashes.Q101 ).toEqual( [ null, 'hash1', 'hash2', null ] );
			} );

			it( 'does nothing if the new position is not a number', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2' ] };
				store.moveHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1', 'bad index' );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash1', 'hash2' ] );
			} );

			it( 'moves a hash further down the section', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2', 'hash3', 'hash4' ] };
				store.moveHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1', 3 );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash2', 'hash3', 'hash1', 'hash4' ] );
			} );

			it( 'moves a hash further up the section', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2', 'hash3', 'hash4' ] };
				store.moveHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.4', 2 );
				expect( store.sectionHashes.Q101 ).toEqual( [ 'hash1', 'hash4', 'hash2', 'hash3' ] );
			} );

			it( 'does not affect other sections', () => {
				store.sectionHashes = { Q101: [ 'hash1', 'hash2' ], Q102: [ 'goodhash' ] };
				store.moveHashAtKeyPath( 'abstractwiki.sections.Q101.fragments.1', 2 );
				expect( store.sectionHashes.Q102 ).toEqual( [ 'goodhash' ] );
			} );
		} );

		describe( 'relocateHighlightAndSelectionForMove', () => {
			const path = ( qid, index ) => `abstractwiki.sections.${ qid }.fragments.${ index }`;

			beforeEach( () => {
				store.highlight = undefined;
				store.selection = undefined;
			} );

			it( 'does nothing when the fragment does not move', () => {
				store.selection = path( 'Q101', 2 );
				store.relocateHighlightAndSelectionForMove( path( 'Q101', 2 ), 2 );
				expect( store.selection ).toBe( path( 'Q101', 2 ) );
			} );

			it( 'moves the selection with the moved fragment', () => {
				store.selection = path( 'Q101', 1 );
				store.relocateHighlightAndSelectionForMove( path( 'Q101', 1 ), 3 );
				expect( store.selection ).toBe( path( 'Q101', 3 ) );
			} );

			it( 'moves the highlight with the moved fragment', () => {
				store.highlight = path( 'Q101', 4 );
				store.relocateHighlightAndSelectionForMove( path( 'Q101', 4 ), 2 );
				expect( store.highlight ).toBe( path( 'Q101', 2 ) );
			} );

			it( 'shifts a selected fragment that the move displaces down one place', () => {
				store.selection = path( 'Q101', 2 );
				// The fragment at 1 moves to 3, so the fragments at 2 and 3 shift down
				store.relocateHighlightAndSelectionForMove( path( 'Q101', 1 ), 3 );
				expect( store.selection ).toBe( path( 'Q101', 1 ) );
			} );

			it( 'shifts a selected fragment that the move displaces up one place', () => {
				store.selection = path( 'Q101', 2 );
				// The fragment at 4 moves to 2, so the fragments at 2 and 3 shift up
				store.relocateHighlightAndSelectionForMove( path( 'Q101', 4 ), 2 );
				expect( store.selection ).toBe( path( 'Q101', 3 ) );
			} );

			it( 'leaves a selected fragment outside the moved range alone', () => {
				store.selection = path( 'Q101', 5 );
				store.relocateHighlightAndSelectionForMove( path( 'Q101', 1 ), 3 );
				expect( store.selection ).toBe( path( 'Q101', 5 ) );
			} );

			it( 'leaves a selected fragment in another section alone', () => {
				store.selection = path( 'Q102', 1 );
				store.relocateHighlightAndSelectionForMove( path( 'Q101', 1 ), 3 );
				expect( store.selection ).toBe( path( 'Q102', 1 ) );
			} );

			it( 'leaves a blank highlight and selection alone', () => {
				store.relocateHighlightAndSelectionForMove( path( 'Q101', 1 ), 3 );
				expect( store.highlight ).toBeUndefined();
				expect( store.selection ).toBeUndefined();
			} );

			it( 'does nothing if the new position is not a number', () => {
				store.selection = path( 'Q101', 2 );
				store.relocateHighlightAndSelectionForMove( path( 'Q101', 1 ), 'bad index' );
				expect( store.selection ).toBe( path( 'Q101', 2 ) );
			} );
		} );

		describe( 'moveFragmentAtKeyPath', () => {
			const path = ( index ) => `abstractwiki.sections.Q101.fragments.${ index }`;
			const fragment = ( name ) => ( { Z1K1: 'Z7', Z7K1: name } );

			beforeEach( () => {
				store.jsonObject.abstractwiki = {
					qid: mockQid,
					sections: {
						Q101: {
							index: 0,
							fragments: [ { Z1K1: 'Z9', Z9K1: 'Z89' }, fragment( 'A' ), fragment( 'B' ), fragment( 'C' ) ]
						}
					}
				};
				store.sectionHashes = { Q101: [ 'hashA', 'hashB', 'hashC' ] };
				store.errors = {};
				store.highlight = undefined;
				store.selection = undefined;
			} );

			it( 'moves the fragment', () => {
				store.moveFragmentAtKeyPath( path( 1 ), 3 );

				const names = store.jsonObject.abstractwiki.sections.Q101.fragments.slice( 1 )
					.map( ( item ) => item.Z7K1 );
				expect( names ).toEqual( [ 'B', 'C', 'A' ] );
			} );

			it( 'moves the preview hash with the fragment', () => {
				store.moveFragmentAtKeyPath( path( 1 ), 3 );

				expect( store.sectionHashes.Q101 ).toEqual( [ 'hashB', 'hashC', 'hashA' ] );
			} );

			it( 'moves the selection and the highlight with the fragment', () => {
				store.selection = path( 1 );
				store.highlight = path( 2 );

				store.moveFragmentAtKeyPath( path( 1 ), 3 );

				expect( store.selection ).toBe( path( 3 ) );
				expect( store.highlight ).toBe( path( 1 ) );
			} );

			it( 'moves the field errors with the fragment', () => {
				store.errors = { [ path( 1 ) ]: [ 'error-for-A' ] };

				store.moveFragmentAtKeyPath( path( 1 ), 3 );

				expect( store.errors ).toEqual( { [ path( 3 ) ]: [ 'error-for-A' ] } );
			} );

			it( 'changes nothing else when the position is out of bounds', () => {
				store.selection = path( 1 );

				expect( () => store.moveFragmentAtKeyPath( path( 1 ), 4 ) ).toThrowError();

				expect( store.sectionHashes.Q101 ).toEqual( [ 'hashA', 'hashB', 'hashC' ] );
				expect( store.selection ).toBe( path( 1 ) );
			} );
		} );

		describe( 'setHighlightedFragment', () => {
			it( 'sets keyPath as highligted fragment', () => {
				const keyPath = 'abstractwiki.sections.Q8776414.fragments';
				store.setHighlightedFragment( keyPath );

				expect( store.highlight ).toBe( keyPath );
			} );

			it( 'unsets highligted fragment', () => {
				const keyPath = 'abstractwiki.sections.Q8776414.fragments';
				store.highlight = keyPath;

				store.setHighlightedFragment( undefined );

				expect( store.highlight ).toBeUndefined();
			} );
		} );

		describe( 'setSelectedFragment', () => {
			it( 'sets keyPath as selected fragment', () => {
				const keyPath = 'abstractwiki.sections.Q8776414.fragments.1';
				store.setSelectedFragment( keyPath );

				expect( store.selection ).toBe( keyPath );
			} );

			it( 'clears the selected fragment', () => {
				store.selection = 'abstractwiki.sections.Q8776414.fragments.1';

				store.setSelectedFragment( undefined );

				expect( store.selection ).toBeUndefined();
			} );
		} );

		describe( 'setReorderingSection', () => {
			it( 'puts a section in reorder mode', () => {
				store.setReorderingSection( 'abstractwiki.sections.Q8776414.fragments' );

				expect( store.reorderingSection ).toBe( 'abstractwiki.sections.Q8776414.fragments' );
			} );

			it( 'ends the reorder mode', () => {
				store.reorderingSection = 'abstractwiki.sections.Q8776414.fragments';

				store.setReorderingSection( undefined );

				expect( store.reorderingSection ).toBeUndefined();
			} );
		} );

		describe( 'setProvenanceFragment', () => {
			it( 'opens the provenance popover of a fragment', () => {
				const keyPath = 'abstractwiki.sections.Q8776414.fragments.1';
				store.setProvenanceFragment( keyPath );

				expect( store.provenance ).toBe( keyPath );
			} );

			it( 'closes the provenance popover', () => {
				store.provenance = 'abstractwiki.sections.Q8776414.fragments.1';

				store.setProvenanceFragment( undefined );

				expect( store.provenance ).toBeUndefined();
			} );

			it( 'does not disturb the pointer highlight', () => {
				store.highlight = 'abstractwiki.sections.Q8776414.fragments.2';

				store.setSelectedFragment( 'abstractwiki.sections.Q8776414.fragments.1' );

				expect( store.highlight ).toBe( 'abstractwiki.sections.Q8776414.fragments.2' );
			} );
		} );

		describe( 'setSuggestedHtmlFunctions', () => {
			it( 'sets list of suggested function zids', () => {
				store.setSuggestedHtmlFunctions( [ 'Z10001', 'Z10002' ] );
				expect( store.suggestedHtmlFunctions ).toEqual( [ 'Z10001', 'Z10002' ] );
			} );
		} );
	} );
} );
