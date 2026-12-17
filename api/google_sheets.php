<?php
/**
 * API de Sincronização Online com Google Sheets:
 * - save_config  : salva URL da planilha do Google Sheets e Webhook opcional (Apps Script)
 * - preview_pull : baixa o CSV direto da planilha online do Google Sheets e pré-visualiza mudanças
 * - pull         : sincroniza Google Sheets -> Banco de Dados (cria novos e atualiza existentes)
 * - push         : envia os posts do Banco de Dados -> Google Sheets via Webhook Apps Script
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csv_sync_helper.php';

$usuario = requireAuth(true);
if (!canCreatePosts($usuario) && !canManageSystem($usuario)) {
    jsonResponse(['ok' => false, 'error' => 'Apenas Social Media ou Administrador podem sincronizar com Google Sheets.'], 403);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$csrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrf)) {
    jsonResponse(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
}

$pdo = getDB();
$acao = trim((string) ($_POST['action'] ?? 'preview_pull'));

try {
    // 1. Salvar configuração da planilha online
    if ($acao === 'save_config') {
        $urlPlanilha = trim((string) ($_POST['gsheets_url'] ?? ''));
        $urlWebhook = trim((string) ($_POST['gsheets_webhook_url'] ?? ''));
        $empPadrao = (string) ((int) ($_POST['gsheets_default_company'] ?? 0));
        $anoPadrao = (string) ((int) ($_POST['gsheets_default_year'] ?? date('Y')));

        if ($urlPlanilha !== '' && converterUrlGoogleSheetsParaCsv($urlPlanilha) === null) {
            jsonResponse([
                'ok' => false,
                'error' => 'Link do Google Sheets inválido. Cole o link da planilha (docs.google.com/spreadsheets/d/...).',
            ], 400);
        }

        salvarConfiguracoesSync($pdo, [
            'gsheets_url' => $urlPlanilha,
            'gsheets_webhook_url' => $urlWebhook,
            'gsheets_default_company' => $empPadrao,
            'gsheets_default_year' => $anoPadrao,
        ]);

        jsonResponse(['ok' => true, 'message' => 'Configuração do Google Sheets salva!']);
    }

    // 2. Pré-visualizar ou Sincronizar (Google Sheets -> Banco de Dados)
    if ($acao === 'preview_pull' || $acao === 'pull') {
        $settings = getSystemSettings();
        $urlPlanilha = trim((string) ($_POST['gsheets_url'] ?? ($settings['gsheets_url'] ?? '')));
        $empPadrao = (int) ($_POST['gsheets_default_company'] ?? ($settings['gsheets_default_company'] ?? 0));
        $anoPadrao = (int) ($_POST['gsheets_default_year'] ?? ($settings['gsheets_default_year'] ?? date('Y')));

        if ($urlPlanilha === '') {
            jsonResponse(['ok' => false, 'error' => 'Informe a URL da planilha do Google Sheets primeiro.'], 400);
        }

        $csvUrl = converterUrlGoogleSheetsParaCsv($urlPlanilha);
        if (!$csvUrl) {
            jsonResponse([
                'ok' => false,
                'error' => 'URL inválida. Use o link de uma planilha do Google Sheets (ex: https://docs.google.com/spreadsheets/d/.../edit#gid=0).',
            ], 400);
        }

        $conteudoCsv = baixarConteudoRemoto($csvUrl);

        // Se o Google retornou página HTML de login, orienta sobre permissão de leitura
        if (stripos(ltrim($conteudoCsv), '<!DOCTYPE html') === 0 || stripos(ltrim($conteudoCsv), '<html') === 0) {
            jsonResponse([
                'ok' => false,
                'error' => 'A planilha parece estar privada. No Google Sheets, clique em "Compartilhar" e altere para "Qualquer pessoa com o link pode ver" (ou use Arquivo > Compartilhar > Publicar na Web como CSV).',
            ], 400);
        }

        $analise = analisarConteudoCsv($pdo, $conteudoCsv, [
            'default_company_id' => $empPadrao,
            'default_year' => $anoPadrao,
            'upsert_existing' => true,
        ]);

        if ($acao === 'preview_pull') {
            jsonResponse(array_merge(['ok' => true, 'csv_url' => $csvUrl], $analise));
        }

        // Grava (cria novos + atualiza existentes)
        $res = persistirLinhasNoBanco($pdo, $analise['rows'], (int) $usuario['id'], true);
        salvarConfiguracoesSync($pdo, [
            'gsheets_url' => $urlPlanilha,
            'gsheets_default_company' => (string) $empPadrao,
            'gsheets_default_year' => (string) $anoPadrao,
            'gsheets_last_sync' => date('d/m/Y H:i'),
        ]);

        jsonResponse([
            'ok' => true,
            'created' => $res['created'],
            'updated' => $res['updated'],
            'skipped' => $res['skipped'],
            'last_sync' => date('d/m/Y H:i'),
            'message' => "Sincronização concluída! {$res['created']} novo(s) e {$res['updated']} atualizado(s) no banco.",
        ]);
    }

    // 3. Enviar Banco de Dados -> Google Sheets (via Webhook Apps Script)
    if ($acao === 'push') {
        $settings = getSystemSettings();
        $webhookUrl = trim((string) ($_POST['gsheets_webhook_url'] ?? ($settings['gsheets_webhook_url'] ?? '')));
        $empFiltro = (int) ($_POST['gsheets_default_company'] ?? 0);

        if ($webhookUrl === '' || !preg_match('#^https://script\.google\.com/macros/s/#i', $webhookUrl)) {
            jsonResponse([
                'ok' => false,
                'error' => 'Para enviar dados do Planner para o Google Sheets, informe uma URL válida de Web App do Google Apps Script (https://script.google.com/macros/s/...). Veja o passo a passo abaixo.',
            ], 400);
        }

        $sql = '
            SELECT p.*, c.name AS company_name
            FROM posts p
            JOIN companies c ON c.id = p.company_id
        ';
        $params = [];
        if ($empFiltro > 0) {
            $sql .= ' WHERE p.company_id = ?';
            $params[] = $empFiltro;
        }
        $sql .= ' ORDER BY CASE WHEN p.scheduled_at IS NULL THEN 1 ELSE 0 END, p.scheduled_at ASC, p.id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $posts = $stmt->fetchAll();

        $mesesPt = monthNamesPt();
        $linhasExport = [];
        foreach ($posts as $p) {
            $dataCol = '';
            $horaCol = '';
            $mesCol = 'Sem data';
            if (!empty($p['scheduled_at'])) {
                $partes = preg_split('/[ T]/', (string) $p['scheduled_at']);
                $dataCol = $partes[0] ?? '';
                $horaCol = isset($partes[1]) ? substr($partes[1], 0, 5) : '';
                $pedacos = explode('-', $dataCol);
                if (count($pedacos) === 3) {
                    $mesCol = ($mesesPt[(int) $pedacos[1]] ?? $pedacos[1]) . '/' . $pedacos[0];
                }
            }
            $linhasExport[] = [
                'Codigo' => !empty($p['external_ref']) ? (string) $p['external_ref'] : ('ID-' . $p['id']),
                'ID' => (int) $p['id'],
                'Titulo' => (string) $p['title'],
                'Empresa' => (string) $p['company_name'],
                'Tipo' => $p['post_type'] === 'carrossel' ? 'Carrossel' : 'Estático',
                'Mes' => $mesCol,
                'Data' => $dataCol,
                'Hora' => $horaCol,
                'Campanha' => (string) ($p['campaign'] ?? ''),
                'Status' => statusMeta((string) $p['status'])['label'],
                'Copy' => (string) ($p['copy'] ?? ''),
            ];
        }

        enviarJsonWebhook($webhookUrl, ['posts' => $linhasExport]);
        salvarConfiguracoesSync($pdo, [
            'gsheets_webhook_url' => $webhookUrl,
            'gsheets_last_sync' => date('d/m/Y H:i'),
        ]);

        jsonResponse([
            'ok' => true,
            'pushed' => count($linhasExport),
            'last_sync' => date('d/m/Y H:i'),
            'message' => count($linhasExport) . ' post(s) enviado(s) para o Google Sheets com sucesso!',
        ]);
    }

    jsonResponse(['ok' => false, 'error' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
}

// =========================================================================
// FUNÇÕES AUXILIARES DE GOOGLE SHEETS
// =========================================================================

/**
 * Converte qualquer link comum do Google Sheets para o endpoint direto de exportação CSV.
 */
function converterUrlGoogleSheetsParaCsv(string $url): ?string
{
    $url = trim($url);
    // Caso o usuário já tenha colado o link "Publicar na Web" em formato CSV
    if (preg_match('#^https://docs\.google\.com/spreadsheets/.+output=csv#i', $url)) {
        return $url;
    }

    // Link padrão: https://docs.google.com/spreadsheets/d/{ID}/edit#gid={GID}
    if (preg_match('#^https://docs\.google\.com/spreadsheets/d/([a-zA-Z0-9_-]+)#i', $url, $m)) {
        $sheetId = $m[1];
        $gid = '0';
        if (preg_match('#[?&#]gid=(\d+)#', $url, $mg)) {
            $gid = $mg[1];
        }
        return "https://docs.google.com/spreadsheets/d/{$sheetId}/export?format=csv&gid={$gid}";
    }

    return null;
}

/**
 * Baixa o CSV da planilha online usando cURL (com fallback para file_get_contents).
 */
function baixarConteudoRemoto(string $url): string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERAGENT => 'PlannerPHP/2.0',
            // Em alguns WAMPs locais sem CA bundle configurado, evita falha SSL local
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $resp = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($resp === false || $httpCode >= 400) {
            throw new RuntimeException('Não foi possível acessar o Google Sheets (HTTP ' . $httpCode . ($err ? ": {$err}" : '') . '). Verifique se a planilha está liberada para leitura por link.');
        }
        return (string) $resp;
    }

    $ctx = stream_context_create([
        'http' => ['timeout' => 20, 'follow_location' => 1, 'header' => "User-Agent: PlannerPHP/2.0\r\n"],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);
    $resp = @file_get_contents($url, false, $ctx);
    if ($resp === false) {
        throw new RuntimeException('Não foi possível baixar a planilha online. Verifique sua conexão de internet e permissões de compartilhamento.');
    }
    return $resp;
}

function enviarJsonWebhook(string $url, array $payload): void
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($resp === false || $code >= 400) {
            throw new RuntimeException('Falha ao enviar para o Apps Script (HTTP ' . $code . ($err ? ": {$err}" : '') . ').');
        }
        return;
    }

    throw new RuntimeException('Extensão cURL do PHP não está ativa no WAMP para enviar requisições POST.');
}

function salvarConfiguracoesSync(PDO $pdo, array $itens): void
{
    $agora = date('Y-m-d H:i:s');
    $stmtCheck = $pdo->prepare('SELECT COUNT(*) FROM system_settings WHERE setting_key = ?');
    $stmtUpd = $pdo->prepare('UPDATE system_settings SET setting_value = ?, updated_at = ? WHERE setting_key = ?');
    $stmtIns = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)');

    foreach ($itens as $k => $v) {
        $stmtCheck->execute([$k]);
        if ((int) $stmtCheck->fetchColumn() > 0) {
            $stmtUpd->execute([$v, $agora, $k]);
        } else {
            $stmtIns->execute([$k, $v, $agora]);
        }
    }
}
