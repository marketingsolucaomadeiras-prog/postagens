<?php
/**
 * Painel Administrativo com Logos das 4 Empresas, Abas Sutis e Modo Claro/Escuro.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$currentUser = requireAuth();
$pdo = getDB();
$companies = getAllCompanies();
$systemSettings = getSystemSettings();

$activePage = 'admin';
$pageTitle = 'Empresas & Sistema';
$pageSubtitle = 'CRUD completo de empresas, gerenciamento de usuários e configurações globais';

require_once __DIR__ . '/includes/header.php';

if (!canManageSystem($currentUser)):
?>
    <div class="border-l-2 border-[#D92B2B] sup-card px-5 py-4 text-sm">
        <strong>Acesso restrito:</strong> Apenas o perfil <strong>Administrador</strong> pode alterar informações das empresas e do sistema.
    </div>
<?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
endif;

$usuarios = $pdo->query('SELECT id, name, username, email, role, active, created_at FROM users ORDER BY id ASC')->fetchAll();
$anoAtual = (int) date('Y');
$totalPostsDb = (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
$totalImgsDb = (int) $pdo->query('SELECT COUNT(*) FROM post_images')->fetchColumn();
$totalComDb = (int) $pdo->query('SELECT COUNT(*) FROM post_comments')->fetchColumn();
$tamanhoDbKb = (DB_DRIVER === 'sqlite' && is_file(DB_SQLITE_FILE))
    ? round(filesize(DB_SQLITE_FILE) / 1024, 1) . ' KB'
    : 'MySQL';

// Contagem de posts por empresa para exibir nos cards e avisar antes de excluir
$postsPorEmpresa = [];
foreach ($pdo->query('SELECT company_id, COUNT(*) AS total FROM posts GROUP BY company_id')->fetchAll() as $rowCont) {
    $postsPorEmpresa[(int) $rowCont['company_id']] = (int) $rowCont['total'];
}
$totalEmpresas = count($companies);
?>

<div class="space-y-7">
    <!-- Abas Internas -->
    <div class="ocultar-scroll flex gap-6 overflow-x-auto border-b borda-fina">
        <button type="button" id="adminTabBtnEmpresas" onclick="trocarAbaAdmin('empresas')"
                class="shrink-0 border-b-2 border-[#111111] dark:border-[#F2F1ED] pb-2.5 text-xs font-semibold uppercase tracking-[0.12em]">
            Empresas (<?= $totalEmpresas ?>)
        </button>
        <button type="button" id="adminTabBtnUsuarios" onclick="trocarAbaAdmin('usuarios')"
                class="shrink-0 border-b-2 border-transparent pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] texto-suave hover:texto-principal">
            Usuários &amp; Perfis
        </button>
        <button type="button" id="adminTabBtnSistema" onclick="trocarAbaAdmin('sistema')"
                class="shrink-0 border-b-2 border-transparent pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] texto-suave hover:texto-principal">
            Configurações
        </button>
        <button type="button" id="adminTabBtnBanco" onclick="trocarAbaAdmin('banco')"
                class="shrink-0 border-b-2 border-transparent pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] text-red-600 dark:text-red-400">
            Banco de Dados
        </button>
    </div>

    <!-- ABA 1: EMPRESAS (CRUD COMPLETO: CRIAR, BUSCAR, EDITAR E EXCLUIR) -->
    <section id="adminPaneEmpresas" class="space-y-6">
        <!-- Barra de busca e criação -->
        <div class="flex flex-wrap items-center justify-between gap-3 border borda-fina sup-card px-4 py-3.5 sm:px-5">
            <div class="flex flex-1 flex-wrap items-center gap-3">
                <div class="relative min-w-[220px] flex-1 max-w-md">
                    <input type="search" id="buscaEmpresasAdmin" oninput="filtrarEmpresasAdmin(this.value)"
                           placeholder="Buscar empresa por nome, @instagram ou segmento..."
                           class="campo-editorial w-full px-3 py-2 text-xs">
                </div>
                <span id="contadorEmpresasAdmin" class="num-tabular text-[11px] uppercase tracking-[0.1em] texto-suave">
                    <?= $totalEmpresas ?> empresa(s) cadastrada(s)
                </span>
            </div>

            <button type="button" id="btnToggleNovaEmpresa" onclick="toggleFormNovaEmpresa()"
                    class="btn-primario inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                <span>Nova Empresa</span>
            </button>
        </div>

        <!-- Formulário Retrátil: Cadastrar Nova Empresa (CREATE) -->
        <div id="painelNovaEmpresa" class="hidden border border-[#111111] dark:border-[#F2F1ED] sup-card p-5 sm:p-6">
            <div class="mb-4 flex items-center justify-between gap-3 border-b borda-fina pb-3">
                <div class="flex items-center gap-3">
                    <div id="novaEmpresaPreviewLogo" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-sm bg-[#1877F2] text-xs font-bold text-white overflow-hidden">
                        +
                    </div>
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-[0.14em]">Cadastrar Nova Empresa</h3>
                        <p class="mt-0.5 text-xs texto-suave">A nova empresa ganhará automaticamente uma aba própria de Planner e destaque de aniversário no Dashboard.</p>
                    </div>
                </div>
                <button type="button" onclick="toggleFormNovaEmpresa(false)" class="btn-sutil px-2.5 py-1 text-xs font-semibold" title="Fechar">✕</button>
            </div>

            <form id="formNovaEmpresa" onsubmit="criarEmpresa(event)" class="space-y-4">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Nome da Empresa *</label>
                        <input type="text" name="name" required placeholder="Ex.: Solução Engenharia"
                               oninput="atualizarPreviewNovaEmpresa()"
                               class="campo-editorial w-full px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">@Instagram *</label>
                        <input type="text" name="instagram_handle" required placeholder="@minhaempresa"
                               class="campo-editorial w-full px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Segmento</label>
                        <input type="text" name="segment" placeholder="Ex.: Engenharia / Arquitetura"
                               class="campo-editorial w-full px-3 py-2 text-sm">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Data de Fundação *</label>
                        <input type="date" name="founded_date" required value="<?= e(date('Y-m-d')) ?>"
                               class="campo-editorial num-tabular w-full px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Cor da Marca</label>
                        <input type="color" name="primary_color" value="#1877F2"
                               oninput="atualizarPreviewNovaEmpresa()"
                               class="campo-editorial h-[38px] w-full cursor-pointer p-1">
                    </div>
                    <div>
                        <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Logo / Avatar (opcional)</label>
                        <input type="file" name="logo" accept="image/*"
                               onchange="previewLogoArquivoNovaEmpresa(this)"
                               class="campo-editorial w-full px-3 py-1.5 text-xs file:mr-3 file:border-0 file:bg-[#111111] dark:file:bg-[#F2F1ED] file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-white dark:file:text-[#111111]">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Bio / Descrição</label>
                        <input type="text" name="bio" placeholder="Breve resumo da empresa..." class="campo-editorial w-full px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Diretrizes da Marca</label>
                        <input type="text" name="brand_notes" placeholder="Tom de voz, paleta, restrições..." class="campo-editorial w-full px-3 py-2 text-sm">
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t borda-fina pt-3">
                    <button type="button" onclick="toggleFormNovaEmpresa(false)"
                            class="btn-sutil px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                        Cancelar
                    </button>
                    <button type="submit" id="btnCriarEmpresaSubmit"
                            class="btn-primario px-5 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                        Cadastrar Empresa
                    </button>
                </div>
            </form>
        </div>

        <!-- Grade de Empresas Cadastradas (READ / UPDATE / DELETE) -->
        <div id="gridEmpresasAdmin" class="grid grid-cols-1 divide-y divide-neutral-900/15 dark:divide-neutral-100/15 border borda-fina sup-card xl:grid-cols-2 xl:divide-y-0">
            <?php foreach ($companies as $idx => $comp): ?>
                <?php
                    $niver = calculateCompanyBirthday($comp, $anoAtual);
                    $qtdPostsComp = $postsPorEmpresa[(int) $comp['id']] ?? 0;
                    $bordaTopo = $idx >= 2 ? 'xl:border-t xl:borda-fina' : '';
                    $bordaEsq = ($idx % 2 === 1) ? 'xl:border-l xl:borda-fina' : '';
                    $textoBusca = mb_strtolower($comp['name'] . ' ' . $comp['instagram_handle'] . ' ' . $comp['segment'], 'UTF-8');
                ?>
                <div data-company-card="1" data-search="<?= e($textoBusca) ?>" class="p-5 sm:p-6 <?= $bordaTopo ?> <?= $bordaEsq ?>">
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 border-b borda-fina pb-3.5">
                        <div class="flex min-w-0 items-center gap-3">
                            <?php if (!empty($comp['logo_path'])): ?>
                                <img src="<?= e(BASE_URL . '/' . $comp['logo_path']) ?>" alt="" class="h-10 w-10 shrink-0 rounded-sm object-cover border borda-fina">
                            <?php else: ?>
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm text-xs font-bold text-white" style="background: <?= e($comp['primary_color']) ?>;">
                                    <?= e(mb_strtoupper(mb_substr($comp['name'], 0, 1))) ?>
                                </div>
                            <?php endif; ?>
                            <div class="min-w-0">
                                <h3 class="truncate text-sm font-bold"><?= e($comp['name']) ?></h3>
                                <p class="num-tabular text-xs texto-suave">
                                    <?= $niver['age_in_year'] ?> anos em <?= $anoAtual ?> • <?= e($niver['anniversary_formatted']) ?>
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <span class="num-tabular border borda-fina sup-base px-2 py-0.5 text-[10px] font-semibold uppercase tracking-[0.06em] texto-sec">
                                <?= $qtdPostsComp ?> post(s)
                            </span>
                            <a href="<?= e(BASE_URL) ?>/planner.php?company_id=<?= (int) $comp['id'] ?>"
                               class="btn-sutil px-2.5 py-1 text-[10px] font-semibold uppercase tracking-[0.08em]"
                               title="Abrir Planner desta empresa">
                                Planner →
                            </a>
                        </div>
                    </div>

                    <form onsubmit="salvarEmpresa(event, <?= (int) $comp['id'] ?>)" class="space-y-3.5">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Nome *</label>
                                <input type="text" name="name" value="<?= e($comp['name']) ?>" required class="campo-editorial w-full px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">@Instagram *</label>
                                <input type="text" name="instagram_handle" value="<?= e($comp['instagram_handle']) ?>" required class="campo-editorial w-full px-3 py-2 text-sm">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Segmento</label>
                                <input type="text" name="segment" value="<?= e($comp['segment']) ?>" class="campo-editorial w-full px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Fundação *</label>
                                <input type="date" name="founded_date" value="<?= e(substr($comp['founded_date'], 0, 10)) ?>" required class="campo-editorial num-tabular w-full px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Cor</label>
                                <input type="color" name="primary_color" value="<?= e($comp['primary_color']) ?>" class="campo-editorial h-[38px] w-full cursor-pointer p-1">
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <label class="block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Logo / Avatar (opcional)</label>
                            <input type="file" name="logo" accept="image/*"
                                   class="campo-editorial w-full px-3 py-1.5 text-xs file:mr-3 file:border-0 file:bg-[#111111] dark:file:bg-[#F2F1ED] file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-white dark:file:text-[#111111]">
                            <?php if (!empty($comp['logo_path'])): ?>
                                <label class="inline-flex cursor-pointer items-center gap-1.5 text-[11px] texto-suave hover:texto-principal">
                                    <input type="checkbox" name="remove_logo" value="1" class="h-3.5 w-3.5 accent-[#D92B2B]">
                                    <span>Remover logo atual (voltar para inicial colorida)</span>
                                </label>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Bio / Descrição</label>
                            <input type="text" name="bio" value="<?= e($comp['bio']) ?>" class="campo-editorial w-full px-3 py-2 text-sm">
                        </div>

                        <div>
                            <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Diretrizes da Marca</label>
                            <textarea name="brand_notes" rows="2" class="campo-editorial w-full px-3 py-2 text-sm"><?= e($comp['brand_notes']) ?></textarea>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 border-t borda-fina pt-3">
                            <button type="submit" class="btn-primario px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                                Salvar Empresa
                            </button>

                            <button type="button"
                                    onclick='excluirEmpresa(<?= (int) $comp['id'] ?>, <?= json_encode($comp['name'], JSON_UNESCAPED_UNICODE) ?>, <?= $qtdPostsComp ?>)'
                                    <?= $totalEmpresas <= 1 ? 'disabled title="Mantenha pelo menos uma empresa ativa no sistema"' : 'title="Excluir empresa"' ?>
                                    class="inline-flex items-center gap-1.5 border border-red-700/35 px-3 py-2 text-xs font-semibold uppercase tracking-[0.08em] text-red-700 transition hover:bg-red-700 hover:text-white disabled:cursor-not-allowed disabled:opacity-40 dark:border-red-400/35 dark:text-red-400 dark:hover:bg-red-600 dark:hover:text-white">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                <span>Excluir</span>
                            </button>
                        </div>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>

        <div id="empresasBuscaVazia" class="hidden border borda-fina sup-card px-5 py-8 text-center text-xs texto-suave">
            Nenhuma empresa encontrada para o filtro digitado.
        </div>
    </section>

    <!-- ABA 2: USUÁRIOS E PERFIS -->
    <section id="adminPaneUsuarios" class="hidden border borda-fina sup-card">
        <div class="border-b borda-fina px-5 py-4">
            <h2 class="text-xs font-bold uppercase tracking-[0.14em]">Usuários e Perfis</h2>
            <p class="mt-0.5 text-xs texto-suave">Social Media (cria posts) • Gestor (aprova e pede ajustes) • Administrador (sistema)</p>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-[780px] w-full divide-y divide-neutral-900/15 dark:divide-neutral-100/15 text-left">
                <thead class="sup-base text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">
                    <tr>
                        <th class="px-4 py-3">Nome</th>
                        <th class="px-4 py-3">Usuário</th>
                        <th class="px-4 py-3">E-mail</th>
                        <th class="px-4 py-3">Perfil</th>
                        <th class="px-4 py-3">Nova Senha</th>
                        <th class="px-4 py-3 text-center">Ativo</th>
                        <th class="px-4 py-3">Ação</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-900/10 dark:divide-neutral-100/10">
                    <?php foreach ($usuarios as $u): ?>
                    <tr>
                        <td class="px-4 py-3"><input type="text" id="u_name_<?= (int) $u['id'] ?>" value="<?= e($u['name']) ?>" class="campo-editorial w-full px-2.5 py-1.5 text-xs"></td>
                        <td class="px-4 py-3"><input type="text" id="u_user_<?= (int) $u['id'] ?>" value="<?= e($u['username']) ?>" class="campo-editorial w-full px-2.5 py-1.5 text-xs"></td>
                        <td class="px-4 py-3"><input type="email" id="u_email_<?= (int) $u['id'] ?>" value="<?= e($u['email']) ?>" class="campo-editorial w-full px-2.5 py-1.5 text-xs"></td>
                        <td class="px-4 py-3">
                            <select id="u_role_<?= (int) $u['id'] ?>" class="campo-editorial w-full px-2.5 py-1.5 text-xs">
                                <option value="social_media" <?= $u['role'] === 'social_media' ? 'selected' : '' ?>>Social Media</option>
                                <option value="gestor" <?= $u['role'] === 'gestor' ? 'selected' : '' ?>>Gestor</option>
                                <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Administrador</option>
                            </select>
                        </td>
                        <td class="px-4 py-3"><input type="password" id="u_pass_<?= (int) $u['id'] ?>" placeholder="Manter atual" class="campo-editorial w-full px-2.5 py-1.5 text-xs"></td>
                        <td class="px-4 py-3 text-center"><input type="checkbox" id="u_active_<?= (int) $u['id'] ?>" class="h-4 w-4 accent-[#111111]" <?= (int) $u['active'] ? 'checked' : '' ?>></td>
                        <td class="px-4 py-3">
                            <button type="button" onclick="salvarUsuario(<?= (int) $u['id'] ?>)"
                                    class="btn-contorno px-3 py-1.5 text-[11px] font-semibold uppercase tracking-[0.06em]">
                                Salvar
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- ABA 3: CONFIGURAÇÕES DO SISTEMA -->
    <section id="adminPaneSistema" class="hidden border borda-fina sup-card p-5 sm:p-6">
        <h2 class="mb-5 border-b borda-fina pb-3 text-xs font-bold uppercase tracking-[0.14em]">Configurações Globais</h2>
        <form onsubmit="salvarConfiguracoes(event)" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Nome do Sistema</label>
                    <input type="text" name="agency_name" value="<?= e($systemSettings['agency_name'] ?? APP_NAME) ?>" required class="campo-editorial w-full px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Ano Padrão</label>
                    <input type="number" name="planning_year" min="2020" max="2050" value="<?= e($systemSettings['planning_year'] ?? date('Y')) ?>" class="campo-editorial num-tabular w-full px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Aviso no Dashboard</label>
                    <input type="text" name="approval_notice" value="<?= e($systemSettings['approval_notice'] ?? '') ?>" class="campo-editorial w-full px-3 py-2 text-sm">
                </div>
            </div>
            <button type="submit" class="btn-primario px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                Salvar Configurações
            </button>
        </form>
    </section>

    <!-- ABA 4: BANCO DE DADOS (ZONA DE PERIGO — EXCLUSIVO ADMIN) -->
    <section id="adminPaneBanco" class="hidden space-y-6">
        <!-- Resumo Atual do Banco -->
        <div class="grid grid-cols-2 divide-y divide-neutral-900/15 dark:divide-neutral-100/15 border borda-fina sup-card sm:grid-cols-4 sm:divide-x sm:divide-y-0">
            <div class="p-4">
                <div class="text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Motor / Tamanho</div>
                <div class="num-tabular mt-1.5 text-lg font-bold"><?= strtoupper(DB_DRIVER) ?> • <?= e($tamanhoDbKb) ?></div>
            </div>
            <div class="p-4">
                <div class="text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Posts Registrados</div>
                <div class="num-tabular mt-1.5 text-lg font-bold"><?= $totalPostsDb ?></div>
            </div>
            <div class="p-4">
                <div class="text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Imagens Anexadas</div>
                <div class="num-tabular mt-1.5 text-lg font-bold"><?= $totalImgsDb ?></div>
            </div>
            <div class="p-4">
                <div class="text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Comentários</div>
                <div class="num-tabular mt-1.5 text-lg font-bold"><?= $totalComDb ?></div>
            </div>
        </div>

        <div class="grid grid-cols-1 divide-y divide-neutral-900/15 dark:divide-neutral-100/15 border border-red-700/35 sup-card lg:grid-cols-2 lg:divide-x lg:divide-y-0">
            <!-- Opção 1: Limpar apenas Posts -->
            <div class="space-y-4 p-5 sm:p-6">
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-[0.14em] text-amber-700 dark:text-amber-400">Ação Irreversível</span>
                    <h3 class="mt-1 text-base font-bold">Limpar Apenas os Posts</h3>
                    <p class="mt-1 text-xs leading-relaxed texto-suave">
                        Apaga todos os posts, comentários e imagens enviadas, mas <strong>mantém as empresas cadastradas, os usuários e as configurações</strong>.
                    </p>
                </div>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <input type="text" id="confirmClearPostsInput" placeholder="Digite LIMPAR para confirmar"
                           class="campo-editorial flex-1 px-3 py-2 text-xs uppercase">
                    <button type="button" onclick="executarAcaoBanco('clear_posts', 'confirmClearPostsInput', 'LIMPAR')"
                            class="border border-amber-700 bg-amber-700 px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em] text-white transition hover:bg-amber-800">
                        Limpar Posts
                    </button>
                </div>
            </div>

            <!-- Opção 2: Excluir Banco de Dados Completo -->
            <div class="space-y-4 p-5 sm:p-6">
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#D92B2B]">Zona de Perigo • Exclusivo Admin</span>
                    <h3 class="mt-1 text-base font-bold">Excluir Banco de Dados Completo</h3>
                    <p class="mt-1 text-xs leading-relaxed texto-suave">
                        Remove completamente o banco de dados (<?= DB_DRIVER === 'sqlite' ? 'arquivo <code>data/postagens.sqlite</code>' : 'todas as tabelas MySQL' ?>), apaga mídias enviadas e encerra sua sessão. No próximo acesso o banco é recriado do zero.
                    </p>
                </div>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <input type="text" id="confirmDropDbInput" placeholder="Digite EXCLUIR para confirmar"
                           class="campo-editorial flex-1 px-3 py-2 text-xs uppercase">
                    <button type="button" onclick="executarAcaoBanco('drop_database', 'confirmDropDbInput', 'EXCLUIR')"
                            class="border border-[#D92B2B] bg-[#D92B2B] px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em] text-white transition hover:bg-red-800">
                        Excluir Banco
                    </button>
                </div>
            </div>
        </div>
    </section>
</div>

<script>
function trocarAbaAdmin(aba) {
    const mapa = {
        empresas: { btn: 'adminTabBtnEmpresas', pane: 'adminPaneEmpresas', danger: false },
        usuarios: { btn: 'adminTabBtnUsuarios', pane: 'adminPaneUsuarios', danger: false },
        sistema:  { btn: 'adminTabBtnSistema',  pane: 'adminPaneSistema',  danger: false },
        banco:    { btn: 'adminTabBtnBanco',    pane: 'adminPaneBanco',    danger: true  },
    };
    Object.keys(mapa).forEach(nome => {
        const ativo = nome === aba;
        const item = mapa[nome];
        const btn = document.getElementById(item.btn);
        const pane = document.getElementById(item.pane);
        if (pane) pane.classList.toggle('hidden', !ativo);
        if (btn) {
            if (item.danger) {
                btn.className = ativo
                    ? 'shrink-0 border-b-2 border-[#D92B2B] pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] text-[#D92B2B]'
                    : 'shrink-0 border-b-2 border-transparent pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] text-red-600 dark:text-red-400';
            } else {
                btn.className = ativo
                    ? 'shrink-0 border-b-2 border-[#111111] dark:border-[#F2F1ED] pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] texto-principal'
                    : 'shrink-0 border-b-2 border-transparent pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] texto-suave hover:texto-principal';
            }
        }
    });
}

/** Executa limpeza dos posts ou exclusão total do banco (exclusivo Admin). */
async function executarAcaoBanco(acao, inputId, palavraEsperada) {
    const valor = (document.getElementById(inputId)?.value || '').trim().toUpperCase();
    if (valor !== palavraEsperada) {
        App.toast(`Digite ${palavraEsperada} no campo de confirmação para prosseguir.`, 'erro');
        document.getElementById(inputId)?.focus();
        return;
    }

    const msgFinal = acao === 'drop_database'
        ? 'ATENÇÃO FINAL: Deseja realmente EXCLUIR todo o banco de dados? Esta ação não pode ser desfeita.'
        : 'Confirmar exclusão de TODOS os posts, comentários e imagens enviadas?';
    if (!confirm(msgFinal)) return;

    try {
        const res = await fetch(`${window.APP_CONFIG.baseUrl}/api/database_admin.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                csrf_token: window.APP_CONFIG.csrfToken,
                action: acao,
                confirm_text: valor,
            }),
        });
        const data = await res.json();
        if (!data.ok) {
            App.toast(data.error || 'Erro ao executar operação.', 'erro');
            return;
        }
        App.toast(data.message || 'Operação concluída!', 'sucesso');
        if (data.redirect) {
            setTimeout(() => { window.location.href = data.redirect; }, 700);
        } else {
            setTimeout(() => window.location.reload(), 700);
        }
    } catch (err) {
        App.toast('Falha ao conectar ao servidor.', 'erro');
    }
}

function toggleFormNovaEmpresa(forcarEstado) {
    const painel = document.getElementById('painelNovaEmpresa');
    if (!painel) return;
    const abrir = typeof forcarEstado === 'boolean' ? forcarEstado : painel.classList.contains('hidden');
    painel.classList.toggle('hidden', !abrir);
    if (abrir) {
        painel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        painel.querySelector('input[name="name"]')?.focus();
    }
}

function atualizarPreviewNovaEmpresa() {
    const form = document.getElementById('formNovaEmpresa');
    const box = document.getElementById('novaEmpresaPreviewLogo');
    if (!form || !box || box.querySelector('img')) return;
    const nome = (form.querySelector('input[name="name"]')?.value || '').trim();
    const cor = form.querySelector('input[name="primary_color"]')?.value || '#1877F2';
    box.style.background = cor;
    box.textContent = nome ? nome.charAt(0).toUpperCase() : '+';
}

function previewLogoArquivoNovaEmpresa(input) {
    const box = document.getElementById('novaEmpresaPreviewLogo');
    if (!box) return;
    const arq = input.files && input.files[0];
    if (!arq) {
        box.innerHTML = '';
        atualizarPreviewNovaEmpresa();
        return;
    }
    const url = URL.createObjectURL(arq);
    box.innerHTML = `<img src="${url}" alt="" class="h-full w-full object-cover">`;
}

function filtrarEmpresasAdmin(termo) {
    const q = String(termo || '').trim().toLowerCase();
    const cards = Array.from(document.querySelectorAll('[data-company-card="1"]'));
    let visiveis = 0;
    cards.forEach(card => {
        const hay = card.getAttribute('data-search') || '';
        const ok = !q || hay.includes(q);
        card.classList.toggle('hidden', !ok);
        if (ok) visiveis++;
    });
    const grid = document.getElementById('gridEmpresasAdmin');
    const vazio = document.getElementById('empresasBuscaVazia');
    const cont = document.getElementById('contadorEmpresasAdmin');
    if (grid) grid.classList.toggle('hidden', visiveis === 0);
    if (vazio) vazio.classList.toggle('hidden', visiveis > 0);
    if (cont) cont.textContent = `${visiveis} de ${cards.length} empresa(s)`;
}

async function criarEmpresa(e) {
    e.preventDefault();
    const btn = document.getElementById('btnCriarEmpresaSubmit');
    if (btn) { btn.disabled = true; btn.textContent = 'Cadastrando...'; }
    try {
        const fd = new FormData(e.target);
        fd.append('csrf_token', window.APP_CONFIG.csrfToken);
        fd.append('action', 'create_company');

        const res = await fetch(`${window.APP_CONFIG.baseUrl}/api/companies.php`, { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.ok) {
            App.toast(data.error || 'Erro ao cadastrar empresa.', 'erro');
            return;
        }
        App.toast(data.message || 'Empresa cadastrada!', 'sucesso');
        setTimeout(() => window.location.reload(), 600);
    } catch (err) {
        App.toast('Falha ao conectar ao servidor.', 'erro');
    } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Cadastrar Empresa'; }
    }
}

async function salvarEmpresa(e, empresaId) {
    e.preventDefault();
    const fd = new FormData(e.target);
    fd.append('csrf_token', window.APP_CONFIG.csrfToken);
    fd.append('action', 'update_company');
    fd.append('id', String(empresaId));

    try {
        const res = await fetch(`${window.APP_CONFIG.baseUrl}/api/companies.php`, { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.ok) {
            App.toast(data.error || 'Erro ao atualizar empresa.', 'erro');
            return;
        }
        App.toast(data.message, 'sucesso');
        if (window.AutoSheetsSync) AutoSheetsSync.notifyLocalChange();
        setTimeout(() => window.location.reload(), 650);
    } catch (err) {
        App.toast('Falha ao atualizar empresa.', 'erro');
    }
}

async function excluirEmpresa(empresaId, nomeEmpresa, qtdPosts) {
    const avisoPosts = qtdPosts > 0
        ? `\n\nATENÇÃO: Esta empresa possui ${qtdPosts} post(s) cadastrado(s), que também serão excluídos junto com suas imagens e comentários.`
        : '';
    if (!confirm(`Deseja realmente excluir a empresa "${nomeEmpresa}"?${avisoPosts}`)) {
        return;
    }

    const fd = new FormData();
    fd.append('csrf_token', window.APP_CONFIG.csrfToken);
    fd.append('action', 'delete_company');
    fd.append('id', String(empresaId));

    try {
        const res = await fetch(`${window.APP_CONFIG.baseUrl}/api/companies.php`, { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.ok) {
            App.toast(data.error || 'Erro ao excluir empresa.', 'erro');
            return;
        }
        App.toast(data.message || 'Empresa excluída!', 'sucesso');
        if (window.AutoSheetsSync) AutoSheetsSync.notifyLocalChange();
        setTimeout(() => window.location.reload(), 650);
    } catch (err) {
        App.toast('Falha ao excluir empresa.', 'erro');
    }
}

async function salvarConfiguracoes(e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    fd.append('csrf_token', window.APP_CONFIG.csrfToken);
    fd.append('action', 'update_settings');

    const res = await fetch(`${window.APP_CONFIG.baseUrl}/api/companies.php`, { method: 'POST', body: fd });
    const data = await res.json();
    if (!data.ok) {
        App.toast(data.error || 'Erro ao salvar configurações.', 'erro');
        return;
    }
    App.toast(data.message, 'sucesso');
}

async function salvarUsuario(userId) {
    const fd = new FormData();
    fd.append('csrf_token', window.APP_CONFIG.csrfToken);
    fd.append('action', 'update');
    fd.append('id', String(userId));
    fd.append('name', document.getElementById(`u_name_${userId}`).value);
    fd.append('username', document.getElementById(`u_user_${userId}`).value);
    fd.append('email', document.getElementById(`u_email_${userId}`).value);
    fd.append('role', document.getElementById(`u_role_${userId}`).value);
    fd.append('password', document.getElementById(`u_pass_${userId}`).value);
    fd.append('active', document.getElementById(`u_active_${userId}`).checked ? '1' : '0');

    const res = await fetch(`${window.APP_CONFIG.baseUrl}/api/users.php`, { method: 'POST', body: fd });
    const data = await res.json();
    if (!data.ok) {
        App.toast(data.error || 'Erro ao atualizar usuário.', 'erro');
        return;
    }
    App.toast(data.message, 'sucesso');
    document.getElementById(`u_pass_${userId}`).value = '';
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
