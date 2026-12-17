<?php
/**
 * API de Importação de Planilha CSV (Planejamento Anual ou Mensal) para o Banco de Dados de Posts.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csv_sync_helper.php';
require_once __DIR__ . '/../includes/google_sheets_lib.php';

$usuario = requireAuth(true);
$modoCheck = trim((string) ($_POST['mode'] ?? 'preview'));
if (!canCreatePosts($usuario) && !($modoCheck === 'commit' && canManageSystem($usuario))) {
    jsonResponse(['ok' => false, 'error' => 'Apenas o perfil Social Media pode importar planilhas CSV.'], 403);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$csrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrf)) {
    jsonResponse(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
}

$pdo = getDB();
$modo = trim((string) ($_POST['mode'] ?? 'preview')); // preview | commit | direct
$escopo = trim((string) ($_POST['plan_scope'] ?? 'anual')); // anual | mensal
$empresaPadraoId = (int) ($_POST['default_company_id'] ?? 0);
$anoPadrao = (int) ($_POST['default_year'] ?? date('Y'));
$mesPadrao = ($escopo === 'mensal') ? trim((string) ($_POST['default_month'] ?? '')) : '';
$atualizarExistentes = !isset($_POST['upsert_existing']) || $_POST['upsert_existing'] === '1';

try {
    // MODO COMMIT: grava linhas vindas da pré-visualização
    if ($modo === 'commit' && !empty($_POST['rows_json'])) {
        $linhas = json_decode((string) $_POST['rows_json'], true);
        if (!is_array($linhas) || empty($linhas)) {
            jsonResponse(['ok' => false, 'error' => 'Nenhuma linha válida para importar.'], 400);
        }

        $res = persistirLinhasNoBanco($pdo, $linhas, (int) $usuario['id'], $atualizarExistentes);
        if (($res['created'] + $res['updated']) > 0) {
            marcarSyncSheetsPendente($pdo);
        }
        jsonResponse([
            'ok' => true,
            'created' => $res['created'],
            'updated' => $res['updated'],
            'skipped' => $res['skipped'],
            'message' => montarMensagemResumoImportacao($res),
        ]);
    }

    // Lê arquivo CSV enviado
    if (empty($_FILES['csv_file']) || ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        jsonResponse(['ok' => false, 'error' => 'Selecione um arquivo CSV válido para importar.'], 400);
    }

    $conteudo = file_get_contents($_FILES['csv_file']['tmp_name']);
    if ($conteudo === false || trim($conteudo) === '') {
        jsonResponse(['ok' => false, 'error' => 'O arquivo CSV está vazio.'], 400);
    }

    $analise = analisarConteudoCsv($pdo, $conteudo, [
        'default_company_id' => $empresaPadraoId,
        'default_month' => $mesPadrao,
        'default_year' => $anoPadrao,
        'upsert_existing' => $atualizarExistentes,
    ]);

    if ($modo === 'direct') {
        $res = persistirLinhasNoBanco($pdo, $analise['rows'], (int) $usuario['id'], $atualizarExistentes);
        if (($res['created'] + $res['updated']) <= 0) {
            jsonResponse([
                'ok' => false,
                'error' => 'Nenhuma linha válida encontrada. Use "Pré-visualizar" para conferir possíveis erros.',
            ], 400);
        }
        marcarSyncSheetsPendente($pdo);
        jsonResponse([
            'ok' => true,
            'created' => $res['created'],
            'updated' => $res['updated'],
            'skipped' => $res['skipped'],
            'message' => montarMensagemResumoImportacao($res),
        ]);
    }

    jsonResponse(array_merge(['ok' => true], $analise));
} catch (Throwable $e) {
    jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
}

function montarMensagemResumoImportacao(array $res): string
{
    $partes = [];
    if ($res['created'] > 0) {
        $partes[] = "{$res['created']} post(s) criado(s)";
    }
    if ($res['updated'] > 0) {
        $partes[] = "{$res['updated']} atualizado(s)";
    }
    if (empty($partes)) {
        return 'Nenhuma alteração realizada.';
    }
    return 'Banco atualizado: ' . implode(' e ', $partes) . '!';
}
