<?php
/**
 * Cabeçalho Global com Abas no Topo, Logos das Empresas, Ícones Minimalistas,
 * Alternador de Modo Claro/Escuro e Menu Retrátil Lateral para Celulares.
 */
$currentUser = $currentUser ?? requireAuth();
$companies = $companies ?? getAllCompanies();
$systemSettings = $systemSettings ?? getSystemSettings();
$activePage = $activePage ?? 'dashboard';
$activeCompanyId = $activeCompanyId ?? 0;
$pageTitle = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? '';
$tituloApp = 'Planner';
?>
<!DOCTYPE html>
<html lang="pt-BR" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e($tituloApp) ?></title>
    <!-- Aplica tema salvo (claro/escuro) antes da renderização para evitar piscar -->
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
    </script>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/tailwind.css?v=<?= (int) @filemtime(BASE_PATH . '/assets/css/tailwind.css') ?>">
    <script>
        // Dados globais da sessão e das 4 empresas
        window.APP_CONFIG = {
            baseUrl: <?= json_encode(BASE_URL) ?>,
            csrfToken: <?= json_encode(csrfToken()) ?>,
            user: <?= json_encode([
                'id' => (int) $currentUser['id'],
                'name' => $currentUser['name'],
                'role' => $currentUser['role'],
                'canCreate' => canCreatePosts($currentUser),
                'canApprove' => canApprovePosts($currentUser),
                'canAdmin' => canManageSystem($currentUser),
            ], JSON_UNESCAPED_UNICODE) ?>,
            companies: <?= json_encode($companies, JSON_UNESCAPED_UNICODE) ?>,
            activePage: <?= json_encode($activePage) ?>,
            googleSheets: <?= json_encode([
                'autoSync' => ($systemSettings['gsheets_auto_sync'] ?? '0') === '1',
                'interval' => max(10, (int) ($systemSettings['gsheets_sync_interval'] ?? 15)),
                'hasPull' => trim((string) ($systemSettings['gsheets_url'] ?? '')) !== '',
                'hasPush' => trim((string) ($systemSettings['gsheets_webhook_url'] ?? '')) !== '',
                'lastSync' => (string) ($systemSettings['gsheets_last_sync'] ?? ''),
            ], JSON_UNESCAPED_UNICODE) ?>
        };

        /** Alterna entre modo claro e modo escuro salvando a preferência no navegador. */
        function alternarTema() {
            const escuro = document.documentElement.classList.toggle('dark');
            try {
                localStorage.setItem('planner_tema', escuro ? 'dark' : 'light');
            } catch (e) {}
        }

        /** Abre ou recolhe o menu retrátil lateral em dispositivos móveis. */
        function alternarGavetaMobile(forcarFechar = false) {
            const gaveta = document.getElementById('gavetaMobile');
            const fundo = document.getElementById('fundoGavetaMobile');
            const botao = document.getElementById('btnMenuMobile');
            if (!gaveta || !fundo) return;

            const aberta = !gaveta.classList.contains('translate-x-full');
            const proximo = forcarFechar ? false : !aberta;

            if (proximo) {
                fundo.classList.remove('hidden');
                requestAnimationFrame(() => {
                    fundo.classList.remove('opacity-0');
                    gaveta.classList.remove('translate-x-full');
                });
                document.body.classList.add('overflow-hidden');
            } else {
                fundo.classList.add('opacity-0');
                gaveta.classList.add('translate-x-full');
                document.body.classList.remove('overflow-hidden');
                setTimeout(() => fundo.classList.add('hidden'), 240);
            }
            if (botao) botao.setAttribute('aria-expanded', proximo ? 'true' : 'false');
        }

        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') alternarGavetaMobile(true);
        });
    </script>
</head>
<body class="min-h-full sup-base texto-principal antialiased">

<!-- Fundo do Menu Retrátil Mobile -->
<div id="fundoGavetaMobile" onclick="alternarGavetaMobile(true)"
     class="fixed inset-0 z-40 hidden bg-black/45 opacity-0 backdrop-blur-[2px] transition-opacity duration-200 md:hidden"></div>

<!-- Menu Retrátil Lateral (Celular) -->
<aside id="gavetaMobile" aria-label="Menu retrátil"
       class="fixed inset-y-0 right-0 z-50 flex w-72 max-w-[85vw] translate-x-full flex-col border-l borda-fina sup-card transition-transform duration-300 ease-out md:hidden">
    <div class="flex h-14 items-center justify-between border-b borda-fina px-4">
        <div class="flex items-center gap-2">
            <span class="inline-block h-2.5 w-2.5 bg-[#D92B2B]"></span>
            <span class="text-xs font-bold uppercase tracking-[0.18em]">Menu</span>
        </div>
        <button type="button" onclick="alternarGavetaMobile(true)" aria-label="Fechar menu"
                class="flex h-8 w-8 items-center justify-center border borda-fina sup-base hover:borda-media">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </div>

    <div class="flex-1 space-y-6 overflow-y-auto px-4 py-5">
        <!-- Links principais -->
        <div>
            <p class="mb-2 text-[10px] font-semibold uppercase tracking-[0.14em] texto-suave">Geral</p>
            <div class="divide-y divide-neutral-900/10 dark:divide-neutral-100/10 border-y borda-fina">
                <a href="<?= e(BASE_URL) ?>/dashboard.php" class="flex items-center gap-3 py-2.5 text-sm font-medium <?= $activePage === 'dashboard' ? 'text-[#D92B2B] font-semibold' : '' ?>">
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
                    <span>Dashboard</span>
                </a>
                <a href="<?= e(BASE_URL) ?>/importar.php" class="flex items-center gap-3 py-2.5 text-sm font-medium <?= $activePage === 'importar' ? 'text-[#D92B2B] font-semibold' : '' ?>">
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 16V4"/><path d="M7 9l5-5 5 5"/><path d="M4 20h16"/></svg>
                    <span>Planilhas &amp; Sync</span>
                </a>
                <?php if (canManageSystem($currentUser)): ?>
                <a href="<?= e(BASE_URL) ?>/admin.php" class="flex items-center gap-3 py-2.5 text-sm font-medium <?= $activePage === 'admin' ? 'text-[#D92B2B] font-semibold' : '' ?>">
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><line x1="4" y1="6" x2="20" y2="6"/><circle cx="9" cy="6" r="2" fill="currentColor"/><line x1="4" y1="12" x2="20" y2="12"/><circle cx="15" cy="12" r="2" fill="currentColor"/><line x1="4" y1="18" x2="20" y2="18"/><circle cx="11" cy="18" r="2" fill="currentColor"/></svg>
                    <span>Empresas &amp; Sistema</span>
                </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- 4 Empresas com Logos -->
        <div>
            <p class="mb-2 text-[10px] font-semibold uppercase tracking-[0.14em] texto-suave">Planners</p>
            <div class="divide-y divide-neutral-900/10 dark:divide-neutral-100/10 border-y borda-fina">
                <?php foreach ($companies as $comp): ?>
                    <?php $ativa = ($activePage === 'planner' && (int) $activeCompanyId === (int) $comp['id']); ?>
                    <a href="<?= e(BASE_URL) ?>/planner.php?company_id=<?= (int) $comp['id'] ?>"
                       class="flex items-center gap-3 py-2.5 text-sm <?= $ativa ? 'font-bold' : 'font-medium texto-sec' ?>">
                        <?php if (!empty($comp['logo_path'])): ?>
                            <img src="<?= e(BASE_URL . '/' . $comp['logo_path']) ?>" alt="" class="h-6 w-6 shrink-0 rounded-sm object-cover">
                        <?php else: ?>
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center text-[11px] font-bold text-white" style="background: <?= e($comp['primary_color']) ?>;">
                                <?= e(mb_strtoupper(mb_substr($comp['name'], 0, 1))) ?>
                            </span>
                        <?php endif; ?>
                        <div class="min-w-0 flex-1">
                            <div class="truncate leading-tight"><?= e($comp['name']) ?></div>
                            <div class="truncate text-[11px] texto-suave"><?= e($comp['instagram_handle']) ?></div>
                        </div>
                        <?php if ($ativa): ?>
                            <span class="h-2 w-2 shrink-0" style="background: <?= e($comp['primary_color']) ?>;"></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Tema Claro/Escuro dentro da gaveta -->
        <div>
            <button type="button" onclick="alternarTema()"
                    class="btn-sutil flex w-full items-center justify-between px-3 py-2.5 text-xs font-semibold uppercase tracking-[0.08em]">
                <span class="flex items-center gap-2">
                    <svg class="hidden h-4 w-4 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
                    <svg class="block h-4 w-4 dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                    <span class="dark:hidden">Modo Escuro</span>
                    <span class="hidden dark:inline">Modo Claro</span>
                </span>
                <span class="texto-suave">Alternar</span>
            </button>
        </div>
    </div>

    <!-- Rodapé do Menu Retrátil -->
    <div class="border-t borda-fina sup-sutil p-4">
        <div class="mb-3">
            <div class="truncate text-xs font-semibold"><?= e($currentUser['name']) ?></div>
            <div class="text-[10px] uppercase tracking-[0.12em] texto-suave"><?= e(roleLabel($currentUser['role'])) ?></div>
        </div>
        <a href="<?= e(BASE_URL) ?>/logout.php"
           class="btn-contorno flex w-full items-center justify-center gap-2 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            <span>Sair</span>
        </a>
    </div>
</aside>

<div class="flex min-h-screen flex-col">
    <!-- Cabeçalho Fixo Superior -->
    <header class="sticky top-0 z-30 border-b borda-fina bg-[var(--fundo)]/95 backdrop-blur-sm">
        <!-- Linha 1: Marca "Planner", Ações e Tema -->
        <div class="mx-auto flex h-14 max-w-[1400px] items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
            <a href="<?= e(BASE_URL) ?>/dashboard.php" class="flex items-center gap-2.5">
                <span class="inline-block h-3 w-3 shrink-0 bg-[#D92B2B]" aria-hidden="true"></span>
                <span class="text-sm font-bold uppercase tracking-[0.18em]"><?= e($tituloApp) ?></span>
            </a>

            <div class="flex items-center gap-2 sm:gap-3">
                <?php
                    $gsAutoAtivoHeader = ($systemSettings['gsheets_auto_sync'] ?? '0') === '1'
                        && (trim((string) ($systemSettings['gsheets_url'] ?? '')) !== '' || trim((string) ($systemSettings['gsheets_webhook_url'] ?? '')) !== '');
                    $gsLastSyncHeader = (string) ($systemSettings['gsheets_last_sync'] ?? '');
                ?>
                <button type="button"
                        id="topAutoSyncPill"
                        onclick="window.AutoSheetsSync && AutoSheetsSync.syncNow()"
                        title="<?= $gsLastSyncHeader !== '' ? 'Sincronização em tempo real ativa — última sync: ' . e($gsLastSyncHeader) . ' (clique para sincronizar agora)' : 'Sincronização em tempo real ativa (clique para sincronizar agora)' ?>"
                        class="<?= $gsAutoAtivoHeader ? 'inline-flex' : 'hidden' ?> items-center gap-1.5 border borda-fina sup-card px-2.5 py-1.5 text-[10px] font-semibold uppercase tracking-[0.1em] texto-sec transition hover:borda-media hover:texto-principal">
                    <span id="topAutoSyncDot" class="h-2 w-2 rounded-full bg-emerald-600 animate-pulse"></span>
                    <span id="topAutoSyncText" class="hidden sm:inline">Sheets Live</span>
                </button>

                <?php if (canCreatePosts($currentUser)): ?>
                    <button type="button"
                            onclick="PostModal.openNew(<?= (int) ($activeCompanyId ?: ($companies[0]['id'] ?? 1)) ?>)"
                            class="btn-primario inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.08em] sm:px-3.5">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        <span class="hidden sm:inline">Novo Post</span>
                        <span class="sm:hidden">Post</span>
                    </button>
                <?php endif; ?>

                <!-- Botão Alternador Modo Claro / Escuro -->
                <button type="button" onclick="alternarTema()" title="Alternar modo claro/escuro" aria-label="Alternar modo claro/escuro"
                        class="btn-sutil flex h-8 w-8 items-center justify-center">
                    <svg class="hidden h-4 w-4 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
                    <svg class="block h-4 w-4 dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </button>

                <!-- Conta do Usuário (Tablet e Desktop) -->
                <div class="hidden items-center gap-3 border-l borda-fina pl-3 md:flex">
                    <div class="text-right leading-tight">
                        <div class="max-w-[155px] truncate text-xs font-semibold"><?= e($currentUser['name']) ?></div>
                        <div class="text-[10px] uppercase tracking-[0.12em] texto-suave"><?= e(roleLabel($currentUser['role'])) ?></div>
                    </div>
                    <a href="<?= e(BASE_URL) ?>/logout.php" title="Sair" aria-label="Sair"
                       class="btn-sutil flex h-8 items-center gap-1.5 px-2.5 text-[11px] font-semibold uppercase tracking-[0.08em]">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                        <span class="hidden lg:inline">Sair</span>
                    </a>
                </div>

                <!-- Botão do Menu Retrátil no Celular (< md) -->
                <button type="button"
                        id="btnMenuMobile"
                        aria-expanded="false"
                        aria-controls="gavetaMobile"
                        onclick="alternarGavetaMobile()"
                        aria-label="Abrir menu"
                        class="btn-sutil flex h-8 w-8 items-center justify-center md:hidden">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><line x1="4" y1="7" x2="20" y2="7"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="17" x2="20" y2="17"/></svg>
                </button>
            </div>
        </div>

        <!-- Linha 2: Faixa de Abas com Logos das 4 Empresas e Ícones Minimalistas -->
        <div class="border-t borda-fina sup-card">
            <nav aria-label="Navegação por abas"
                 class="ocultar-scroll mx-auto flex max-w-[1400px] items-stretch gap-5 overflow-x-auto px-4 sm:gap-6 sm:px-6 lg:px-8">
                <?php $abaDash = ($activePage === 'dashboard'); ?>
                <a href="<?= e(BASE_URL) ?>/dashboard.php"
                   class="relative flex shrink-0 items-center gap-2 py-3 text-xs font-semibold uppercase tracking-[0.09em] transition <?= $abaDash ? 'texto-principal' : 'texto-suave hover:texto-principal' ?>">
                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
                    <span>Dashboard</span>
                    <?php if ($abaDash): ?>
                        <span class="absolute inset-x-0 bottom-0 h-[2px] bg-[#111111] dark:bg-[#F2F1ED]"></span>
                    <?php endif; ?>
                </a>

                <span class="my-3 w-px shrink-0 bg-neutral-900/15 dark:bg-neutral-100/15" aria-hidden="true"></span>

                <!-- Abas Individuais das 4 Empresas com suas Logos -->
                <?php foreach ($companies as $comp): ?>
                    <?php $abaEmpresa = ($activePage === 'planner' && (int) $activeCompanyId === (int) $comp['id']); ?>
                    <a href="<?= e(BASE_URL) ?>/planner.php?company_id=<?= (int) $comp['id'] ?>"
                       class="relative flex shrink-0 items-center gap-2 py-2.5 text-xs font-semibold transition <?= $abaEmpresa ? 'texto-principal' : 'texto-suave hover:texto-principal' ?>">
                        <?php if (!empty($comp['logo_path'])): ?>
                            <img src="<?= e(BASE_URL . '/' . $comp['logo_path']) ?>" alt="" class="h-5 w-5 shrink-0 rounded-[3px] object-cover">
                        <?php else: ?>
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-[3px] text-[10px] font-bold text-white" style="background: <?= e($comp['primary_color']) ?>;">
                                <?= e(mb_strtoupper(mb_substr($comp['name'], 0, 1))) ?>
                            </span>
                        <?php endif; ?>
                        <span><?= e($comp['name']) ?></span>
                        <?php if ($abaEmpresa): ?>
                            <span class="absolute inset-x-0 bottom-0 h-[2px]" style="background: <?= e($comp['primary_color']) ?>;"></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>

                <span class="my-3 hidden w-px shrink-0 bg-neutral-900/15 dark:bg-neutral-100/15 md:block" aria-hidden="true"></span>

                <?php $abaCsv = ($activePage === 'importar'); ?>
                <a href="<?= e(BASE_URL) ?>/importar.php"
                   class="relative hidden shrink-0 items-center gap-1.5 py-3 text-xs font-semibold uppercase tracking-[0.09em] transition md:flex <?= $abaCsv ? 'texto-principal' : 'texto-suave hover:texto-principal' ?>">
                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 16V4"/><path d="M7 9l5-5 5 5"/><path d="M4 20h16"/></svg>
                    <span>Planilhas &amp; Sync</span>
                    <?php if ($abaCsv): ?>
                        <span class="absolute inset-x-0 bottom-0 h-[2px] bg-[#D92B2B]"></span>
                    <?php endif; ?>
                </a>

                <?php if (canManageSystem($currentUser)): ?>
                    <?php $abaAdmin = ($activePage === 'admin'); ?>
                    <a href="<?= e(BASE_URL) ?>/admin.php"
                       class="relative hidden shrink-0 items-center gap-1.5 py-3 text-xs font-semibold uppercase tracking-[0.09em] transition md:flex <?= $abaAdmin ? 'texto-principal' : 'texto-suave hover:texto-principal' ?>">
                        <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><line x1="4" y1="6" x2="20" y2="6"/><circle cx="9" cy="6" r="2" fill="currentColor"/><line x1="4" y1="12" x2="20" y2="12"/><circle cx="15" cy="12" r="2" fill="currentColor"/><line x1="4" y1="18" x2="20" y2="18"/><circle cx="11" cy="18" r="2" fill="currentColor"/></svg>
                        <span>Empresas &amp; Sistema</span>
                        <?php if ($abaAdmin): ?>
                            <span class="absolute inset-x-0 bottom-0 h-[2px] bg-[#D92B2B]"></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <!-- Conteúdo Principal -->
    <main class="mx-auto w-full max-w-[1400px] flex-1 px-4 py-7 sm:px-6 lg:px-8">
        <div class="mb-7 flex flex-wrap items-end justify-between gap-3 border-b borda-fina pb-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight sm:text-3xl"><?= e($pageTitle) ?></h1>
                <?php if ($pageSubtitle !== ''): ?>
                    <p class="mt-1 text-xs texto-suave sm:text-sm"><?= e($pageSubtitle) ?></p>
                <?php endif; ?>
            </div>
        </div>
