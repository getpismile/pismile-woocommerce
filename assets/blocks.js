/* pismile Paiement : moyen de paiement dans la page de paiement en blocs. */
(function () {
    var registry = window.wc && window.wc.wcBlocksRegistry;
    var settingsApi = window.wc && window.wc.wcSettings;
    var element = window.wp && window.wp.element;
    if (!registry || !settingsApi || !element) {
        return;
    }
    var decode = (window.wp.htmlEntities && window.wp.htmlEntities.decodeEntities) || function (s) { return s; };
    var settings = settingsApi.getSetting('pismile_data', {});
    var label = decode(settings.title || 'Payer avec Alias PI-SPI');

    var Content = function () {
        return element.createElement('div', null, decode(settings.description || ''));
    };

    registry.registerPaymentMethod({
        name: 'pismile',
        label: label,
        ariaLabel: label,
        content: element.createElement(Content, null),
        edit: element.createElement(Content, null),
        canMakePayment: function () { return true; },
        supports: { features: settings.supports || ['products'] }
    });
})();
