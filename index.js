panel.plugin("garzelice/social", {
	fields: {
		"social-overwrite": {
			extends: "k-toggle-field",
			props: {
				copy: {
					type: [Object, Array],
					default: () => ({})
				},
				formData: {
					type: Object,
					default: () => ({})
				}
			},
			watch: {
				value(active, previous) {
					if (active !== true || previous === true) {
						return;
					}

					const content = this.$panel.content.versions().changes;

					for (const from in this.copy) {
						const to = this.copy[from];

						this.$set(content, to, this.formData[from]);
					}
				}
			}
		}
	}
});
