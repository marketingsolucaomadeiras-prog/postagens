<?php
/**
 * Dashboard Editorial — Minimalismo + Construtivismo (Modo Claro e Escuro).
 *
 * Filtros disponíveis:
 * - Busca rápida (título, copy ou campanha)
 * - Empresa (Todas ou uma das 4 empresas)
 * - Período (Esta semana, Próximos 7 dias, Este mês, Mês específico, Todo o ano, Sem data)
 * - Status geral (também clicável diretamente na faixa de indicadores)
 * - Aprovação granular (Copy pendente, Arte pendente, Pendências, Com ajuste, Tudo aprovado)
 * - Tipo de post (Estático ou Carrossel)
 * - Campanha (lista dinâmica das campanhas cadastradas)
 * - Ordenação (Data crescente, Data decrescente, Atualizados recentemente)
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$currentUser = requireAuth();
$pdo = getDB();
$companies = getAllCompanies();
$systemSettings = getSystemSettings();

// Mapa rápido de empresas por ID
$empresasPorId = [];
foreach ($companies as $c) {
    $empresasPorId[(int) $c['id']] = $c;
}

// =========================================================================
// LEITURA E SANITIZAÇÃO DOS FILTROS (GET)
// =========================================================================
$anoSelecionado = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');
if ($anoSelecionado < 2020 || $anoSelecionado > 2050) {
    $anoSelecionado = (int) date('Y');
}

$filtroEmpresaId = isset($_GET['company_id']) && $_GET['company_id'] !== '' ? (int) $_GET['company_id'] : 0;
if ($filtroEmpresaId > 0 && !isset($empresasPorId[$filtroEmpresaId])) {
    $filtroEmpresaId = 0;
}

$periodosValidos = ['week', 'next7', 'month', 'custom_month', 'year', 'unscheduled'];
$filtroPeriodo = trim((string) ($_GET['period'] ?? 'week'));
if (!in_array($filtroPeriodo, $periodosValidos, true)) {
    $filtroPeriodo = 'week';
}

$filtroMes = isset($_GET['month']) ? (int) $_GET['month'] : (int) date('n');
if ($filtroMes < 1 || $filtroMes > 12) {
    $filtroMes = (int) date('n');
}

$statusValidos = ['all', 'idealizacao', 'aguardando_aprovacao', 'ajustes', 'aprovado', 'a_agendar', 'agendado', 'planejado', 'publicado'];
$filtroStatus = trim((string) ($_GET['status'] ?? 'all'));
if (!in_array($filtroStatus, $statusValidos, true)) {
    $filtroStatus = 'all';
}

$aprovacoesValidas = ['all', 'pendente', 'copy_pendente', 'imagem_pendente', 'ajustes', 'tudo_aprovado'];
$filtroAprovacao = trim((string) ($_GET['approval'] ?? 'all'));
if (!in_array($filtroAprovacao, $aprovacoesValidas, true)) {
    $filtroAprovacao = 'all';
}

$tiposValidos = ['all', 'estatico', 'carrossel'];
$filtroTipo = trim((string) ($_GET['post_type'] ?? 'all'));
if (!in_array($filtroTipo, $tiposValidos, true)) {
    $filtroTipo = 'all';
}

$filtroCampanha = trim((string) ($_GET['campaign'] ?? ''));
$filtroBusca = trim((string) ($_GET['q'] ?? ''));

$ordensValidas = ['date_asc', 'date_desc', 'updated_desc'];
$filtroOrdem = trim((string) ($_GET['sort'] ?? 'date_asc'));
if (!in_array($filtroOrdem, $ordensValidas, true)) {
    $filtroOrdem = 'date_asc';
}

// =========================================================================
// CÁLCULO DO PERÍODO SELECIONADO
// =========================================================================
$hoje = new DateTimeImmutable('today');
$diaSemana = (int) $hoje->format('w');
$inicioSemana = $hoje->modify("-{$diaSemana} days");
$fimSemana = $inicioSemana->modify('+6 days');
$mesesPt = monthNamesPt();

$tituloSecaoPosts = 'Posts da Semana';
$subtituloSecaoPosts = sprintf('%s a %s', $inicioSemana->format('d/m'), $fimSemana->format('d/m/Y'));

// Monta a consulta dinâmica dos posts com todos os filtros combinados
$wherePosts = [];
$paramsPosts = [];

switch ($filtroPeriodo) {
    case 'week':
        $wherePosts[] = '(p.scheduled_at >= :dt_ini AND p.scheduled_at <= :dt_fim)';
        $paramsPosts['dt_ini'] = $inicioSemana->format('Y-m-d') . ' 00:00:00';
        $paramsPosts['dt_fim'] = $fimSemana->format('Y-m-d') . ' 23:59:59';
        $tituloSecaoPosts = 'Posts da Semana';
        $subtituloSecaoPosts = sprintf('%s a %s', $inicioSemana->format('d/m'), $fimSemana->format('d/m/Y'));
        break;

    case 'next7':
        $fim7 = $hoje->modify('+7 days');
        $wherePosts[] = '(p.scheduled_at >= :dt_ini AND p.scheduled_at <= :dt_fim)';
        $paramsPosts['dt_ini'] = $hoje->format('Y-m-d') . ' 00:00:00';
        $paramsPosts['dt_fim'] = $fim7->format('Y-m-d') . ' 23:59:59';
        $tituloSecaoPosts = 'Próximos 7 Dias';
        $subtituloSecaoPosts = sprintf('%s a %s', $hoje->format('d/m'), $fim7->format('d/m/Y'));
        break;

    case 'month':
        $mesAtual = (int) $hoje->format('n');
        $anoAtual = (int) $hoje->format('Y');
        $ultimoDia = (int) $hoje->format('t');
        $wherePosts[] = '(p.scheduled_at >= :dt_ini AND p.scheduled_at <= :dt_fim)';
        $paramsPosts['dt_ini'] = sprintf('%04d-%02d-01 00:00:00', $anoAtual, $mesAtual);
        $paramsPosts['dt_fim'] = sprintf('%04d-%02d-%02d 23:59:59', $anoAtual, $mesAtual, $ultimoDia);
        $tituloSecaoPosts = 'Posts de ' . $mesesPt[$mesAtual];
        $subtituloSecaoPosts = sprintf('%s de %d', $mesesPt[$mesAtual], $anoAtual);
        break;

    case 'custom_month':
        $refMes = new DateTimeImmutable(sprintf('%04d-%02d-01', $anoSelecionado, $filtroMes));
        $ultimoDia = (int) $refMes->format('t');
        $wherePosts[] = '(p.scheduled_at >= :dt_ini AND p.scheduled_at <= :dt_fim)';
        $paramsPosts['dt_ini'] = sprintf('%04d-%02d-01 00:00:00', $anoSelecionado, $filtroMes);
        $paramsPosts['dt_fim'] = sprintf('%04d-%02d-%02d 23:59:59', $anoSelecionado, $filtroMes, $ultimoDia);
        $tituloSecaoPosts = 'Posts de ' . $mesesPt[$filtroMes];
        $subtituloSecaoPosts = sprintf('%s de %d', $mesesPt[$filtroMes], $anoSelecionado);
        break;

    case 'year':
        $wherePosts[] = '(p.scheduled_at LIKE :ano_like OR p.scheduled_at IS NULL)';
        $paramsPosts['ano_like'] = sprintf('%04d-%%', $anoSelecionado);
        $tituloSecaoPosts = 'Todos os Posts de ' . $anoSelecionado;
        $subtituloSecaoPosts = 'Inclui posts agendados no ano e itens em Idealização sem data';
        break;

    case 'unscheduled':
        $wherePosts[] = 'p.scheduled_at IS NULL';
        $tituloSecaoPosts = 'Posts Sem Data (Idealização)';
        $subtituloSecaoPosts = 'Aguardando definição de dia e horário';
        break;
}

if ($filtroEmpresaId > 0) {
    $wherePosts[] = 'p.company_id = :cid';
    $paramsPosts['cid'] = $filtroEmpresaId;
}

if ($filtroStatus !== 'all') {
    $wherePosts[] = 'p.status = :status';
    $paramsPosts['status'] = $filtroStatus;
}

if ($filtroTipo !== 'all') {
    $wherePosts[] = 'p.post_type = :post_type';
    $paramsPosts['post_type'] = $filtroTipo;
}

if ($filtroAprovacao === 'pendente') {
    $wherePosts[] = "(p.copy_status = 'pendente' OR p.image_status = 'pendente')";
} elseif ($filtroAprovacao === 'copy_pendente') {
    $wherePosts[] = "p.copy_status = 'pendente'";
} elseif ($filtroAprovacao === 'imagem_pendente') {
    $wherePosts[] = "p.image_status = 'pendente'";
} elseif ($filtroAprovacao === 'ajustes') {
    $wherePosts[] = "(p.copy_status = 'alteracao_solicitada' OR p.image_status = 'alteracao_solicitada')";
} elseif ($filtroAprovacao === 'tudo_aprovado') {
    $wherePosts[] = "(p.copy_status = 'aprovado' AND p.image_status = 'aprovado')";
}

if ($filtroCampanha !== '') {
    $wherePosts[] = 'p.campaign = :campaign';
    $paramsPosts['campaign'] = $filtroCampanha;
}

if ($filtroBusca !== '') {
    $wherePosts[] = '(LOWER(p.title) LIKE :busca OR LOWER(p.copy) LIKE :busca OR LOWER(p.campaign) LIKE :busca)';
    $paramsPosts['busca'] = '%' . mb_strtolower($filtroBusca, 'UTF-8') . '%';
}

$orderBySql = match ($filtroOrdem) {
    'date_desc' => 'CASE WHEN p.scheduled_at IS NULL THEN 1 ELSE 0 END, p.scheduled_at DESC, p.id DESC',
    'updated_desc' => 'p.updated_at DESC, p.id DESC',
    default => 'CASE WHEN p.scheduled_at IS NULL THEN 1 ELSE 0 END, p.scheduled_at ASC, p.id ASC',
};

$sqlPosts = '
    SELECT p.*, c.name AS company_name, c.instagram_handle, c.primary_color AS company_color, c.logo_path AS company_logo
    FROM posts p
    JOIN companies c ON c.id = p.company_id
';
if ($wherePosts) {
    $sqlPosts .= ' WHERE ' . implode(' AND ', $wherePosts);
}
$sqlPosts .= ' ORDER BY ' . $orderBySql;

$stmtPosts = $pdo->prepare($sqlPosts);
$stmtPosts->execute($paramsPosts);
$postsFiltrados = getPostsWithRelations($pdo, $stmtPosts->fetchAll());

// Lista dinâmica de campanhas existentes (respeitando empresa se selecionada)
$sqlCampanhas = "SELECT DISTINCT campaign FROM posts WHERE campaign IS NOT NULL AND TRIM(campaign) <> ''";
$paramsCamp = [];
if ($filtroEmpresaId > 0) {
    $sqlCampanhas .= ' AND company_id = :cid';
    $paramsCamp['cid'] = $filtroEmpresaId;
}
$sqlCampanhas .= ' ORDER BY campaign ASC';
$stmtCamp = $pdo->prepare($sqlCampanhas);
$stmtCamp->execute($paramsCamp);
$campanhasDisponiveis = array_map(fn($r) => $r['campaign'], $stmtCamp->fetchAll());

// Contadores de status do ano (para a faixa de KPIs e contagem nos cards de aniversário)
$sqlKpi = '
    SELECT status, company_id, COUNT(*) AS total
    FROM posts
    WHERE (scheduled_at LIKE :ylike OR scheduled_at IS NULL)
';
$paramsKpi = ['ylike' => sprintf('%04d-%%', $anoSelecionado)];
if ($filtroEmpresaId > 0) {
    $sqlKpi .= ' AND company_id = :cid';
    $paramsKpi['cid'] = $filtroEmpresaId;
}
$sqlKpi .= ' GROUP BY status, company_id';

$stmtKpi = $pdo->prepare($sqlKpi);
$stmtKpi->execute($paramsKpi);

$totaisStatus = [
    'idealizacao' => 0,
    'aguardando_aprovacao' => 0,
    'ajustes' => 0,
    'aprovado' => 0,
    'a_agendar' => 0,
    'agendado' => 0,
    'planejado' => 0,
    'publicado' => 0,
];
$resumoPorEmpresa = [];
foreach ($companies as $c) {
    $resumoPorEmpresa[(int) $c['id']] = ['total' => 0, 'em_aprovacao' => 0];
}
foreach ($stmtKpi->fetchAll() as $linha) {
    $st = $linha['status'];
    $cid = (int) $linha['company_id'];
    $qtd = (int) $linha['total'];
    if (isset($totaisStatus[$st])) {
        $totaisStatus[$st] += $qtd;
    }
    if (isset($resumoPorEmpresa[$cid])) {
        $resumoPorEmpresa[$cid]['total'] += $qtd;
        if ($st === 'aguardando_aprovacao') {
            $resumoPorEmpresa[$cid]['em_aprovacao'] += $qtd;
        }
    }
}

/**
 * Helper para montar URL do Dashboard preservando filtros atuais e substituindo apenas chaves específicas.
 */
$estadoAtualUrl = [
    'year' => $anoSelecionado,
    'company_id' => $filtroEmpresaId ?: null,
    'period' => $filtroPeriodo !== 'week' ? $filtroPeriodo : null,
    'month' => $filtroPeriodo === 'custom_month' ? $filtroMes : null,
    'status' => $filtroStatus !== 'all' ? $filtroStatus : null,
    'approval' => $filtroAprovacao !== 'all' ? $filtroAprovacao : null,
    'post_type' => $filtroTipo !== 'all' ? $filtroTipo : null,
    'campaign' => $filtroCampanha !== '' ? $filtroCampanha : null,
    'q' => $filtroBusca !== '' ? $filtroBusca : null,
    'sort' => $filtroOrdem !== 'date_asc' ? $filtroOrdem : null,
];

$construirUrl = function (array $alteracoes = []) use ($estadoAtualUrl): string {
    $merged = array_merge($estadoAtualUrl, $alteracoes);
    $limpo = array_filter($merged, fn($v) => $v !== null && $v !== '' && $v !== 'all');
    if (empty($limpo['period']) || $limpo['period'] !== 'custom_month') {
        unset($limpo['month']);
    }
    $qs = http_build_query($limpo);
    return BASE_URL . '/dashboard.php' . ($qs !== '' ? '?' . $qs : '');
};

// URL de exportação CSV respeitando exatamente os filtros ativos no Dashboard
$paramsExport = array_filter([
    'year' => $anoSelecionado,
    'company_id' => $filtroEmpresaId ?: null,
    'period' => $filtroPeriodo,
    'month' => $filtroPeriodo === 'custom_month' ? $filtroMes : null,
    'status' => $filtroStatus !== 'all' ? $filtroStatus : null,
    'approval' => $filtroAprovacao !== 'all' ? $filtroAprovacao : null,
    'post_type' => $filtroTipo !== 'all' ? $filtroTipo : null,
    'campaign' => $filtroCampanha !== '' ? $filtroCampanha : null,
    'q' => $filtroBusca !== '' ? $filtroBusca : null,
], fn($v) => $v !== null && $v !== '');
$urlExportarFiltrados = BASE_URL . '/api/export_csv.php?' . http_build_query($paramsExport);
$urlExportarTodos = BASE_URL . '/api/export_csv.php';

// Monta lista de chips de filtros ativos para visualização rápida e remoção com 1 clique
$rotulosPeriodo = [
    'week' => 'Esta semana',
    'next7' => 'Próximos 7 dias',
    'month' => 'Este mês',
    'custom_month' => 'Mês: ' . ($mesesPt[$filtroMes] ?? ''),
    'year' => 'Todo o ano ' . $anoSelecionado,
    'unscheduled' => 'Sem data',
];
$rotulosAprovacao = [
    'pendente' => 'Pendências de aprovação',
    'copy_pendente' => 'Copy pendente',
    'imagem_pendente' => 'Arte pendente',
    'ajustes' => 'Com ajuste pedido',
    'tudo_aprovado' => 'Copy e Arte aprovadas',
];

$chipsAtivos = [];
if ($filtroBusca !== '') {
    $chipsAtivos[] = ['label' => 'Busca: "' . $filtroBusca . '"', 'url' => $construirUrl(['q' => null])];
}
if ($filtroEmpresaId > 0) {
    $chipsAtivos[] = ['label' => 'Empresa: ' . $empresasPorId[$filtroEmpresaId]['name'], 'url' => $construirUrl(['company_id' => null])];
}
if ($filtroPeriodo !== 'week') {
    $chipsAtivos[] = ['label' => 'Período: ' . ($rotulosPeriodo[$filtroPeriodo] ?? $filtroPeriodo), 'url' => $construirUrl(['period' => null, 'month' => null])];
}
if ($filtroStatus !== 'all') {
    $chipsAtivos[] = ['label' => 'Status: ' . statusMeta($filtroStatus)['label'], 'url' => $construirUrl(['status' => null])];
}
if ($filtroAprovacao !== 'all') {
    $chipsAtivos[] = ['label' => 'Aprovação: ' . ($rotulosAprovacao[$filtroAprovacao] ?? $filtroAprovacao), 'url' => $construirUrl(['approval' => null])];
}
if ($filtroTipo !== 'all') {
    $chipsAtivos[] = ['label' => 'Tipo: ' . ($filtroTipo === 'carrossel' ? 'Carrossel' : 'Estático'), 'url' => $construirUrl(['post_type' => null])];
}
if ($filtroCampanha !== '') {
    $chipsAtivos[] = ['label' => 'Campanha: ' . $filtroCampanha, 'url' => $construirUrl(['campaign' => null])];
}
if ($filtroOrdem !== 'date_asc') {
    $chipsAtivos[] = ['label' => 'Ordem: ' . ($filtroOrdem === 'date_desc' ? 'Mais recentes' : 'Últimos editados'), 'url' => $construirUrl(['sort' => null])];
}

$qtdFiltrosAvancados = 0;
foreach ([$filtroStatus !== 'all', $filtroAprovacao !== 'all', $filtroTipo !== 'all', $filtroCampanha !== '', $filtroOrdem !== 'date_asc'] as $ativo) {
    if ($ativo) $qtdFiltrosAvancados++;
}

$activePage = 'dashboard';
$pageTitle = 'Dashboard';
$pageSubtitle = sprintf(
    'Semana de %s a %s • Planejamento %d',
    $inicioSemana->format('d/m'),
    $fimSemana->format('d/m/Y'),
    $anoSelecionado
);

require_once __DIR__ . '/includes/header.php';
?>
<script>window.DASHBOARD_AUTO_RELOAD = true;</script>

<div class="space-y-10">
    <!-- Aviso sutil + seletor de ano -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="border-l-2 border-[#D92B2B] pl-3 text-xs texto-sec sm:text-sm">
            <?= e(!empty($systemSettings['approval_notice']) ? $systemSettings['approval_notice'] : 'Visão consolidada da semana, aprovações e datas comemorativas das empresas.') ?>
        </p>
        <form method="GET" class="flex items-center gap-2">
            <?php foreach ($estadoAtualUrl as $k => $v): ?>
                <?php if ($k !== 'year' && $v !== null): ?>
                    <input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>">
                <?php endif; ?>
            <?php endforeach; ?>
            <label for="yearSel" class="text-[11px] font-semibold uppercase tracking-[0.12em] texto-suave">Ano</label>
            <select id="yearSel" name="year" onchange="this.form.submit()" class="campo-editorial num-tabular px-2.5 py-1 text-xs font-semibold">
                <?php for ($y = (int) date('Y') - 1; $y <= (int) date('Y') + 3; $y++): ?>
                    <option value="<?= $y ?>" <?= $y === $anoSelecionado ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </form>
    </div>

    <!-- SEÇÃO 1: Aniversários das 4 Empresas com Logos -->
    <section>
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.14em]">
                <svg class="h-3.5 w-3.5 text-[#D92B2B]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="4" width="18" height="17"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                <span>Aniversários das Empresas — <?= $anoSelecionado ?></span>
            </h2>
            <?php if (canManageSystem($currentUser)): ?>
                <a href="<?= e(BASE_URL) ?>/admin.php" class="text-xs font-semibold texto-suave underline underline-offset-4 hover:texto-principal">Editar datas</a>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 divide-y divide-neutral-900/15 dark:divide-neutral-100/15 border-y borda-fina sup-card sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4 lg:divide-x">
            <?php foreach ($companies as $idx => $comp): ?>
                <?php
                    $niver = calculateCompanyBirthday($comp, $anoSelecionado);
                    $stats = $resumoPorEmpresa[(int) $comp['id']] ?? ['total' => 0, 'em_aprovacao' => 0];
                    $destaqueHojeOuBreve = in_array($niver['state'], ['today', 'soon'], true);
                    $bordaSm = $idx >= 2 ? 'sm:border-t sm:borda-fina lg:border-t-0' : '';
                    $bordaSmEsq = ($idx % 2 === 1) ? 'sm:border-l sm:borda-fina lg:border-l-0' : '';
                ?>
                <div class="flex flex-col justify-between p-5 <?= $bordaSm ?> <?= $bordaSmEsq ?>">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <?php if (!empty($comp['logo_path'])): ?>
                                    <img src="<?= e(BASE_URL . '/' . $comp['logo_path']) ?>" alt="<?= e($comp['name']) ?>" class="h-8 w-8 shrink-0 rounded-sm object-cover">
                                <?php else: ?>
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-sm text-xs font-bold text-white" style="background: <?= e($comp['primary_color']) ?>;">
                                        <?= e(mb_strtoupper(mb_substr($comp['name'], 0, 1))) ?>
                                    </span>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-bold leading-tight"><?= e($comp['name']) ?></div>
                                    <div class="truncate text-[11px] texto-suave"><?= e($comp['instagram_handle']) ?></div>
                                </div>
                            </div>
                            <span class="num-tabular shrink-0 text-[11px] font-semibold <?= $destaqueHojeOuBreve ? 'text-[#D92B2B]' : 'texto-suave' ?>">
                                <?= e($niver['countdown_text']) ?>
                            </span>
                        </div>

                        <div class="mt-4 flex items-baseline gap-2.5">
                            <span class="num-tabular text-3xl font-bold tracking-tight"><?= $niver['age_in_year'] ?></span>
                            <span class="text-xs uppercase tracking-[0.08em] texto-suave">
                                <?= $niver['age_in_year'] === 1 ? 'ano' : 'anos' ?> em <?= $anoSelecionado ?>
                            </span>
                        </div>
                        <div class="mt-1 text-xs font-medium texto-sec">
                            <?= e($niver['anniversary_formatted']) ?>
                            <span class="texto-suave">• fund. <?= e($niver['founded_formatted']) ?></span>
                        </div>
                    </div>

                    <div class="mt-5 flex items-center justify-between border-t borda-fina pt-3 text-xs">
                        <span class="num-tabular texto-suave"><?= $stats['total'] ?> post(s)</span>
                        <div class="flex items-center gap-3">
                            <a href="<?= e(BASE_URL) ?>/planner.php?company_id=<?= (int) $comp['id'] ?>&year=<?= $anoSelecionado ?>"
                               class="font-semibold underline underline-offset-4 hover:text-[#D92B2B]">
                                Planner
                            </a>
                            <?php if (canCreatePosts($currentUser)): ?>
                                <button type="button" title="Criar post de aniversário"
                                        onclick="PostModal.openNew(<?= (int) $comp['id'] ?>, '<?= e($niver['anniversary_date']) ?>')"
                                        class="inline-flex items-center gap-0.5 font-semibold texto-suave hover:texto-principal">
                                    <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                    <span>Post</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- SEÇÃO 2: Status dos Posts (Indicadores Clicáveis que Filtram a Lista Abaixo) -->
    <section>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xs font-bold uppercase tracking-[0.14em]">
                Status dos Posts — <?= $anoSelecionado ?>
                <span class="ml-2 font-normal normal-case tracking-normal texto-suave">(clique para filtrar)</span>
            </h2>
            <div class="ocultar-scroll flex max-w-full items-center gap-4 overflow-x-auto text-xs">
                <a href="<?= e($construirUrl(['company_id' => null])) ?>"
                   class="shrink-0 pb-0.5 font-semibold transition <?= $filtroEmpresaId === 0 ? 'border-b-2 border-[#111111] dark:border-[#F2F1ED]' : 'texto-suave hover:texto-principal' ?>">
                    Todas
                </a>
                <?php foreach ($companies as $comp): ?>
                    <a href="<?= e($construirUrl(['company_id' => (int) $comp['id']])) ?>"
                       class="shrink-0 pb-0.5 font-semibold transition <?= $filtroEmpresaId === (int) $comp['id'] ? 'border-b-2 border-[#111111] dark:border-[#F2F1ED]' : 'texto-suave hover:texto-principal' ?>">
                        <?= e($comp['name']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php
            $metricasKpi = [
                ['key' => 'aguardando_aprovacao', 'label' => 'Em Aprovação', 'cor' => 'bg-amber-600', 'valor' => $totaisStatus['aguardando_aprovacao']],
                ['key' => 'ajustes', 'label' => 'Ajustes', 'cor' => 'bg-[#D92B2B]', 'valor' => $totaisStatus['ajustes']],
                ['key' => 'a_agendar', 'label' => 'A Agendar', 'cor' => 'bg-cyan-600', 'valor' => $totaisStatus['a_agendar']],
                ['key' => 'agendado', 'label' => 'Agendado', 'cor' => 'bg-indigo-600', 'valor' => $totaisStatus['agendado']],
                ['key' => 'planejado', 'label' => 'Planejados', 'cor' => 'bg-blue-600', 'valor' => $totaisStatus['planejado'] + $totaisStatus['aprovado'] + $totaisStatus['publicado']],
                ['key' => 'idealizacao', 'label' => 'Idealização', 'cor' => 'bg-neutral-400', 'valor' => $totaisStatus['idealizacao']],
            ];
        ?>
        <div class="grid grid-cols-2 divide-y divide-neutral-900/15 dark:divide-neutral-100/15 border-y borda-fina sup-card sm:grid-cols-3 lg:grid-cols-6 lg:divide-x lg:divide-y-0">
            <?php foreach ($metricasKpi as $i => $m): ?>
                <?php
                    $ativoKpi = ($filtroStatus === $m['key']);
                    $urlKpi = $construirUrl([
                        'status' => $ativoKpi ? null : $m['key'],
                        'period' => ($filtroPeriodo === 'week' && !$ativoKpi) ? 'year' : ($filtroPeriodo !== 'week' ? $filtroPeriodo : null),
                    ]);
                    $bordaCol = ($i % 2 === 1 ? 'border-l borda-fina lg:border-l-0' : '');
                ?>
                <a href="<?= e($urlKpi) ?>"
                   class="relative block p-4 transition hover:sup-sutil sm:p-5 <?= $bordaCol ?> <?= $ativoKpi ? 'sup-sutil' : '' ?>">
                    <div class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave">
                        <span class="inline-block h-2 w-2 <?= $m['cor'] ?>"></span>
                        <span><?= e($m['label']) ?></span>
                    </div>
                    <div class="num-tabular mt-2 text-3xl font-bold"><?= $m['valor'] ?></div>
                    <?php if ($ativoKpi): ?>
                        <span class="absolute inset-x-0 bottom-0 h-[2px] bg-[#D92B2B]"></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- SEÇÃO 3: Barra de Filtros Completa + Lista de Posts -->
    <section id="listaPosts" class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xs font-bold uppercase tracking-[0.14em]">
                    <?= e($tituloSecaoPosts) ?> — <span class="font-normal texto-suave"><?= e($subtituloSecaoPosts) ?></span>
                </h2>
                <p class="mt-0.5 text-xs texto-suave">Clique em qualquer post para abrir o Preview Mobile ou aprovar</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <span class="num-tabular text-xs font-semibold texto-suave">
                    <?= count($postsFiltrados) ?> resultado<?= count($postsFiltrados) === 1 ? '' : 's' ?>
                </span>
                <a href="<?= e($urlExportarFiltrados) ?>" title="Exporta a lista atualmente filtrada em CSV"
                   class="btn-sutil inline-flex items-center gap-1.5 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-[0.08em]">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
                    <span>Exportar CSV</span>
                </a>
                <a href="<?= e($urlExportarTodos) ?>" title="Exporta todos os posts registrados no banco de dados"
                   class="text-[11px] font-semibold uppercase tracking-[0.06em] texto-suave underline underline-offset-4 hover:texto-principal">
                    Exportar Tudo
                </a>
            </div>
        </div>

        <!-- Painel de Filtros Minimalista (envio automático em selects + busca + filtros avançados recolhíveis no mobile) -->
        <form method="GET" action="<?= e(BASE_URL) ?>/dashboard.php#listaPosts" id="formFiltrosDashboard"
              class="border-y borda-fina sup-card px-4 py-4 sm:px-5">
            <input type="hidden" name="year" value="<?= $anoSelecionado ?>">

            <!-- Linha Principal: Busca + Período + Empresa + Botão Mais Filtros (mobile) -->
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
                <!-- Busca -->
                <div class="relative lg:col-span-4">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 texto-suave" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><line x1="20" y1="20" x2="16.65" y2="16.65"/></svg>
                    <input type="search" name="q" value="<?= e($filtroBusca) ?>"
                           placeholder="Buscar por título, copy ou campanha..."
                           class="campo-editorial w-full py-2 pl-9 pr-3 text-xs">
                </div>

                <!-- Período -->
                <div class="flex gap-2 lg:col-span-4">
                    <select name="period" id="dashPeriodSel" onchange="atualizarSeletorMesDashboard(true)"
                            class="campo-editorial flex-1 px-3 py-2 text-xs font-medium">
                        <option value="week" <?= $filtroPeriodo === 'week' ? 'selected' : '' ?>>Esta semana</option>
                        <option value="next7" <?= $filtroPeriodo === 'next7' ? 'selected' : '' ?>>Próximos 7 dias</option>
                        <option value="month" <?= $filtroPeriodo === 'month' ? 'selected' : '' ?>>Este mês</option>
                        <option value="custom_month" <?= $filtroPeriodo === 'custom_month' ? 'selected' : '' ?>>Mês específico...</option>
                        <option value="year" <?= $filtroPeriodo === 'year' ? 'selected' : '' ?>>Todo o ano (<?= $anoSelecionado ?>)</option>
                        <option value="unscheduled" <?= $filtroPeriodo === 'unscheduled' ? 'selected' : '' ?>>Sem data (Idealização)</option>
                    </select>

                    <select name="month" id="dashMonthSel" onchange="this.form.submit()"
                            class="campo-editorial w-32 px-2.5 py-2 text-xs font-medium <?= $filtroPeriodo === 'custom_month' ? '' : 'hidden' ?>">
                        <?php foreach ($mesesPt as $numMes => $nomeMes): ?>
                            <option value="<?= $numMes ?>" <?= $numMes === $filtroMes ? 'selected' : '' ?>><?= e($nomeMes) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Empresa -->
                <div class="lg:col-span-2">
                    <select name="company_id" onchange="this.form.submit()" class="campo-editorial w-full px-3 py-2 text-xs font-medium">
                        <option value="">Todas as empresas</option>
                        <?php foreach ($companies as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= $filtroEmpresaId === (int) $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Botões: Mais Filtros (mobile) + Buscar -->
                <div class="flex items-center gap-2 lg:col-span-2">
                    <button type="button" onclick="alternarFiltrosAvancados()"
                            class="btn-sutil flex flex-1 items-center justify-center gap-1.5 py-2 text-xs font-semibold lg:hidden">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><line x1="4" y1="6" x2="20" y2="6"/><line x1="7" y1="12" x2="17" y2="12"/><line x1="10" y1="18" x2="14" y2="18"/></svg>
                        <span>Filtros<?= $qtdFiltrosAvancados ? " ({$qtdFiltrosAvancados})" : '' ?></span>
                    </button>
                    <button type="submit" class="btn-primario flex-1 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                        Filtrar
                    </button>
                </div>
            </div>

            <!-- Linha Secundária: Status, Aprovação (Copy/Arte), Tipo, Campanha e Ordenação -->
            <div id="filtrosAvancadosPainel"
                 class="mt-3 grid grid-cols-1 gap-3 border-t borda-fina pt-3 sm:grid-cols-2 lg:grid-cols-5 <?= $qtdFiltrosAvancados > 0 ? '' : 'hidden lg:grid' ?>">
                <!-- Status Geral -->
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Status</label>
                    <select name="status" onchange="this.form.submit()" class="campo-editorial w-full px-2.5 py-1.5 text-xs">
                        <option value="all" <?= $filtroStatus === 'all' ? 'selected' : '' ?>>Todos os status</option>
                        <option value="aguardando_aprovacao" <?= $filtroStatus === 'aguardando_aprovacao' ? 'selected' : '' ?>>Em Aprovação</option>
                        <option value="ajustes" <?= $filtroStatus === 'ajustes' ? 'selected' : '' ?>>Ajustes Solicitados</option>
                        <option value="aprovado" <?= $filtroStatus === 'aprovado' ? 'selected' : '' ?>>Aprovado</option>
                        <option value="a_agendar" <?= $filtroStatus === 'a_agendar' ? 'selected' : '' ?>>A Agendar (Liberado)</option>
                        <option value="agendado" <?= $filtroStatus === 'agendado' ? 'selected' : '' ?>>Agendado</option>
                        <option value="planejado" <?= $filtroStatus === 'planejado' ? 'selected' : '' ?>>Planejado</option>
                        <option value="publicado" <?= $filtroStatus === 'publicado' ? 'selected' : '' ?>>Publicado</option>
                        <option value="idealizacao" <?= $filtroStatus === 'idealizacao' ? 'selected' : '' ?>>Idealização</option>
                    </select>
                </div>

                <!-- Aprovação Copy & Arte -->
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Aprovação Copy / Arte</label>
                    <select name="approval" onchange="this.form.submit()" class="campo-editorial w-full px-2.5 py-1.5 text-xs">
                        <option value="all" <?= $filtroAprovacao === 'all' ? 'selected' : '' ?>>Qualquer aprovação</option>
                        <option value="pendente" <?= $filtroAprovacao === 'pendente' ? 'selected' : '' ?>>Com pendência (Copy ou Arte)</option>
                        <option value="copy_pendente" <?= $filtroAprovacao === 'copy_pendente' ? 'selected' : '' ?>>Copy pendente</option>
                        <option value="imagem_pendente" <?= $filtroAprovacao === 'imagem_pendente' ? 'selected' : '' ?>>Arte pendente</option>
                        <option value="ajustes" <?= $filtroAprovacao === 'ajustes' ? 'selected' : '' ?>>Com ajuste solicitado</option>
                        <option value="tudo_aprovado" <?= $filtroAprovacao === 'tudo_aprovado' ? 'selected' : '' ?>>Copy e Arte aprovadas</option>
                    </select>
                </div>

                <!-- Tipo de Post -->
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Formato</label>
                    <select name="post_type" onchange="this.form.submit()" class="campo-editorial w-full px-2.5 py-1.5 text-xs">
                        <option value="all" <?= $filtroTipo === 'all' ? 'selected' : '' ?>>Estático e Carrossel</option>
                        <option value="estatico" <?= $filtroTipo === 'estatico' ? 'selected' : '' ?>>Apenas Estático</option>
                        <option value="carrossel" <?= $filtroTipo === 'carrossel' ? 'selected' : '' ?>>Apenas Carrossel</option>
                    </select>
                </div>

                <!-- Campanha (dinâmica) -->
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Campanha</label>
                    <select name="campaign" onchange="this.form.submit()" class="campo-editorial w-full px-2.5 py-1.5 text-xs">
                        <option value="">Todas as campanhas</option>
                        <?php foreach ($campanhasDisponiveis as $campNome): ?>
                            <option value="<?= e($campNome) ?>" <?= $filtroCampanha === $campNome ? 'selected' : '' ?>>
                                <?= e($campNome) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Ordenação -->
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Ordenar por</label>
                    <select name="sort" onchange="this.form.submit()" class="campo-editorial w-full px-2.5 py-1.5 text-xs">
                        <option value="date_asc" <?= $filtroOrdem === 'date_asc' ? 'selected' : '' ?>>Data (próximos primeiro)</option>
                        <option value="date_desc" <?= $filtroOrdem === 'date_desc' ? 'selected' : '' ?>>Data (mais recentes)</option>
                        <option value="updated_desc" <?= $filtroOrdem === 'updated_desc' ? 'selected' : '' ?>>Atualizados por último</option>
                    </select>
                </div>
            </div>
        </form>

        <!-- Chips de Filtros Ativos + Limpar Tudo -->
        <?php if (!empty($chipsAtivos)): ?>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">Ativos:</span>
                <?php foreach ($chipsAtivos as $chip): ?>
                    <a href="<?= e($chip['url']) ?>#listaPosts"
                       class="inline-flex items-center gap-1.5 border borda-fina sup-card px-2.5 py-1 text-[11px] font-medium transition hover:border-[#D92B2B] hover:text-[#D92B2B]">
                        <span><?= e($chip['label']) ?></span>
                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </a>
                <?php endforeach; ?>
                <a href="<?= e(BASE_URL) ?>/dashboard.php?year=<?= $anoSelecionado ?>#listaPosts"
                   class="ml-1 text-[11px] font-semibold uppercase tracking-[0.08em] text-[#D92B2B] underline underline-offset-4">
                    Limpar filtros
                </a>
            </div>
        <?php endif; ?>

        <!-- Grade de Posts Filtrados -->
        <?php if (empty($postsFiltrados)): ?>
            <div class="border border-dashed borda-media sup-card py-12 text-center">
                <p class="text-sm font-semibold">Nenhum post encontrado com os filtros aplicados</p>
                <p class="mt-1 text-xs texto-suave">Tente mudar o período para "Todo o ano" ou limpar os filtros ativos.</p>
                <div class="mt-4 flex flex-wrap justify-center gap-2">
                    <a href="<?= e($construirUrl(['period' => 'year', 'month' => null])) ?>#listaPosts"
                       class="btn-sutil px-3.5 py-1.5 text-xs font-semibold uppercase tracking-[0.08em]">
                        Ver todo o ano <?= $anoSelecionado ?>
                    </a>
                    <?php if (!empty($chipsAtivos)): ?>
                        <a href="<?= e(BASE_URL) ?>/dashboard.php?year=<?= $anoSelecionado ?>#listaPosts"
                           class="btn-primario px-3.5 py-1.5 text-xs font-semibold uppercase tracking-[0.08em]">
                            Limpar filtros
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-3">
                <?php foreach ($postsFiltrados as $post): ?>
                    <?php
                        $st = statusMeta($post['status']);
                        $cAppr = approvalStatusMeta($post['copy_status']);
                        $iAppr = approvalStatusMeta($post['image_status']);
                        $primeiraImg = $post['images'][0] ?? null;
                        $qtdImgs = count($post['images']);
                        $dtObj = $post['scheduled_at'] ? new DateTimeImmutable($post['scheduled_at']) : null;
                        $rotuloDia = $dtObj
                            ? weekdayShortPt((int) $dtObj->format('N')) . ', ' . $dtObj->format('d/m • H:i')
                            : 'Sem data';
                    ?>
                    <article onclick="PostModal.openById(<?= (int) $post['id'] ?>)"
                             class="group flex cursor-pointer flex-col border borda-fina sup-card transition hover:borda-media">
                        <div class="relative aspect-[16/10] w-full overflow-hidden border-b borda-fina sup-sutil">
                            <?php if ($primeiraImg): ?>
                                <img src="<?= e(BASE_URL . '/' . $primeiraImg['file_path']) ?>" alt="<?= e($post['title']) ?>"
                                     class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.02]">
                            <?php else: ?>
                                <div class="flex h-full flex-col items-center justify-center text-xs texto-suave">
                                    <span>Sem imagem</span>
                                    <span class="text-[11px]">(<?= e($st['label']) ?>)</span>
                                </div>
                            <?php endif; ?>
                            <span class="absolute left-2.5 top-2.5 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-[0.06em] <?= e($st['badge']) ?>">
                                <?= e($st['label']) ?>
                            </span>
                            <span class="num-tabular absolute right-2.5 top-2.5 bg-[var(--superficie)]/90 px-2 py-0.5 text-[10px] font-semibold uppercase">
                                <?= $post['post_type'] === 'carrossel' ? "Carrossel ({$qtdImgs})" : 'Estático' ?>
                            </span>
                        </div>

                        <div class="flex flex-1 flex-col gap-2 p-4">
                            <div class="flex items-center justify-between gap-2 text-[11px]">
                                <span class="flex min-w-0 items-center gap-1.5 font-semibold">
                                    <?php if (!empty($post['company_logo'])): ?>
                                        <img src="<?= e(BASE_URL . '/' . $post['company_logo']) ?>" alt="" class="h-4 w-4 shrink-0 rounded-[2px] object-cover">
                                    <?php else: ?>
                                        <span class="inline-block h-2.5 w-2.5 shrink-0" style="background: <?= e($post['company_color']) ?>;"></span>
                                    <?php endif; ?>
                                    <span class="truncate"><?= e($post['company_name']) ?></span>
                                </span>
                                <span class="num-tabular shrink-0 texto-suave"><?= e($rotuloDia) ?></span>
                            </div>

                            <h3 class="line-clamp-2 text-sm font-bold"><?= e($post['title']) ?></h3>

                            <?php if (!empty($post['campaign'])): ?>
                                <div class="border-l-2 border-[#D92B2B] pl-2 text-[10px] font-semibold uppercase tracking-[0.08em] texto-sec">
                                    <?= e($post['campaign']) ?>
                                </div>
                            <?php endif; ?>

                            <?php
                                $redesAtivas = [];
                                foreach (['instagram' => 'IG', 'facebook' => 'FB', 'linkedin' => 'IN'] as $rk => $sigla) {
                                    if (!empty($post['publish_targets_parsed'][$rk]['enabled'])) {
                                        $redesAtivas[] = $sigla;
                                    }
                                }
                            ?>
                            <div class="mt-auto flex flex-wrap items-center justify-between gap-1.5 pt-2">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="px-2 py-0.5 text-[10px] font-semibold <?= e($cAppr['class']) ?>">Copy: <?= e($cAppr['label']) ?></span>
                                    <span class="px-2 py-0.5 text-[10px] font-semibold <?= e($iAppr['class']) ?>">Arte: <?= e($iAppr['label']) ?></span>
                                </div>
                                <?php if (!empty($redesAtivas)): ?>
                                    <span title="Programado oficialmente" class="border borda-fina sup-sutil px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-[0.08em] texto-sec">
                                        <?= e(implode(' · ', $redesAtivas)) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div onclick="event.stopPropagation()" class="flex flex-wrap items-center justify-between gap-2 border-t borda-fina sup-base px-4 py-2.5 text-[11px]">
                            <div class="flex items-center gap-3">
                                <button type="button"
                                        data-copy="<?= e((string) $post['copy']) ?>"
                                        onclick="App.copyExact(this.dataset.copy)"
                                        class="inline-flex items-center gap-1 font-semibold uppercase tracking-[0.06em] underline underline-offset-4 hover:text-[#D92B2B]">
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="9" y="9" width="13" height="13"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/></svg>
                                    <span>Copy</span>
                                </button>
                                <?php if ($qtdImgs > 0): ?>
                                    <a href="<?= e(BASE_URL) ?>/download.php?<?= $qtdImgs === 1 ? 'image_id=' . (int) $primeiraImg['id'] : 'post_id=' . (int) $post['id'] . '&all=1' ?>"
                                       class="inline-flex items-center gap-1 font-semibold uppercase tracking-[0.06em] texto-sec hover:texto-principal">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
                                        <span><?= $qtdImgs > 1 ? "{$qtdImgs} .zip" : 'Baixar' ?></span>
                                    </a>
                                <?php endif; ?>
                            </div>

                            <?php if (canCreatePosts($currentUser)): ?>
                                <div class="flex items-center gap-1">
                                    <button type="button" title="Editar post" onclick="PostModal.openById(<?= (int) $post['id'] ?>)"
                                            class="p-1 texto-suave hover:texto-principal">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                    </button>
                                    <button type="button" title="Duplicar post" onclick="PostModal.duplicateById(<?= (int) $post['id'] ?>)"
                                            class="p-1 texto-suave hover:texto-principal">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="8" y="8" width="12" height="12"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/></svg>
                                    </button>
                                    <button type="button" title="Excluir post"
                                            data-title="<?= e($post['title']) ?>"
                                            onclick="PostModal.deleteById(<?= (int) $post['id'] ?>, this.dataset.title)"
                                            class="p-1 texto-suave hover:text-[#D92B2B]">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<script>
/** Exibe ou oculta o seletor de mês quando "Mês específico" é escolhido no Dashboard. */
function atualizarSeletorMesDashboard(submeter) {
    const selPeriodo = document.getElementById('dashPeriodSel');
    const selMes = document.getElementById('dashMonthSel');
    if (!selPeriodo || !selMes) return;
    const ehMesEspecifico = selPeriodo.value === 'custom_month';
    selMes.classList.toggle('hidden', !ehMesEspecifico);
    if (submeter) {
        document.getElementById('formFiltrosDashboard')?.submit();
    }
}

/** Expande ou recolhe os filtros secundários no celular e tablet. */
function alternarFiltrosAvancados() {
    const painel = document.getElementById('filtrosAvancadosPainel');
    if (!painel) return;
    painel.classList.toggle('hidden');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
