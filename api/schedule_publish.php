<?php
/**
 * API de Programação Oficial nas Redes Sociais (Instagram, Facebook e LinkedIn).
 *
 * Só libera o agendamento oficial quando Copy e Imagem(ns) estiverem aprovadas.
 * No momento opera em modo de preparação (registra no sistema e monta o payload
 * pronto para quando as integrações oficiais com Meta e LinkedIn forem conectadas).
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/social_publisher.php';
require_once __DIR__ . '/../includes/google_sheets_lib.php';

$usuario = requireAuth(true);
$pdo = getDB();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$raw = file_get_contents('php://input');
$dados = json_decode($raw ?: '{}', true);
if (!is_array($dados) || empty($dados)) {
    $dados = $_POST;
}

$csrf = $dados['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrf)) {
    jsonResponse(['ok' => false, 'error' => 'Token de segurança inválido.'], 403);
}

$acao = trim((string) ($dados['action'] ?? 'schedule'));
$postId = (int) ($dados['post_id'] ?? 0);

if ($postId <= 0) {
    jsonResponse(['ok' => false, 'error' => 'Postagem inválida.'], 400);
}

$stmt = $pdo->prepare('
    SELECT p.*, c.name AS company_name, c.instagram_handle, c.primary_color AS company_color, c.logo_path AS company_logo,
           u.name AS creator_name
    FROM posts p
    JOIN companies c ON c.id = p.company_id
    LEFT JOIN users u ON u.id = p.created_by
    WHERE p.id = ?
');
$stmt->execute([$postId]);
$postBruto = $stmt->fetch();

if (!$postBruto) {
    jsonResponse(['ok' => false, 'error' => 'Postagem não encontrada.'], 404);
}

$postCompleto = getPostsWithRelations($pdo, [$postBruto])[0];

try {
    if ($acao === 'cancel') {
        cancelarProgramacaoOficial($pdo, $postCompleto, (int) $usuario['id']);
        marcarSyncSheetsPendente($pdo);
        $atualizado = buscarPostAtualizado($pdo, $postId);
        jsonResponse([
            'ok' => true,
            'message' => 'Programação oficial cancelada.',
            'post' => $atualizado,
        ]);
    }

    if ($acao === 'schedule') {
        $redes = $dados['networks'] ?? [];
        if (!is_array($redes)) {
            $redes = [];
        }

        $resultado = processarProgramacaoOficial($pdo, $postCompleto, $redes, (int) $usuario['id']);
        marcarSyncSheetsPendente($pdo);
        $atualizado = buscarPostAtualizado($pdo, $postId);

        jsonResponse([
            'ok' => true,
            'message' => 'Programação oficial registrada para ' . implode(', ', $resultado['networks']) . ' (integração automática pronta para ativação).',
            'post' => $atualizado,
            'payload_preview' => $resultado['payload_preview'],
        ]);
    }

    jsonResponse(['ok' => false, 'error' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
}

function buscarPostAtualizado(PDO $pdo, int $postId): array
{
    $stmt = $pdo->prepare('
        SELECT p.*, c.name AS company_name, c.instagram_handle, c.primary_color AS company_color, c.logo_path AS company_logo,
               u.name AS creator_name
        FROM posts p
        JOIN companies c ON c.id = p.company_id
        LEFT JOIN users u ON u.id = p.created_by
        WHERE p.id = ?
    ');
    $stmt->execute([$postId]);
    return getPostsWithRelations($pdo, [$stmt->fetch()])[0];
}
