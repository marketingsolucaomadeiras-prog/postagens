<?php
/**
 * API de Usuários (Gerenciamento exclusivo do Admin).
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = requireAuth(true);
if (!canManageSystem($user)) {
    jsonResponse(['ok' => false, 'error' => 'Apenas o Admin pode gerenciar usuários.'], 403);
}

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $users = $pdo->query('SELECT id, name, username, email, role, active, created_at FROM users ORDER BY id ASC')->fetchAll();
    jsonResponse(['ok' => true, 'users' => $users]);
}

if ($method !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$csrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrf)) {
    jsonResponse(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
}

$action = trim((string) ($_POST['action'] ?? 'update'));

try {
    $id = (int) ($_POST['id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $role = trim((string) ($_POST['role'] ?? 'social_media'));
    $password = (string) ($_POST['password'] ?? '');
    $active = isset($_POST['active']) ? (int) $_POST['active'] : 1;

    if (!in_array($role, ['social_media', 'gestor', 'admin'], true)) {
        jsonResponse(['ok' => false, 'error' => 'Perfil inválido.'], 400);
    }

    if ($name === '' || $username === '' || $email === '') {
        jsonResponse(['ok' => false, 'error' => 'Nome, login e e-mail são obrigatórios.'], 400);
    }

    if ($action === 'create') {
        if (strlen($password) < 4) {
            jsonResponse(['ok' => false, 'error' => 'Defina uma senha com pelo menos 4 caracteres.'], 400);
        }
        $pdo->prepare('
            INSERT INTO users (name, username, email, password_hash, role, active)
            VALUES (?, ?, ?, ?, ?, ?)
        ')->execute([$name, $username, $email, password_hash($password, PASSWORD_DEFAULT), $role, $active ? 1 : 0]);
        jsonResponse(['ok' => true, 'message' => 'Usuário criado com sucesso!']);
    }

    if ($action === 'update') {
        if ($id === (int) $user['id'] && !$active) {
            jsonResponse(['ok' => false, 'error' => 'Você não pode desativar sua própria conta de Admin.'], 400);
        }

        if ($password !== '') {
            $pdo->prepare('
                UPDATE users SET name = ?, username = ?, email = ?, role = ?, active = ?, password_hash = ?
                WHERE id = ?
            ')->execute([$name, $username, $email, $role, $active ? 1 : 0, password_hash($password, PASSWORD_DEFAULT), $id]);
        } else {
            $pdo->prepare('
                UPDATE users SET name = ?, username = ?, email = ?, role = ?, active = ?
                WHERE id = ?
            ')->execute([$name, $username, $email, $role, $active ? 1 : 0, $id]);
        }

        jsonResponse(['ok' => true, 'message' => 'Usuário atualizado com sucesso!']);
    }

    jsonResponse(['ok' => false, 'error' => 'Ação desconhecida.'], 400);
} catch (Throwable $e) {
    jsonResponse(['ok' => false, 'error' => 'Erro ao salvar usuário: ' . $e->getMessage()], 400);
}
