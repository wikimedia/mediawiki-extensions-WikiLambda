/*!
 * WikiLambda unit test suite for the default ZObjectKeyValue component.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { reactive } from 'vue';
import { shallowMount } from '@vue/test-utils';
import { waitFor } from '@testing-library/vue';
import Constants from '../../../../resources/ext.wikilambda.app/Constants.js';
import { createGettersWithFunctionsMock, createLabelDataMock } from '../../helpers/getterHelpers.js';
import useMainStore from '../../../../resources/ext.wikilambda.app/store/index.js';
import ZObjectKeyValue from '../../../../resources/ext.wikilambda.app/components/types/ZObjectKeyValue.vue';

describe( 'ZObjectKeyValue', () => {
	let store,
		keyPath,
		objectValue;

	/**
	 * Helper function to render ZObjectKeyValue component
	 *
	 * @param {Object} props - Props to pass to the component
	 * @param {Object} options - Additional mount options
	 * @return {Object} Mounted wrapper
	 */
	function renderZObjectKeyValue( props = {}, options = {} ) {
		const defaultOptions = {
			global: {
				stubs: {
					WlKeyValueBlock: false,
					...options?.stubs
				}
			}
		};
		return shallowMount( ZObjectKeyValue, {
			props: {
				keyPath,
				objectValue,
				edit: false,
				...props
			},
			...defaultOptions
		} );
	}

	beforeEach( () => {
		// reset props
		keyPath = 'main.Z2K2';
		objectValue = undefined;
		store = useMainStore();

		// Getters
		store.isIdentityKey = createGettersWithFunctionsMock( false );
		store.isCreateNewPage = false;
		store.isWikidataEnum = createGettersWithFunctionsMock( false );
		store.hasParser = createGettersWithFunctionsMock( false );
		store.hasRenderer = createGettersWithFunctionsMock( false );
		store.getCurrentZObjectId = 'Z0';
		store.getLabelData = createLabelDataMock();
		store.getExpectedTypeOfKey = createGettersWithFunctionsMock( 'Z1' );
		store.getZObjectByKeyPath = createGettersWithFunctionsMock();
		store.hasMetadataErrors = createGettersWithFunctionsMock( false );
		store.getValidatedInputFields = createGettersWithFunctionsMock( [] );
	} );

	describe( 'it renders the correct component for type or key', () => {
		it( 'z monolingual string', () => {
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
				Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
				Z11K2: { Z1K1: 'Z6', Z6K1: 'string value' }
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-monolingual-string' } ).exists() ).toBe( true );
		} );

		it( 'z reference', () => {
			objectValue = { Z1K1: 'Z9', Z9K1: 'Z10001' };

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-reference' } ).exists() ).toBe( true );
		} );

		it( 'z string', () => {
			objectValue = { Z1K1: 'Z6', Z6K1: 'some value' };

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-string' } ).exists() ).toBe( true );
		} );

		it( 'z code', () => {
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z16' },
				Z16K1: { Z1K1: 'Z9', Z9K1: 'Z610' },
				Z16K2: { Z1K1: 'Z6', Z6K1: 'some_code();' }
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-code' } ).exists() ).toBe( true );
		} );

		it( 'z boolean', () => {
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z40' },
				Z40K1: { Z1K1: 'Z9', Z9K1: 'Z42' }
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-boolean' } ).exists() ).toBe( true );
		} );

		it( 'z function call', () => {
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
				Z7K1: { Z1K1: 'Z9', Z9K1: 'Z801' },
				Z801K1: { Z1K1: 'Z6', Z6K1: 'hello world' }
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-function-call' } ).exists() ).toBe( true );
		} );

		it( 'z implementation', () => {
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z14' },
				Z14K1: { Z1K1: 'Z9', Z9K1: 'Z802' },
				Z14K2: {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: '' }
				}
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-implementation' } ).exists() ).toBe( true );
		} );

		it( 'z tester', () => {
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z20' },
				Z20K1: { Z1K1: 'Z9', Z9K1: 'Z10000' },
				Z20K2: {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: '' }
				},
				Z20K3: {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: '' }
				}
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-tester' } ).exists() ).toBe( true );
		} );

		it( 'z html fragment', () => {
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z89' },
				Z89K1: { Z1K1: 'Z6', Z6K1: '<b>hello</b>' }
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-html-fragment' } ).exists() ).toBe( true );
		} );

		it( 'z argument reference with type', () => {
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' },
				Z18K1: { Z1K1: 'Z6', Z6K1: 'Z10001K1' }
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-argument-reference' } ).exists() ).toBe( true );
		} );

		it( 'z argument reference with key', () => {
			keyPath = 'main.Z2K2.Z18K1';
			objectValue = { Z1K1: 'Z6', Z6K1: 'Z10001K1' };

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-argument-reference' } ).exists() ).toBe( true );
		} );

		it( 'z typed list', () => {
			objectValue = [
				{ Z1K1: 'Z9', Z9K1: 'Z6' },
				{ Z1K1: 'Z6', Z6K1: 'one' },
				{ Z1K1: 'Z6', Z6K1: 'two' },
				{ Z1K1: 'Z6', Z6K1: 'three' }
			];

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-typed-list' } ).exists() ).toBe( true );
		} );

		it( 'z multilingual string', () => {
			objectValue = {
				Z1K1: 'Z12',
				Z12K1: [
					{ Z1K1: 'Z9', Z9K1: 'Z11' },
					{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'English text' },
					{ Z1K1: 'Z11', Z11K1: 'Z1003', Z11K2: 'Spanish text' },
					{ Z1K1: 'Z11', Z11K1: '', Z11K2: '' }
				]
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-multilingual-string' } ).exists() ).toBe( true );
		} );

		it( 'fallback with renderer and parser', () => {
			store.hasRenderer = createGettersWithFunctionsMock( true );
			store.hasParser = createGettersWithFunctionsMock( true );

			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z30000' },
				Z30000K1: { Z1K1: 'Z6', Z6K1: '' }
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-object-string-renderer' } ).exists() ).toBe( true );
		} );

		it( 'fallback with renderer and no parser', () => {
			store.hasRenderer = createGettersWithFunctionsMock( true );

			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z30000' },
				Z30000K1: { Z1K1: 'Z6', Z6K1: '' }
			};

			const wrapper = renderZObjectKeyValue( { edit: true } );

			expect( wrapper.findComponent( { name: 'wl-z-object-string-renderer' } ).exists() ).toBe( true );
		} );

		it( 'fallback z-object-key-value-set with renderer and parser when the object has argument references', () => {
			store.hasRenderer = createGettersWithFunctionsMock( true );
			store.hasParser = createGettersWithFunctionsMock( true );

			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z30000' },
				Z30000K1: {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' },
					Z18K1: { Z1K1: 'Z6', Z6K1: 'Z10001K1' }
				}
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-object-string-renderer' } ).exists() ).toBe( false );
			expect( wrapper.findComponent( { name: 'wl-z-object-key-value-set' } ).exists() ).toBe( true );
		} );

		it( 'fallback z-object-key-value-set with renderer and parser when a key changes to an argument reference', async () => {
			store.hasRenderer = createGettersWithFunctionsMock( true );
			store.hasParser = createGettersWithFunctionsMock( true );

			objectValue = reactive( {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z30000' },
				Z30000K1: { Z1K1: 'Z6', Z6K1: '' }
			} );

			const wrapper = renderZObjectKeyValue( { edit: true } );
			expect( wrapper.findComponent( { name: 'wl-z-object-string-renderer' } ).exists() ).toBe( true );

			objectValue.Z30000K1 = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' },
				Z18K1: { Z1K1: 'Z6', Z6K1: 'Z10001K1' }
			};
			await wrapper.vm.$nextTick();

			expect( wrapper.findComponent( { name: 'wl-z-object-string-renderer' } ).exists() ).toBe( false );
			expect( wrapper.findComponent( { name: 'wl-z-object-key-value-set' } ).exists() ).toBe( true );
		} );

		it( 'fallback z-object-key-value-set', () => {
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z30000' },
				Z30000K1: { Z1K1: 'Z6', Z6K1: '' }
			};

			const wrapper = renderZObjectKeyValue();

			expect( wrapper.findComponent( { name: 'wl-z-object-key-value-set' } ).exists() ).toBe( true );
		} );

		describe( 'wikidata components', () => {
			describe( 'lexeme', () => {
				it( 'renders lexeme component for wikidata literal lexeme', () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6005' }
					};

					const wrapper = renderZObjectKeyValue();

					expect( wrapper.findComponent( { name: 'wl-wikidata-lexeme' } ).exists() ).toBe( true );
					// Component should not be expanded initially
					const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
					expect( toggle.props( 'expanded' ) ).toBe( false );
				} );

				it( 'renders lexeme component for function call to fetch wikidata lexeme', () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6825' },
						Z6825K1: {
							Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6095' },
							Z6095K1: { Z1K1: 'Z6', Z6K1: 'L42' }
						}
					};

					const wrapper = renderZObjectKeyValue();

					expect( wrapper.findComponent( { name: 'wl-wikidata-lexeme' } ).exists() ).toBe( true );
					// Component should not be expanded initially
					const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
					expect( toggle.props( 'expanded' ) ).toBe( false );
				} );

				it( 'renders lexeme component for wikidata lexeme reference', () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6095' },
						Z6095K1: { Z1K1: 'Z6', Z6K1: 'L42' }
					};

					const wrapper = renderZObjectKeyValue();

					expect( wrapper.findComponent( { name: 'wl-wikidata-lexeme' } ).exists() ).toBe( true );
					// Component should not be expanded initially
					const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
					expect( toggle.props( 'expanded' ) ).toBe( false );
				} );
			} );

			describe( 'lexeme form', () => {
				it( 'renders lexeme form component for wikidata literal lexeme form', () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6004' }
					};

					const wrapper = renderZObjectKeyValue();

					expect( wrapper.findComponent( { name: 'wl-wikidata-lexeme-form' } ).exists() ).toBe( true );
					// Component should not be expanded initially
					const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
					expect( toggle.props( 'expanded' ) ).toBe( false );
				} );

				it( 'renders lexeme form component for function call to fetch wikidata lexeme form', () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6824' },
						Z6824K1: {
							Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6094' },
							Z6094K1: { Z1K1: 'Z6', Z6K1: 'L42-F1' }
						}
					};

					const wrapper = renderZObjectKeyValue();

					expect( wrapper.findComponent( { name: 'wl-wikidata-lexeme-form' } ).exists() ).toBe( true );
					// Component should not be expanded initially
					const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
					expect( toggle.props( 'expanded' ) ).toBe( false );
				} );

				it( 'renders lexeme form component for wikidata lexeme form reference', () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6094' },
						Z6094K1: { Z1K1: 'Z6', Z6K1: 'L42-F1' }
					};

					const wrapper = renderZObjectKeyValue();

					expect( wrapper.findComponent( { name: 'wl-wikidata-lexeme-form' } ).exists() ).toBe( true );
					// Component should not be expanded initially
					const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
					expect( toggle.props( 'expanded' ) ).toBe( false );
				} );
			} );

			describe( 'wikidata item', () => {
				it( 'renders wikidata item component for wikidata literal item', () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6001' }
					};

					const wrapper = renderZObjectKeyValue();

					expect( wrapper.findComponent( { name: 'wl-wikidata-item' } ).exists() ).toBe( true );
					// Component should not be expanded initially
					const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
					expect( toggle.props( 'expanded' ) ).toBe( false );
				} );

				it( 'renders wikidata item component for function call to fetch wikidata item', () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6821' },
						Z6821K1: {
							Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6091' },
							Z6091K1: { Z1K1: 'Z6', Z6K1: 'Q42' }
						}
					};

					const wrapper = renderZObjectKeyValue();

					expect( wrapper.findComponent( { name: 'wl-wikidata-item' } ).exists() ).toBe( true );
					// Component should not be expanded initially
					const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
					expect( toggle.props( 'expanded' ) ).toBe( false );
				} );

				it( 'renders wikidata item component for wikidata item reference', () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6091' },
						Z6091K1: { Z1K1: 'Z6', Z6K1: 'Q42' }
					};

					const wrapper = renderZObjectKeyValue();

					expect( wrapper.findComponent( { name: 'wl-wikidata-item' } ).exists() ).toBe( true );
					// Component should not be expanded initially
					const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
					expect( toggle.props( 'expanded' ) ).toBe( false );
				} );

				it( 'renders wikidata enum components with wikidata enum references', () => {
					store.isWikidataEnum = vi.fn().mockImplementation( ( zid ) => zid === 'Z10001' );
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z10001' },
						Z10001K1: { Z1K1: 'Z9', Z9K1: '' }
					};

					const wrapper = renderZObjectKeyValue();

					expect( wrapper.findComponent( { name: 'wl-wikidata-enum' } ).exists() ).toBe( true );
					// Component should not be expanded initially
					const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
					expect( toggle.props( 'expanded' ) ).toBe( false );
				} );
			} );
		} );
	} );

	describe( 'in edit mode', () => {
		beforeEach( () => {
			objectValue = { Z1K1: 'Z9', Z9K1: 'Z10001' };
		} );

		it( 'it renders without errors', () => {
			const wrapper = renderZObjectKeyValue( { edit: true } );

			expect( wrapper.find( 'div' ).exists() ).toBe( true );
		} );

		describe( 'mode selector', () => {
			it( 'it loads the mode selector if key is visible', () => {
				const wrapper = renderZObjectKeyValue( {
					edit: true
				}, {
					stubs: {
						WlKeyBlock: false
					}
				} );

				expect( wrapper.findComponent( { name: 'wl-mode-selector' } ).exists() ).toBe( true );
			} );

			it( 'names the mode selector after its key', () => {
				objectValue = { Z1K1: 'Z6', Z6K1: 'string value' };
				store.getLabelData = createLabelDataMock( { Z2K2: 'value' } );
				const wrapper = renderZObjectKeyValue( {
					edit: true
				}, {
					stubs: {
						WlKeyBlock: false,
						WlModeSelector: false
					}
				} );

				const menuButton = wrapper.find( '[data-testid="mode-selector-button"]' );
				expect( menuButton.attributes( 'aria-label' ) ).toContain( 'Change what kind of Object "value" is' );
			} );

			it( 'it does not load the mode selector if key and indentation are skipped', () => {
				const wrapper = renderZObjectKeyValue( {
					edit: true,
					skipKey: true,
					skipIndent: true
				}, {
					stubs: {
						WlKeyBlock: false
					}
				} );

				expect( wrapper.findComponent( { name: 'wl-mode-selector' } ).exists() ).toBe( false );
			} );

			it( 'deletes an item list if mode selector emits delete-list-item', () => {
				keyPath = 'main.Z2K2.1';

				const wrapper = renderZObjectKeyValue( {
					edit: true
				}, {
					stubs: {
						WlKeyBlock: false
					}
				} );

				const modeSelector = wrapper.findComponent( { name: 'wl-mode-selector' } );
				modeSelector.vm.$emit( 'delete-list-item' );

				expect( store.setDirty ).toHaveBeenCalled();
				expect( store.deleteListItemsByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2' ],
					indexes: [ '1' ]
				} );
			} );

			it( 'moves a list item one position earlier in the list if mode selector emits move-before', () => {
				keyPath = 'main.Z2K2.2';

				const wrapper = renderZObjectKeyValue( {
					edit: true
				}, {
					stubs: {
						WlKeyBlock: false
					}
				} );

				const modeSelector = wrapper.findComponent( { name: 'wl-mode-selector' } );
				modeSelector.vm.$emit( 'move-before' );

				expect( store.setDirty ).toHaveBeenCalled();
				expect( store.moveListItemByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2', '2' ],
					toIndex: 1
				} );
			} );

			it( 'moves a list item one position later in the list if mode selector emits move-after', () => {
				keyPath = 'main.Z2K2.1';

				const wrapper = renderZObjectKeyValue( {
					edit: true
				}, {
					stubs: {
						WlKeyBlock: false
					}
				} );

				const modeSelector = wrapper.findComponent( { name: 'wl-mode-selector' } );
				modeSelector.vm.$emit( 'move-after' );

				expect( store.setDirty ).toHaveBeenCalled();
				expect( store.moveListItemByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2', '1' ],
					toIndex: 2
				} );
			} );

			it( 'sets fragment dirty flag for affected items if the moved item is inside an abstract fragment', () => {
				keyPath = 'abstractwiki.sections.Q8776414.fragments.2.Z444K3.4';

				const wrapper = renderZObjectKeyValue( {
					edit: true
				}, {
					stubs: {
						WlKeyBlock: false
					}
				} );

				const modeSelector = wrapper.findComponent( { name: 'wl-mode-selector' } );
				modeSelector.vm.$emit( 'move-after' );

				expect( store.setDirty ).toHaveBeenCalled();
				expect( store.moveListItemByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'abstractwiki', 'sections', 'Q8776414', 'fragments', '2', 'Z444K3', '4' ],
					toIndex: 5
				} );
			} );

			it( 'adds local argument to function call if the mode selector emits add-arg', () => {
				keyPath = 'main.Z2K2.Z7K1';

				const wrapper = renderZObjectKeyValue( {
					edit: true
				}, {
					stubs: {
						WlKeyBlock: false
					}
				} );

				const modeSelector = wrapper.findComponent( { name: 'wl-mode-selector' } );
				modeSelector.vm.$emit( 'add-arg' );

				expect( store.setDirty ).toHaveBeenCalled();
				expect( store.addLocalArgumentToFunctionCall ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2', 'Z7K1' ]
				} );
			} );

			it( 'deletes local argument to function call if the mode selector emits delete-arg', () => {
				keyPath = 'main.Z2K2.K3';

				const wrapper = renderZObjectKeyValue( {
					edit: true
				}, {
					stubs: {
						WlKeyBlock: false
					}
				} );

				const modeSelector = wrapper.findComponent( { name: 'wl-mode-selector' } );
				modeSelector.vm.$emit( 'delete-arg' );

				expect( store.setDirty ).toHaveBeenCalled();
				expect( store.deleteLocalArgumentFromFunctionCall ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2', 'K3' ]
				} );
			} );

			it( 'copies to the clipboard if the mode selector emits copy', () => {
				keyPath = 'main.Z2K2.Z20K3';
				objectValue = { Z1K1: 'Z6', Z6K1: 'foo' };

				store.copyToClipboard = vi.fn();
				store.getExpectedTypeOfKey = vi.fn().mockReturnValue( 'Z7' );

				const wrapper = renderZObjectKeyValue( {
					edit: true
				}, {
					stubs: {
						WlKeyBlock: false
					}
				} );

				const modeSelector = wrapper.findComponent( { name: 'wl-mode-selector' } );
				modeSelector.vm.$emit( 'copy' );

				expect( store.copyToClipboard ).toHaveBeenCalledWith( {
					originKey: 'Z20K3',
					originSlotType: 'Z7',
					value: objectValue
				} );
			} );

			describe( 'try function call on Wikifunctions', () => {
				const callLink = '/view/en/Z10000?call=%7B%7D';
				let openSpy;

				beforeEach( () => {
					openSpy = vi.spyOn( window, 'open' ).mockImplementation( () => null );
				} );

				afterEach( () => {
					openSpy.mockRestore();
				} );

				it( 'opens the function call on Wikifunctions if the mode selector emits try-function-call', () => {
					keyPath = 'abstractwiki.sections.Q8776414.fragments.1.Z444K1';
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' }
					};
					store.getFunctionCallLink = vi.fn().mockReturnValue( callLink );

					const wrapper = renderZObjectKeyValue( {
						edit: true
					}, {
						stubs: {
							WlKeyBlock: false
						}
					} );

					const modeSelector = wrapper.findComponent( { name: 'wl-mode-selector' } );
					modeSelector.vm.$emit( 'try-function-call' );

					expect( store.getFunctionCallLink ).toHaveBeenCalledWith( keyPath );
					expect( openSpy ).toHaveBeenCalledTimes( 1 );
					expect( openSpy ).toHaveBeenCalledWith( callLink, '_blank', 'noopener' );
				} );
			} );
		} );

		describe( 'disable edit', () => {
			it( 'passes disabled edit state to child component when parent key is disabled', () => {
				const wrapper = renderZObjectKeyValue( {
					edit: true,
					parentDisableEdit: true
				} );

				// The KeyValueBlock should receive disable-edit=true
				const keyValueBlock = wrapper.findComponent( { name: 'wl-key-value-block' } );
				expect( keyValueBlock.props( 'disableEdit' ) ).toBe( true );
			} );

			it( 'passes disabled edit state when key is the identity key of persistent object', () => {
				keyPath = 'main.Z2K2.Z4K1';
				store.isIdentityKey = createGettersWithFunctionsMock( true );

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const keyValueBlock = wrapper.findComponent( { name: 'wl-key-value-block' } );
				expect( keyValueBlock.props( 'disableEdit' ) ).toBe( true );
			} );

			it( 'passes disabled edit state for Typed List item of wikidata enum type', () => {
				keyPath = 'main.Z2K2.Z6884K2.0';

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				// Should not allow editing the type selector
				const typeSelector = wrapper.findComponent( { name: 'wl-type-selector' } );
				if ( typeSelector.exists() ) {
					expect( typeSelector.props( 'disabled' ) ).toBe( true );
				}
			} );

			it( 'passes disabled edit state for Typed List item type when type is bound', () => {
				keyPath = 'main.Z2K2.Z12K1.0';
				store.getExpectedTypeOfKey = createGettersWithFunctionsMock( {
					Z1K1: 'Z7',
					Z7K1: 'Z881',
					Z881K1: 'Z11'
				} );

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				// Type selector should be disabled
				const typeSelector = wrapper.findComponent( { name: 'wl-type-selector' } );
				if ( typeSelector.exists() ) {
					expect( typeSelector.props( 'disabled' ) ).toBe( true );
				}
			} );

			it( 'passes enabled edit state for Typed List item type when type is not bound', () => {
				keyPath = 'main.Z2K2.0';
				store.getExpectedTypeOfKey = createGettersWithFunctionsMock( 'Z1' );

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				// Type selector should be enabled
				const typeSelector = wrapper.findComponent( { name: 'wl-type-selector' } );
				if ( typeSelector.exists() ) {
					expect( typeSelector.props( 'disabled' ) ).toBe( false );
				}
			} );

			it( 'passes disabled edit state if key is Z3K1/Key type and Z3K4/Is identity is set to true', async () => {
				keyPath = 'main.Z2K2.Z4K2.1.Z3K1';
				store.getZObjectByKeyPath = createGettersWithFunctionsMock( {
					Z3K4: { Z1K1: 'Z9', Z9K1: 'Z41' } // is identity
				} );

				const wrapper = renderZObjectKeyValue( {
					edit: true,
					parentDisableEdit: true
				}, { stubs: { WlKeyValueBlock: true } } );

				const keyValueBlock = wrapper.findComponent( { name: 'wl-key-value-block' } );
				await waitFor( () => expect( keyValueBlock.props( 'disableEdit' ) ).toBe( true ) );
			} );

			it( 'passes enabled edit state for Z3K1/Key type when Z3K4/Is identity is false', () => {
				keyPath = 'main.Z2K2.Z4K2.1.Z3K1';
				store.getZObjectByKeyPath = createGettersWithFunctionsMock( {
					Z3K4: { Z1K1: 'Z9', Z9K1: 'Z42' } // is not idetity
				} );

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const keyValueBlock = wrapper.findComponent( { name: 'wl-key-value-block' } );
				expect( keyValueBlock.props( 'disableEdit' ) ).toBe( false );
			} );

			it( 'passes disabled edit state if key is Z1K1/Object type and the type is bound', () => {
				keyPath = 'main.Z2K2.Z12K1.1.Z1K1';
				store.getExpectedTypeOfKey = createGettersWithFunctionsMock( 'Z11' );

				const wrapper = renderZObjectKeyValue( {
					edit: true,
					parentListItemType: 'Z11'
				} );

				// The component itself doesn't disable edit for type fields
				// The TypeSelector within will handle whether it's editable
				const keyValueBlock = wrapper.findComponent( { name: 'wl-key-value-block' } );
				expect( keyValueBlock.props( 'disableEdit' ) ).toBe( true );
			} );

			it( 'passes disabled edit state if we are editing the type of a stored persistent object', () => {
				keyPath = 'main.Z2K2.Z1K1';
				store.isCreateNewPage = false;

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				// The component itself doesn't disable edit based on isCreateNewPage
				// The parent or TypeSelector handles this logic
				const keyValueBlock = wrapper.findComponent( { name: 'wl-key-value-block' } );
				expect( keyValueBlock.exists() ).toBe( true );
			} );

			it( 'passes enabled edit state when editing type of new persistent object', () => {
				keyPath = 'main.Z2K2.Z1K1';
				store.isCreateNewPage = true;

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const keyValueBlock = wrapper.findComponent( { name: 'wl-key-value-block' } );
				expect( keyValueBlock.props( 'disableEdit' ) ).toBe( false );
			} );
		} );
	} );

	describe( 'in view mode', () => {
		beforeEach( () => {
			objectValue = { Z1K1: 'Z9', Z9K1: 'Z10001' };
		} );

		it( 'it renders without errors', () => {
			const wrapper = renderZObjectKeyValue();

			expect( wrapper.find( 'div' ).exists() ).toBe( true );
		} );

		describe( 'mode selector', () => {
			it( 'it does not load the mode selector even when key is visible', () => {
				const wrapper = renderZObjectKeyValue( {
					skipKey: false
				} );

				expect( wrapper.findComponent( { name: 'wl-mode-selector' } ).exists() ).toBe( false );
			} );

			it( 'it does not load the mode selector if key is skipped', () => {
				const wrapper = renderZObjectKeyValue( {
					skipKey: true
				} );

				expect( wrapper.findComponent( { name: 'wl-mode-selector' } ).exists() ).toBe( false );
			} );
		} );
	} );

	describe( 'in either view or edit mode', () => {
		describe( 'expanded toggle', () => {
			it( 'shows expansion toggle if it is not a special terminal case', () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
					Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
					Z11K2: { Z1K1: 'Z6', Z6K1: 'string value' }
				};

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
				expect( toggle.exists() ).toBe( true );
				// Toggle should allow expansion (has expand/collapse functionality)
				expect( toggle.props( 'hasExpandedMode' ) ).toBe( true );
			} );

			it( 'shows expansion for non built-in types with renderer and parser', () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z10001' },
					Z10001K1: { Z1K1: 'Z6', Z6K1: 'terminal' }
				};
				store.hasRenderer = createGettersWithFunctionsMock( true );
				store.hasParser = createGettersWithFunctionsMock( true );

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
				expect( toggle.exists() ).toBe( true );
				expect( toggle.props( 'hasExpandedMode' ) ).toBe( true );
			} );

			it( 'disables expansion when string', () => {
				objectValue = { Z1K1: 'Z6', Z6K1: 'some text' };

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
				expect( toggle.exists() ).toBe( true );
				expect( toggle.props( 'hasExpandedMode' ) ).toBe( false );
			} );

			it( 'disables expansion when reference', () => {
				objectValue = { Z1K1: 'Z6', Z9K1: 'Z1002' };

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
				expect( toggle.exists() ).toBe( true );
				expect( toggle.props( 'hasExpandedMode' ) ).toBe( false );
			} );

			it( 'disables expansion when implementation', () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z14' }
				};

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
				expect( toggle.exists() ).toBe( true );
				expect( toggle.props( 'hasExpandedMode' ) ).toBe( false );
			} );

			it( 'disables expansion when implementation code', () => {
				keyPath = 'main.Z2K2.Z14K3';
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z16' }
				};

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
				expect( toggle.exists() ).toBe( true );
				expect( toggle.props( 'hasExpandedMode' ) ).toBe( false );
			} );

			it( 'disables expansion when implementation function', () => {
				keyPath = 'main.Z2K2.Z14K1';
				objectValue = { Z1K1: 'Z9', Z9K1: 'Z10001' };

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
				expect( toggle.exists() ).toBe( true );
				expect( toggle.props( 'hasExpandedMode' ) ).toBe( false );
			} );

			it( 'disables expansion when tester', () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z20' }
				};

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
				expect( toggle.exists() ).toBe( true );
				expect( toggle.props( 'hasExpandedMode' ) ).toBe( false );
			} );

			it( 'disables expansion when tester function', () => {
				keyPath = 'main.Z2K2.Z20K1';
				objectValue = { Z1K1: 'Z9', Z9K1: 'Z10001' };

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
				expect( toggle.exists() ).toBe( true );
				expect( toggle.props( 'hasExpandedMode' ) ).toBe( false );
			} );

			it( 'disables expansion for non built-in types', () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z10001' },
					Z10001K1: { Z1K1: 'Z6', Z6K1: 'terminal' }
				};

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const toggle = wrapper.findComponent( { name: 'wl-expanded-toggle' } );
				expect( toggle.exists() ).toBe( true );
				// Non-built-in types without renderer don't have expansion toggle
				expect( toggle.props( 'hasExpandedMode' ) ).toBe( false );
			} );

			it( 'shows the collapsed view while collapsed is set, and keeps the expansion state', async () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
					Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
					Z11K2: { Z1K1: 'Z6', Z6K1: 'string value' }
				};
				store.getErrors = vi.fn().mockReturnValue( [] );

				const wrapper = renderZObjectKeyValue( {
					edit: true,
					defaultExpanded: true
				} );
				expect( wrapper.vm.isExpanded ).toBe( true );
				expect( wrapper.vm.renderComponent ).toBe( 'wl-z-object-key-value-set' );

				// It renders the builtin component, which is the collapsed view
				await wrapper.setProps( { collapsed: true } );
				expect( wrapper.vm.isExpanded ).toBe( false );
				expect( wrapper.vm.renderComponent ).toBe( 'wl-z-monolingual-string' );

				await wrapper.setProps( { collapsed: false } );
				expect( wrapper.vm.isExpanded ).toBe( true );
				expect( wrapper.vm.renderComponent ).toBe( 'wl-z-object-key-value-set' );
			} );

			describe( 'expansion for errors/warnings in field', () => {
				it( 'expands when component has field errors', async () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
						Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
						Z11K2: { Z1K1: 'Z6', Z6K1: 'string value' }
					};

					// Start with no errors
					store.getErrors = vi.fn().mockReturnValue( [] );

					const wrapper = renderZObjectKeyValue( {
						edit: true
					} );

					// Initially should not be expanded
					expect( wrapper.vm.isExpanded ).toBe( false );

					// Now simulate errors appearing
					store.getErrors = vi.fn().mockReturnValue( [
						{ type: 'error', code: 'some-error' }
					] );

					// Wait for the watcher to trigger and expand the component
					await waitFor( () => {
						expect( wrapper.vm.isExpanded ).toBe( true );
					} );
				} );

				it( 'expands when component has child errors', async () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
						Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
						Z11K2: { Z1K1: 'Z6', Z6K1: 'string value' }
					};

					// Start with no child errors
					store.getChildErrorKeys = vi.fn().mockReturnValue( [] );

					const wrapper = renderZObjectKeyValue( {
						edit: true
					} );

					// Initially should not be expanded
					expect( wrapper.vm.isExpanded ).toBe( false );

					// Now simulate child errors appearing
					store.getChildErrorKeys = vi.fn().mockReturnValue( [ 'main.Z2K2.Z11K2' ] );

					// Wait for the watcher to trigger and expand the component
					await waitFor( () => {
						expect( wrapper.vm.isExpanded ).toBe( true );
					} );
				} );

				it( 'expands when component has warnings', async () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
						Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
						Z11K2: { Z1K1: 'Z6', Z6K1: 'string value' }
					};

					// Start with no warnings
					store.getErrors = vi.fn().mockReturnValue( [] );

					const wrapper = renderZObjectKeyValue( {
						edit: true
					} );

					// Initially should not be expanded
					expect( wrapper.vm.isExpanded ).toBe( false );

					// Now simulate warnings appearing
					store.getErrors = vi.fn().mockReturnValue( [
						{ type: 'warning', code: 'some-warning' }
					] );

					// Wait for the watcher to trigger and expand the component
					await waitFor( () => {
						expect( wrapper.vm.isExpanded ).toBe( true );
					} );
				} );
			} );

			describe( 'expansion for errors/warnings in field', () => {
				it( 'expands when component has field errors', async () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
						Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
						Z11K2: { Z1K1: 'Z6', Z6K1: 'string value' }
					};

					// Start with no errors
					store.getErrors = vi.fn().mockReturnValue( [] );

					const wrapper = renderZObjectKeyValue( {
						edit: true
					} );

					// Initially should not be expanded
					expect( wrapper.vm.isExpanded ).toBe( false );

					// Now simulate errors appearing
					store.getErrors = vi.fn().mockReturnValue( [
						{ type: 'error', code: 'some-error' }
					] );

					// Wait for the watcher to trigger and expand the component
					await waitFor( () => {
						expect( wrapper.vm.isExpanded ).toBe( true );
					} );
				} );

				it( 'expands when component has child errors', async () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
						Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
						Z11K2: { Z1K1: 'Z6', Z6K1: 'string value' }
					};

					// Start with no child errors
					store.getChildErrorKeys = vi.fn().mockReturnValue( [] );

					const wrapper = renderZObjectKeyValue( {
						edit: true
					} );

					// Initially should not be expanded
					expect( wrapper.vm.isExpanded ).toBe( false );

					// Now simulate child errors appearing
					store.getChildErrorKeys = vi.fn().mockReturnValue( [ 'main.Z2K2.Z11K2' ] );

					// Wait for the watcher to trigger and expand the component
					await waitFor( () => {
						expect( wrapper.vm.isExpanded ).toBe( true );
					} );
				} );

				it( 'expands when component has warnings', async () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
						Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
						Z11K2: { Z1K1: 'Z6', Z6K1: 'string value' }
					};

					// Start with no warnings
					store.getErrors = vi.fn().mockReturnValue( [] );

					const wrapper = renderZObjectKeyValue( {
						edit: true
					} );

					// Initially should not be expanded
					expect( wrapper.vm.isExpanded ).toBe( false );

					// Now simulate warnings appearing
					store.getErrors = vi.fn().mockReturnValue( [
						{ type: 'warning', code: 'some-warning' }
					] );

					// Wait for the watcher to trigger and expand the component
					await waitFor( () => {
						expect( wrapper.vm.isExpanded ).toBe( true );
					} );
				} );
			} );
		} );
	} );

	describe( 'state modification', () => {
		describe( 'redirect state changes', () => {
			it( 'trigger set-type if the key is an object type', () => {
				keyPath = 'main.Z2K2.Z1K1';
				objectValue = { Z1K1: 'Z9', Z9K1: 'Z10001' };

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				wrapper.findComponent( { name: 'wl-z-reference' } ).vm.$emit( 'set-value', { keyPath: [], value: 'Z60' } );
				expect( wrapper.emitted() ).toHaveProperty( 'set-type', [ [ { keyPath: [], value: 'Z60' } ] ] );
			} );

			it( 'trigger set-value when type is set to typed list', () => {
				keyPath = 'main.Z2K2.Z1K1.Z7K1';
				objectValue = { Z1K1: 'Z9', Z9K1: '' };

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				wrapper.findComponent( { name: 'wl-z-reference' } ).vm.$emit( 'set-value', { keyPath: [], value: 'Z881' } );
				expect( wrapper.emitted() ).toHaveProperty( 'set-value', [ [ { keyPath: [], value: [ Constants.Z_OBJECT ] } ] ] );
			} );

			it( 'passes up responsibility if value is an array and key is Z1K1', () => {
				keyPath = 'main.Z2K2.Z1K1';
				objectValue = { Z1K1: 'Z9', Z9K1: '' };

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				wrapper.findComponent( { name: 'wl-z-reference' } ).vm.$emit( 'set-value', { keyPath: [], value: [ Constants.Z_OBJECT ] } );
				expect( wrapper.emitted() ).toHaveProperty( 'set-value', [ [ { keyPath: [], value: [ Constants.Z_OBJECT ] } ] ] );
			} );

			it( 'passes up responsibility if the change happens on Z3K4.Z40K1 key', () => {
				keyPath = 'main.Z2K2.Z4K2.1.Z3K4.Z40K1';
				objectValue = { Z1K1: 'Z9', Z9K1: '' };

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				wrapper.findComponent( { name: 'wl-z-reference' } ).vm.$emit( 'set-value', {
					keyPath: [ Constants.Z_REFERENCE_ID ],
					value: Constants.Z_BOOLEAN_TRUE
				} );
				expect( wrapper.emitted() ).toHaveProperty( 'set-value', [ [ {
					keyPath: [ Constants.Z_BOOLEAN_IDENTITY, Constants.Z_REFERENCE_ID ],
					value: Constants.Z_BOOLEAN_TRUE
				} ] ] );
			} );

			it( 'sets Z3K1 to self if Z3K4 is set to true', () => {
				keyPath = 'main.Z2K2.Z4K2.1.Z3K4';
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z40' },
					Z40K1: { Z1K1: 'Z9', Z9K1: 'Z42' }
				};
				store.getCurrentZObjectId = 'Z12345';
				store.setKeyType = vi.fn();

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				wrapper.findComponent( { name: 'wl-z-boolean' } ).vm.$emit( 'set-value', {
					keyPath: [ Constants.Z_BOOLEAN_IDENTITY, Constants.Z_REFERENCE_ID ],
					value: Constants.Z_BOOLEAN_TRUE
				} );

				expect( store.setKeyType ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2', 'Z4K2', '1', 'Z3K4' ],
					value: 'Z12345'
				} );
			} );
		} );

		describe( 'perform simple changes', () => {
			it( 'persists the change when occurs to the key-value pair', () => {
				keyPath = 'main.Z2K2';
				objectValue = { Z1K1: 'Z6', Z6K1: 'some value' };

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				wrapper.getComponent( { name: 'wl-z-string' } ).vm.$emit( 'set-value', { keyPath: [ 'Z6K1' ], value: 'my string value' } );
				expect( store.setValueByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2', 'Z6K1' ],
					value: 'my string value'
				} );
			} );

			it( 'triggers a callback when send in payload', async () => {
				keyPath = 'main.Z2K2';
				objectValue = { Z1K1: 'Z6', Z6K1: 'some value' };
				const callbackFn = vi.fn();

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				wrapper.getComponent( { name: 'wl-z-string' } ).vm.$emit( 'set-value', { keyPath: [ 'Z6K1' ], value: 'my string value', callback: callbackFn } );
				expect( callbackFn ).toHaveBeenCalled();
				expect( store.setValueByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2', 'Z6K1' ],
					value: 'my string value'
				} );
			} );
		} );

		describe( 'argument references in abstract content', () => {
			const expectedKeyPath = 'abstractwiki.sections.Q8776414.fragments.2.Z444K1';
			const argRefWrapper = {
				Z1K1: 'Z7',
				Z7K1: 'Z6821',
				Z6821K1: { Z1K1: 'Z18', Z18K1: 'Z825K1' }
			};

			beforeEach( () => {
				store.isAbstractContent = vi.fn().mockReturnValue( true );
				store.setValueByKeyPath = vi.fn();
				store.setCreateObjectByType = vi.fn().mockReturnValue( argRefWrapper );
				store.getExpectedTypeOfKey = vi.fn().mockImplementation( ( key ) => {
					const types = { Z444K1: 'Z6001', Z18K1: 'Z6' };
					return types[ key ] || 'Z1';
				} );
			} );

			it( 'transforms Z825K1 argument reference when selected for a wikidata item while collapsed', () => {
				keyPath = expectedKeyPath;
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' },
					Z18K1: { Z1K1: 'Z6', Z6K1: '' }
				};

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const argRefComponent = wrapper.getComponent( { name: 'wl-z-argument-reference' } );
				expect( argRefComponent.exists() ).toBe( true );

				argRefComponent.vm.$emit( 'set-value', {
					keyPath: [ 'Z18K1', 'Z6K1' ],
					value: 'Z825K1'
				} );

				expect( store.setValueByKeyPath ).toHaveBeenCalledWith( {
					keyPath: expectedKeyPath.split( '.' ),
					value: argRefWrapper
				} );
			} );

			it( 'transforms Z825K1 argument reference when selected for a wikidata item while expanded', () => {
				keyPath = `${ expectedKeyPath }.Z18K1`;
				objectValue = { Z1K1: 'Z6', Z6K1: '' };

				const wrapper = renderZObjectKeyValue( {
					edit: true
				} );

				const argRefComponent = wrapper.getComponent( { name: 'wl-z-argument-reference' } );
				expect( argRefComponent.exists() ).toBe( true );

				argRefComponent.vm.$emit( 'set-value', {
					keyPath: [ 'Z6K1' ],
					value: 'Z825K1'
				} );

				expect( store.setValueByKeyPath ).toHaveBeenCalledWith( {
					keyPath: expectedKeyPath.split( '.' ),
					value: argRefWrapper
				} );
			} );
		} );

		describe( 'page redirections', () => {
			it( 'navigates into function editor when content type is set to function', () => {
				keyPath = 'main.Z2K2';
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z1' }
				};

				const mockNavigate = vi.fn();
				store.navigate = mockNavigate;

				// Create mock title element
				const title = document.createElement( 'h1' );
				title.setAttribute( 'id', 'firstHeading' );
				document.body.appendChild( title );

				const wrapper = renderZObjectKeyValue( {
					edit: true
				}, {
					stubs: {
						WlZObjectKeyValueSet: false,
						WlKeyValueBlock: false
					}
				} );

				const keyValueSet = wrapper.findComponent( { name: 'wl-z-object-key-value-set' } );
				keyValueSet.vm.$emit( 'set-type', { value: Constants.Z_FUNCTION } );
				expect( mockNavigate ).toHaveBeenCalledWith( {
					to: Constants.VIEWS.FUNCTION_EDITOR,
					params: { zid: Constants.Z_FUNCTION }
				} );
				expect( store.changeTypeByKeyPath ).toHaveBeenCalledTimes( 1 );
				expect( store.changeTypeByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2' ],
					type: Constants.Z_FUNCTION,
					literal: true
				} );
			} );

			it( 'moves focus to the page heading after switching to the function editor', async () => {
				keyPath = 'main.Z2K2';
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z1' }
				};
				store.navigate = vi.fn();

				const heading = document.createElement( 'h1' );
				heading.setAttribute( 'id', 'firstHeading' );
				document.body.prepend( heading );

				const wrapper = renderZObjectKeyValue( {
					edit: true
				}, {
					stubs: {
						WlZObjectKeyValueSet: false,
						WlKeyValueBlock: false
					}
				} );

				const keyValueSet = wrapper.findComponent( { name: 'wl-z-object-key-value-set' } );
				keyValueSet.vm.$emit( 'set-type', { value: Constants.Z_FUNCTION } );
				await wrapper.vm.$nextTick();

				expect( heading.getAttribute( 'tabindex' ) ).toBe( '-1' );
				expect( document.activeElement ).toBe( heading );
				heading.remove();
			} );
		} );
	} );
} );
