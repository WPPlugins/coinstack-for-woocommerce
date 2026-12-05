(function () {
    const settings = window.wc.wcSettings.getSetting('coinstack_data', {});
    const title = window.wp.htmlEntities.decodeEntities(settings.title || '');
    const Content = () => window.wp.htmlEntities.decodeEntities(settings.description || '');

    window.wc.wcBlocksRegistry.registerPaymentMethod({
        name: 'coinstack',
        label: title,
        ariaLabel: title,
        content: window.wp.element.createElement(Content),
        edit: window.wp.element.createElement(Content),
        canMakePayment: () => true,
        supports: { features: settings.supports },
    });
})();