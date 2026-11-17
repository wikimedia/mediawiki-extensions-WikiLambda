<!--
	WikiLambda Vue component for the two-column layout of an abstract article:
	the fragments next to the generated text.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<div class="ext-wikilambda-app-row ext-wikilambda-app-abstract-layout-columns">
		<div class="ext-wikilambda-app-col ext-wikilambda-app-col-12 ext-wikilambda-app-col-tablet-24">
			<wl-abstract-content :edit="edit"></wl-abstract-content>
		</div>
		<div class="ext-wikilambda-app-col ext-wikilambda-app-col-12 ext-wikilambda-app-col-tablet-24">
			<wl-abstract-preview></wl-abstract-preview>
		</div>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );

// Abstract components
const AbstractContent = require( './AbstractContent.vue' );
const AbstractPreview = require( './AbstractPreview.vue' );

module.exports = exports = defineComponent( {
	name: 'wl-abstract-layout-columns',
	components: {
		'wl-abstract-content': AbstractContent,
		'wl-abstract-preview': AbstractPreview
	},
	props: {
		edit: {
			type: Boolean,
			required: true
		}
	}
} );
</script>
