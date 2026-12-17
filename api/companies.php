<?php
/**
 * API de Empresas (CRUD Completo: Listar/Consultar, Criar, Atualizar e Excluir)
 * e Configurações Globais do Sistema (Alterações exclusivas do Administrador).
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/google_sheets_lib.php';

$user = requireAuth(true);
$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// =========================================================================
// LEITURA (GET): 1 EMPRESA (?id=) OU TODAS AS EMPRESAS COM CONTAGEM DE POSTS
// =========================================================================
if ($method === 'GET') {
    $year = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');

    // Contagem de posts por empresa
    $contagens = [];
    foreach ($pdo->query('SELECT company_id, COUNT(*) AS total FROM posts GROUP BY company_id')->fetchAll() as $row) {
        $contagens[(int) $row['company_id']] = (int) $row['total'];
    }

    if (!empty($_GET['id'])) {
        $comp = getCompanyById((int) $_GET['id']);
        if (!$comp) {
            jsonResponse(['ok' => false, 'error' => 'Empresa não encontrada.'], 404);
        }
        $comp['posts_count'] = $contagens[(int) $comp['id']] ?? 0;
        $comp['birthday'] = calculateCompanyBirthday($comp, $year);
        jsonResponse(['ok' => true, 'company' => $comp]);
    }

    $companies = getAllCompanies();
    foreach ($companies as &$c) {
        $c['posts_count'] = $contagens[(int) $c['id']] ?? 0;
        $c['birthday'] = calculateCompanyBirthday($c, $year);
    }
    unset($c);
    jsonResponse(['ok' => true, 'companies' => $companies]);
}

if ($method !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$raw = file_get_contents('php://input');
$jsonBody = json_decode($raw ?: '{}', true);
if (!is_array($jsonBody)) {
    $jsonBody = [];
}

$csrf = $_POST['csrf_token'] ?? ($jsonBody['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if (!verifyCsrf($csrf)) {
    jsonResponse(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
}

if (!canManageSystem($user)) {
    jsonResponse(['ok' => false, 'error' => 'Apenas o Admin pode gerenciar empresas e configurações do sistema.'], 403);
}

$action = trim((string) ($_POST['action'] ?? ($jsonBody['action'] ?? 'update_company')));

try {
    // ---------------------------------------------------------------------
    // CONFIGURAÇÕES GLOBAIS DO SISTEMA
    // ---------------------------------------------------------------------
    if ($action === 'update_settings') {
        $agencyName = trim((string) ($_POST['agency_name'] ?? APP_NAME));
        $planningYear = (int) ($_POST['planning_year'] ?? date('Y'));
        $approvalNotice = trim((string) ($_POST['approval_notice'] ?? ''));

        if ($planningYear < 2020 || $planningYear > 2050) {
            $planningYear = (int) date('Y');
        }

        $now = date('Y-m-d H:i:s');
        $stmtCheck = $pdo->prepare('SELECT COUNT(*) FROM system_settings WHERE setting_key = ?');
        $stmtUpd = $pdo->prepare('UPDATE system_settings SET setting_value = ?, updated_at = ? WHERE setting_key = ?');
        $stmtIns = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)');

        foreach ([
            'agency_name' => $agencyName ?: APP_NAME,
            'planning_year' => (string) $planningYear,
            'approval_notice' => $approvalNotice,
        ] as $k => $v) {
            $stmtCheck->execute([$k]);
            if ((int) $stmtCheck->fetchColumn() > 0) {
                $stmtUpd->execute([$v, $now, $k]);
            } else {
                $stmtIns->execute([$k, $v, $now]);
            }
        }

        jsonResponse(['ok' => true, 'message' => 'Configurações do sistema salvas!']);
    }

    // ---------------------------------------------------------------------
    // CRIAR NOVA EMPRESA (CREATE)
    // ---------------------------------------------------------------------
    if ($action === 'create_company') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $handle = trim((string) ($_POST['instagram_handle'] ?? ''));
        $segment = trim((string) ($_POST['segment'] ?? ''));
        $foundedDate = trim((string) ($_POST['founded_date'] ?? ''));
        $color = trim((string) ($_POST['primary_color'] ?? '#1877F2'));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $brandNotes = trim((string) ($_POST['brand_notes'] ?? ''));

        if ($name === '' || $handle === '' || $foundedDate === '') {
            jsonResponse(['ok' => false, 'error' => 'Nome, @Instagram e Data de Fundação são obrigatórios.'], 400);
        }

        if ($handle[0] !== '@') {
            $handle = '@' . $handle;
        }
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            $color = '#1877F2';
        }

        $slug = gerarSlugEmpresaUnico($pdo, $name);

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('
            INSERT INTO companies (
                name, slug, instagram_handle, segment, founded_date,
                primary_color, logo_path, bio, brand_notes, updated_at
            ) VALUES (
                :name, :slug, :handle, :segment, :founded_date,
                :color, :logo_path, :bio, :brand_notes, :updated_at
            )
        ');
        $stmt->execute([
            'name' => $name,
            'slug' => $slug,
            'handle' => $handle,
            'segment' => $segment,
            'founded_date' => $foundedDate,
            'color' => $color,
            'logo_path' => null,
            'bio' => $bio,
            'brand_notes' => $brandNotes,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $newId = (int) $pdo->lastInsertId();

        if (!empty($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $saved = saveUploadedImage($_FILES['logo'], LOGO_UPLOAD_PATH, 'uploads/logos', 'logo_' . $newId);
            $pdo->prepare('UPDATE companies SET logo_path = ? WHERE id = ?')->execute([$saved['file_path'], $newId]);
        }

        $pdo->commit();

        jsonResponse([
            'ok' => true,
            'message' => "Empresa \"{$name}\" cadastrada com sucesso!",
            'company' => getCompanyById($newId),
        ], 201);
    }

    // ---------------------------------------------------------------------
    // ATUALIZAR EMPRESA EXISTENTE (UPDATE)
    // ---------------------------------------------------------------------
    if ($action === 'update_company') {
        $id = (int) ($_POST['id'] ?? 0);
        $existing = getCompanyById($id);
        if (!$existing) {
            jsonResponse(['ok' => false, 'error' => 'Empresa não encontrada.'], 404);
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        $handle = trim((string) ($_POST['instagram_handle'] ?? ''));
        $segment = trim((string) ($_POST['segment'] ?? ''));
        $foundedDate = trim((string) ($_POST['founded_date'] ?? ''));
        $color = trim((string) ($_POST['primary_color'] ?? '#1877F2'));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $brandNotes = trim((string) ($_POST['brand_notes'] ?? ''));
        $removeLogo = !empty($_POST['remove_logo']) && $_POST['remove_logo'] !== '0';

        if ($name === '' || $handle === '' || $foundedDate === '') {
            jsonResponse(['ok' => false, 'error' => 'Nome, @Instagram e Data de Fundação são obrigatórios.'], 400);
        }

        if ($handle[0] !== '@') {
            $handle = '@' . $handle;
        }
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            $color = '#1877F2';
        }

        $logoPath = $existing['logo_path'];
        if ($removeLogo) {
            removerLogoPersonalizado($logoPath);
            $logoPath = null;
        }
        if (!empty($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $saved = saveUploadedImage($_FILES['logo'], LOGO_UPLOAD_PATH, 'uploads/logos', 'logo_' . $id);
            removerLogoPersonalizado($logoPath);
            $logoPath = $saved['file_path'];
        }

        $slug = $existing['slug'];
        if (mb_strtolower($name, 'UTF-8') !== mb_strtolower((string) $existing['name'], 'UTF-8')) {
            $slug = gerarSlugEmpresaUnico($pdo, $name, $id);
        }

        $pdo->prepare('
            UPDATE companies
            SET name = :name,
                slug = :slug,
                instagram_handle = :handle,
                segment = :segment,
                founded_date = :founded_date,
                primary_color = :color,
                logo_path = :logo_path,
                bio = :bio,
                brand_notes = :brand_notes,
                updated_at = :updated_at
            WHERE id = :id
        ')->execute([
            'name' => $name,
            'slug' => $slug,
            'handle' => $handle,
            'segment' => $segment,
            'founded_date' => $foundedDate,
            'color' => $color,
            'logo_path' => $logoPath,
            'bio' => $bio,
            'brand_notes' => $brandNotes,
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $id,
        ]);

        if ($name !== (string) $existing['name']) {
            marcarSyncSheetsPendente($pdo);
        }

        jsonResponse([
            'ok' => true,
            'message' => "Empresa \"{$name}\" atualizada com sucesso!",
            'company' => getCompanyById($id),
        ]);
    }

    // ---------------------------------------------------------------------
    // EXCLUIR EMPRESA (DELETE) — REMOVE POSTS E MÍDIAS VINCULADAS COM SEGURANÇA
    // ---------------------------------------------------------------------
    if ($action === 'delete_company') {
        $id = (int) ($_POST['id'] ?? ($jsonBody['id'] ?? 0));
        $existing = getCompanyById($id);
        if (!$existing) {
            jsonResponse(['ok' => false, 'error' => 'Empresa não encontrada.'], 404);
        }

        $totalEmpresas = (int) $pdo->query('SELECT COUNT(*) FROM companies')->fetchColumn();
        if ($totalEmpresas <= 1) {
            jsonResponse([
                'ok' => false,
                'error' => 'Não é possível excluir a última empresa cadastrada. O sistema precisa de pelo menos uma empresa ativa.',
            ], 400);
        }

        // Conta posts e remove arquivos físicos enviados pelo usuário vinculados à empresa
        $stmtPosts = $pdo->prepare('SELECT id FROM posts WHERE company_id = ?');
        $stmtPosts->execute([$id]);
        $postIds = array_map(fn($r) => (int) $r['id'], $stmtPosts->fetchAll());
        $totalPostsRemovidos = count($postIds);

        if (!empty($postIds)) {
            $placeholders = implode(',', array_fill(0, count($postIds), '?'));
            $stmtImgs = $pdo->prepare("SELECT file_path FROM post_images WHERE post_id IN ($placeholders)");
            $stmtImgs->execute($postIds);
            foreach ($stmtImgs->fetchAll() as $img) {
                $rel = (string) $img['file_path'];
                if (strpos(basename($rel), 'sample_') !== 0) {
                    $abs = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    if (is_file($abs)) {
                        @unlink($abs);
                    }
                }
            }
        }

        removerLogoPersonalizado($existing['logo_path'] ?? null);

        $pdo->prepare('DELETE FROM companies WHERE id = ?')->execute([$id]);
        marcarSyncSheetsPendente($pdo);

        $msgExtra = $totalPostsRemovidos > 0 ? " ({$totalPostsRemovidos} post(s) vinculado(s) também removido(s))" : '';
        jsonResponse([
            'ok' => true,
            'deleted_posts' => $totalPostsRemovidos,
            'message' => "Empresa \"{$existing['name']}\" excluída com sucesso{$msgExtra}.",
        ]);
    }

    jsonResponse(['ok' => false, 'error' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
}

/**
 * Gera um slug único para a empresa (ex: minha-marca, minha-marca-2).
 */
function gerarSlugEmpresaUnico(PDO $pdo, string $name, int $ignoreId = 0): string
{
    $base = slugify($name);
    if ($base === '' || $base === 'arquivo') {
        $base = 'empresa';
    }
    $slug = $base;
    $contador = 2;

    $stmt = $pdo->prepare('SELECT id FROM companies WHERE slug = ? AND id <> ?');
    while (true) {
        $stmt->execute([$slug, $ignoreId]);
        if (!$stmt->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . $contador++;
    }
}

/**
 * Remove um arquivo de logo enviado pelo usuário (preserva logos de exemplo originais do seed).
 */
function removerLogoPersonalizado(?string $logoPath): void
{
    if (!$logoPath) {
        return;
    }
    $base = basename($logoPath);
    // Preserva arquivos padrão de demonstração (logo_lumbrella.svg, etc.)
    if (preg_match('/^logo_(lumbrella|solaris|vertice|aura)\.svg$/i', $base)) {
        return;
    }
    $abs = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath);
    if (is_file($abs)) {
        @unlink($abs);
    }
}
