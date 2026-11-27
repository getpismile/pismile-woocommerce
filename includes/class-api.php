<?php
/**
 * Appels à l'API pismile : pages de paiement (/api/v1/sessions-paiement).
 * Authentification HTTP Basic avec le Client ID et le secret de l'application.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Pismile_Paiement_Api_Error extends RuntimeException
{
    /** @var string code stable renvoyé par pismile (ex. retour_domaine_non_verifie) */
    public $code_pismile;
    /** @var int */
    public $http;

    public function __construct(string $code, string $message, int $http)
    {
        parent::__construct($message);
        $this->code_pismile = $code;
        $this->http = $http;
    }
}

final class Pismile_Paiement_Api
{
    /** @var string */
    private $base;
    /** @var string */
    private $client_id;
    /** @var string */
    private $secret;

    public function __construct(string $base, string $client_id, string $secret)
    {
        $this->base = rtrim($base !== '' ? $base : 'https://pismile.com', '/');
        $this->client_id = $client_id;
        $this->secret = $secret;
    }

    /** Crée une page de paiement, ou renvoie celle qui existe déjà pour cette référence. */
    public function create_session(array $body): array
    {
        return $this->request('POST', '/api/v1/sessions-paiement', $body);
    }

    public function get_session(string $id): array
    {
        return $this->request('GET', '/api/v1/sessions-paiement/' . rawurlencode($id));
    }

    public function find_session_by_reference(string $reference): array
    {
        return $this->request('GET', '/api/v1/sessions-paiement?reference=' . rawurlencode($reference));
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        $args = [
            'method'  => $method,
            'timeout' => 20,
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($this->client_id . ':' . $this->secret),
                'Accept'        => 'application/json',
                'User-Agent'    => 'pismile-paiement-woocommerce/' . PISMILE_PAIEMENT_VERSION,
            ],
        ];
        if ($body !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($this->base . $path, $args);
        if (is_wp_error($response)) {
            throw new Pismile_Paiement_Api_Error('reseau', $response->get_error_message(), 0);
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($status >= 200 && $status < 300 && is_array($data)) {
            return $data;
        }
        $code = is_array($data) && isset($data['erreur']) ? (string) $data['erreur'] : 'http_' . $status;
        $message = is_array($data) && isset($data['message']) ? (string) $data['message'] : '';
        if ($status === 401) {
            $code = 'authentification';
        }
        throw new Pismile_Paiement_Api_Error($code, $message, $status);
    }
}
