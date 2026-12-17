<?php
/**
 * Módulo de Autenticação, Sessão e Permissões por Perfil.
 *
 * Perfis suportados no sistema:
 * - social_media : cria, edita e exclui postagens, envia artes e importa planilhas CSV.
 * - gestor       : revisa, aprova ou pede alterações nas copies e imagens, e gerencia status de planejamento.
 * - admin        : altera informações cruciais das 4 empresas, usuários e configurações do sistema.
 */

require_once __DIR__ . '/../config/database.php';

/**
 * Retorna os dados do usuário autenticado na sessão atual (ou null se não estiver logado).
 */
function currentUser(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    static $usuarioEmCache = false;
    if ($usuarioEmCache !== false) {
        return $usuarioEmCache;
    }

    $pdo = getDB();
    $stmt = $pdo->prepare('SELECT id, name, username, email, role, active FROM users WHERE id = ? AND active = 1');
    $stmt->execute([$_SESSION['user_id']]);
    $usuario = $stmt->fetch();

    if (!$usuario) {
        unset($_SESSION['user_id']);
        $usuarioEmCache = null;
        return null;
    }

    $usuarioEmCache = $usuario;
    return $usuarioEmCache;
}

/**
 * Garante que a rota só seja acessada por um usuário logado.
 * Se $retornarJson for true (endpoints da API), devolve erro 401 em JSON; caso contrário redireciona para login.php.
 */
function requireAuth(bool $retornarJson = false): array
{
    $usuario = currentUser();
    if (!$usuario) {
        if ($retornarJson) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Sessão expirada. Faça login novamente.']);
            exit;
        }
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
    return $usuario;
}

/**
 * Valida login (usuário ou e-mail) e senha com hash seguro (password_verify).
 */
function attemptLogin(string $login, string $senha): ?array
{
    $pdo = getDB();
    $stmt = $pdo->prepare('
        SELECT * FROM users
        WHERE (username = :login OR email = :login) AND active = 1
        LIMIT 1
    ');
    $stmt->execute(['login' => trim($login)]);
    $usuario = $stmt->fetch();

    if (!$usuario || !password_verify($senha, $usuario['password_hash'])) {
        return null;
    }

    // Regenera o ID de sessão para evitar fixação de sessão
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $usuario['id'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));

    return $usuario;
}

/**
 * Encerra a sessão do usuário atual com segurança.
 */
function logoutUser(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Gera ou retorna o token CSRF da sessão para proteger requisições POST.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verifica se o token CSRF enviado corresponde ao token da sessão.
 */
function verifyCsrf(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Permissão: Social Media (e Admin com controle completo) podem criar, editar, duplicar e excluir posts.
 */
function canCreatePosts(?array $usuario = null): bool
{
    $usuario = $usuario ?? currentUser();
    return $usuario && in_array($usuario['role'], ['social_media', 'admin'], true);
}

/**
 * Permissão: somente o perfil Gestor aprova ou solicita ajustes nas postagens.
 */
function canApprovePosts(?array $usuario = null): bool
{
    $usuario = $usuario ?? currentUser();
    return $usuario && $usuario['role'] === 'gestor';
}

/**
 * Permissão: somente o perfil Admin altera informações das empresas, usuários e sistema.
 */
function canManageSystem(?array $usuario = null): bool
{
    $usuario = $usuario ?? currentUser();
    return $usuario && $usuario['role'] === 'admin';
}

/**
 * Retorna o nome amigável em português para o perfil informado.
 */
function roleLabel(string $perfil): string
{
    return match ($perfil) {
        'social_media' => 'Social Media',
        'gestor' => 'Gestor',
        'admin' => 'Administrador',
        default => ucfirst($perfil),
    };
}

/**
 * Retorna as classes Tailwind para o selo visual de cada perfil.
 */
function roleBadgeClasses(string $perfil): string
{
    return match ($perfil) {
        'social_media' => 'border border-neutral-900/25 bg-neutral-100 text-neutral-800',
        'gestor' => 'border border-amber-700/30 bg-amber-50 text-amber-900',
        'admin' => 'border border-red-700/30 bg-red-50 text-red-900',
        default => 'border border-neutral-900/20 bg-neutral-100 text-neutral-800',
    };
}
