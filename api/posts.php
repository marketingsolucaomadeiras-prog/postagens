<?php
/**
 * API de Postagens (CRUD completo):
 * - GET  : consulta 1 post específico (?id=) ou lista filtrada por empresa/período/status/campanha
 * - POST : criação, atualização, exclusão e reordenação unificada de imagens (existentes + novas)
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/google_sheets_lib.php';

$usuario = requireAuth(true);
$pdo = getDB();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// =========================================================================
// LEITURA DE POSTS (GET)
// =========================================================================
if ($metodo === 'GET') {
    // Caso 1: Detalhes completos de uma única postagem
    if (!empty($_GET['id'])) {
        $postId = (int) $_GET['id'];
        $stmt = $pdo->prepare('
            SELECT p.*, c.name AS company_name, c.instagram_handle, c.primary_color AS company_color, c.logo_path AS company_logo,
                   u.name AS creator_name
            FROM posts p
            JOIN companies c ON c.id = p.company_id
            LEFT JOIN users u ON u.id = p.created_by
            WHERE p.id = ?
        ');
        $stmt->execute([$postId]);
        $post = $stmt->fetch();
        if (!$post) {
            jsonResponse(['ok' => false, 'error' => 'Postagem não encontrada.'], 404);
        }
        $posts = getPostsWithRelations($pdo, [$post]);
        jsonResponse(['ok' => true, 'post' => $posts[0]]);
    }

    // Caso 2: Listagem filtrada para o Planner (mensal/semanal)
    $empresaId = isset($_GET['company_id']) && $_GET['company_id'] !== '' ? (int) $_GET['company_id'] : null;
    $ano = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');
    $mes = isset($_GET['month']) && $_GET['month'] !== '' ? (int) $_GET['month'] : null;
    $inicio = trim((string) ($_GET['start'] ?? ''));
    $fim = trim((string) ($_GET['end'] ?? ''));
    $status = trim((string) ($_GET['status'] ?? ''));
    $campanha = trim((string) ($_GET['campaign'] ?? ''));
    $tipoPost = trim((string) ($_GET['post_type'] ?? ''));
    $aprovacao = trim((string) ($_GET['approval'] ?? ''));
    $busca = trim((string) ($_GET['q'] ?? ''));
    $incluirSemData = !empty($_GET['include_unscheduled']);

    $filtros = [];
    $parametros = [];

    if ($empresaId) {
        $filtros[] = 'p.company_id = :company_id';
        $parametros['company_id'] = $empresaId;
    }

    if ($status !== '' && $status !== 'all') {
        $filtros[] = 'p.status = :status';
        $parametros['status'] = $status;
    }

    if ($campanha !== '') {
        $filtros[] = 'LOWER(p.campaign) LIKE :campaign';
        $parametros['campaign'] = '%' . mb_strtolower($campanha, 'UTF-8') . '%';
    }

    if (in_array($tipoPost, ['estatico', 'carrossel'], true)) {
        $filtros[] = 'p.post_type = :post_type';
        $parametros['post_type'] = $tipoPost;
    }

    // Filtro granular de aprovação (Copy e Imagem)
    if ($aprovacao === 'pendente') {
        $filtros[] = "(p.copy_status = 'pendente' OR p.image_status = 'pendente')";
    } elseif ($aprovacao === 'copy_pendente') {
        $filtros[] = "p.copy_status = 'pendente'";
    } elseif ($aprovacao === 'imagem_pendente') {
        $filtros[] = "p.image_status = 'pendente'";
    } elseif ($aprovacao === 'ajustes') {
        $filtros[] = "(p.copy_status = 'alteracao_solicitada' OR p.image_status = 'alteracao_solicitada')";
    } elseif ($aprovacao === 'tudo_aprovado') {
        $filtros[] = "(p.copy_status = 'aprovado' AND p.image_status = 'aprovado')";
    }

    // Busca livre por título, copy ou campanha
    if ($busca !== '') {
        $filtros[] = '(LOWER(p.title) LIKE :busca OR LOWER(p.copy) LIKE :busca OR LOWER(p.campaign) LIKE :busca)';
        $parametros['busca'] = '%' . mb_strtolower($busca, 'UTF-8') . '%';
    }

    if ($inicio !== '' && $fim !== '') {
        $filtros[] = $incluirSemData
            ? '((p.scheduled_at >= :start_dt AND p.scheduled_at <= :end_dt) OR p.scheduled_at IS NULL)'
            : '(p.scheduled_at >= :start_dt AND p.scheduled_at <= :end_dt)';
        $parametros['start_dt'] = $inicio . ' 00:00:00';
        $parametros['end_dt'] = $fim . ' 23:59:59';
    } elseif ($mes !== null && $mes >= 1 && $mes <= 12) {
        $inicioMes = sprintf('%04d-%02d-01 00:00:00', $ano, $mes);
        $ultimoDia = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $ano, $mes)))->format('t');
        $fimMes = sprintf('%04d-%02d-%02d 23:59:59', $ano, $mes, $ultimoDia);
        $filtros[] = $incluirSemData
            ? '((p.scheduled_at >= :start_dt AND p.scheduled_at <= :end_dt) OR p.scheduled_at IS NULL)'
            : '(p.scheduled_at >= :start_dt AND p.scheduled_at <= :end_dt)';
        $parametros['start_dt'] = $inicioMes;
        $parametros['end_dt'] = $fimMes;
    } elseif (!empty($_GET['scope']) && $_GET['scope'] === 'year') {
        $filtros[] = $incluirSemData
            ? '(p.scheduled_at LIKE :ano_like OR p.scheduled_at IS NULL)'
            : 'p.scheduled_at LIKE :ano_like';
        $parametros['ano_like'] = sprintf('%04d-%%', $ano);
    }

    $sql = '
        SELECT p.*, c.name AS company_name, c.instagram_handle, c.primary_color AS company_color, c.logo_path AS company_logo,
               u.name AS creator_name
        FROM posts p
        JOIN companies c ON c.id = p.company_id
        LEFT JOIN users u ON u.id = p.created_by
    ';
    if ($filtros) {
        $sql .= ' WHERE ' . implode(' AND ', $filtros);
    }
    $sql .= ' ORDER BY CASE WHEN p.scheduled_at IS NULL THEN 1 ELSE 0 END, p.scheduled_at ASC, p.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $posts = getPostsWithRelations($pdo, $stmt->fetchAll());

    // Calcula quantidade de posts por mês no ano selecionado (usado na barra anual)
    $contagemMensal = array_fill(1, 12, 0);
    $semDataTotal = 0;
    if ($empresaId) {
        $stmtAno = $pdo->prepare('
            SELECT scheduled_at FROM posts
            WHERE company_id = :cid
              AND (scheduled_at LIKE :year_like OR scheduled_at IS NULL)
        ');
        $stmtAno->execute([
            'cid' => $empresaId,
            'year_like' => sprintf('%04d-%%', $ano),
        ]);
        foreach ($stmtAno->fetchAll() as $linha) {
            if (empty($linha['scheduled_at'])) {
                $semDataTotal++;
            } else {
                $m = (int) substr($linha['scheduled_at'], 5, 2);
                if ($m >= 1 && $m <= 12) {
                    $contagemMensal[$m]++;
                }
            }
        }
    }

    // Lista distinta de campanhas existentes da empresa para sugestões no filtro
    $campanhasDisponiveis = [];
    if ($empresaId) {
        $stmtCamp = $pdo->prepare("SELECT DISTINCT campaign FROM posts WHERE company_id = ? AND campaign IS NOT NULL AND TRIM(campaign) <> '' ORDER BY campaign ASC");
        $stmtCamp->execute([$empresaId]);
        $campanhasDisponiveis = array_map(fn($r) => $r['campaign'], $stmtCamp->fetchAll());
    }

    jsonResponse([
        'ok' => true,
        'posts' => $posts,
        'monthly_counts' => $contagemMensal,
        'unscheduled_count' => $semDataTotal,
        'campaigns' => $campanhasDisponiveis,
    ]);
}

// =========================================================================
// ESCRITA DE POSTS (POST — EXCLUSIVO SOCIAL MEDIA)
// =========================================================================
if ($metodo !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$csrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrf)) {
    jsonResponse(['ok' => false, 'error' => 'Token de segurança inválido. Recarregue a página.'], 403);
}

if (!canCreatePosts($usuario)) {
    jsonResponse([
        'ok' => false,
        'error' => 'Apenas Social Media ou Administrador podem criar, editar ou excluir postagens.',
    ], 403);
}

$acao = trim((string) ($_POST['action'] ?? 'create'));

try {
    // ---------------------------------------------------------------------
    // EDIÇÃO RÁPIDA EM LINHA (VISÃO LISTA DO PLANNER)
    // Atualiza apenas título, tipo, data/hora e campanha sem mexer nas imagens
    // ---------------------------------------------------------------------
    if ($acao === 'quick_update') {
        $postId = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM posts WHERE id = ?');
        $stmt->execute([$postId]);
        $existente = $stmt->fetch();
        if (!$existente) {
            jsonResponse(['ok' => false, 'error' => 'Postagem não encontrada.'], 404);
        }

        $titulo = trim((string) ($_POST['title'] ?? ''));
        if ($titulo === '') {
            jsonResponse(['ok' => false, 'error' => 'O título não pode ficar vazio.'], 400);
        }

        $tipoPost = trim((string) ($_POST['post_type'] ?? $existente['post_type']));
        if (!in_array($tipoPost, ['estatico', 'carrossel'], true)) {
            $tipoPost = 'estatico';
        }

        $campanha = trim((string) ($_POST['campaign'] ?? ''));
        $dataStr = trim((string) ($_POST['scheduled_date'] ?? ''));
        $horaStr = trim((string) ($_POST['scheduled_time'] ?? ''));
        $agendadoEm = null;
        if ($dataStr !== '') {
            $parteHora = $horaStr !== '' ? $horaStr : '12:00';
            if (strlen($parteHora) === 5) {
                $parteHora .= ':00';
            }
            $agendadoEm = $dataStr . ' ' . $parteHora;
        }

        $pdo->prepare('
            UPDATE posts
            SET title = ?, post_type = ?, scheduled_at = ?, campaign = ?, updated_by = ?, updated_at = ?
            WHERE id = ?
        ')->execute([$titulo, $tipoPost, $agendadoEm, $campanha, $usuario['id'], date('Y-m-d H:i:s'), $postId]);

        marcarSyncSheetsPendente($pdo);

        jsonResponse([
            'ok' => true,
            'message' => 'Linha atualizada!',
            'post' => buscarPostCompletoPorId($pdo, $postId),
        ]);
    }

    // ---------------------------------------------------------------------
    // DUPLICAÇÃO DE POSTAGEM (CRIA CÓPIA EM IDEALIZAÇÃO)
    // ---------------------------------------------------------------------
    if ($acao === 'duplicate') {
        $postId = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM posts WHERE id = ?');
        $stmt->execute([$postId]);
        $orig = $stmt->fetch();
        if (!$orig) {
            jsonResponse(['ok' => false, 'error' => 'Postagem original não encontrada.'], 404);
        }

        $pdo->beginTransaction();
        $stmtIns = $pdo->prepare('
            INSERT INTO posts (
                company_id, title, copy, post_type, scheduled_at, campaign,
                status, copy_status, image_status, created_by, updated_by
            ) VALUES (
                :company_id, :title, :copy, :post_type, :scheduled_at, :campaign,
                :status, :copy_status, :image_status, :created_by, :updated_by
            )
        ');
        $stmtIns->execute([
            'company_id' => (int) $orig['company_id'],
            'title' => $orig['title'] . ' (Cópia)',
            'copy' => (string) ($orig['copy'] ?? ''),
            'post_type' => $orig['post_type'],
            'scheduled_at' => $orig['scheduled_at'],
            'campaign' => (string) ($orig['campaign'] ?? ''),
            'status' => 'idealizacao',
            'copy_status' => 'pendente',
            'image_status' => 'pendente',
            'created_by' => $usuario['id'],
            'updated_by' => $usuario['id'],
        ]);
        $novoId = (int) $pdo->lastInsertId();

        // Copia referências de imagens (clonando arquivos personalizados para independência)
        $stmtImgs = $pdo->prepare('SELECT * FROM post_images WHERE post_id = ? ORDER BY sort_order ASC, id ASC');
        $stmtImgs->execute([$postId]);
        $stmtInsImg = $pdo->prepare('
            INSERT INTO post_images (post_id, file_path, original_name, sort_order)
            VALUES (?, ?, ?, ?)
        ');
        foreach ($stmtImgs->fetchAll() as $img) {
            $rel = (string) $img['file_path'];
            $novoRel = $rel;
            if (strpos(basename($rel), 'sample_') !== 0) {
                $absOrig = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                if (is_file($absOrig)) {
                    $ext = pathinfo($absOrig, PATHINFO_EXTENSION) ?: 'png';
                    $nomeCopia = 'post_' . $novoId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                    $absDest = POST_UPLOAD_PATH . DIRECTORY_SEPARATOR . $nomeCopia;
                    if (@copy($absOrig, $absDest)) {
                        $novoRel = 'uploads/posts/' . $nomeCopia;
                    }
                }
            }
            $stmtInsImg->execute([$novoId, $novoRel, $img['original_name'], (int) $img['sort_order']]);
        }

        $pdo->prepare('UPDATE posts SET external_ref = ? WHERE id = ?')->execute(['PLN-' . $novoId, $novoId]);
        $pdo->commit();
        marcarSyncSheetsPendente($pdo);
        jsonResponse([
            'ok' => true,
            'message' => 'Postagem duplicada com sucesso!',
            'post' => buscarPostCompletoPorId($pdo, $novoId),
        ], 201);
    }

    // ---------------------------------------------------------------------
    // EXCLUSÃO EM LOTE (VISÃO LISTA)
    // ---------------------------------------------------------------------
    if ($acao === 'bulk_delete') {
        $idsBrutos = $_POST['ids'] ?? '';
        $ids = is_array($idsBrutos)
            ? array_values(array_filter(array_map('intval', $idsBrutos)))
            : array_values(array_filter(array_map('intval', explode(',', (string) $idsBrutos))));

        if (empty($ids)) {
            jsonResponse(['ok' => false, 'error' => 'Selecione pelo menos uma postagem para excluir.'], 400);
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmtImgs = $pdo->prepare("SELECT file_path FROM post_images WHERE post_id IN ($placeholders)");
        $stmtImgs->execute($ids);
        foreach ($stmtImgs->fetchAll() as $img) {
            $rel = (string) $img['file_path'];
            if (strpos(basename($rel), 'sample_') !== 0) {
                $abs = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                if (is_file($abs)) {
                    @unlink($abs);
                }
            }
        }

        $stmtDel = $pdo->prepare("DELETE FROM posts WHERE id IN ($placeholders)");
        $stmtDel->execute($ids);
        $removidos = $stmtDel->rowCount();
        marcarSyncSheetsPendente($pdo);
        jsonResponse(['ok' => true, 'deleted' => $removidos, 'message' => "{$removidos} postagem(ns) excluída(s) com sucesso."]);
    }

    // ---------------------------------------------------------------------
    // EXCLUSÃO DE POSTAGEM
    // ---------------------------------------------------------------------
    if ($acao === 'delete') {
        $postId = (int) ($_POST['id'] ?? 0);
        if ($postId <= 0) {
            jsonResponse(['ok' => false, 'error' => 'ID de postagem inválido.'], 400);
        }

        // Remove arquivos físicos enviados pelo usuário (preserva amostras sample_*)
        $stmtImgs = $pdo->prepare('SELECT file_path FROM post_images WHERE post_id = ?');
        $stmtImgs->execute([$postId]);
        foreach ($stmtImgs->fetchAll() as $img) {
            $rel = (string) $img['file_path'];
            if (strpos(basename($rel), 'sample_') !== 0) {
                $abs = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                if (is_file($abs)) {
                    @unlink($abs);
                }
            }
        }

        $pdo->prepare('DELETE FROM posts WHERE id = ?')->execute([$postId]);
        marcarSyncSheetsPendente($pdo);
        jsonResponse(['ok' => true, 'message' => 'Postagem removida com sucesso.']);
    }

    // ---------------------------------------------------------------------
    // LEITURA DOS CAMPOS COMUNS (CRIAÇÃO E EDIÇÃO)
    // ---------------------------------------------------------------------
    $empresaId = (int) ($_POST['company_id'] ?? 0);
    $titulo = trim((string) ($_POST['title'] ?? ''));

    // Mantém exatamente quebras de linha (\n), parágrafos vazios e emojis da copy
    $copyBruta = (string) ($_POST['copy'] ?? '');
    $copy = str_replace(["\r\n", "\r"], "\n", $copyBruta);

    $tipoPost = trim((string) ($_POST['post_type'] ?? 'estatico'));
    if (!in_array($tipoPost, ['estatico', 'carrossel'], true)) {
        $tipoPost = 'estatico';
    }

    $campanha = trim((string) ($_POST['campaign'] ?? ''));

    // Monta data e hora de agendamento (opcional para Idealização)
    $agendadoEm = null;
    $dataStr = trim((string) ($_POST['scheduled_date'] ?? ''));
    $horaStr = trim((string) ($_POST['scheduled_time'] ?? ''));
    if ($dataStr !== '') {
        $parteHora = $horaStr !== '' ? $horaStr : '12:00';
        if (strlen($parteHora) === 5) {
            $parteHora .= ':00';
        }
        $agendadoEm = $dataStr . ' ' . $parteHora;
    }

    if ($empresaId <= 0 || !getCompanyById($empresaId)) {
        jsonResponse(['ok' => false, 'error' => 'Selecione uma empresa válida.'], 400);
    }

    if ($titulo === '') {
        jsonResponse(['ok' => false, 'error' => 'O Título/Tema é obrigatório (suficiente para criar em Idealização).'], 400);
    }

    // Normaliza o array de novos arquivos enviados em images[]
    $novosArquivos = [];
    if (!empty($_FILES['images']) && is_array($_FILES['images']['name'])) {
        $totalArquivos = count($_FILES['images']['name']);
        for ($i = 0; $i < $totalArquivos; $i++) {
            if (($_FILES['images']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $novosArquivos[] = [
                'name' => $_FILES['images']['name'][$i],
                'type' => $_FILES['images']['type'][$i],
                'tmp_name' => $_FILES['images']['tmp_name'][$i],
                'error' => $_FILES['images']['error'][$i],
                'size' => $_FILES['images']['size'][$i],
            ];
        }
    }

    // Ordem unificada enviada pelo front-end (permite misturar e reordenar imagens existentes e novas)
    $ordemMidia = json_decode((string) ($_POST['media_layout'] ?? '[]'), true);
    if (!is_array($ordemMidia)) {
        $ordemMidia = [];
    }

    $modoSalvamento = trim((string) ($_POST['save_mode'] ?? 'auto'));

    // ---------------------------------------------------------------------
    // CRIAÇÃO DE NOVA POSTAGEM
    // ---------------------------------------------------------------------
    if ($acao === 'create') {
        $temConteudo = trim($copy) !== '' || count($novosArquivos) > 0;
        if ($modoSalvamento === 'idealizacao') {
            $status = 'idealizacao';
        } elseif ($modoSalvamento === 'aprovacao') {
            $status = 'aguardando_aprovacao';
        } else {
            $status = $temConteudo ? 'aguardando_aprovacao' : 'idealizacao';
        }

        if (count($novosArquivos) > 1) {
            $tipoPost = 'carrossel';
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('
            INSERT INTO posts (
                company_id, title, copy, post_type, scheduled_at, campaign,
                status, copy_status, image_status, created_by, updated_by
            ) VALUES (
                :company_id, :title, :copy, :post_type, :scheduled_at, :campaign,
                :status, :copy_status, :image_status, :created_by, :updated_by
            )
        ');
        $stmt->execute([
            'company_id' => $empresaId,
            'title' => $titulo,
            'copy' => $copy,
            'post_type' => $tipoPost,
            'scheduled_at' => $agendadoEm,
            'campaign' => $campanha,
            'status' => $status,
            'copy_status' => 'pendente',
            'image_status' => 'pendente',
            'created_by' => $usuario['id'],
            'updated_by' => $usuario['id'],
        ]);
        $postId = (int) $pdo->lastInsertId();

        // Salva cada imagem na ordem exata definida pelo usuário
        $stmtImg = $pdo->prepare('
            INSERT INTO post_images (post_id, file_path, original_name, sort_order)
            VALUES (:post_id, :file_path, :original_name, :sort_order)
        ');
        foreach ($novosArquivos as $indice => $arquivo) {
            $salvo = saveUploadedImage($arquivo, POST_UPLOAD_PATH, 'uploads/posts', 'post_' . $postId);
            $stmtImg->execute([
                'post_id' => $postId,
                'file_path' => $salvo['file_path'],
                'original_name' => $salvo['original_name'],
                'sort_order' => $indice,
            ]);
        }

        $pdo->prepare('UPDATE posts SET external_ref = ? WHERE id = ?')->execute(['PLN-' . $postId, $postId]);
        $pdo->commit();
        marcarSyncSheetsPendente($pdo);

        $criado = buscarPostCompletoPorId($pdo, $postId);
        jsonResponse([
            'ok' => true,
            'message' => $status === 'idealizacao'
                ? 'Post salvo em Idealização!'
                : 'Post criado e enviado para aprovação!',
            'post' => $criado,
        ], 201);
    }

    // ---------------------------------------------------------------------
    // ATUALIZAÇÃO DE POSTAGEM EXISTENTE (INCLUINDO REORDENAÇÃO UNIFICADA)
    // ---------------------------------------------------------------------
    if ($acao === 'update') {
        $postId = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM posts WHERE id = ?');
        $stmt->execute([$postId]);
        $existente = $stmt->fetch();
        if (!$existente) {
            jsonResponse(['ok' => false, 'error' => 'Postagem não encontrada.'], 404);
        }

        $pdo->beginTransaction();

        // 1. Remove imagens marcadas para exclusão
        $removerIds = $_POST['remove_image_ids'] ?? '';
        if (is_string($removerIds) && $removerIds !== '') {
            $removerIds = array_values(array_filter(array_map('intval', explode(',', $removerIds))));
        } elseif (is_array($removerIds)) {
            $removerIds = array_values(array_filter(array_map('intval', $removerIds)));
        } else {
            $removerIds = [];
        }

        if (!empty($removerIds)) {
            $placeholders = implode(',', array_fill(0, count($removerIds), '?'));
            $stmtAntigas = $pdo->prepare("SELECT id, file_path FROM post_images WHERE post_id = ? AND id IN ($placeholders)");
            $stmtAntigas->execute(array_merge([$postId], $removerIds));
            foreach ($stmtAntigas->fetchAll() as $img) {
                $rel = (string) $img['file_path'];
                if (strpos(basename($rel), 'sample_') !== 0) {
                    $abs = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    if (is_file($abs)) {
                        @unlink($abs);
                    }
                }
            }
            $pdo->prepare("DELETE FROM post_images WHERE post_id = ? AND id IN ($placeholders)")
                ->execute(array_merge([$postId], $removerIds));
        }

        // 2. Faz upload das novas imagens e guarda seus IDs recém-criados
        $idsNovasImagens = [];
        $stmtInsImg = $pdo->prepare('
            INSERT INTO post_images (post_id, file_path, original_name, sort_order)
            VALUES (:post_id, :file_path, :original_name, :sort_order)
        ');
        foreach ($novosArquivos as $indice => $arquivo) {
            $salvo = saveUploadedImage($arquivo, POST_UPLOAD_PATH, 'uploads/posts', 'post_' . $postId);
            $stmtInsImg->execute([
                'post_id' => $postId,
                'file_path' => $salvo['file_path'],
                'original_name' => $salvo['original_name'],
                'sort_order' => 1000 + $indice,
            ]);
            $idsNovasImagens[$indice] = (int) $pdo->lastInsertId();
        }

        // 3. Aplica a ordem final exata combinando imagens existentes e novas
        if (!empty($ordemMidia)) {
            $stmtOrd = $pdo->prepare('UPDATE post_images SET sort_order = ? WHERE id = ? AND post_id = ?');
            $posicao = 0;
            foreach ($ordemMidia as $item) {
                if (!is_array($item)) {
                    continue;
                }
                if (($item['kind'] ?? '') === 'existing' && !empty($item['id'])) {
                    $stmtOrd->execute([$posicao++, (int) $item['id'], $postId]);
                } elseif (($item['kind'] ?? '') === 'new' && isset($item['new_index'])) {
                    $ni = (int) $item['new_index'];
                    if (isset($idsNovasImagens[$ni])) {
                        $stmtOrd->execute([$posicao++, $idsNovasImagens[$ni], $postId]);
                    }
                }
            }
        } else {
            // Fallback compatível caso apenas image_order simples seja enviado
            $ordemSimples = trim((string) ($_POST['image_order'] ?? ''));
            if ($ordemSimples !== '') {
                $idsOrdenados = array_values(array_filter(array_map('intval', explode(',', $ordemSimples))));
                $stmtOrd = $pdo->prepare('UPDATE post_images SET sort_order = ? WHERE id = ? AND post_id = ?');
                foreach ($idsOrdenados as $pos => $imgId) {
                    $stmtOrd->execute([$pos, $imgId, $postId]);
                }
            }
        }

        // 4. Recalcula status geral e de aprovação se houver alterações após pedido de ajuste
        $copyAlterada = ($copy !== (string) $existente['copy']);
        $midiaAlterada = (count($novosArquivos) > 0 || count($removerIds) > 0 || !empty($ordemMidia));

        $statusCopy = $existente['copy_status'];
        $statusImg = $existente['image_status'];
        $statusGeral = $existente['status'];

        if ($copyAlterada && $statusCopy === 'alteracao_solicitada') {
            $statusCopy = 'pendente';
        }
        if ($midiaAlterada && $statusImg === 'alteracao_solicitada') {
            $statusImg = 'pendente';
        }

        if ($modoSalvamento === 'aprovacao') {
            $statusGeral = 'aguardando_aprovacao';
            if ($statusCopy === 'alteracao_solicitada') {
                $statusCopy = 'pendente';
            }
            if ($statusImg === 'alteracao_solicitada') {
                $statusImg = 'pendente';
            }
        } elseif ($modoSalvamento === 'idealizacao') {
            $statusGeral = 'idealizacao';
        } elseif ($statusGeral === 'ajustes' && $statusCopy !== 'alteracao_solicitada' && $statusImg !== 'alteracao_solicitada') {
            $statusGeral = 'aguardando_aprovacao';
        }

        $pdo->prepare('
            UPDATE posts
            SET company_id = :company_id,
                title = :title,
                copy = :copy,
                post_type = :post_type,
                scheduled_at = :scheduled_at,
                campaign = :campaign,
                status = :status,
                copy_status = :copy_status,
                image_status = :image_status,
                updated_by = :updated_by,
                updated_at = :updated_at
            WHERE id = :id
        ')->execute([
            'company_id' => $empresaId,
            'title' => $titulo,
            'copy' => $copy,
            'post_type' => $tipoPost,
            'scheduled_at' => $agendadoEm,
            'campaign' => $campanha,
            'status' => $statusGeral,
            'copy_status' => $statusCopy,
            'image_status' => $statusImg,
            'updated_by' => $usuario['id'],
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $postId,
        ]);

        if ($modoSalvamento === 'aprovacao') {
            $pdo->prepare("
                INSERT INTO post_comments (post_id, user_id, target_type, action_type, message)
                VALUES (?, ?, 'geral', 'status', 'Postagem atualizada e enviada para aprovação.')
            ")->execute([$postId, $usuario['id']]);
        }

        $pdo->commit();
        marcarSyncSheetsPendente($pdo);

        $atualizado = buscarPostCompletoPorId($pdo, $postId);
        jsonResponse([
            'ok' => true,
            'message' => 'Postagem atualizada com sucesso!',
            'post' => $atualizado,
        ]);
    }

    jsonResponse(['ok' => false, 'error' => 'Ação desconhecida.'], 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
}

/**
 * Busca um post com dados da empresa, imagens ordenadas e histórico de comentários.
 */
function buscarPostCompletoPorId(PDO $pdo, int $postId): array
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
