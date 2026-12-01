<?php
/**
 * Formulário de contacto → Resend (https://resend.com/docs/api-reference/emails/send-email)
 *
 * A chave da API NÃO está neste ficheiro nem no Git: fica em
 * ~/domains/wilsonvicente.com/private/resend.php (fora de public_html), no formato
 *   <?php return ['api_key' => 're_…', 'to' => 'wilson.vicente@wilsonvicente.com', 'domain' => 'wilsonvicente.com'];
 * Alternativa: variável de ambiente RESEND_API_KEY.
 *
 * Protecções: só POST do próprio site, campo-armadilha (honeypot), tempo mínimo de
 * preenchimento, validação de todos os campos e limite de envios por IP.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

const ALLOWED_ORIGINS = ['https://wilsonvicente.com', 'https://www.wilsonvicente.com'];
const SERVICES = ['Site Institucional', 'Loja Virtual', 'Sistema Web', 'Portal de Notícias', 'Blog', 'Plataforma de Reservas', 'Outro'];
const LIMIT_SHORT = [5, 600];     // 5 envios por IP em 10 minutos
const LIMIT_DAY = [20, 86400];    // 20 envios por IP por dia
const MIN_FILL_SECONDS = 3;       // formulários preenchidos em menos tempo são robôs

function reply(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function private_dir(): string
{
    return dirname(__DIR__, 2) . '/private';
}

function log_line(string $line): void
{
    $dir = private_dir() . '/logs';
    if (is_dir($dir)) {
        @file_put_contents($dir . '/contacto.log', gmdate('c') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
    }
}

/** Devolve true se o IP ainda pode enviar; regista o envio. */
function rate_limit_ok(string $ip): bool
{
    $dir = private_dir() . '/ratelimit';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
        return true; // sem pasta não bloqueamos, mas também não falhamos o envio
    }
    $file = $dir . '/' . hash('sha256', 'wv-contacto|' . $ip) . '.json';
    $fh = @fopen($file, 'c+');
    if (!$fh) {
        return true;
    }
    flock($fh, LOCK_EX);
    $now = time();
    $hits = json_decode(stream_get_contents($fh) ?: '[]', true);
    $hits = array_values(array_filter(is_array($hits) ? $hits : [], fn ($t) => is_int($t) && $t > $now - LIMIT_DAY[1]));
    $recent = count(array_filter($hits, fn ($t) => $t > $now - LIMIT_SHORT[1]));
    $ok = $recent < LIMIT_SHORT[0] && count($hits) < LIMIT_DAY[0];
    if ($ok) {
        $hits[] = $now;
    }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($hits));
    flock($fh, LOCK_UN);
    fclose($fh);

    // Limpeza ocasional de ficheiros antigos
    if (random_int(1, 50) === 1) {
        foreach (glob($dir . '/*.json') ?: [] as $f) {
            if (@filemtime($f) < $now - LIMIT_DAY[1]) {
                @unlink($f);
            }
        }
    }
    return $ok;
}

function clean_line(string $value, int $max): string
{
    $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
    return mb_substr(trim(preg_replace('/\s+/u', ' ', $value) ?? ''), 0, $max);
}

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function resend_send(string $apiKey, array $payload, string $idempotencyKey): array
{
    $ch = curl_init('https://api.resend.com/emails');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
            'User-Agent: wilsonvicente.com-contacto/1.0',
            'Idempotency-Key: ' . $idempotencyKey,
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    return [$status, is_string($body) ? (json_decode($body, true) ?? ['raw' => $body]) : ['error' => $error]];
}

// --- Pedido -----------------------------------------------------------------

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    reply(405, ['ok' => false, 'error' => 'method_not_allowed']);
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$referer = $_SERVER['HTTP_REFERER'] ?? '';
$sameSite = in_array($origin, ALLOWED_ORIGINS, true)
    || ($origin === '' && preg_match('#^https://(www\.)?wilsonvicente\.com/#', $referer));
if (!$sameSite) {
    reply(403, ['ok' => false, 'error' => 'forbidden']);
}

$raw = file_get_contents('php://input', false, null, 0, 20000) ?: '';
$input = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') ? (json_decode($raw, true) ?: []) : $_POST;

// Robôs: campo-armadilha preenchido ou formulário enviado depressa demais.
// Responde "ok" para não lhes dar pistas, mas não envia nada.
$elapsed = isset($input['started']) && is_numeric($input['started']) ? (time() * 1000 - (int) $input['started']) / 1000 : null;
if (!empty($input['website']) || ($elapsed !== null && $elapsed < MIN_FILL_SECONDS)) {
    log_line('descartado (robô)');
    reply(200, ['ok' => true]);
}

$name = clean_line((string) ($input['name'] ?? ''), 100);
$email = clean_line((string) ($input['email'] ?? ''), 254);
$phone = clean_line((string) ($input['phone'] ?? ''), 40);
$service = clean_line((string) ($input['service'] ?? ''), 60);
$message = trim(str_replace("\r\n", "\n", (string) ($input['message'] ?? '')));
$message = mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $message) ?? '', 0, 5000);

$errors = [];
if (mb_strlen($name) < 2) $errors[] = 'name';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'email';
if ($phone !== '' && !preg_match('/^[0-9+()\s.-]{6,40}$/', $phone)) $errors[] = 'phone';
if (!in_array($service, SERVICES, true)) $errors[] = 'service';
if (mb_strlen($message) < 10) $errors[] = 'message';
if ($errors) {
    reply(422, ['ok' => false, 'error' => 'validation', 'fields' => $errors]);
}

$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$ip = trim(explode(',', $ip)[0]);
if (!rate_limit_ok($ip)) {
    log_line('limite atingido');
    reply(429, ['ok' => false, 'error' => 'rate_limited']);
}

$config = @include private_dir() . '/resend.php';
$apiKey = getenv('RESEND_API_KEY') ?: (is_array($config) ? ($config['api_key'] ?? '') : '');
$to = is_array($config) && !empty($config['to']) ? $config['to'] : 'wilson.vicente@wilsonvicente.com';
if ($apiKey === '') {
    log_line('ERRO: chave do Resend em falta');
    reply(500, ['ok' => false, 'error' => 'not_configured']);
}

// --- Email para o Wilson -----------------------------------------------------

$when = (new DateTimeImmutable('now', new DateTimeZone('Africa/Luanda')))->format('d/m/Y H:i');
$rows = [
    'Nome' => $name,
    'Email' => $email,
    'Telefone' => $phone !== '' ? $phone : '—',
    'Tipo de projecto' => $service,
    'Recebido em' => $when . ' (hora de Luanda)',
];
$rowsHtml = '';
foreach ($rows as $label => $value) {
    $rowsHtml .= '<tr><td style="padding:6px 12px 6px 0;color:#6b6b6b;white-space:nowrap;vertical-align:top">' . esc($label)
        . '</td><td style="padding:6px 0;color:#111">' . esc($value) . '</td></tr>';
}
$html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.55;color:#111;max-width:600px">'
    . '<h2 style="font-size:18px;margin:0 0 12px">Novo pedido de orçamento — ' . esc($service) . '</h2>'
    . '<table style="border-collapse:collapse;margin-bottom:16px">' . $rowsHtml . '</table>'
    . '<div style="padding:14px 16px;background:#f4f4f2;border-radius:8px;white-space:pre-wrap">' . nl2br(esc($message)) . '</div>'
    . '<p style="color:#6b6b6b;font-size:13px;margin-top:16px">Responda directamente a este email para falar com ' . esc($name) . '.<br>Enviado pelo formulário de https://wilsonvicente.com</p>'
    . '</div>';
$text = "Novo pedido de orçamento — {$service}\n\n";
foreach ($rows as $label => $value) {
    $text .= "{$label}: {$value}\n";
}
$text .= "\nMensagem:\n{$message}\n\n— Enviado pelo formulário de https://wilsonvicente.com\n";

$fromName = 'Site wilsonvicente.com';
[$status, $res] = resend_send($apiKey, [
    'from' => "{$fromName} <site@wilsonvicente.com>",
    'to' => [$to],
    'reply_to' => [str_replace(['"', '<', '>'], '', $name) . " <{$email}>"],
    'subject' => "Pedido de orçamento: {$service} — {$name}",
    'html' => $html,
    'text' => $text,
    'tags' => [['name' => 'origem', 'value' => 'formulario_site']],
], 'contacto-' . hash('sha256', $email . '|' . $message . '|' . intdiv(time(), 600)));

if ($status < 200 || $status >= 300 || empty($res['id'])) {
    log_line("ERRO Resend {$status}: " . mb_substr(json_encode($res, JSON_UNESCAPED_UNICODE), 0, 300));
    reply(502, ['ok' => false, 'error' => 'send_failed']);
}
log_line("enviado {$res['id']}");

// --- Confirmação para quem escreveu ----------------------------------------------
// Texto fixo (sem repetir o que foi escrito no formulário), para não poder ser usado como spam.

$confirmHtml = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#111;max-width:560px">'
    . '<p>Olá,</p>'
    . '<p>Obrigado pelo contacto. Recebi o seu pedido através do site <a href="https://wilsonvicente.com">wilsonvicente.com</a> e vou responder-lhe com uma proposta o mais breve possível.</p>'
    . '<p>Se preferir, pode falar comigo já pelo WhatsApp: <a href="https://wa.me/244951548552">+244 951 548 552</a>.</p>'
    . '<p>Cumprimentos,<br><strong>Wilson Vicente</strong><br>Web designer e programador full-stack · Luanda, Angola</p>'
    . '<p style="color:#6b6b6b;font-size:12px">Recebeu este email porque este endereço foi indicado no formulário de contacto de wilsonvicente.com. Se não foi você, pode ignorá-lo.</p>'
    . '</div>';
[$cStatus, $cRes] = resend_send($apiKey, [
    'from' => 'Wilson Vicente <wilson.vicente@wilsonvicente.com>',
    'to' => [$email],
    'reply_to' => [$to],
    'subject' => 'Recebi o seu pedido — Wilson Vicente',
    'html' => $confirmHtml,
    'text' => "Olá,\n\nObrigado pelo contacto. Recebi o seu pedido através do site wilsonvicente.com e vou responder-lhe com uma proposta o mais breve possível.\n\nWhatsApp: +244 951 548 552\n\nCumprimentos,\nWilson Vicente\nhttps://wilsonvicente.com\n",
    'tags' => [['name' => 'origem', 'value' => 'confirmacao_formulario']],
], 'confirmacao-' . hash('sha256', $email . '|' . intdiv(time(), 600)));
if ($cStatus < 200 || $cStatus >= 300) {
    log_line("aviso: confirmação não enviada ({$cStatus})");
}

reply(200, ['ok' => true]);
