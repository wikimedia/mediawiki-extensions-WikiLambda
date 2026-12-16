/*!
 * WikiLambda unit test suite for the Function Definition description component.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { shallowMount } from '@vue/test-utils';
import { createGettersWithFunctionsMock } from '../../../helpers/getterHelpers.js';
import FunctionEditorDescription from '../../../../../resources/ext.wikilambda.app/components/function/editor/FunctionEditorDescription.vue';
import LabelData from '../../../../../resources/ext.wikilambda.app/store/classes/LabelData.js';
import useMainStore from '../../../../../resources/ext.wikilambda.app/store/index.js';

const langLabelData = new LabelData( 'Z1002', 'English', 'Z1002', 'en', 'ltr' );

describe( 'FunctionEditorDescription', () => {
	let store;

	/**
	 * Helper function to render FunctionEditorDescription component
	 *
	 * @param {Object} props - Props to pass to the component
	 * @param {Object} options - Additional mount options
	 * @return {Object} Mounted wrapper
	 */
	function renderFunctionEditorDescription( props = {}, options = {} ) {
		const defaultProps = { zLanguage: 'Z1002', langLabelData };
		const defaultOptions = {
			global: {
				stubs: {
					WlFunctionEditorField: false,
					...options?.stubs
				}
			}
		};
		return shallowMount( FunctionEditorDescription, {
			props: { ...defaultProps, ...props },
			...defaultOptions
		} );
	}

	beforeEach( () => {
		store = useMainStore();
		store.getZPersistentDescription = createGettersWithFunctionsMock( {
			keyPath: 'main.Z2K5.Z12K1.7.Z11K2.Z6K1',
			value: 'Function description'
		} );
	} );

	it( 'renders without errors', () => {
		const wrapper = renderFunctionEditorDescription();

		expect( wrapper.find( '.ext-wikilambda-app-function-editor-description' ).exists() ).toBe( true );
	} );

	it( 'renders an initialized input box', () => {
		const wrapper = renderFunctionEditorDescription();

		const input = wrapper.findComponent( { name: 'cdx-text-area' } );
		expect( input.props( 'modelValue' ) ).toBe( 'Function description' );
	} );

	it( 'names the input by its visible label', () => {
		const wrapper = renderFunctionEditorDescription( {}, { stubs: { CdxTextArea: false } } );

		const textarea = wrapper.find( 'textarea' );
		expect( textarea.attributes( 'id' ) ).toBe( wrapper.find( 'label' ).attributes( 'for' ) );
		expect( textarea.attributes( 'aria-label' ) ).toBeUndefined();
	} );

	it( 'renders an input box when there is no description', () => {
		store.getZPersistentDescription = createGettersWithFunctionsMock();
		const wrapper = renderFunctionEditorDescription();

		const input = wrapper.findComponent( { name: 'cdx-text-area' } );
		expect( input.props( 'modelValue' ) ).toBe( '' );
	} );

	describe( 'on input', () => {
		it( 'removes the description object if new value is empty string', async () => {
			const wrapper = renderFunctionEditorDescription();

			// ACT: Change value of name input
			const input = wrapper.findComponent( { name: 'cdx-text-area' } );
			input.vm.$emit( 'change', { target: { value: '' } } );

			// ASSERT: setZMonolingualString action runs correctly
			expect( store.setZMonolingualString ).toHaveBeenCalledWith( {
				parentKeyPath: [ 'main', 'Z2K5', 'Z12K1' ],
				itemKeyPath: 'main.Z2K5.Z12K1.7.Z11K2.Z6K1',
				value: '',
				lang: 'Z1002'
			} );

			// ASSERT: emits description-updated
			expect( wrapper.emitted( 'description-updated' ) ).toBeTruthy();
		} );

		it( 'changes the description value if it already has a description object', async () => {
			const wrapper = renderFunctionEditorDescription();

			// ACT: Change value of name input
			const input = wrapper.findComponent( { name: 'cdx-text-area' } );
			input.vm.$emit( 'change', { target: { value: 'New Function Description' } } );

			// ASSERT: setZMonolingualString action runs correctly
			expect( store.setZMonolingualString ).toHaveBeenCalledWith( {
				parentKeyPath: [ 'main', 'Z2K5', 'Z12K1' ],
				itemKeyPath: 'main.Z2K5.Z12K1.7.Z11K2.Z6K1',
				value: 'New Function Description',
				lang: 'Z1002'
			} );

			// ASSERT: emits description-updated
			expect( wrapper.emitted( 'description-updated' ) ).toBeTruthy();
		} );

		it( 'adds a new monolingual string if there is no description object', async () => {
			store.getZPersistentDescription = createGettersWithFunctionsMock( undefined );

			const wrapper = renderFunctionEditorDescription();

			// ACT: Change value of name input
			const input = wrapper.findComponent( { name: 'cdx-text-area' } );
			input.vm.$emit( 'change', { target: { value: 'New Function Description' } } );

			// ASSERT: setZMonolingualString action runs correctly
			expect( store.setZMonolingualString ).toHaveBeenCalledWith( {
				parentKeyPath: [ 'main', 'Z2K5', 'Z12K1' ],
				value: 'New Function Description',
				lang: 'Z1002'
			} );

			// ASSERT: emits description-updated
			expect( wrapper.emitted( 'description-updated' ) ).toBeTruthy();
		} );
	} );
} );
