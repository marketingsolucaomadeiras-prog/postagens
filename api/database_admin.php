<?php
/**
 * API Exclusiva do Administrador para manutenção destrutiva do Banco de Dados:
 * - clear_posts   : apaga apenas todos os posts, imagens enviadas e comentários (mantém empresas e usuários)
 * - drop_database : exclui completamente o banco de dados (arquivo SQLite ou tabelas MySQL) e encerra a sessão
 *
 * Proteções obrigatórias:
 * - Autenticação + perfil estrito 'admin' (canManageSystem)
 * - Token CSRF válido
 * - Palavra de confirmação explícita ('EXCLUIR')
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/google_sheets_lib.php';

$usuario = requireAuth(true);
if (!canManageSystem($usuario)) {
    jsonResponse([
        'ok' => false,
        'error' => 'Ação bloqueada: apenas o Administrador pode limpar ou excluir o banco de dados.',
    ], 403);
}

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
    jsonResponse(['ok' => false, 'error' => 'Token de segurança inválido. Recarregue a página.'], 403);
}

$acao = trim((string) ($dados['action'] ?? ''));
$confirmacao = mb_strtoupper(trim((string) ($dados['confirm_text'] ?? '')), 'UTF-8');

try {
    // ---------------------------------------------------------------------
    // 1. LIMPAR APENAS TODOS OS POSTS (MANTÉM AS 4 EMPRESAS E OS USUÁRIOS)
    // ---------------------------------------------------------------------
    if ($acao === 'clear_posts') {
        if ($confirmacao !== 'LIMPAR' && $confirmacao !== 'EXCLUIR') {
            jsonResponse(['ok' => false, 'error' => 'Digite LIMPAR para confirmar a exclusão de todos os posts.'], 400);
        }

        $pdo = getDB();
        removerUploadsPersonalizadosPosts();

        $pdo->beginTransaction();
        $pdo->exec('DELETE FROM post_comments');
        $pdo->exec('DELETE FROM post_images');
        $pdo->exec('DELETE FROM posts');
        if (DB_DRIVER === 'sqlite') {
            $pdo->exec("DELETE FROM sqlite_sequence WHERE name IN ('posts', 'post_images', 'post_comments')");
        }
        $pdo->commit();
        marcarSyncSheetsPendente($pdo);

        jsonResponse([
            'ok' => true,
            'message' => 'Todos os posts, comentários e mídias enviadas foram removidos. Empresas e usuários foram mantidos.',
        ]);
    }

    // ---------------------------------------------------------------------
    // 2. EXCLUIR BANCO DE DADOS COMPLETO (APENAS ADMIN)
    // ---------------------------------------------------------------------
    if ($acao === 'drop_database') {
        if ($confirmacao !== 'EXCLUIR') {
            jsonResponse(['ok' => false, 'error' => 'Digite exatamente EXCLUIR para confirmar a exclusão do banco de dados.'], 400);
        }

        $pdo = getDB();
        removerUploadsPersonalizadosPosts();

        if (DB_DRIVER === 'mysql') {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach (['post_comments', 'post_images', 'posts', 'companies', 'users', 'system_settings'] as $tbl) {
                $pdo->exec("DROP TABLE IF EXISTS {$tbl}");
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            closeDB();
        } else {
            // Failsafe: remove tabelas antes de fechar handle e deletar o arquivo .sqlite
            $pdo->exec('PRAGMA foreign_keys = OFF;');
            foreach (['post_comments', 'post_images', 'posts', 'companies', 'users', 'system_settings'] as $tbl) {
                $pdo->exec("DROP TABLE IF EXISTS {$tbl};");
            }
            $pdo->exec('VACUUM;');
            $pdo = null;
            closeDB();

            // Remove arquivo SQLite e arquivos auxiliares WAL/SHM no Windows
            foreach ([DB_SQLITE_FILE, DB_SQLITE_FILE . '-wal', DB_SQLITE_FILE . '-shm'] as $arquivoDb) {
                if (is_file($arquivoDb)) {
                    @unlink($arquivoDb);
                }
            }
        }

        // Encerra a sessão atual (pois o banco foi excluído e será recriado no próximo acesso)
        logoutUser();

        jsonResponse([
            'ok' => true,
            'message' => 'Banco de dados excluído com sucesso.',
            'redirect' => BASE_URL . '/login.php?db_reset=1',
        ]);
    }

    jsonResponse(['ok' => false, 'error' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    jsonResponse(['ok' => false, 'error' => 'Erro ao processar operação no banco: ' . $e->getMessage()], 500);
}

/**
 * Remove imagens enviadas pelo usuário em uploads/posts/, preservando amostras sample_*.
 */
function removerUploadsPersonalizadosPosts(): void
{
    if (!is_dir(POST_UPLOAD_PATH)) {
        return;
    }
    $arquivos = @scandir(POST_UPLOAD_PATH);
    if (!is_array($arquivos)) {
        return;
    }
    foreach ($arquivos as $nome) {
        if ($nome === '.' || $nome === '..' || strpos($nome, 'sample_') === 0) {
            continue;
        }
        $caminho = POST_UPLOAD_PATH . DIRECTORY_SEPARATOR . $nome;
        if (is_file($caminho)) {
            @unlink($caminho);
        }
    }
}
