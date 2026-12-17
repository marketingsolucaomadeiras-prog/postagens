<?php
/**
 * API de Sincronização Bidirecional em Tempo Real com Google Sheets:
 * - save_config  : salva URL da planilha, Webhook Apps Script e preferências de tempo real
 * - preview_pull : baixa o CSV do Google Sheets e pré-visualiza mudanças
 * - pull         : sincronização manual Google Sheets -> Banco de Dados
 * - push         : envio manual Banco de Dados -> Google Sheets via Webhook Apps Script
 * - auto_push    : envio imediato em segundo plano disparado após alterações locais no Planner
 * - auto_sync    : ciclo automático bidirecional (prioriza push pendente e detecta edições na planilha)
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csv_sync_helper.php';
require_once __DIR__ . '/../includes/google_sheets_lib.php';

$usuario = requireAuth(true);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$csrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrf)) {
    jsonResponse(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
}

$pdo = getDB();
$acao = trim((string) ($_POST['action'] ?? 'preview_pull'));

// Ações de configuração e sincronização manual exigem Social Media ou Admin;
// auto_sync / auto_push funcionam para qualquer usuário autenticado quando a sync automática está ligada.
$acoesRestritas = ['save_config', 'preview_pull', 'pull', 'push'];
if (in_array($acao, $acoesRestritas, true) && !canCreatePosts($usuario) && !canManageSystem($usuario)) {
    jsonResponse(['ok' => false, 'error' => 'Apenas Social Media ou Administrador podem configurar ou forçar a sincronização com Google Sheets.'], 403);
}

try {
    // -------------------------------------------------------------------------
    // 1. SALVAR CONFIGURAÇÕES (INCLUINDO TEMPO REAL BIDIRECIONAL)
    // -------------------------------------------------------------------------
    if ($acao === 'save_config') {
        $urlPlanilha = trim((string) ($_POST['gsheets_url'] ?? ''));
        $urlWebhook = trim((string) ($_POST['gsheets_webhook_url'] ?? ''));
        $empPadrao = (string) ((int) ($_POST['gsheets_default_company'] ?? 0));
        $anoPadrao = (string) ((int) ($_POST['gsheets_default_year'] ?? date('Y')));
        $autoSync = (!empty($_POST['gsheets_auto_sync']) && $_POST['gsheets_auto_sync'] !== '0') ? '1' : '0';
        $intervalo = (int) ($_POST['gsheets_sync_interval'] ?? 15);
        if (!in_array($intervalo, [10, 15, 30, 60], true)) {
            $intervalo = 15;
        }
        $syncDeletes = (!empty($_POST['gsheets_sync_deletes']) && $_POST['gsheets_sync_deletes'] !== '0') ? '1' : '0';

        if ($urlPlanilha !== '' && converterUrlGoogleSheetsParaCsv($urlPlanilha) === null) {
            jsonResponse([
                'ok' => false,
                'error' => 'Link do Google Sheets inválido. Cole o link da planilha (ex: https://docs.google.com/spreadsheets/d/.../edit ou link "Publicar na Web").',
            ], 200);
        }

        $webhookNormalizado = '';
        if ($urlWebhook !== '') {
            $webhookNormalizado = normalizarUrlAppsScript($urlWebhook) ?? '';
            if ($webhookNormalizado === '') {
                jsonResponse([
                    'ok' => false,
                    'error' => 'Link do Webhook Apps Script inválido. Ele deve começar com https://script.google.com/macros/s/.../exec',
                ], 200);
            }
        }

        if ($autoSync === '1' && $urlPlanilha === '' && $webhookNormalizado === '') {
            jsonResponse([
                'ok' => false,
                'error' => 'Para ativar a sincronização em tempo real, informe pelo menos o Link da Planilha Google Sheets (e o Webhook Apps Script para sincronizar Banco → Planilha).',
            ], 200);
        }

        salvarConfiguracoesSync($pdo, [
            'gsheets_url' => $urlPlanilha,
            'gsheets_webhook_url' => $webhookNormalizado,
            'gsheets_default_company' => $empPadrao,
            'gsheets_default_year' => $anoPadrao,
            'gsheets_auto_sync' => $autoSync,
            'gsheets_sync_interval' => (string) $intervalo,
            'gsheets_sync_deletes' => $syncDeletes,
        ]);

        jsonResponse([
            'ok' => true,
            'auto_sync' => $autoSync === '1',
            'interval' => $intervalo,
            'has_pull' => $urlPlanilha !== '',
            'has_push' => $webhookNormalizado !== '',
            'message' => $autoSync === '1'
                ? "Configuração salva! Sincronização em tempo real ativada (a cada {$intervalo}s)."
                : 'Configuração do Google Sheets salva!',
        ]);
    }

    // -------------------------------------------------------------------------
    // 2. PRÉ-VISUALIZAR OU SINCRONIZAR MANUALMENTE (SHEETS -> BANCO)
    // -------------------------------------------------------------------------
    if ($acao === 'preview_pull' || $acao === 'pull') {
        $settings = getSystemSettings();
        $urlPlanilha = trim((string) ($_POST['gsheets_url'] ?? ($settings['gsheets_url'] ?? '')));
        $empPadrao = (int) ($_POST['gsheets_default_company'] ?? ($settings['gsheets_default_company'] ?? 0));
        $anoPadrao = (int) ($_POST['gsheets_default_year'] ?? ($settings['gsheets_default_year'] ?? date('Y')));
        $syncDeletes = isset($_POST['gsheets_sync_deletes'])
            ? ($_POST['gsheets_sync_deletes'] === '1')
            : (($settings['gsheets_sync_deletes'] ?? '0') === '1');

        if ($urlPlanilha === '') {
            jsonResponse(['ok' => false, 'error' => 'Informe o link da planilha do Google Sheets primeiro.'], 200);
        }

        $csvUrl = converterUrlGoogleSheetsParaCsv($urlPlanilha);
        if (!$csvUrl) {
            jsonResponse([
                'ok' => false,
                'error' => 'URL inválida. Cole o link completo da planilha do Google Sheets (ex: https://docs.google.com/spreadsheets/d/.../edit ou o link de "Publicar na Web").',
            ], 200);
        }

        $conteudoCsv = baixarPlanilhaGoogleSheets($urlPlanilha, $csvUrl);

        if (conteudoPareceHtml($conteudoCsv)) {
            jsonResponse([
                'ok' => false,
                'error' => 'A planilha está privada ou exige login do Google. No Google Sheets, clique em "Compartilhar" → "Acesso geral" → "Qualquer pessoa com o link (Leitor)" — ou use Arquivo → Compartilhar → Publicar na Web (CSV).',
            ], 200);
        }

        $analise = analisarConteudoCsv($pdo, $conteudoCsv, [
            'default_company_id' => $empPadrao,
            'default_year' => $anoPadrao,
            'upsert_existing' => true,
        ]);

        if ($acao === 'preview_pull') {
            jsonResponse(array_merge(['ok' => true, 'csv_url' => $csvUrl], $analise));
        }

        $res = persistirLinhasNoBanco($pdo, $analise['rows'], (int) $usuario['id'], true, [
            'sync_deletes' => $syncDeletes,
            'company_scope_id' => $empPadrao,
            'total_errors' => (int) ($analise['errors'] ?? 0),
        ]);

        $agoraFmt = date('d/m/Y H:i:s');
        $agoraIso = date('Y-m-d H:i:s');
        salvarConfiguracoesSync($pdo, [
            'gsheets_url' => $urlPlanilha,
            'gsheets_default_company' => (string) $empPadrao,
            'gsheets_default_year' => (string) $anoPadrao,
            'gsheets_last_csv_hash' => hash('sha256', trim($conteudoCsv)),
            'gsheets_row_hashes' => json_encode($res['row_hashes'] ?? [], JSON_UNESCAPED_UNICODE),
            'gsheets_last_sync' => $agoraFmt,
            'gsheets_last_sync_iso' => $agoraIso,
            'gsheets_pending_push' => '0',
        ]);

        $partes = [];
        if ($res['created'] > 0) $partes[] = "{$res['created']} novo(s)";
        if ($res['updated'] > 0) $partes[] = "{$res['updated']} atualizado(s)";
        if ($res['deleted'] > 0) $partes[] = "{$res['deleted']} removido(s)";
        $resumoTxt = empty($partes) ? 'Tudo já estava sincronizado (nenhuma diferença encontrada).' : ('Sincronização concluída: ' . implode(', ', $partes) . '.');

        jsonResponse([
            'ok' => true,
            'created' => $res['created'],
            'updated' => $res['updated'],
            'deleted' => $res['deleted'],
            'unchanged' => $res['unchanged'],
            'skipped' => $res['skipped'],
            'last_sync' => $agoraFmt,
            'message' => $resumoTxt,
        ]);
    }

    // -------------------------------------------------------------------------
    // 3. ENVIAR MANUALMENTE (BANCO -> GOOGLE SHEETS)
    // -------------------------------------------------------------------------
    if ($acao === 'push') {
        $settings = getSystemSettings();
        $webhookBruto = trim((string) ($_POST['gsheets_webhook_url'] ?? ($settings['gsheets_webhook_url'] ?? '')));
        $webhookUrl = normalizarUrlAppsScript($webhookBruto);
        $gsUrl = trim((string) ($_POST['gsheets_url'] ?? ($settings['gsheets_url'] ?? '')));
        $empFiltro = (int) ($_POST['gsheets_default_company'] ?? ($settings['gsheets_default_company'] ?? 0));

        if (!$webhookUrl) {
            jsonResponse([
                'ok' => false,
                'error' => 'Para enviar dados do Planner para o Google Sheets, informe uma URL válida de Web App do Google Apps Script (https://script.google.com/macros/s/.../exec). Abra o bloco "Código do Google Apps Script" abaixo para configurar.',
            ], 200);
        }

        $resPush = executarPushBancoParaSheets($pdo, $webhookUrl, $empFiltro, $gsUrl);

        jsonResponse([
            'ok' => true,
            'pushed' => $resPush['pushed'],
            'last_sync' => $resPush['last_sync'],
            'message' => $resPush['pushed'] . ' post(s) enviado(s) para o Google Sheets com sucesso!',
        ]);
    }

    // -------------------------------------------------------------------------
    // 4. AUTO-PUSH IMEDIATO (BANCO -> SHEETS APÓS QUALQUER ALTERAÇÃO NO PLANNER)
    // -------------------------------------------------------------------------
    if ($acao === 'auto_push') {
        $settings = getSystemSettings();
        $autoAtivo = ($settings['gsheets_auto_sync'] ?? '0') === '1';
        $webhookUrl = normalizarUrlAppsScript((string) ($settings['gsheets_webhook_url'] ?? ''));
        $gsUrl = trim((string) ($settings['gsheets_url'] ?? ''));
        $empFiltro = (int) ($settings['gsheets_default_company'] ?? 0);

        if (!$autoAtivo || !$webhookUrl) {
            jsonResponse(['ok' => true, 'skipped' => true, 'reason' => 'Auto-push não configurado']);
        }

        $lock = adquirirTravaSync();
        if (!$lock) {
            jsonResponse(['ok' => true, 'busy' => true]);
        }
        try {
            $resPush = executarPushBancoParaSheets($pdo, $webhookUrl, $empFiltro, $gsUrl);
            jsonResponse([
                'ok' => true,
                'direction' => 'push',
                'pushed' => $resPush['pushed'],
                'last_sync' => $resPush['last_sync'],
            ]);
        } finally {
            liberarTravaSync($lock);
        }
    }

    // -------------------------------------------------------------------------
    // 5. AUTO-SYNC BIDIRECIONAL EM TEMPO REAL (POLLING PERIÓDICO + FOCO DE ABA)
    // -------------------------------------------------------------------------
    if ($acao === 'auto_sync') {
        $settings = getSystemSettings();
        $autoAtivo = ($settings['gsheets_auto_sync'] ?? '0') === '1';
        $forcar = !empty($_POST['force']) && $_POST['force'] !== '0';

        if (!$autoAtivo && !$forcar) {
            jsonResponse(['ok' => true, 'disabled' => true]);
        }

        $gsUrl = trim((string) ($settings['gsheets_url'] ?? ''));
        $webhookUrl = normalizarUrlAppsScript((string) ($settings['gsheets_webhook_url'] ?? ''));
        $empPadrao = (int) ($settings['gsheets_default_company'] ?? 0);
        $anoPadrao = (int) ($settings['gsheets_default_year'] ?? date('Y'));
        $syncDeletes = ($settings['gsheets_sync_deletes'] ?? '0') === '1';
        $pendingPush = ($settings['gsheets_pending_push'] ?? '0') === '1';

        if ($gsUrl === '' && !$webhookUrl) {
            jsonResponse(['ok' => true, 'disabled' => true]);
        }

        $lock = adquirirTravaSync();
        if (!$lock) {
            jsonResponse(['ok' => true, 'busy' => true]);
        }

        try {
            $hashesAnteriores = json_decode((string) ($settings['gsheets_row_hashes'] ?? '{}'), true);
            if (!is_array($hashesAnteriores)) {
                $hashesAnteriores = [];
            }
            $ultimaSyncIso = trim((string) ($settings['gsheets_last_sync_iso'] ?? ''));

            $criados = 0;
            $atualizados = 0;
            $removidos = 0;
            $semAlteracao = 0;
            $preservadosLocais = 0;
            $precisaPushRetorno = false;
            $pushed = 0;
            $direcaoFinal = 'none';

            // -----------------------------------------------------------------
            // ETAPA A: MERGE 3-VIAS (PLANILHA -> BANCO)
            // Atualiza SOMENTE as linhas que realmente mudaram na planilha;
            // preserva 100% os posts alterados dentro do Planner!
            // -----------------------------------------------------------------
            if ($gsUrl !== '') {
                $csvUrl = converterUrlGoogleSheetsParaCsv($gsUrl);
                if (!$csvUrl) {
                    jsonResponse(['ok' => false, 'error' => 'Link do Google Sheets configurado é inválido.'], 200);
                }

                $conteudoCsv = baixarPlanilhaGoogleSheets($gsUrl, $csvUrl);
                if (conteudoPareceHtml($conteudoCsv)) {
                    jsonResponse([
                        'ok' => false,
                        'error' => 'A planilha do Google Sheets parece privada. Libere o compartilhamento para "Qualquer pessoa com o link (Leitor)".',
                    ], 200);
                }

                $hashNovo = hash('sha256', trim($conteudoCsv));
                $hashAnterior = (string) ($settings['gsheets_last_csv_hash'] ?? '');
                $arquivoMudou = ($hashAnterior === '' || !hash_equals($hashAnterior, $hashNovo));

                if (!$arquivoMudou && !$forcar) {
                    // Se ainda não tínhamos o mapa por linha salvo (migração), cria agora a linha de base sem alterar nenhum post!
                    if (empty($hashesAnteriores)) {
                        $analiseBase = analisarConteudoCsv($pdo, $conteudoCsv, [
                            'default_company_id' => $empPadrao,
                            'default_year' => $anoPadrao,
                            'upsert_existing' => true,
                        ]);
                        $mapaBase = csvMontarMapaHashes($analiseBase['rows']);
                        salvarConfiguracoesSync($pdo, [
                            'gsheets_row_hashes' => json_encode($mapaBase, JSON_UNESCAPED_UNICODE),
                        ]);
                    }
                    $direcaoFinal = 'pull';
                } else {
                    $analise = analisarConteudoCsv($pdo, $conteudoCsv, [
                        'default_company_id' => $empPadrao,
                        'default_year' => $anoPadrao,
                        'upsert_existing' => true,
                    ]);

                    $res = persistirLinhasNoBanco($pdo, $analise['rows'], (int) $usuario['id'], true, [
                        'sync_deletes' => $syncDeletes,
                        'company_scope_id' => $empPadrao,
                        'total_errors' => (int) ($analise['errors'] ?? 0),
                        'only_changed_in_source' => true,
                        'prev_row_hashes' => $hashesAnteriores,
                        'last_sync_iso' => $ultimaSyncIso,
                    ]);

                    $criados = $res['created'];
                    $atualizados = $res['updated'];
                    $removidos = $res['deleted'];
                    $semAlteracao = $res['unchanged'];
                    $preservadosLocais = $res['preserved_local'];
                    $precisaPushRetorno = !empty($res['needs_ref_push']);
                    $direcaoFinal = 'pull';

                    salvarConfiguracoesSync($pdo, [
                        'gsheets_last_csv_hash' => $hashNovo,
                        'gsheets_row_hashes' => json_encode($res['row_hashes'] ?? [], JSON_UNESCAPED_UNICODE),
                        'gsheets_last_sync' => date('d/m/Y H:i:s'),
                        'gsheets_last_sync_iso' => date('Y-m-d H:i:s'),
                    ]);
                }
            }

            // -----------------------------------------------------------------
            // ETAPA B: PUSH DO MERGE (BANCO -> PLANILHA VIA WEBHOOK APPS SCRIPT)
            // Envia se houve alteração local pendente, novos códigos gerados ou
            // se o usuário clicou em sincronizar agora com webhook ativo.
            // -----------------------------------------------------------------
            if ($webhookUrl && ($pendingPush || $precisaPushRetorno || ($forcar && $criados === 0 && $atualizados === 0 && $removidos === 0))) {
                $resPush = executarPushBancoParaSheets($pdo, $webhookUrl, $empPadrao, $gsUrl);
                $pushed = $resPush['pushed'];
                if ($criados === 0 && $atualizados === 0 && $removidos === 0) {
                    $direcaoFinal = 'push';
                }
            }

            $agoraFmt = date('d/m/Y H:i:s');
            salvarConfiguracoesSync($pdo, ['gsheets_last_sync' => $agoraFmt]);

            $houveMudanca = ($criados + $atualizados + $removidos) > 0;
            jsonResponse([
                'ok' => true,
                'direction' => $direcaoFinal,
                'changed' => $houveMudanca,
                'created' => $criados,
                'updated' => $atualizados,
                'deleted' => $removidos,
                'unchanged' => $semAlteracao,
                'preserved_local' => $preservadosLocais,
                'pushed' => $pushed,
                'last_sync' => $agoraFmt,
            ]);
        } finally {
            liberarTravaSync($lock);
        }
    }

    jsonResponse(['ok' => false, 'error' => 'Ação inválida.'], 200);
} catch (Throwable $e) {
    jsonResponse(['ok' => false, 'error' => $e->getMessage()], 200);
}

/**
 * Lock não-bloqueante em arquivo para evitar concorrência quando o usuário abre várias abas do Planner.
 */
function adquirirTravaSync()
{
    $arquivo = DATA_PATH . DIRECTORY_SEPARATOR . 'gsheets_sync.lock';
    $fp = @fopen($arquivo, 'c+');
    if (!$fp) {
        return null;
    }
    if (!@flock($fp, LOCK_EX | LOCK_NB)) {
        fclose($fp);
        return null;
    }
    return $fp;
}

function liberarTravaSync($fp): void
{
    if (is_resource($fp)) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}
