<?php
/**
 * API de Aprovações (Copy e Imagens), Status de Planejamento e Comentários de Comunicação.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/google_sheets_lib.php';

$user = requireAuth(true);
$pdo = getDB();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '{}', true);
if (!is_array($data) || empty($data)) {
    $data = $_POST;
}

$csrf = $data['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrf)) {
    jsonResponse(['ok' => false, 'error' => 'Token de segurança inválido.'], 403);
}

$action = trim((string) ($data['action'] ?? ''));
$postId = (int) ($data['post_id'] ?? 0);

if ($postId <= 0) {
    jsonResponse(['ok' => false, 'error' => 'Postagem inválida.'], 400);
}

$stmt = $pdo->prepare('SELECT * FROM posts WHERE id = ?');
$stmt->execute([$postId]);
$post = $stmt->fetch();
if (!$post) {
    jsonResponse(['ok' => false, 'error' => 'Postagem não encontrada.'], 404);
}

try {
    // Comentário livre (Social Media, Gestor e Admin podem comunicar no post)
    if ($action === 'comment') {
        $message = trim((string) ($data['message'] ?? ''));
        $target = trim((string) ($data['target_type'] ?? 'geral'));
        if (!in_array($target, ['geral', 'copy', 'imagem'], true)) {
            $target = 'geral';
        }
        if ($message === '') {
            jsonResponse(['ok' => false, 'error' => 'Escreva uma mensagem antes de enviar.'], 400);
        }

        $pdo->prepare('
            INSERT INTO post_comments (post_id, user_id, target_type, action_type, message)
            VALUES (?, ?, ?, ?, ?)
        ')->execute([$postId, $user['id'], $target, 'comentario', $message]);

        $fresh = fetchPostFull($pdo, $postId);
        jsonResponse(['ok' => true, 'message' => 'Comentário adicionado!', 'post' => $fresh]);
    }

    // Todas as ações de aprovação/alteração são exclusivas do Gestor
    if (!canApprovePosts($user)) {
        jsonResponse([
            'ok' => false,
            'error' => 'Apenas o perfil Gestor pode aprovar ou solicitar alterações nas postagens.',
        ], 403);
    }

    if ($action === 'review_copy' || $action === 'review_image') {
        $decision = trim((string) ($data['decision'] ?? '')); // 'aprovado' | 'alteracao_solicitada'
        $feedback = trim((string) ($data['feedback'] ?? ''));

        if (!in_array($decision, ['aprovado', 'alteracao_solicitada'], true)) {
            jsonResponse(['ok' => false, 'error' => 'Decisão inválida.'], 400);
        }
        if ($decision === 'alteracao_solicitada' && $feedback === '') {
            jsonResponse(['ok' => false, 'error' => 'Informe o que precisa ser ajustado para orientar o Social Media.'], 400);
        }

        $copyStatus = $post['copy_status'];
        $imageStatus = $post['image_status'];
        $copyFeedback = $post['copy_feedback'];
        $imageFeedback = $post['image_feedback'];

        if ($action === 'review_copy') {
            $copyStatus = $decision;
            $copyFeedback = $feedback !== '' ? $feedback : ($decision === 'aprovado' ? 'Copy aprovada.' : '');
            $targetType = 'copy';
            $labelPart = 'Copy';
        } else {
            $imageStatus = $decision;
            $imageFeedback = $feedback !== '' ? $feedback : ($decision === 'aprovado' ? 'Imagem(ns) aprovada(s).' : '');
            $targetType = 'imagem';
            $labelPart = 'Imagem(ns)';
        }

        // Calcula novo status geral automaticamente:
        // Quando Copy e Arte estão aprovadas, libera diretamente como "A Agendar"
        if ($copyStatus === 'alteracao_solicitada' || $imageStatus === 'alteracao_solicitada') {
            $newStatus = 'ajustes';
        } elseif ($copyStatus === 'aprovado' && $imageStatus === 'aprovado') {
            $newStatus = in_array($post['status'], ['agendado', 'planejado', 'publicado'], true)
                ? $post['status']
                : 'a_agendar';
        } else {
            $newStatus = 'aguardando_aprovacao';
        }

        $now = date('Y-m-d H:i:s');
        $pdo->prepare("
            UPDATE posts
            SET copy_status = ?,
                copy_feedback = ?,
                image_status = ?,
                image_feedback = ?,
                status = ?,
                updated_by = ?,
                updated_at = ?
            WHERE id = ?
        ")->execute([$copyStatus, $copyFeedback, $imageStatus, $imageFeedback, $newStatus, $user['id'], $now, $postId]);

        $commentMsg = $decision === 'aprovado'
            ? "{$labelPart} aprovada." . ($feedback !== '' ? " Observação: {$feedback}" : '')
            : "Alteração solicitada em {$labelPart}: {$feedback}";

        $pdo->prepare('
            INSERT INTO post_comments (post_id, user_id, target_type, action_type, message)
            VALUES (?, ?, ?, ?, ?)
        ')->execute([
            $postId,
            $user['id'],
            $targetType,
            $decision === 'aprovado' ? 'aprovacao' : 'ajuste',
            $commentMsg,
        ]);

        marcarSyncSheetsPendente($pdo);

        $fresh = fetchPostFull($pdo, $postId);
        jsonResponse([
            'ok' => true,
            'message' => $decision === 'aprovado' ? "{$labelPart} aprovada!" : "Pedido de ajuste enviado!",
            'post' => $fresh,
        ]);
    }

    if ($action === 'approve_all') {
        $markPlanned = !empty($data['mark_planned']);
        $note = trim((string) ($data['feedback'] ?? ''));
        $newStatus = $markPlanned ? 'a_agendar' : 'aprovado';

        $now = date('Y-m-d H:i:s');
        $pdo->prepare("
            UPDATE posts
            SET copy_status = 'aprovado',
                image_status = 'aprovado',
                copy_feedback = CASE WHEN ? <> '' THEN ? ELSE COALESCE(NULLIF(copy_feedback, ''), 'Copy aprovada.') END,
                image_feedback = CASE WHEN ? <> '' THEN ? ELSE COALESCE(NULLIF(image_feedback, ''), 'Imagem(ns) aprovada(s).') END,
                status = ?,
                updated_by = ?,
                updated_at = ?
            WHERE id = ?
        ")->execute([$note, $note, $note, $note, $newStatus, $user['id'], $now, $postId]);

        $msg = $markPlanned
            ? 'Copy e Imagens aprovadas! Post liberado em "A Agendar".'
            : 'Copy e Imagens aprovadas!';
        if ($note !== '') {
            $msg .= ' Nota: ' . $note;
        }

        $pdo->prepare("
            INSERT INTO post_comments (post_id, user_id, target_type, action_type, message)
            VALUES (?, ?, 'geral', 'aprovacao', ?)
        ")->execute([$postId, $user['id'], $msg]);

        marcarSyncSheetsPendente($pdo);

        $fresh = fetchPostFull($pdo, $postId);
        jsonResponse(['ok' => true, 'message' => $msg, 'post' => $fresh]);
    }

    if ($action === 'set_status') {
        $newStatus = trim((string) ($data['status'] ?? ''));
        $allowed = ['idealizacao', 'aguardando_aprovacao', 'ajustes', 'aprovado', 'a_agendar', 'agendado', 'planejado', 'publicado'];
        if (!in_array($newStatus, $allowed, true)) {
            jsonResponse(['ok' => false, 'error' => 'Status inválido.'], 400);
        }

        $now = date('Y-m-d H:i:s');
        $pdo->prepare("
            UPDATE posts
            SET status = ?, updated_by = ?, updated_at = ?
            WHERE id = ?
        ")->execute([$newStatus, $user['id'], $now, $postId]);

        $label = statusMeta($newStatus)['label'];
        $pdo->prepare("
            INSERT INTO post_comments (post_id, user_id, target_type, action_type, message)
            VALUES (?, ?, 'geral', 'status', ?)
        ")->execute([$postId, $user['id'], "Status alterado para: {$label}."]);

        marcarSyncSheetsPendente($pdo);

        $fresh = fetchPostFull($pdo, $postId);
        jsonResponse(['ok' => true, 'message' => "Status atualizado para {$label}.", 'post' => $fresh]);
    }

    jsonResponse(['ok' => false, 'error' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
}

function fetchPostFull(PDO $pdo, int $postId): array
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
    $row = $stmt->fetch();
    return getPostsWithRelations($pdo, [$row])[0];
}
