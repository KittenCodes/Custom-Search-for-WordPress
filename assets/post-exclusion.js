(() => {
    'use strict';
    const { createElement: el } = wp.element;
    const { useSelect, useDispatch } = wp.data;
    const { PluginPostStatusInfo } = wp.editor;
    const Control = () => {
        const excluded = useSelect(select => !!select('core/editor').getEditedPostAttribute('socs_excluded'), []);
        const { editPost } = useDispatch('core/editor');
        return el(PluginPostStatusInfo, { className: 'socs-editor-exclusion' },
            el(wp.components.CheckboxControl, {
                label: 'Exclude from site search',
                help: 'Custom Search for WordPress only, in every language. Save the post to apply.',
                checked: excluded,
                onChange: value => editPost({ socs_excluded: value }),
                __nextHasNoMarginBottom: true,
            })
        );
    };
    wp.plugins.registerPlugin('socs-post-exclusion', { render: Control });
})();
