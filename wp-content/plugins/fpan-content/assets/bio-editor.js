(function (wp) {
	if (!wp.plugins || !wp.editPost || !wp.data || !wp.components || !wp.element) {
		return;
	}

	var registerPlugin = wp.plugins.registerPlugin;
	var PluginDocumentSettingPanel = wp.editPost.PluginDocumentSettingPanel;
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var TextControl = wp.components.TextControl;
	var createElement = wp.element.createElement;

	function BioPositionPanel() {
		var position = useSelect(function (select) {
			var meta = select('core/editor').getEditedPostAttribute('meta') || {};
			return meta.position || '';
		}, []);

		var editPost = useDispatch('core/editor').editPost;

		return createElement(
			PluginDocumentSettingPanel,
			{
				name: 'fpan-bio-details',
				title: 'Staff Bio Details',
				className: 'fpan-bio-details-panel',
			},
			createElement(TextControl, {
				label: 'Position',
				help: 'Job title shown in the page hero under the person\u2019s name.',
				value: position,
				onChange: function (value) {
					editPost({ meta: { position: value } });
				},
			})
		);
	}

	registerPlugin('fpan-bio-position', {
		render: BioPositionPanel,
		icon: 'admin-users',
	});
})(window.wp);
