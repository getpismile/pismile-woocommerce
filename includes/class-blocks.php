<?php
/**
 * Moyen de paiement pour la page de paiement en blocs de WooCommerce.
 */

if (!defined('ABSPATH')) {
    exit;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class Pismile_Paiement_Blocks extends AbstractPaymentMethodType
{
    protected $name = 'pismile';

    public function initialize()
    {
        $this->settings = (array) get_option('woocommerce_pismile_settings', []);
    }

    public function is_active()
    {
        $gateway = class_exists('Pismile_Paiement_Orders') ? Pismile_Paiement_Orders::gateway() : null;
        return $gateway !== null && $gateway->is_available();
    }

    public function get_payment_method_script_handles()
    {
        wp_register_script(
            'pismile-paiement-blocks',
            PISMILE_PAIEMENT_URL . 'assets/blocks.js',
            ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'],
            PISMILE_PAIEMENT_VERSION,
            true
        );
        return ['pismile-paiement-blocks'];
    }

    public function get_payment_method_data()
    {
        return [
            'title'       => (string) ($this->settings['title'] ?? __('Payer avec Alias PI-SPI', 'pismile-paiement')),
            'description' => (string) ($this->settings['description'] ?? ''),
            'supports'    => ['products'],
        ];
    }
}
