<template>
	<cdx-popover
		class="ext-wikilambda-opted-in-articles-control-reason-popover"
		:open="open"
		:anchor="anchor"
		:title="$i18n(
			'communityconfiguration-abstractwikioptedinarticles-optedinarticles-remove-title',
			topicName
		).text()"
		:primary-action="{
			label: $i18n(
				'communityconfiguration-abstractwikioptedinarticles-optedinarticles-remove-button-label'
			).text(),
			actionType: 'destructive'
		}"
		:default-action="{ label: $i18n( 'cancel' ).text() }"
		placement="bottom-end"
		@update:open="( value ) => $emit( 'update:open', value )"
		@primary="onRemove"
		@default="$emit( 'update:open', false )"
	>
		<p class="ext-wikilambda-opted-in-articles-control-reason-popover__description">
			{{ $i18n(
				'communityconfiguration-abstractwikioptedinarticles-optedinarticles-remove-reasons-description'
			).text() }}
		</p>
		<cdx-field :is-fieldset="true" :hide-label="true">
			<template #label>
				{{ $i18n(
					'communityconfiguration-abstractwikioptedinarticles-optedinarticles-remove-reasons-label'
				).text() }}
			</template>
			<cdx-checkbox
				v-for="reason in reasonOptions"
				:key="reason.value"
				v-model="chosenReasons"
				:input-value="reason.value"
			>
				{{ reason.label }}
				<template v-if="reason.value === 'other'" #custom-input>
					<cdx-text-input
						v-model="otherReason"
						:disabled="!chosenReasons.includes( 'other' )"
						:placeholder="$i18n(
							'communityconfiguration-abstractwikioptedinarticles-optedinarticles-remove-other'
						).text()"
						:aria-label="$i18n(
							'communityconfiguration-abstractwikioptedinarticles-optedinarticles-remove-other'
						).text()"
						:maxlength="commentLimit"
					></cdx-text-input>
				</template>
			</cdx-checkbox>
		</cdx-field>
	</cdx-popover>
</template>

<script>
/**
 * WikiLambda popover that asks why a sysop removes an article from the list of articles opted in
 * to Abstract Wikipedia content. Every reason is optional, so the article goes with or without
 * them; what happens to the reasons is up to the control.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
const { ref, watch } = require( 'vue' );
const { CdxCheckbox, CdxField, CdxPopover, CdxTextInput } = require( './codex.js' );
const { removalReasons, commentLimit } = require( './itemLookupConfig.json' );

const reasonOptions = removalReasons.map( ( reason ) => ( {
	value: reason,
	// Messages that can be used here:
	// * wikilambda-abstract-removal-reason-inaccurate
	// * wikilambda-abstract-removal-reason-unnatural-language
	// * wikilambda-abstract-removal-reason-incomplete
	// * wikilambda-abstract-removal-reason-references
	// * wikilambda-abstract-removal-reason-display
	// * wikilambda-abstract-removal-reason-local-article
	// * wikilambda-abstract-removal-reason-other
	label: mw.message( `wikilambda-abstract-removal-reason-${ reason }` ).text()
} ) );

// @vue/component
module.exports = exports = {
	name: 'wl-opted-in-articles-control-reason-popover',
	components: {
		CdxCheckbox,
		CdxField,
		CdxPopover,
		CdxTextInput
	},
	props: {
		open: {
			type: Boolean,
			required: true
		},
		/**
		 * The remove button that the popover points at
		 */
		anchor: {
			type: Object,
			default: null
		},
		/**
		 * The name of the topic of the article
		 */
		topicName: {
			type: String,
			required: true
		}
	},
	emits: [ 'update:open', 'remove' ],
	setup( props, { emit } ) {
		const chosenReasons = ref( [] );
		const otherReason = ref( '' );

		// Each removal asks afresh.
		watch( () => props.open, ( open ) => {
			if ( open ) {
				chosenReasons.value = [];
				otherReason.value = '';
			}
		} );

		return {
			reasonOptions,
			commentLimit,
			chosenReasons,
			otherReason,
			onRemove() {
				emit( 'remove', {
					reasons: chosenReasons.value,
					other: chosenReasons.value.includes( 'other' ) ? otherReason.value : ''
				} );
			}
		};
	}
};
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-wikilambda-opted-in-articles-control-reason-popover {
	&__description {
		margin: 0 0 @spacing-100;
		color: @color-subtle;
	}
}
</style>
