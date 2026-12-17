<?php
/**
 * Tela de Login — Minimalismo + Construtivismo (Modo Claro e Escuro).
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

if (currentUser()) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$erro = '';
$loginInformado = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $loginInformado = trim((string) ($_POST['login'] ?? ''));
    $senha = (string) ($_POST['password'] ?? '');

    if ($loginInformado === '' || $senha === '') {
        $erro = 'Informe seu usuário e senha.';
    } else {
        $usuario = attemptLogin($loginInformado, $senha);
        if ($usuario) {
            header('Location: ' . BASE_URL . '/dashboard.php');
            exit;
        }
        $erro = 'Usuário ou senha inválidos.';
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Entrar — Planner</title>
    <script>
        (function () {
            try {
                const salvo = localStorage.getItem('planner_tema');
                const prefEscuro = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (salvo === 'dark' || (!salvo && prefEscuro)) {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
        function alternarTema() {
            const escuro = document.documentElement.classList.toggle('dark');
            try { localStorage.setItem('planner_tema', escuro ? 'dark' : 'light'); } catch (e) {}
        }
    </script>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/tailwind.css?v=<?= (int) @filemtime(BASE_PATH . '/assets/css/tailwind.css') ?>">
</head>
<body class="flex min-h-full items-center justify-center sup-base texto-principal p-4 antialiased">
    <div class="w-full max-w-md border borda-fina sup-card p-7 sm:p-9">
        <div class="mb-7 flex items-start justify-between gap-3 border-b borda-fina pb-5">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="inline-block h-3 w-3 bg-[#D92B2B]" aria-hidden="true"></span>
                    <h1 class="text-base font-bold uppercase tracking-[0.2em]">Planner</h1>
                </div>
                <p class="mt-1.5 text-xs texto-suave">Planejamento anual de conteúdo e aprovação</p>
            </div>
            <button type="button" onclick="alternarTema()" title="Alternar tema" aria-label="Alternar tema"
                    class="btn-sutil flex h-8 w-8 shrink-0 items-center justify-center">
                <svg class="hidden h-4 w-4 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
                <svg class="block h-4 w-4 dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
            </button>
        </div>

        <?php if (!empty($_GET['db_reset'])): ?>
            <div class="mb-5 border-l-2 border-emerald-700 bg-emerald-500/10 px-3.5 py-2.5 text-xs font-medium text-emerald-800 dark:text-emerald-300">
                Banco de dados excluído e reinicializado do zero com sucesso. Entre novamente usando um dos acessos iniciais.
            </div>
        <?php endif; ?>

        <?php if ($erro !== ''): ?>
            <div class="mb-5 border-l-2 border-[#D92B2B] bg-red-500/10 px-3.5 py-2.5 text-xs font-medium text-red-700 dark:text-red-300">
                <?= e($erro) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" class="space-y-4">
            <div>
                <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.12em] texto-suave" for="login">Usuário ou E-mail</label>
                <input type="text" id="login" name="login" value="<?= e($loginInformado) ?>" placeholder="social, gestor ou admin" required autofocus
                       class="campo-editorial w-full px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.12em] texto-suave" for="password">Senha</label>
                <input type="password" id="password" name="password" placeholder="Digite sua senha" required
                       class="campo-editorial w-full px-3.5 py-2.5 text-sm">
            </div>
            <button type="submit" class="btn-primario w-full py-2.5 text-xs font-semibold uppercase tracking-[0.14em]">
                Entrar
            </button>
        </form>

        <div class="mt-7 border-t borda-fina pt-5">
            <p class="mb-3 text-[10px] font-semibold uppercase tracking-[0.14em] texto-suave">
                Acessos iniciais (clique para preencher)
            </p>
            <div class="divide-y divide-neutral-900/10 dark:divide-neutral-100/10 border-y borda-fina">
                <button type="button" onclick="preencherLogin('social', 'social123')"
                        class="flex w-full items-center justify-between py-2.5 text-left transition hover:sup-sutil">
                    <div>
                        <div class="text-xs font-semibold">Social Media</div>
                        <div class="text-[11px] texto-suave">Cria posts, sobe artes e importa CSV</div>
                    </div>
                    <span class="text-[11px] font-semibold texto-suave">social</span>
                </button>

                <button type="button" onclick="preencherLogin('gestor', 'gestor123')"
                        class="flex w-full items-center justify-between py-2.5 text-left transition hover:sup-sutil">
                    <div>
                        <div class="text-xs font-semibold">Gestor</div>
                        <div class="text-[11px] texto-suave">Aprova e solicita ajustes em copies/imagens</div>
                    </div>
                    <span class="text-[11px] font-semibold texto-suave">gestor</span>
                </button>

                <button type="button" onclick="preencherLogin('admin', 'admin123')"
                        class="flex w-full items-center justify-between py-2.5 text-left transition hover:sup-sutil">
                    <div>
                        <div class="text-xs font-semibold">Administrador</div>
                        <div class="text-[11px] texto-suave">Altera empresas, usuários e sistema</div>
                    </div>
                    <span class="text-[11px] font-semibold texto-suave">admin</span>
                </button>
            </div>
        </div>
    </div>

    <script>
        function preencherLogin(usuario, senha) {
            document.getElementById('login').value = usuario;
            document.getElementById('password').value = senha;
            document.getElementById('login').focus();
        }
    </script>
</body>
</html>
