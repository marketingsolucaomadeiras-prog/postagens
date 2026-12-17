<?php
/**
 * Planner Exclusivo por Empresa — Minimalismo + Construtivismo (Claro e Escuro).
 * Exibe a logo da empresa, ícones minimalistas e grade limpa de planejamento anual/mensal/semanal.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$currentUser = requireAuth();
$companies = getAllCompanies();
$systemSettings = getSystemSettings();

if (empty($companies)) {
    exit('Nenhuma empresa cadastrada.');
}

$companyId = isset($_GET['company_id']) ? (int) $_GET['company_id'] : (int) $companies[0]['id'];
$company = getCompanyById($companyId);
if (!$company) {
    $company = $companies[0];
    $companyId = (int) $company['id'];
}

$ano = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');
$mes = isset($_GET['month']) ? (int) $_GET['month'] : (int) date('n');
$visaoParam = (string) ($_GET['view'] ?? 'month');
$visao = in_array($visaoParam, ['week', 'month', 'list'], true) ? $visaoParam : 'month';

$aniversario = calculateCompanyBirthday($company, $ano);

$activePage = 'planner';
$activeCompanyId = $companyId;
$pageTitle = $company['name'];
$pageSubtitle = $company['instagram_handle'] . ' • Planejamento anual exclusivo';

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
    <!-- Faixa da Marca com Logo -->
    <div class="flex flex-wrap items-center justify-between gap-4 border-b borda-fina pb-5">
        <div class="flex min-w-0 items-center gap-3.5">
            <?php if (!empty($company['logo_path'])): ?>
                <img src="<?= e(BASE_URL . '/' . $company['logo_path']) ?>" alt="<?= e($company['name']) ?>" class="h-11 w-11 shrink-0 rounded-sm object-cover">
            <?php else: ?>
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-sm text-sm font-bold text-white" style="background: <?= e($company['primary_color']) ?>;">
                    <?= e(mb_strtoupper(mb_substr($company['name'], 0, 1))) ?>
                </div>
            <?php endif; ?>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2 text-xs texto-suave">
                    <span class="font-semibold texto-principal"><?= e($company['instagram_handle']) ?></span>
                    <?php if (!empty($company['segment'])): ?>
                        <span>/</span>
                        <span><?= e($company['segment']) ?></span>
                    <?php endif; ?>
                    <span>/</span>
                    <span>Aniversário: <strong class="font-semibold texto-principal"><?= e($aniversario['anniversary_formatted']) ?></strong> (<?= $aniversario['age_in_year'] ?> anos)</span>
                </div>
                <?php if (!empty($company['brand_notes'])): ?>
                    <p class="mt-1 max-w-3xl text-xs texto-sec"><?= e($company['brand_notes']) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a id="plannerExportMonthBtn"
               href="<?= e(BASE_URL) ?>/api/export_csv.php?company_id=<?= $companyId ?>&year=<?= $ano ?>&month=<?= $mes ?>"
               class="btn-sutil inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.08em]">
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
                <span id="plannerExportMonthLabel">Exportar Mês</span>
            </a>
            <a id="plannerExportYearBtn"
               href="<?= e(BASE_URL) ?>/api/export_csv.php?company_id=<?= $companyId ?>&year=<?= $ano ?>&filter_year=1"
               class="btn-sutil inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.08em]">
                <span>Exportar Ano</span>
            </a>
            <?php if (canCreatePosts($currentUser)): ?>
                <a href="<?= e(BASE_URL) ?>/importar.php?company_id=<?= $companyId ?>"
                   class="btn-sutil inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.08em]">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 16V4"/><path d="M7 9l5-5 5 5"/><path d="M4 20h16"/></svg>
                    <span>Importar CSV</span>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Índice Anual (12 Meses) -->
    <div>
        <div class="mb-2 flex items-center justify-between gap-2">
            <div class="flex items-center gap-1.5">
                <button type="button" onclick="PlannerBoard.changeYear(-1)" aria-label="Ano anterior" class="btn-sutil flex h-7 w-7 items-center justify-center">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polyline points="15 18 9 12 15 6"/></svg>
                </button>
                <strong id="plannerYearDisplay" class="num-tabular px-2 text-sm font-bold"><?= $ano ?></strong>
                <button type="button" onclick="PlannerBoard.changeYear(1)" aria-label="Próximo ano" class="btn-sutil flex h-7 w-7 items-center justify-center">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polyline points="9 18 15 12 9 6"/></svg>
                </button>
            </div>
            <span class="text-[10px] font-semibold uppercase tracking-[0.14em] texto-suave">Índice Anual</span>
        </div>
        <div id="annualMonthsBar" class="ocultar-scroll flex border-y borda-fina sup-card overflow-x-auto xl:grid xl:grid-cols-12"></div>
    </div>

    <!-- Barra de Controle do Calendário + Filtros Expandidos -->
    <div class="space-y-3">
        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <div class="flex flex-wrap items-center gap-3">
                <div class="inline-flex border borda-media sup-card">
                    <button type="button" id="btnViewWeek" onclick="PlannerBoard.setView('week')" class="px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.06em] texto-suave">Semanal</button>
                    <button type="button" id="btnViewMonth" onclick="PlannerBoard.setView('month')" class="bg-[#111111] text-white dark:bg-[#F2F1ED] dark:text-[#111111] px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.06em]">Mensal</button>
                    <button type="button" id="btnViewList" onclick="PlannerBoard.setView('list')" class="px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.06em] texto-suave">Lista</button>
                </div>

                <!-- Escopo exclusivo da Visão Lista (Mês selecionado ou Ano inteiro) -->
                <div id="listScopeToggle" class="hidden border borda-fina sup-card">
                    <button type="button" id="btnListScopeMonth" onclick="PlannerBoard.setListScope('month')" class="bg-[#111111] text-white dark:bg-[#F2F1ED] dark:text-[#111111] px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-[0.06em]">Mês</button>
                    <button type="button" id="btnListScopeYear" onclick="PlannerBoard.setListScope('year')" class="px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-[0.06em] texto-suave">Ano Todo</button>
                </div>

                <div class="flex items-center gap-1">
                    <button type="button" onclick="PlannerBoard.navigate(-1)" aria-label="Período anterior" class="btn-sutil flex h-8 w-8 items-center justify-center">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polyline points="15 18 9 12 15 6"/></svg>
                    </button>
                    <button type="button" onclick="PlannerBoard.goToday()" class="btn-sutil h-8 px-3 text-xs font-semibold uppercase tracking-[0.06em]">Hoje</button>
                    <button type="button" onclick="PlannerBoard.navigate(1)" aria-label="Próximo período" class="btn-sutil flex h-8 w-8 items-center justify-center">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polyline points="9 18 15 12 9 6"/></svg>
                    </button>
                </div>

                <strong id="plannerPeriodTitle" class="text-sm font-bold tracking-tight sm:text-base"></strong>
            </div>

            <div class="flex items-center gap-2">
                <button type="button" id="btnLimparFiltrosPlanner" onclick="PlannerBoard.clearFilters()"
                        class="hidden text-[11px] font-semibold uppercase tracking-[0.08em] text-[#D92B2B] underline underline-offset-4">
                    Limpar filtros
                </button>
                <button type="button" onclick="document.getElementById('plannerFilterBar').classList.toggle('hidden')"
                        class="btn-sutil inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold md:hidden">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><line x1="4" y1="6" x2="20" y2="6"/><line x1="7" y1="12" x2="17" y2="12"/><line x1="10" y1="18" x2="14" y2="18"/></svg>
                    <span>Filtros</span>
                </button>
            </div>
        </div>

        <!-- Faixa Minimalista de Filtros do Planner -->
        <div id="plannerFilterBar" class="hidden grid-cols-1 gap-2.5 border-y borda-fina sup-card px-3.5 py-3 sm:grid-cols-2 md:grid lg:grid-cols-5">
            <div class="relative">
                <svg class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 texto-suave" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><line x1="20" y1="20" x2="16.65" y2="16.65"/></svg>
                <input type="search" id="filterSearch" oninput="PlannerBoard.applyFiltersDebounced()" placeholder="Buscar título ou copy..."
                       class="campo-editorial w-full py-1.5 pl-8 pr-2.5 text-xs">
            </div>

            <select id="filterStatus" onchange="PlannerBoard.applyFilters()" class="campo-editorial px-2.5 py-1.5 text-xs font-medium">
                <option value="all">Todos os status</option>
                <option value="aguardando_aprovacao">Em Aprovação</option>
                <option value="ajustes">Ajustes</option>
                <option value="aprovado">Aprovado</option>
                <option value="a_agendar">A Agendar (Liberado)</option>
                <option value="agendado">Agendado</option>
                <option value="planejado">Planejado</option>
                <option value="publicado">Publicado</option>
                <option value="idealizacao">Idealização</option>
            </select>

            <select id="filterApproval" onchange="PlannerBoard.applyFilters()" class="campo-editorial px-2.5 py-1.5 text-xs font-medium">
                <option value="all">Qualquer aprovação</option>
                <option value="pendente">Pendências (Copy ou Arte)</option>
                <option value="copy_pendente">Copy pendente</option>
                <option value="imagem_pendente">Arte pendente</option>
                <option value="ajustes">Com ajuste pedido</option>
                <option value="tudo_aprovado">Copy e Arte aprovadas</option>
            </select>

            <select id="filterType" onchange="PlannerBoard.applyFilters()" class="campo-editorial px-2.5 py-1.5 text-xs font-medium">
                <option value="all">Estático e Carrossel</option>
                <option value="estatico">Apenas Estático</option>
                <option value="carrossel">Apenas Carrossel</option>
            </select>

            <div>
                <input type="text" id="filterCampaign" list="plannerCampaignSuggestions" oninput="PlannerBoard.applyFiltersDebounced()" placeholder="Filtrar campanha..."
                       class="campo-editorial w-full px-2.5 py-1.5 text-xs">
                <datalist id="plannerCampaignSuggestions"></datalist>
            </div>
        </div>
    </div>

    <!-- Grade do Calendário -->
    <div id="plannerCalendarContainer"></div>

    <!-- Posts sem data definida -->
    <section id="unscheduledTray" class="hidden border-t borda-fina pt-5">
        <h3 class="mb-3 text-xs font-bold uppercase tracking-[0.14em]">Sem Data Definida — Idealização</h3>
        <div id="unscheduledList" class="flex flex-wrap gap-3"></div>
    </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    PlannerBoard.init({
        companyId: <?= (int) $companyId ?>,
        year: <?= (int) $ano ?>,
        month: <?= (int) $mes ?>,
        view: <?= json_encode($visao) ?>,
        birthdayMonth: <?= (int) $aniversario['anniversary_month'] ?>,
        birthdayDay: <?= (int) $aniversario['anniversary_day'] ?>,
        foundedYear: <?= (int) $aniversario['founded_year'] ?>
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
