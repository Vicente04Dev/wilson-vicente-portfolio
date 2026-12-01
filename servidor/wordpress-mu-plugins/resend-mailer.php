<?php
/**
 * Plugin Name: Emails pelo Resend (wilsonvicente.com)
 * Description: Faz com que todos os emails deste WordPress saiam pelo Resend (smtp.resend.com), com remetente @wilsonvicente.com. A chave fica em ~/domains/wilsonvicente.com/private/resend.php, fora do site.
 * Version: 1.0.0
 * Author: Wilson Vicente
 *
 * Instalado em wp-content/mu-plugins/ de cada subdomínio (não pode ser desactivado no painel).
 * Para voltar ao envio da Hostinger basta apagar este ficheiro.
 */

defined('ABSPATH') || exit;

function wv_resend_config(): ?array
{
    static $config = false;
    if ($config !== false) {
        return $config;
    }
    $config = null;
    // .../public_html/<subdominio>/wp-content/mu-plugins -> .../domains/wilsonvicente.com/private
    $file = dirname(__DIR__, 4) . '/private/resend.php';
    if (is_readable($file)) {
        $loaded = include $file;
        if (is_array($loaded) && !empty($loaded['api_key'])) {
            $config = $loaded;
        }
    }
    return $config;
}

/** Endereço do remetente: <subdominio>@wilsonvicente.com (o domínio verificado no Resend). */
function wv_resend_from_address(): string
{
    $domain = wv_resend_config()['domain'] ?? 'wilsonvicente.com';
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    $local = preg_replace('/\.' . preg_quote($domain, '/') . '$/i', '', $host);
    $local = preg_replace('/[^a-z0-9.-]/i', '', $local);
    if ($local === '' || strcasecmp($local, $domain) === 0) {
        $local = 'wordpress';
    }
    return strtolower($local) . '@' . $domain;
}

add_action('phpmailer_init', static function ($mailer) {
    $config = wv_resend_config();
    if (!$config) {
        return; // sem configuração, o WordPress continua a enviar como antes
    }

    $mailer->isSMTP();
    $mailer->Host = 'smtp.resend.com';
    $mailer->Port = 465;
    $mailer->SMTPSecure = 'ssl';
    $mailer->SMTPAuth = true;
    $mailer->Username = 'resend';
    $mailer->Password = $config['api_key'];
    $mailer->Timeout = 20;

    // O Resend só aceita remetentes do domínio verificado.
    $domain = $config['domain'] ?? 'wilsonvicente.com';
    if (!preg_match('/@' . preg_quote($domain, '/') . '$/i', (string) $mailer->From)) {
        $name = $mailer->FromName;
        if ($name === '' || $name === 'WordPress') {
            $name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        }
        $mailer->setFrom(wv_resend_from_address(), $name, false);
    }
    $mailer->Sender = '';
}, PHP_INT_MAX);

add_action('wp_mail_failed', static function ($error) {
    if (function_exists('error_log') && $error instanceof WP_Error) {
        error_log('[Resend] Falha no envio: ' . $error->get_error_message());
    }
});
