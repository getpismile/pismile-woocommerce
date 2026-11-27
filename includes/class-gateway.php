<?php
/**
 * Moyen de paiement « Payer avec Alias PI-SPI ».
 *
 * Au paiement, une page de paiement pismile est créée pour la commande, puis le client y est envoyé.
 * Il revient ensuite sur la page « Commande reçue ». La commande passe « payée » après vérification
 * auprès de pismile (au retour du client, ou par le webhook s'il ne revient pas).
 */

if (!defined('ABSPATH')) {
    exit;
}

class Pismile_Paiement_Gateway extends WC_Payment_Gateway
{
    const ID = 'pismile';
    const ENV_SECRET = 'PISMILE_CLIENT_SECRET';
    const ENV_WEBHOOK = 'PISMILE_WEBHOOK_SECRET';

    public function __construct()
    {
        $this->id = self::ID;
        $this->method_title = 'pismile';
        $this->method_description = __('Vos clients paient avec leur alias PI-SPI, depuis leur banque ou leur mobile money.', 'pismile-paiement');
        $this->has_fields = false;
        $this->supports = ['products'];

        $this->init_form_fields();
        $this->init_settings();

        $this->title = (string) $this->get_option('title');
        $this->description = (string) $this->get_option('description');
        $this->enabled = (string) $this->get_option('enabled');

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        add_action('woocommerce_thankyou_' . $this->id, [$this, 'thankyou']);
    }

    // ------------------------------------------------------------------ réglages

    public function init_form_fields(): void
    {
        $this->form_fields = [
            'enabled'        => [
                'title'   => __('Activer', 'pismile-paiement'),
                'type'    => 'checkbox',
                'label'   => __('Proposer le paiement avec Alias PI-SPI', 'pismile-paiement'),
                'default' => 'no',
            ],
            'title'          => [
                'title'   => __('Nom affiché', 'pismile-paiement'),
                'type'    => 'text',
                'default' => __('Payer avec Alias PI-SPI', 'pismile-paiement'),
            ],
            'description'    => [
                'title'   => __('Texte affiché', 'pismile-paiement'),
                'type'    => 'textarea',
                'default' => __('Vous validez le paiement dans l\'application de votre banque ou de votre mobile money.', 'pismile-paiement'),
            ],
            'client_id'      => [
                'title' => 'Client ID',
                'type'  => 'text',
            ],
            'client_secret'  => [
                'title' => __('Secret client', 'pismile-paiement'),
                'type'  => 'pismile_secret',
                'env'   => self::ENV_SECRET,
            ],
            'webhook_secret' => [
                'title' => __('Secret du webhook', 'pismile-paiement'),
                'type'  => 'pismile_secret',
                'env'   => self::ENV_WEBHOOK,
            ],
            'base_url'       => [
                'title'       => __('Adresse pismile', 'pismile-paiement'),
                'type'        => 'text',
                'default'     => 'https://pismile.com',
                'description' => __('Ne changez pas, sauf indication de pismile.', 'pismile-paiement'),
            ],
        ];
    }

    public function admin_options(): void
    {
        echo '<h2>pismile</h2>';
        echo '<p>' . esc_html($this->method_description) . '</p>';

        echo '<h3>' . esc_html__('Adresse du webhook', 'pismile-paiement') . '</h3>';
        echo '<p>' . esc_html__('À coller dans la console pismile › Applications › votre application › Paiements › Être prévenu (webhook) :', 'pismile-paiement') . '</p>';
        echo '<p><code style="font-size:14px;padding:6px 8px;">' . esc_html(Pismile_Paiement_Webhook::url()) . '</code></p>';

        if (get_woocommerce_currency() !== 'XOF') {
            echo '<div class="notice notice-warning inline"><p>'
                . esc_html__('Votre boutique n\'est pas en franc CFA (XOF) : ce moyen de paiement ne s\'affichera pas. Réglages › Général › Devise.', 'pismile-paiement')
                . '</p></div>';
        }

        echo '<table class="form-table">';
        $this->generate_settings_html();
        echo '</table>';

        $test = wp_nonce_url(admin_url('admin-post.php?action=pismile_paiement_tester'), 'pismile_paiement_tester');
        echo '<p><a class="button" href="' . esc_url($test) . '">' . esc_html__('Tester la connexion avec pismile', 'pismile-paiement') . '</a></p>';
    }

    /** Champ secret : jamais réaffiché. Vide à l'enregistrement = on garde l'ancien. */
    public function generate_pismile_secret_html($key, $data): string
    {
        $field = $this->get_field_key($key);
        $env = self::env((string) $data['env']);
        $saved = (string) $this->get_option($key) !== '';
        ob_start();
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc"><label for="<?php echo esc_attr($field); ?>"><?php echo esc_html($data['title']); ?></label></th>
            <td class="forminp">
                <?php if ($env !== '') : ?>
                    <p>✓ <?php echo esc_html(sprintf(__('Lu depuis la variable d\'environnement %s.', 'pismile-paiement'), $data['env'])); ?></p>
                <?php else : ?>
                    <input class="input-text regular-input" type="password" autocomplete="new-password"
                           name="<?php echo esc_attr($field); ?>" id="<?php echo esc_attr($field); ?>" value=""
                           placeholder="<?php echo $saved ? esc_attr__('Enregistré (laissez vide pour le garder)', 'pismile-paiement') : ''; ?>">
                    <p class="description"><?php echo esc_html(sprintf(__('Conseillé : définissez plutôt la variable d\'environnement %s sur votre serveur.', 'pismile-paiement'), $data['env'])); ?></p>
                <?php endif; ?>
            </td>
        </tr>
        <?php
        return (string) ob_get_clean();
    }

    public function validate_pismile_secret_field($key, $value): string
    {
        $value = is_string($value) ? trim(wp_unslash($value)) : '';
        return $value !== '' ? $value : (string) $this->get_option($key);
    }

    private static function env(string $name): string
    {
        $value = getenv($name);
        if ($value === false && isset($_SERVER[$name])) {
            $value = $_SERVER[$name];
        }
        return is_string($value) ? trim($value) : '';
    }

    public function secret(): string
    {
        $env = self::env(self::ENV_SECRET);
        return $env !== '' ? $env : (string) $this->get_option('client_secret');
    }

    public function webhook_secret(): string
    {
        $env = self::env(self::ENV_WEBHOOK);
        return $env !== '' ? $env : (string) $this->get_option('webhook_secret');
    }

    public function api(): Pismile_Paiement_Api
    {
        return new Pismile_Paiement_Api((string) $this->get_option('base_url'), (string) $this->get_option('client_id'), $this->secret());
    }

    public function is_configured(): bool
    {
        return (string) $this->get_option('client_id') !== '' && $this->secret() !== '';
    }

    public function is_available(): bool
    {
        return parent::is_available() && $this->is_configured() && get_woocommerce_currency() === 'XOF';
    }

    // ------------------------------------------------------------------ paiement

    public function process_payment($order_id): array
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return ['result' => 'failure'];
        }
        $montant = (int) round((float) $order->get_total());
        if ($montant < 1) {
            wc_add_notice(__('Montant invalide.', 'pismile-paiement'), 'error');
            return ['result' => 'failure'];
        }

        try {
            $session = Pismile_Paiement_Orders::open_session($order, $montant, $this->api());
        } catch (Pismile_Paiement_Api_Error $e) {
            Pismile_Paiement_Orders::log('error', sprintf('Commande %d : création de la page refusée (%s) %s', $order->get_id(), $e->code_pismile, $e->getMessage()));
            wc_add_notice(self::customer_message($e), 'error');
            return ['result' => 'failure'];
        }

        if (($session['statut'] ?? '') === 'PAYEE') {
            Pismile_Paiement_Orders::apply($order, $session);
            return ['result' => 'success', 'redirect' => $this->get_return_url($order)];
        }

        $order->update_status('pending', __('Page de paiement pismile créée. En attente du client.', 'pismile-paiement'));
        return ['result' => 'success', 'redirect' => (string) $session['url']];
    }

    /** Message pour le client ; le détail technique va dans le journal WooCommerce. */
    private static function customer_message(Pismile_Paiement_Api_Error $e): string
    {
        if ($e->code_pismile === 'reseau' || $e->http >= 500) {
            return __('Le paiement par alias est indisponible pour le moment. Réessayez dans quelques minutes.', 'pismile-paiement');
        }
        return __('Le paiement par alias n\'est pas disponible pour cette commande. Choisissez un autre moyen de paiement ou contactez la boutique.', 'pismile-paiement');
    }

    /** Page « Commande reçue » : si le paiement n'est pas encore confirmé, on le dit. */
    public function thankyou($order_id): void
    {
        $order = wc_get_order($order_id);
        if (!$order || $order->is_paid()) {
            return;
        }
        $statut = (string) $order->get_meta(Pismile_Paiement_Orders::META_STATUT);
        if ($statut === 'OUVERTE' || $statut === '') {
            echo '<p class="woocommerce-info">' . esc_html__('Paiement en cours de confirmation. Vous recevrez un e-mail dès qu\'il est confirmé.', 'pismile-paiement') . '</p>';
        } elseif ($statut === 'EXPIREE' || $statut === 'ANNULEE') {
            echo '<p class="woocommerce-error">' . esc_html__('Le paiement n\'a pas abouti. Vous pouvez réessayer depuis votre compte.', 'pismile-paiement') . '</p>';
        }
    }
}
