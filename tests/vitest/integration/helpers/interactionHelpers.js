/*!
 * WikiLambda unit test suite interaction helper.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

import { fireEvent } from '@testing-library/vue';
import { waitFor, within } from '@testing-library/dom';

const clickMenuOption = async ( parentWrapper, itemText ) => {
	// Select and Lookup menus have options; MenuButton menus have menu items
	const options = await waitFor( () => {
		const items = [ 'option', 'menuitemradio' ].flatMap(
			( role ) => within( parentWrapper ).queryAllByRole( role, { hidden: true } )
		);
		if ( items.length === 0 ) {
			throw new Error( 'Unable to find a menu' );
		}
		return items;
	} );
	const option = options.find( ( e ) => e.textContent === itemText );
	if ( !option ) {
		throw new Error( 'Unable to find option "' + itemText + '"' );
	}
	return await fireEvent.click( option );
};

const lookupSearchAndSelect = async ( parentWrapper, searchText, selectText, selectType = '' ) => {
	const combobox = await within( parentWrapper ).findByRole( 'combobox' );
	await fireEvent.update( combobox, searchText );
	const matcher = ( content, element ) => element.textContent === `${ selectText }${ selectType }`;
	const matches = await within( parentWrapper ).findAllByText( matcher );
	if ( matches.length === 0 ) {
		throw new Error( 'Unable to find lookup result for "' + searchText + '"' );
	}
	const option = matches[ 0 ];
	return await fireEvent.click( option );
};

const textInputChange = async ( parentWrapper, newText ) => {
	const textbox = within( parentWrapper ).getByRole( 'textbox' );
	// Use fireEvent.update to simulate user typing (triggers input event)
	await fireEvent.update( textbox, newText );
	// Vue Testing Library does NOT automatically fire a change event on blur,
	// and fireEvent.change may lead to unexpected results. Our component only updates the store on @change.
	// So, we manually dispatch a native change event to trigger persistName.
	const event = new Event( 'change', { bubbles: true } );
	textbox.dispatchEvent( event );
};

const chipInputAddChip = async ( parentWrapper, newChip ) => {
	const textbox = within( parentWrapper ).getByRole( 'textbox' );
	await fireEvent.update( textbox, newChip );
	return await fireEvent.keyDown( textbox, { key: 'Enter' } );
};

export {
	clickMenuOption,
	lookupSearchAndSelect,
	textInputChange,
	chipInputAddChip
};
