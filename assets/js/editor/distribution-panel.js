(function(wp) {
    const { registerPlugin } = wp.plugins;
    const { PluginSidebar, PluginSidebarMoreMenuItem } = wp.editPost;
    const { PanelBody, CheckboxControl, Spinner } = wp.components;
    const { useSelect, useDispatch } = wp.data;
    const { useState, useEffect } = wp.element;
    const { __ } = wp.i18n;
    const apiFetch = wp.apiFetch;

    const DistributionIcon = () => (
        wp.element.createElement('svg', {
            width: 24,
            height: 24,
            viewBox: '0 0 24 24',
            fill: 'none',
            xmlns: 'http://www.w3.org/2000/svg'
        },
            wp.element.createElement('path', {
                d: 'M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5',
                stroke: 'currentColor',
                strokeWidth: 2,
                strokeLinecap: 'round',
                strokeLinejoin: 'round'
            })
        )
    );

    const DestinationOptions = ({ destinationId, options, selectedOptions, onChange }) => {
        if (!options || options.length === 0) {
            return null;
        }

        return wp.element.createElement('div', {
            className: 'parish-dist-options',
            style: { marginLeft: '24px', marginTop: '8px' }
        },
            options.map(option => wp.element.createElement(CheckboxControl, {
                key: option.id,
                label: option.label,
                checked: selectedOptions.includes(option.id),
                onChange: (checked) => {
                    if (checked) {
                        onChange([...selectedOptions, option.id]);
                    } else {
                        onChange(selectedOptions.filter(id => id !== option.id));
                    }
                }
            }))
        );
    };

    const DistributionPanel = () => {
        const [destinationOptions, setDestinationOptions] = useState({});
        const [loadingOptions, setLoadingOptions] = useState({});

        const destinations = parishDistData.destinations || {};

        const meta = useSelect(select => {
            return select('core/editor').getEditedPostAttribute('meta') || {};
        }, []);

        const { editPost } = useDispatch('core/editor');

        const updateMeta = (key, value) => {
            editPost({ meta: { [key]: value } });
        };

        // Load options for destinations that have them
        useEffect(() => {
            Object.keys(destinations).forEach(id => {
                if (destinations[id].hasOptions && !destinationOptions[id] && !loadingOptions[id]) {
                    setLoadingOptions(prev => ({ ...prev, [id]: true }));

                    apiFetch({
                        path: `/parish-dist/v1/destinations/${id}/options`,
                    }).then(options => {
                        setDestinationOptions(prev => ({ ...prev, [id]: options }));
                        setLoadingOptions(prev => ({ ...prev, [id]: false }));
                    }).catch(() => {
                        setLoadingOptions(prev => ({ ...prev, [id]: false }));
                    });
                }
            });
        }, [destinations]);

        const getMetaValue = (key, defaultValue = false) => {
            if (meta[key] !== undefined) {
                return meta[key];
            }
            return defaultValue;
        };

        const getOptionsValue = (id) => {
            const key = `_parish_dist_${id}_opts`;
            const value = meta[key];
            return Array.isArray(value) ? value : [];
        };

        return wp.element.createElement(
            wp.element.Fragment,
            null,
            wp.element.createElement(
                PluginSidebarMoreMenuItem,
                { target: 'parish-distribution-sidebar' },
                __('Distribution', 'parish-distribution')
            ),
            wp.element.createElement(
                PluginSidebar,
                {
                    name: 'parish-distribution-sidebar',
                    title: __('Distribution', 'parish-distribution'),
                    icon: DistributionIcon
                },
                wp.element.createElement(
                    PanelBody,
                    { title: __('Publish To', 'parish-distribution'), initialOpen: true },
                    Object.keys(destinations).map(id => {
                        const dest = destinations[id];
                        const metaKey = `_parish_dist_${id}`;
                        const isEnabled = getMetaValue(metaKey, id === 'website');

                        return wp.element.createElement(
                            'div',
                            { key: id, className: 'parish-dist-destination' },
                            wp.element.createElement(CheckboxControl, {
                                label: dest.label,
                                checked: isEnabled,
                                onChange: (value) => updateMeta(metaKey, value)
                            }),
                            dest.hasOptions && isEnabled && (
                                loadingOptions[id] ?
                                    wp.element.createElement(Spinner, null) :
                                    wp.element.createElement(DestinationOptions, {
                                        destinationId: id,
                                        options: destinationOptions[id] || [],
                                        selectedOptions: getOptionsValue(id),
                                        onChange: (value) => updateMeta(`_parish_dist_${id}_opts`, value)
                                    })
                            )
                        );
                    })
                )
            )
        );
    };

    registerPlugin('parish-distribution', {
        render: DistributionPanel,
        icon: DistributionIcon
    });

})(window.wp);
