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
$pageSubtitle = 'Gerenciamento das 4 empresas, usuários e configurações globais';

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
?>

<div class="space-y-7">
    <!-- Abas Internas -->
    <div class="flex gap-6 border-b borda-fina">
        <button type="button" id="adminTabBtnEmpresas" onclick="trocarAbaAdmin('empresas')"
                class="border-b-2 border-[#111111] dark:border-[#F2F1ED] pb-2.5 text-xs font-semibold uppercase tracking-[0.12em]">
            As 4 Empresas
        </button>
        <button type="button" id="adminTabBtnUsuarios" onclick="trocarAbaAdmin('usuarios')"
                class="border-b-2 border-transparent pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] texto-suave hover:texto-principal">
            Usuários &amp; Perfis
        </button>
        <button type="button" id="adminTabBtnSistema" onclick="trocarAbaAdmin('sistema')"
                class="border-b-2 border-transparent pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] texto-suave hover:texto-principal">
            Configurações
        </button>
    </div>

    <!-- ABA 1: AS 4 EMPRESAS (com logos) -->
    <section id="adminPaneEmpresas" class="grid grid-cols-1 divide-y divide-neutral-900/15 dark:divide-neutral-100/15 border borda-fina sup-card xl:grid-cols-2 xl:divide-y-0">
        <?php foreach ($companies as $idx => $comp): ?>
            <?php
                $niver = calculateCompanyBirthday($comp, $anoAtual);
                $bordaTopo = $idx >= 2 ? 'xl:border-t xl:borda-fina' : '';
                $bordaEsq = ($idx % 2 === 1) ? 'xl:border-l xl:borda-fina' : '';
            ?>
            <div class="p-5 sm:p-6 <?= $bordaTopo ?> <?= $bordaEsq ?>">
                <div class="mb-5 flex items-center justify-between gap-3 border-b borda-fina pb-3.5">
                    <div class="flex min-w-0 items-center gap-3">
                        <?php if (!empty($comp['logo_path'])): ?>
                            <img src="<?= e(BASE_URL . '/' . $comp['logo_path']) ?>" alt="" class="h-9 w-9 shrink-0 rounded-sm object-cover">
                        <?php else: ?>
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-sm text-xs font-bold text-white" style="background: <?= e($comp['primary_color']) ?>;">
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
                    <span class="num-tabular text-xs texto-suave">0<?= (int) $comp['id'] ?></span>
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

                    <div>
                        <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Logo / Avatar (opcional)</label>
                        <input type="file" name="logo" accept="image/*"
                               class="campo-editorial w-full px-3 py-1.5 text-xs file:mr-3 file:border-0 file:bg-[#111111] dark:file:bg-[#F2F1ED] file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-white dark:file:text-[#111111]">
                    </div>

                    <div>
                        <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Bio / Descrição</label>
                        <input type="text" name="bio" value="<?= e($comp['bio']) ?>" class="campo-editorial w-full px-3 py-2 text-sm">
                    </div>

                    <div>
                        <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Diretrizes da Marca</label>
                        <textarea name="brand_notes" rows="2" class="campo-editorial w-full px-3 py-2 text-sm"><?= e($comp['brand_notes']) ?></textarea>
                    </div>

                    <div class="pt-1">
                        <button type="submit" class="btn-primario px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                            Salvar Empresa
                        </button>
                    </div>
                </form>
            </div>
        <?php endforeach; ?>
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
</div>

<script>
function trocarAbaAdmin(aba) {
    const mapa = {
        empresas: { btn: 'adminTabBtnEmpresas', pane: 'adminPaneEmpresas' },
        usuarios: { btn: 'adminTabBtnUsuarios', pane: 'adminPaneUsuarios' },
        sistema:  { btn: 'adminTabBtnSistema',  pane: 'adminPaneSistema' },
    };
    Object.keys(mapa).forEach(nome => {
        const ativo = nome === aba;
        const btn = document.getElementById(mapa[nome].btn);
        const pane = document.getElementById(mapa[nome].pane);
        if (pane) pane.classList.toggle('hidden', !ativo);
        if (btn) {
            btn.className = ativo
                ? 'border-b-2 border-[#111111] dark:border-[#F2F1ED] pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] texto-principal'
                : 'border-b-2 border-transparent pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] texto-suave hover:texto-principal';
        }
    });
}

async function salvarEmpresa(e, empresaId) {
    e.preventDefault();
    const fd = new FormData(e.target);
    fd.append('csrf_token', window.APP_CONFIG.csrfToken);
    fd.append('action', 'update_company');
    fd.append('id', String(empresaId));

    const res = await fetch(`${window.APP_CONFIG.baseUrl}/api/companies.php`, { method: 'POST', body: fd });
    const data = await res.json();
    if (!data.ok) {
        App.toast(data.error || 'Erro ao atualizar empresa.', 'erro');
        return;
    }
    App.toast(data.message, 'sucesso');
    setTimeout(() => window.location.reload(), 600);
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
