<?php
/**
 * Plugin Name:          pismile Paiement pour WooCommerce
 * Plugin URI:           https://pismile.com/docs/paiements/vue-ensemble
 * Description:          Vos clients paient leurs commandes avec leur alias PI-SPI (banque ou mobile money).
 * Version:              1.0.0
 * Requires at least:    6.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      9.9
 * Author:               Venach
 * Author URI:           https://venach.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          pismile-paiement
 */

if (!defined('ABSPATH')) {
    exit;
}

define('PISMILE_PAIEMENT_VERSION', '1.0.0');
define('PISMILE_PAIEMENT_FILE', __FILE__);
define('PISMILE_PAIEMENT_DIR', plugin_dir_path(__FILE__));
define('PISMILE_PAIEMENT_URL', plugin_dir_url(__FILE__));

// Compatibilité : commandes HPOS et page de paiement en blocs.
add_action('before_woocommerce_init', static function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('plugins_loaded', static function () {
    if (!class_exists('WC_Payment_Gateway')) {
        add_action('admin_notices', static function () {
            echo '<div class="notice notice-error"><p>'
                . esc_html__('pismile Paiement a besoin de WooCommerce. Installez et activez WooCommerce.', 'pismile-paiement')
                . '</p></div>';
        });
        return;
    }

    require_once PISMILE_PAIEMENT_DIR . 'includes/class-api.php';
    require_once PISMILE_PAIEMENT_DIR . 'includes/class-orders.php';
    require_once PISMILE_PAIEMENT_DIR . 'includes/class-gateway.php';
    require_once PISMILE_PAIEMENT_DIR . 'includes/class-webhook.php';

    add_filter('woocommerce_payment_gateways', static function (array $gateways) {
        $gateways[] = 'Pismile_Paiement_Gateway';
        return $gateways;
    });

    Pismile_Paiement_Orders::init();
    Pismile_Paiement_Webhook::init();

    add_filter('plugin_action_links_' . plugin_basename(__FILE__), static function (array $links) {
        $url = admin_url('admin.php?page=wc-settings&tab=checkout&section=pismile');
        array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Réglages', 'pismile-paiement') . '</a>');
        return $links;
    });
});

// Page de paiement en blocs (WooCommerce 8.3 et plus).
add_action('woocommerce_blocks_loaded', static function () {
    if (!class_exists(\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class)) {
        return;
    }
    require_once PISMILE_PAIEMENT_DIR . 'includes/class-blocks.php';
    add_action('woocommerce_blocks_payment_method_type_registration', static function ($registry) {
        $registry->register(new Pismile_Paiement_Blocks());
    });
});
