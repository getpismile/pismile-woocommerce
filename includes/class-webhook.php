<?php
/**
 * Webhook pismile : POST /wp-json/pismile-paiement/v1/webhook
 *
 * La signature est vérifiée (en-tête Pismile-Signature : t=…,v1=…, HMAC-SHA256 du corps brut,
 * 5 minutes au plus). Ensuite, l'état de la page est relu chez pismile avant d'être appliqué :
 * le contenu du message ne suffit jamais à marquer une commande payée.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Pismile_Paiement_Webhook
{
    const NAMESPACE = 'pismile-paiement/v1';
    const ROUTE = '/webhook';
    const TOLERANCE = 300;

    public static function init(): void
    {
        add_action('rest_api_init', static function () {
            register_rest_route(self::NAMESPACE, self::ROUTE, [
                'methods'             => 'POST',
                'callback'            => [self::class, 'handle'],
                'permission_callback' => '__return_true', // Authentifié par la signature.
            ]);
        });
    }

    public static function url(): string
    {
        return rest_url(self::NAMESPACE . self::ROUTE);
    }

    /**
     * @param string $header valeur de Pismile-Signature
     */
    public static function signature_valid(string $body, string $header, string $secret, ?int $now = null): bool
    {
        if ($secret === '' || $header === '') {
            return false;
        }
        $parts = [];
        foreach (explode(',', $header) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) === 2) {
                $parts[$kv[0]] = $kv[1];
            }
        }
        if (!isset($parts['t'], $parts['v1']) || !ctype_digit($parts['t'])) {
            return false;
        }
        $now = $now ?? time();
        if (abs($now - (int) $parts['t']) > self::TOLERANCE) {
            return false;
        }
        $expected = hash_hmac('sha256', $parts['t'] . '.' . $body, $secret);
        return hash_equals($expected, strtolower($parts['v1']));
    }

    public static function handle(WP_REST_Request $request): WP_REST_Response
    {
        $gateway = Pismile_Paiement_Orders::gateway();
        if (!$gateway) {
            return new WP_REST_Response(['ok' => false], 503);
        }

        $body = (string) $request->get_body();
        $header = (string) $request->get_header('pismile_signature');
        if (!self::signature_valid($body, $header, $gateway->webhook_secret())) {
            Pismile_Paiement_Orders::log('warning', 'Webhook refusé : signature absente ou invalide (vérifiez le secret du webhook).');
            return new WP_REST_Response(['ok' => false, 'erreur' => 'signature'], 401);
        }

        $event = json_decode($body, true);
        $type = is_array($event) ? (string) ($event['type'] ?? '') : '';
        if ($type === 'test') {
            return new WP_REST_Response(['ok' => true], 200);
        }
        if ($type !== 'session.payee' && $type !== 'session.expiree') {
            return new WP_REST_Response(['ok' => true, 'ignore' => $type], 200);
        }

        $reference = (string) ($event['donnees']['reference'] ?? '');
        $session_id = (string) ($event['donnees']['id'] ?? '');
        $order = self::order_for($reference);
        if (!$order || (string) $order->get_meta(Pismile_Paiement_Orders::META_SESSION) !== $session_id) {
            // Pas une commande de cette boutique (ou une ancienne page) : on répond 200 pour arrêter les envois.
            Pismile_Paiement_Orders::log('info', sprintf('Webhook %s ignoré : aucune commande pour la référence %s.', $type, $reference));
            return new WP_REST_Response(['ok' => true, 'ignore' => 'commande'], 200);
        }

        Pismile_Paiement_Orders::sync($order);
        return new WP_REST_Response(['ok' => true], 200);
    }

    /** Référence wc-{id}-{montant}[-{essai}] → commande, si la référence enregistrée est bien celle-là. */
    private static function order_for(string $reference): ?WC_Order
    {
        if (!preg_match('/^wc-(\d+)-\d+(?:-\d+)?$/', $reference, $m)) {
            return null;
        }
        $order = wc_get_order((int) $m[1]);
        if (!$order instanceof WC_Order || (string) $order->get_meta(Pismile_Paiement_Orders::META_REFERENCE) !== $reference) {
            return null;
        }
        return $order;
    }
}
