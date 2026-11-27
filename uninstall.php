<?php
/**
 * Suppression du plugin : on efface les réglages. Les informations pismile
 * enregistrées sur les commandes sont gardées (historique comptable).
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
delete_option('woocommerce_pismile_settings');
