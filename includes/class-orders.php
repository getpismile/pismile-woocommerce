<?php
/**
 * Lien entre une commande WooCommerce et sa page de paiement pismile.
 *
 * Référence envoyée à pismile : wc-{n° de commande}-{montant}[-{essai}].
 * La même référence renvoie toujours la même page : jamais de double paiement.
 * Un nouvel essai (page expirée ou annulée) ou un nouveau montant donne une nouvelle référence.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Pismile_Paiement_Orders
{
    const META_SESSION = '_pismile_session_id';
    const META_REFERENCE = '_pismile_reference';
    const META_STATUT = '_pismile_statut';
    const META_ESSAI = '_pismile_essai';
    const MAX_ESSAIS = 20;

    public static function init(): void
    {
        add_action('template_redirect', [self::class, 'on_return']);
        add_action('admin_post_pismile_paiement_tester', [self::class, 'test_connection']);
        add_action('admin_notices', [self::class, 'test_notice']);
    }

    public static function gateway(): ?Pismile_Paiement_Gateway
    {
        $gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : [];
        $gateway = $gateways[Pismile_Paiement_Gateway::ID] ?? null;
        return $gateway instanceof Pismile_Paiement_Gateway ? $gateway : null;
    }

    public static function reference(WC_Order $order, int $montant, int $essai): string
    {
        $reference = 'wc-' . $order->get_id() . '-' . $montant;
        return $essai > 1 ? $reference . '-' . $essai : $reference;
    }

    /** Ouvre (ou retrouve) la page de paiement de la commande. */
    public static function open_session(WC_Order $order, int $montant, Pismile_Paiement_Api $api): array
    {
        $essai = max(1, (int) $order->get_meta(self::META_ESSAI));
        $motif = apply_filters('pismile_paiement_motif', sprintf(__('Commande %s', 'pismile-paiement'), $order->get_order_number()), $order);

        for ($i = 0; $i < self::MAX_ESSAIS; $i++, $essai++) {
            $reference = self::reference($order, $montant, $essai);
            $session = $api->create_session(apply_filters('pismile_paiement_session_body', [
                'montant'    => $montant,
                'reference'  => $reference,
                'motif'      => mb_substr(wp_strip_all_tags((string) $motif), 0, 100),
                'retour'     => $order->get_checkout_order_received_url(),
                'annulation' => $order->get_cancel_order_url_raw(),
            ], $order));

            $statut = (string) ($session['statut'] ?? '');
            if ($statut === 'OUVERTE' || $statut === 'PAYEE') {
                $order->update_meta_data(self::META_SESSION, (string) $session['id']);
                $order->update_meta_data(self::META_REFERENCE, $reference);
                $order->update_meta_data(self::META_STATUT, $statut);
                $order->update_meta_data(self::META_ESSAI, $essai);
                $order->save();
                return $session;
            }
            // Page déjà expirée ou annulée pour cette référence : on passe à l'essai suivant.
        }
        throw new Pismile_Paiement_Api_Error('trop_essais', 'Trop d\'essais pour cette commande.', 0);
    }

    /**
     * Applique l'état d'une page de paiement à la commande. Sans effet si rien n'a changé :
     * on peut l'appeler plusieurs fois (retour du client, webhook, nouvelle tentative du webhook).
     */
    public static function apply(WC_Order $order, array $session): void
    {
        $reference = (string) $order->get_meta(self::META_REFERENCE);
        if ($reference === '' || ($session['reference'] ?? '') !== $reference) {
            self::log('warning', sprintf('Commande %d : la page %s ne correspond pas à la commande.', $order->get_id(), (string) ($session['id'] ?? '?')));
            return;
        }

        $statut = (string) ($session['statut'] ?? '');
        $montant = (int) ($session['montant'] ?? 0);
        $paye = (int) ($session['montantPaye'] ?? 0);
        $previous = (string) $order->get_meta(self::META_STATUT);

        $order->update_meta_data(self::META_STATUT, $statut);
        $order->save();

        if ($order->is_paid()) {
            return;
        }

        switch ($statut) {
            case 'PAYEE':
                if ($montant !== (int) round((float) $order->get_total())) {
                    $order->update_status('on-hold', sprintf(__('pismile : montant payé (%1$s F) différent du total de la commande. À vérifier.', 'pismile-paiement'), number_format_i18n($montant)));
                    return;
                }
                $order->add_order_note(sprintf(__('Payé avec pismile (page %s).', 'pismile-paiement'), (string) $session['id']));
                $order->payment_complete((string) $session['id']);
                break;

            case 'EXPIREE':
                if ($previous === 'EXPIREE') {
                    return;
                }
                if ($paye > 0) {
                    $order->update_status('on-hold', sprintf(
                        __('pismile : paiement partiel, %1$s F reçus sur %2$s F. Complétez ou remboursez la différence avec le client.', 'pismile-paiement'),
                        number_format_i18n($paye),
                        number_format_i18n($montant)
                    ));
                } elseif ($order->has_status('pending')) {
                    $order->update_status('failed', __('pismile : page de paiement expirée sans paiement.', 'pismile-paiement'));
                }
                break;

            case 'ANNULEE':
                if ($previous !== 'ANNULEE') {
                    $order->add_order_note(__('pismile : paiement annulé par le client.', 'pismile-paiement'));
                }
                break;
        }
    }

    /** Relit la page de paiement chez pismile, puis l'applique. */
    public static function sync(WC_Order $order): void
    {
        $gateway = self::gateway();
        $id = (string) $order->get_meta(self::META_SESSION);
        if (!$gateway || $id === '' || $order->is_paid()) {
            return;
        }
        try {
            self::apply($order, $gateway->api()->get_session($id));
        } catch (Pismile_Paiement_Api_Error $e) {
            self::log('error', sprintf('Commande %d : lecture de la page %s impossible (%s).', $order->get_id(), $id, $e->code_pismile));
        }
    }

    /** Retour du client sur « Commande reçue » : on vérifie le paiement avant d'afficher la page. */
    public static function on_return(): void
    {
        if (empty($_GET['pismile_session']) || !function_exists('is_order_received_page') || !is_order_received_page()) {
            return;
        }
        $order_id = absint(get_query_var('order-received'));
        $key = isset($_GET['key']) ? wc_clean(wp_unslash($_GET['key'])) : '';
        $order = $order_id ? wc_get_order($order_id) : null;
        if (!$order || !$order->key_is_valid($key) || $order->get_payment_method() !== Pismile_Paiement_Gateway::ID) {
            return;
        }
        // Le paramètre de l'adresse n'est pas une preuve : on relit l'état chez pismile.
        self::sync($order);
    }

    // ------------------------------------------------------------------ « Tester la connexion »

    public static function test_connection(): void
    {
        if (!current_user_can('manage_woocommerce') || !isset($_GET['_wpnonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'pismile_paiement_tester')) {
            wp_die(esc_html__('Action non autorisée.', 'pismile-paiement'), '', ['response' => 403]);
        }
        $gateway = self::gateway();
        if (!$gateway || !$gateway->is_configured()) {
            $result = ['error', __('Collez d\'abord le Client ID et le secret, puis enregistrez.', 'pismile-paiement')];
        } else {
            try {
                $gateway->api()->find_session_by_reference('pismile-test-connexion');
                $result = ['success', __('Connexion avec pismile réussie.', 'pismile-paiement')];
            } catch (Pismile_Paiement_Api_Error $e) {
                if ($e->http === 404) {
                    // Identifiants acceptés : la référence de test n'existe simplement pas.
                    $result = ['success', __('Connexion avec pismile réussie.', 'pismile-paiement')];
                } elseif ($e->code_pismile === 'authentification') {
                    $result = ['error', __('Client ID ou secret incorrect.', 'pismile-paiement')];
                } elseif ($e->code_pismile === 'reseau') {
                    $result = ['error', __('pismile est injoignable depuis votre serveur.', 'pismile-paiement')];
                } else {
                    $result = ['error', sprintf(__('pismile répond : %s', 'pismile-paiement'), $e->getMessage() !== '' ? $e->getMessage() : $e->code_pismile)];
                }
            }
        }
        set_transient('pismile_paiement_test_' . get_current_user_id(), $result, MINUTE_IN_SECONDS);
        wp_safe_redirect(admin_url('admin.php?page=wc-settings&tab=checkout&section=pismile'));
        exit;
    }

    public static function test_notice(): void
    {
        $key = 'pismile_paiement_test_' . get_current_user_id();
        $result = get_transient($key);
        if (!is_array($result)) {
            return;
        }
        delete_transient($key);
        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($result[0]), esc_html($result[1]));
    }

    public static function log(string $level, string $message): void
    {
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->log($level, $message, ['source' => 'pismile-paiement']);
        }
    }
}
