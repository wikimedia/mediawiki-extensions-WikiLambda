<!--
	WikiLambda Vue component for the Abstract Content object.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<wl-widget-base class="ext-wikilambda-app-abstract-content">
		<template v-if="!hideTitle" #header>
			{{ i18n( 'wikilambda-abstract-content-object' ).text() }}
		</template>
		<template v-if="!hidePublish" #header-action>
			<wl-abstract-publish v-if="edit"></wl-abstract-publish>
		</template>
		<template #main>
			<!-- (T442013) The new article is a copy of another one -->
			<wl-abstract-clone-notice v-if="edit"></wl-abstract-clone-notice>
			<wl-abstract-content-section
				v-for="section in sections"
				:key="`${section.index}-${section.qid}`"
				:edit="edit"
				:section="section"
			></wl-abstract-content-section>
			<!-- TODO (T411712): Add new sections -->
			<!-- <cdx-button
				v-if="edit"
				action="default"
				weight="primary"
				@click="console.log"
				>{{ i18n( 'wikilambda-abstract-menu-option-add-section' ).text() }}</cdx-button>-->
		</template>
	</wl-widget-base>
</template>

<script>
const { computed, defineComponent, inject } = require( 'vue' );

const useMainStore = require( '../../store/index.js' );

// Abstract components
const AbstractCloneNotice = require( './AbstractCloneNotice.vue' );
const AbstractContentSection = require( './AbstractContentSection.vue' );
const AbstractPublish = require( './AbstractPublish.vue' );
// Base components
const WidgetBase = require( '../base/WidgetBase.vue' );

module.exports = exports = defineComponent( {
	name: 'wl-abstract-content',
	components: {
		'wl-abstract-clone-notice': AbstractCloneNotice,
		'wl-abstract-content-section': AbstractContentSection,
		'wl-abstract-publish': AbstractPublish,
		'wl-widget-base': WidgetBase
	},
	props: {
		edit: {
			type: Boolean,
			required: true
		},
		hideTitle: {
			type: Boolean,
			required: false,
			default: false
		},
		hidePublish: {
			type: Boolean,
			required: false,
			default: false
		}
	},
	setup() {
		const i18n = inject( 'i18n' );
		const store = useMainStore();

		const sections = computed( () => store.getAbstractContentSections );

		return {
			i18n,
			sections
		};
	}
} );
</script>

<style lang="less">
@import '../../ext.wikilambda.app.variables.less';

.ext-wikilambda-app-abstract-content {
	.ext-wikilambda-app-abstract-content__section {
		margin-bottom: @spacing-150;
	}

	.ext-wikilambda-app-abstract-content__section-title h2 span {
		font-size: @font-size-medium;
	}
}
</style>
