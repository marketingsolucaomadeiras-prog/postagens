<?php
/**
 * Biblioteca compartilhada de Sincronização Bidirecional em Tempo Real com Google Sheets.
 *
 * Responsabilidades:
 * - Converter e normalizar links do Google Sheets (padrão, /u/0/, Workspace, Publicar na Web) e Apps Script
 * - Baixar CSV online com fallback automático (/export?format=csv -> /gviz/tq?tqx=out:csv)
 * - Enviar Banco de Dados -> Google Sheets via Webhook Apps Script
 * - Marcar alterações locais pendentes (gsheets_pending_push) para evitar perda de edição e loops
 */

function salvarConfiguracoesSync(PDO $pdo, array $itens): void
{
    $agora = date('Y-m-d H:i:s');
    $stmtCheck = $pdo->prepare('SELECT COUNT(*) FROM system_settings WHERE setting_key = ?');
    $stmtUpd = $pdo->prepare('UPDATE system_settings SET setting_value = ?, updated_at = ? WHERE setting_key = ?');
    $stmtIns = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)');

    foreach ($itens as $k => $v) {
        $stmtCheck->execute([$k]);
        if ((int) $stmtCheck->fetchColumn() > 0) {
            $stmtUpd->execute([(string) $v, $agora, $k]);
        } else {
            $stmtIns->execute([$k, (string) $v, $agora]);
        }
    }
}

/**
 * Sinaliza que o banco local foi alterado (create/edit/delete/approve/schedule/import),
 * para que o próximo ciclo (ou auto_push imediato) envie Banco -> Sheets antes de puxar.
 */
function marcarSyncSheetsPendente(PDO $pdo): void
{
    try {
        $settings = getSystemSettings();
        $temWebhook = trim((string) ($settings['gsheets_webhook_url'] ?? '')) !== '';
        $autoAtivo = ($settings['gsheets_auto_sync'] ?? '0') === '1';
        if (!$temWebhook && !$autoAtivo) {
            return;
        }
        salvarConfiguracoesSync($pdo, [
            'gsheets_pending_push' => $temWebhook ? '1' : '0',
            'gsheets_last_local_change' => (string) time(),
        ]);
    } catch (Throwable $e) {
        // Nunca interrompe a operação principal do post se a flag de sync falhar
    }
}

function normalizarUrlEntrada(string $url): string
{
    $url = trim($url);
    if ($url !== '' && !preg_match('#^https?://#i', $url)) {
        $url = 'https://' . ltrim($url, '/');
    }
    if (stripos($url, 'http://') === 0) {
        $url = 'https://' . substr($url, 7);
    }
    return $url;
}

function normalizarUrlAppsScript(string $url): ?string
{
    $url = normalizarUrlEntrada($url);
    if ($url === '') {
        return null;
    }
    if (preg_match('#^https://script\.google\.com/macros/(?:u/\d+/)?s/([a-zA-Z0-9_-]+)/(exec|dev)(?:\?.*)?$#i', $url, $m)) {
        return 'https://script.google.com/macros/s/' . $m[1] . '/' . strtolower($m[2]);
    }
    if (preg_match('#^https://script\.google\.com/a/macros/[^/]+/s/([a-zA-Z0-9_-]+)/(exec|dev)(?:\?.*)?$#i', $url)) {
        return $url;
    }
    return null;
}

function extrairIdEGidPlanilha(string $url): ?array
{
    $url = normalizarUrlEntrada($url);
    if (preg_match('#/spreadsheets/(?:u/\d+/)?d/e/#i', $url)) {
        return null;
    }
    if (preg_match('#^https://docs\.google\.com/(?:a/[^/]+/)?spreadsheets/(?:u/\d+/)?d/([a-zA-Z0-9_-]{10,})#i', $url, $m)) {
        $gid = null;
        if (preg_match('/[?&#]gid=(\d+)/', $url, $mg)) {
            $gid = $mg[1];
        }
        return ['id' => $m[1], 'gid' => $gid];
    }
    return null;
}

function converterUrlGoogleSheetsParaCsv(string $url): ?string
{
    $url = normalizarUrlEntrada($url);
    if ($url === '') {
        return null;
    }

    // 1. Link "Publicar na Web" (/d/e/2PACX-...)
    if (preg_match('#^https://docs\.google\.com/(?:a/[^/]+/)?spreadsheets/(?:u/\d+/)?d/e/([a-zA-Z0-9_-]+)#i', $url, $m)) {
        $pubId = $m[1];
        $query = ['output' => 'csv'];
        if (preg_match('/[?&#]gid=(\d+)/', $url, $mg)) {
            $query['gid'] = $mg[1];
            $query['single'] = 'true';
        }
        return 'https://docs.google.com/spreadsheets/d/e/' . $pubId . '/pub?' . http_build_query($query);
    }

    // 2. Link já em formato CSV
    if (preg_match('#^https://docs\.google\.com/(?:a/[^/]+/)?spreadsheets/.+(?:output=csv|tqx=out:csv|format=csv)#i', $url)) {
        return $url;
    }

    // 3. Link padrão (/d/{ID}/...)
    $info = extrairIdEGidPlanilha($url);
    if ($info) {
        $base = "https://docs.google.com/spreadsheets/d/{$info['id']}/export?format=csv";
        if ($info['gid'] !== null) {
            $base .= '&gid=' . $info['gid'];
        }
        return $base;
    }

    return null;
}

function conteudoPareceHtml(string $conteudo): bool
{
    $inicio = ltrim($conteudo);
    return stripos($inicio, '<!DOCTYPE html') === 0
        || stripos($inicio, '<html') === 0
        || stripos($inicio, '<head') === 0;
}

/**
 * Adiciona parâmetro anti-cache na URL CSV do Google Sheets para obter sempre os dados mais recentes.
 */
function anexarAntiCacheUrl(string $url): string
{
    $sep = strpos($url, '?') !== false ? '&' : '?';
    return $url . $sep . '_ts=' . time();
}

function baixarPlanilhaGoogleSheets(string $urlOriginal, string $csvUrl): string
{
    $ultimoErro = null;
    try {
        $conteudo = baixarConteudoRemoto(anexarAntiCacheUrl($csvUrl));
        if (!conteudoPareceHtml($conteudo)) {
            return $conteudo;
        }
    } catch (Throwable $e) {
        $ultimoErro = $e;
    }

    $info = extrairIdEGidPlanilha($urlOriginal);
    if ($info) {
        $gvizUrl = "https://docs.google.com/spreadsheets/d/{$info['id']}/gviz/tq?tqx=out:csv";
        if ($info['gid'] !== null) {
            $gvizUrl .= '&gid=' . $info['gid'];
        }
        try {
            $conteudoAlt = baixarConteudoRemoto(anexarAntiCacheUrl($gvizUrl));
            if (!conteudoPareceHtml($conteudoAlt)) {
                return $conteudoAlt;
            }
            return $conteudoAlt;
        } catch (Throwable $e2) {
            if ($info['gid'] !== null) {
                try {
                    $semGid = baixarConteudoRemoto(anexarAntiCacheUrl("https://docs.google.com/spreadsheets/d/{$info['id']}/export?format=csv"));
                    if (!conteudoPareceHtml($semGid)) {
                        return $semGid;
                    }
                } catch (Throwable $e3) {
                }
            }
            if ($ultimoErro === null) {
                $ultimoErro = $e2;
            }
        }
    }

    if ($ultimoErro !== null) {
        throw $ultimoErro;
    }

    return $conteudo ?? '';
}

function baixarConteudoRemoto(string $url): string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 8,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) PlannerPHP/2.0',
            CURLOPT_HTTPHEADER => ['Accept: text/csv,text/plain,*/*', 'Cache-Control: no-cache'],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $resp = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            throw new RuntimeException('Não foi possível conectar ao Google Sheets' . ($err ? " ({$err})" : '') . '. Verifique a conexão de internet do servidor WAMP.');
        }
        if ($httpCode === 401 || $httpCode === 403) {
            throw new RuntimeException('Acesso negado pelo Google Sheets (HTTP ' . $httpCode . '). Clique em "Compartilhar" na planilha e altere o acesso geral para "Qualquer pessoa com o link (Leitor)".');
        }
        if ($httpCode === 404) {
            throw new RuntimeException('Planilha não encontrada (HTTP 404). Verifique se o link foi copiado por completo ou se a planilha foi removida.');
        }
        if ($httpCode >= 400) {
            throw new RuntimeException('O Google Sheets recusou a leitura (HTTP ' . $httpCode . '). Confira se o link é de uma planilha Google Sheets (e não um arquivo .xlsx no Drive) e se está compartilhada como "Qualquer pessoa com o link pode ver".');
        }
        return (string) $resp;
    }

    $ctx = stream_context_create([
        'http' => ['timeout' => 20, 'follow_location' => 1, 'header' => "User-Agent: PlannerPHP/2.0\r\nAccept: text/csv,text/plain,*/*\r\nCache-Control: no-cache\r\n"],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);
    $resp = @file_get_contents($url, false, $ctx);
    if ($resp === false) {
        throw new RuntimeException('Não foi possível baixar a planilha online. Verifique sua conexão de internet e as permissões de compartilhamento.');
    }
    return $resp;
}

/**
 * Garante que todos os posts tenham um código estável (PLN-{id}) quando external_ref estiver vazio
 * e retorna as linhas prontas para envio ao Google Sheets.
 */
function montarLinhasExportacaoSheets(PDO $pdo, int $empFiltro = 0): array
{
    // Garante external_ref durável para todos os posts para manter vínculo na sincronização bidirecional
    if (DB_DRIVER === 'mysql') {
        $pdo->exec("UPDATE posts SET external_ref = CONCAT('PLN-', id) WHERE external_ref IS NULL OR TRIM(external_ref) = ''");
    } else {
        $pdo->exec("UPDATE posts SET external_ref = 'PLN-' || id WHERE external_ref IS NULL OR TRIM(external_ref) = ''");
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
    $linhas = [];
    foreach ($posts as $p) {
        $dataCol = '';
        $horaCol = '';
        $mesCol = 'Sem data';
        if (!empty($p['scheduled_at'])) {
            $partes = preg_split('/[ T]/', (string) $p['scheduled_at']);
            $dataIso = $partes[0] ?? '';
            $horaCol = isset($partes[1]) ? substr($partes[1], 0, 5) : '';
            $pedacos = explode('-', $dataIso);
            if (count($pedacos) === 3) {
                $dataCol = $pedacos[2] . '/' . $pedacos[1] . '/' . $pedacos[0];
                $mesCol = ($mesesPt[(int) $pedacos[1]] ?? $pedacos[1]) . '/' . $pedacos[0];
            } else {
                $dataCol = $dataIso;
            }
        }
        $linhas[] = [
            'Codigo' => !empty($p['external_ref']) ? (string) $p['external_ref'] : ('PLN-' . $p['id']),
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

    return $linhas;
}

function enviarJsonWebhook(string $url, array $payload): void
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            // Apps Script responde 302 para /macros/echo que exige GET no redirecionamento
            CURLOPT_POSTREDIR => 0,
            CURLOPT_MAXREDIRS => 8,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($resp === false || $code >= 400) {
            throw new RuntimeException('Falha ao enviar para o Apps Script (HTTP ' . $code . ($err ? ": {$err}" : '') . '). Verifique se a implantação está publicada para "Qualquer pessoa".');
        }
        if (conteudoPareceHtml((string) $resp)) {
            throw new RuntimeException('O Apps Script retornou uma tela HTML em vez de JSON. Na implantação do Apps Script, confirme que "Executar como" está na sua conta e "Quem pode acessar" está como "Qualquer pessoa".');
        }
        $dec = json_decode((string) $resp, true);
        if (is_array($dec) && isset($dec['ok']) && $dec['ok'] === false) {
            throw new RuntimeException('Erro retornado pelo Apps Script: ' . (string) ($dec['error'] ?? 'Falha desconhecida'));
        }
        return;
    }

    throw new RuntimeException('Extensão cURL do PHP não está ativa no WAMP para enviar requisições POST.');
}

/**
 * Executa o envio completo (Banco -> Google Sheets) e atualiza o hash da planilha e o mapa
 * de hashes por linha logo em seguida para evitar ping-pong no próximo ciclo de polling.
 */
function executarPushBancoParaSheets(PDO $pdo, string $webhookUrl, int $empFiltro = 0, string $gsUrl = ''): array
{
    $linhasExport = montarLinhasExportacaoSheets($pdo, $empFiltro);
    $gidAlvo = null;
    if ($gsUrl !== '') {
        $infoUrl = extrairIdEGidPlanilha($gsUrl);
        if ($infoUrl && $infoUrl['gid'] !== null) {
            $gidAlvo = $infoUrl['gid'];
        }
    }

    enviarJsonWebhook($webhookUrl, [
        'gid' => $gidAlvo,
        'posts' => $linhasExport,
    ]);

    $agoraFmt = date('d/m/Y H:i:s');
    $agoraIso = date('Y-m-d H:i:s');
    $updates = [
        'gsheets_webhook_url' => $webhookUrl,
        'gsheets_pending_push' => '0',
        'gsheets_last_sync' => $agoraFmt,
        'gsheets_last_sync_iso' => $agoraIso,
    ];

    // Atualiza o hash do CSV e o mapa por linha logo após o push para o polling manter a linha de base exata
    if ($gsUrl !== '') {
        $csvUrl = converterUrlGoogleSheetsParaCsv($gsUrl);
        if ($csvUrl) {
            try {
                $csvNovo = baixarPlanilhaGoogleSheets($gsUrl, $csvUrl);
                if ($csvNovo !== '' && !conteudoPareceHtml($csvNovo)) {
                    $updates['gsheets_last_csv_hash'] = hash('sha256', trim($csvNovo));
                    if (function_exists('analisarConteudoCsv') && function_exists('csvMontarMapaHashes')) {
                        $analisePosPush = analisarConteudoCsv($pdo, $csvNovo, [
                            'default_company_id' => $empFiltro,
                            'default_year' => (int) date('Y'),
                            'upsert_existing' => true,
                        ]);
                        $mapaPosPush = csvMontarMapaHashes($analisePosPush['rows']);
                        if (!empty($mapaPosPush)) {
                            $updates['gsheets_row_hashes'] = json_encode($mapaPosPush, JSON_UNESCAPED_UNICODE);
                        }
                    }
                }
            } catch (Throwable $e) {
                // Se falhar só a leitura do hash, a comparação por campo ainda protege contra falsas atualizações
            }
        }
    }

    salvarConfiguracoesSync($pdo, $updates);

    return [
        'pushed' => count($linhasExport),
        'last_sync' => $agoraFmt,
    ];
}
