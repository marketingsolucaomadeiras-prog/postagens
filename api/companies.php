<?php
/**
 * API de Empresas e Configurações do Sistema (Alterações exclusivas do Admin).
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = requireAuth(true);
$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $year = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');
    $companies = getAllCompanies();
    foreach ($companies as &$c) {
        $c['birthday'] = calculateCompanyBirthday($c, $year);
    }
    unset($c);
    jsonResponse(['ok' => true, 'companies' => $companies]);
}

if ($method !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$csrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrf)) {
    jsonResponse(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
}

if (!canManageSystem($user)) {
    jsonResponse(['ok' => false, 'error' => 'Apenas o Admin pode alterar informações de empresas e do sistema.'], 403);
}

$action = trim((string) ($_POST['action'] ?? 'update_company'));

try {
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
        if (!empty($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $saved = saveUploadedImage($_FILES['logo'], LOGO_UPLOAD_PATH, 'uploads/logos', 'logo_' . $id);
            $logoPath = $saved['file_path'];
        }

        $pdo->prepare("
            UPDATE companies
            SET name = :name,
                instagram_handle = :handle,
                segment = :segment,
                founded_date = :founded_date,
                primary_color = :color,
                logo_path = :logo_path,
                bio = :bio,
                brand_notes = :brand_notes,
                updated_at = :updated_at
            WHERE id = :id
        ")->execute([
            'name' => $name,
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

        jsonResponse([
            'ok' => true,
            'message' => "Empresa \"{$name}\" atualizada com sucesso!",
            'company' => getCompanyById($id),
        ]);
    }

    jsonResponse(['ok' => false, 'error' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
}
