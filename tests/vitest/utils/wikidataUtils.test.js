/*!
 * WikiLambda unit test suite for the wikidataUtils util
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

import wikidataUtils from '../../../resources/ext.wikilambda.app/utils/wikidataUtils.js';

describe( 'wikidataUtils', () => {
	describe( 'extractWikidataLexemeIds', () => {
		it( 'extracts all Lexeme IDs', () => {
			const zobject = {
				Z1K1: 'Z2',
				Z2K1: { Z1K1: 'Z6', Z6K1: 'Z10033' },
				Z2K2: [ 'Z1',
					{
						Z1K1: 'Z7',
						Z7K1: 'Z6825',
						Z6825K1: { Z1K1: 'Z6095', Z6095K1: 'L296026' }
					},
					{
						Z1K1: 'Z6095',
						Z6095K1: 'L587336'
					},
					'L1161399'
				],
				Z2K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
			};

			const expectedLids = [ 'L296026', 'L587336', 'L1161399' ];
			expect( wikidataUtils.extractWikidataLexemeIds( zobject ) ).toEqual( expectedLids );
		} );
	} );

	describe( 'extractWikidataItemIds', () => {
		it( 'extracts all Wikidata Item Qids', () => {
			const abstractContent = {
				qid: 'Q96807071',
				sections: {
					Q8776414: {
						index: 0,
						fragments: [
							'Z89',
							{
								Z1K1: 'Z7',
								Z7K1: 'Z444',
								Z444K1: { Z1K1: 'Z6091', Z6091K1: 'Q319' },
								Z444K2: { Z1K1: 'Z6091', Z6091K1: 'L3333' }
							}
						]
					}
				}
			};
			const expectedQids = [ 'Q96807071', 'Q8776414', 'Q319' ];
			expect( wikidataUtils.extractWikidataItemIds( abstractContent ) ).toEqual( expectedQids );
		} );
	} );

	describe( 'isWikidataEntityId', () => {
		it( 'returns false with undefined', () => {
			expect( wikidataUtils.isWikidataQid( undefined ) ).toBe( false );
		} );

		it( 'returns false with empty string', () => {
			expect( wikidataUtils.isWikidataQid( '' ) ).toBe( false );
		} );

		it( 'returns false with arbitrary string', () => {
			expect( wikidataUtils.isWikidataQid( 'banjo' ) ).toBe( false );
		} );

		it( 'returns false with Zid', () => {
			expect( wikidataUtils.isWikidataQid( 'Z1234' ) ).toBe( false );
		} );

		it( 'returns true with Qid', () => {
			expect( wikidataUtils.isWikidataQid( 'Q123456' ) ).toBe( true );
		} );

		it( 'returns true with Lexeme Id', () => {
			expect( wikidataUtils.isWikidataLexemeId( 'L123456' ) ).toBe( true );
		} );

		it( 'returns true with Lexeme Form Id', () => {
			expect( wikidataUtils.isWikidataLexemeFormId( 'L123456-F321' ) ).toBe( true );
		} );

		it( 'returns true with Lexeme Sense Id', () => {
			expect( wikidataUtils.isWikidataLexemeSenseId( 'L123456-S321' ) ).toBe( true );
		} );

		it( 'returns false with other Lexeme suffixes', () => {
			expect( wikidataUtils.isWikidataLexemeSenseId( 'L123456-X321' ) ).toBe( false );
		} );

		it( 'returns true with Property Id', () => {
			expect( wikidataUtils.isWikidataPropertyId( 'P123456' ) ).toBe( true );
		} );
	} );

	describe( 'isWikidataQid', () => {
		it( 'returns false with undefined', () => {
			expect( wikidataUtils.isWikidataQid( undefined ) ).toBe( false );
		} );

		it( 'returns false with empty string', () => {
			expect( wikidataUtils.isWikidataQid( '' ) ).toBe( false );
		} );

		it( 'returns false with arbitrary string', () => {
			expect( wikidataUtils.isWikidataQid( 'banjo' ) ).toBe( false );
		} );

		it( 'returns false with another Wikidata id', () => {
			expect( wikidataUtils.isWikidataQid( 'L123456' ) ).toBe( false );
		} );

		it( 'returns true with Qid', () => {
			expect( wikidataUtils.isWikidataQid( 'Q123456' ) ).toBe( true );
		} );
	} );

	describe( 'isWikidataLexemeId', () => {
		it( 'returns false with undefined', () => {
			expect( wikidataUtils.isWikidataLexemeId( undefined ) ).toBe( false );
		} );

		it( 'returns false with empty string', () => {
			expect( wikidataUtils.isWikidataLexemeId( '' ) ).toBe( false );
		} );

		it( 'returns false with arbitrary string', () => {
			expect( wikidataUtils.isWikidataLexemeId( 'harmonica' ) ).toBe( false );
		} );

		it( 'returns false with another Wikidata id', () => {
			expect( wikidataUtils.isWikidataLexemeId( 'Q123456' ) ).toBe( false );
		} );

		it( 'returns true with Lexeme Id', () => {
			expect( wikidataUtils.isWikidataLexemeId( 'L123456' ) ).toBe( true );
		} );
	} );

	describe( 'isWikidataLexemeFormId', () => {
		it( 'returns false with undefined', () => {
			expect( wikidataUtils.isWikidataLexemeFormId( undefined ) ).toBe( false );
		} );

		it( 'returns false with empty string', () => {
			expect( wikidataUtils.isWikidataLexemeFormId( '' ) ).toBe( false );
		} );

		it( 'returns false with arbitrary string', () => {
			expect( wikidataUtils.isWikidataLexemeFormId( 'harmonica' ) ).toBe( false );
		} );

		it( 'returns false with another Wikidata id', () => {
			expect( wikidataUtils.isWikidataLexemeFormId( 'L123456' ) ).toBe( false );
		} );

		it( 'returns true with Lexeme Form Id', () => {
			expect( wikidataUtils.isWikidataLexemeFormId( 'L123456-F321' ) ).toBe( true );
		} );
	} );

	describe( 'isWikidataLexemeSenseId', () => {
		it( 'returns false with undefined', () => {
			expect( wikidataUtils.isWikidataLexemeSenseId( undefined ) ).toBe( false );
		} );

		it( 'returns false with empty string', () => {
			expect( wikidataUtils.isWikidataLexemeSenseId( '' ) ).toBe( false );
		} );

		it( 'returns false with arbitrary string', () => {
			expect( wikidataUtils.isWikidataLexemeSenseId( 'harmonica' ) ).toBe( false );
		} );

		it( 'returns false with another Wikidata id', () => {
			expect( wikidataUtils.isWikidataLexemeSenseId( 'L123456' ) ).toBe( false );
		} );

		it( 'returns true with Lexeme Sense Id', () => {
			expect( wikidataUtils.isWikidataLexemeSenseId( 'L123456-S321' ) ).toBe( true );
		} );
	} );

	describe( 'isWikidataPropertyId', () => {
		it( 'returns false with undefined', () => {
			expect( wikidataUtils.isWikidataPropertyId( undefined ) ).toBe( false );
		} );

		it( 'returns false with empty string', () => {
			expect( wikidataUtils.isWikidataPropertyId( '' ) ).toBe( false );
		} );

		it( 'returns false with arbitrary string', () => {
			expect( wikidataUtils.isWikidataPropertyId( 'harmonica' ) ).toBe( false );
		} );

		it( 'returns false with another Wikidata id', () => {
			expect( wikidataUtils.isWikidataPropertyId( 'Q123456' ) ).toBe( false );
		} );

		it( 'returns true with Property Id', () => {
			expect( wikidataUtils.isWikidataPropertyId( 'P123456' ) ).toBe( true );
		} );
	} );
	describe( 'selectTermByLanguage', () => {
		const terms = {
			bn: { language: 'bn', value: 'bangla gloss' },
			en: { language: 'en', value: 'english gloss' }
		};

		it( 'returns undefined when there are no terms', () => {
			expect( wikidataUtils.selectTermByLanguage( undefined, [ 'en' ] ) ).toBeUndefined();
			expect( wikidataUtils.selectTermByLanguage( {}, [ 'en' ] ) ).toBeUndefined();
		} );

		it( 'returns the term in the first language of the chain that has one', () => {
			expect( wikidataUtils.selectTermByLanguage( terms, [ 'en' ] ) ).toEqual( terms.en );
			expect( wikidataUtils.selectTermByLanguage( terms, [ 'bn', 'en' ] ) ).toEqual( terms.bn );
			expect( wikidataUtils.selectTermByLanguage( terms, [ 'en-gb', 'en' ] ) ).toEqual( terms.en );
		} );

		it( 'returns the first term when no language of the chain has one', () => {
			expect( wikidataUtils.selectTermByLanguage( terms, [ 'de', 'fr' ] ) ).toEqual( terms.bn );
			expect( wikidataUtils.selectTermByLanguage( terms, [] ) ).toEqual( terms.bn );
			expect( wikidataUtils.selectTermByLanguage( terms, undefined ) ).toEqual( terms.bn );
		} );
	} );

	describe( 'replaceWikidataItemReferences', () => {
		it( 'changes the item references to one item in canonical form, at any depth', () => {
			const zobject = [ 'Z1', {
				Z1K1: 'Z7',
				Z7K1: 'Z445',
				Z445K1: { Z1K1: 'Z6091', Z6091K1: 'Q90' },
				Z445K2: {
					Z1K1: 'Z7',
					Z7K1: 'Z6821',
					Z6821K1: { Z1K1: 'Z6091', Z6091K1: 'Q90' }
				}
			} ];

			expect( wikidataUtils.replaceWikidataItemReferences( zobject, 'Q90', 'Q64' ) ).toEqual( [ 'Z1', {
				Z1K1: 'Z7',
				Z7K1: 'Z445',
				Z445K1: { Z1K1: 'Z6091', Z6091K1: 'Q64' },
				Z445K2: {
					Z1K1: 'Z7',
					Z7K1: 'Z6821',
					Z6821K1: { Z1K1: 'Z6091', Z6091K1: 'Q64' }
				}
			} ] );
		} );

		it( 'changes the item references to one item in hybrid form', () => {
			const zobject = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6091' },
				Z6091K1: { Z1K1: 'Z6', Z6K1: 'Q90' }
			};

			expect( wikidataUtils.replaceWikidataItemReferences( zobject, 'Q90', 'Q64' ) ).toEqual( {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6091' },
				Z6091K1: { Z1K1: 'Z6', Z6K1: 'Q64' }
			} );
		} );

		it( 'does not change references to other items, or the item as a string or a key', () => {
			const zobject = {
				Q90: { Z1K1: 'Z6091', Z6091K1: 'Q5' },
				Z1K1: 'Z7',
				Z7K1: 'Z446',
				Z446K1: 'Q90',
				Z446K2: { Z1K1: 'Z6095', Z6095K1: 'L90' },
				Z446K3: { Z1K1: 'Z18', Z18K1: 'Z825K1' }
			};

			expect( wikidataUtils.replaceWikidataItemReferences( zobject, 'Q90', 'Q64' ) ).toEqual( zobject );
		} );

		it( 'does not change the given object', () => {
			const zobject = { Z1K1: 'Z6091', Z6091K1: 'Q90' };

			wikidataUtils.replaceWikidataItemReferences( zobject, 'Q90', 'Q64' );
			expect( zobject.Z6091K1 ).toBe( 'Q90' );
		} );
	} );
} );
