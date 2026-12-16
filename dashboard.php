<?php
/**
 * Dashboard Editorial — Minimalismo + Construtivismo (Modo Claro e Escuro).
 * Exibe logos das 4 empresas, aniversários, status dos posts e entregas da semana.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$currentUser = requireAuth();
$pdo = getDB();
$companies = getAllCompanies();
$systemSettings = getSystemSettings();

$anoSelecionado = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');
if ($anoSelecionado < 2020 || $anoSelecionado > 2050) {
    $anoSelecionado = (int) date('Y');
}
$filtroEmpresaId = isset($_GET['company_id']) && $_GET['company_id'] !== '' ? (int) $_GET['company_id'] : 0;

// Intervalo da semana atual (Domingo a Sábado)
$hoje = new DateTimeImmutable('today');
$diaSemana = (int) $hoje->format('w');
$inicioSemana = $hoje->modify("-{$diaSemana} days");
$fimSemana = $inicioSemana->modify('+6 days');

// Posts da semana
$sqlSemana = '
    SELECT p.*, c.name AS company_name, c.instagram_handle, c.primary_color AS company_color, c.logo_path AS company_logo
    FROM posts p
    JOIN companies c ON c.id = p.company_id
    WHERE p.scheduled_at >= :ws AND p.scheduled_at <= :we
';
$paramsSemana = [
    'ws' => $inicioSemana->format('Y-m-d') . ' 00:00:00',
    'we' => $fimSemana->format('Y-m-d') . ' 23:59:59',
];
if ($filtroEmpresaId > 0) {
    $sqlSemana .= ' AND p.company_id = :cid';
    $paramsSemana['cid'] = $filtroEmpresaId;
}
$sqlSemana .= ' ORDER BY p.scheduled_at ASC, p.id ASC';

$stmtSemana = $pdo->prepare($sqlSemana);
$stmtSemana->execute($paramsSemana);
$postsDaSemana = getPostsWithRelations($pdo, $stmtSemana->fetchAll());

// Contadores de status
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
            <?= e(!empty($systemSettings['approval_notice']) ? $systemSettings['approval_notice'] : 'Visão consolidada da semana, aprovações e datas comemorativas das 4 empresas.') ?>
        </p>
        <form method="GET" class="flex items-center gap-2">
            <?php if ($filtroEmpresaId): ?>
                <input type="hidden" name="company_id" value="<?= $filtroEmpresaId ?>">
            <?php endif; ?>
            <label for="yearSel" class="text-[11px] font-semibold uppercase tracking-[0.12em] texto-suave">Ano</label>
            <select id="yearSel" name="year" onchange="this.form.submit()" class="campo-editorial num-tabular px-2.5 py-1 text-xs font-semibold">
                <?php for ($y = (int) date('Y') - 1; $y <= (int) date('Y') + 3; $y++): ?>
                    <option value="<?= $y ?>" <?= $y === $anoSelecionado ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </form>
    </div>

    <!-- SEÇÃO 1: Aniversários das 4 Empresas com Logos (Faixa editorial contínua) -->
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

    <!-- SEÇÃO 2: Status dos Posts (Barra métrica horizontal limpa) -->
    <section>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xs font-bold uppercase tracking-[0.14em]">Status dos Posts — <?= $anoSelecionado ?></h2>
            <div class="ocultar-scroll flex max-w-full items-center gap-4 overflow-x-auto text-xs">
                <a href="<?= e(BASE_URL) ?>/dashboard.php?year=<?= $anoSelecionado ?>"
                   class="shrink-0 pb-0.5 font-semibold transition <?= $filtroEmpresaId === 0 ? 'border-b-2 border-[#111111] dark:border-[#F2F1ED]' : 'texto-suave hover:texto-principal' ?>">
                    Todas
                </a>
                <?php foreach ($companies as $comp): ?>
                    <a href="<?= e(BASE_URL) ?>/dashboard.php?year=<?= $anoSelecionado ?>&company_id=<?= (int) $comp['id'] ?>"
                       class="shrink-0 pb-0.5 font-semibold transition <?= $filtroEmpresaId === (int) $comp['id'] ? 'border-b-2 border-[#111111] dark:border-[#F2F1ED]' : 'texto-suave hover:texto-principal' ?>">
                        <?= e($comp['name']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="grid grid-cols-2 divide-y divide-neutral-900/15 dark:divide-neutral-100/15 border-y borda-fina sup-card sm:grid-cols-5 sm:divide-x sm:divide-y-0">
            <div class="p-4 sm:p-5">
                <div class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave">
                    <span class="inline-block h-2 w-2 bg-amber-600"></span>Em Aprovação
                </div>
                <div class="num-tabular mt-2 text-3xl font-bold"><?= $totaisStatus['aguardando_aprovacao'] ?></div>
            </div>
            <div class="border-l borda-fina p-4 sm:border-l-0 sm:p-5">
                <div class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave">
                    <span class="inline-block h-2 w-2 bg-[#D92B2B]"></span>Ajustes
                </div>
                <div class="num-tabular mt-2 text-3xl font-bold"><?= $totaisStatus['ajustes'] ?></div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave">
                    <span class="inline-block h-2 w-2 bg-emerald-600"></span>Aprovados
                </div>
                <div class="num-tabular mt-2 text-3xl font-bold"><?= $totaisStatus['aprovado'] ?></div>
            </div>
            <div class="border-l borda-fina p-4 sm:border-l-0 sm:p-5">
                <div class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave">
                    <span class="inline-block h-2 w-2 bg-blue-600"></span>Planejados
                </div>
                <div class="num-tabular mt-2 text-3xl font-bold"><?= $totaisStatus['planejado'] + $totaisStatus['publicado'] ?></div>
            </div>
            <div class="col-span-2 p-4 sm:col-span-1 sm:p-5">
                <div class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave">
                    <span class="inline-block h-2 w-2 bg-neutral-400"></span>Idealização
                </div>
                <div class="num-tabular mt-2 text-3xl font-bold"><?= $totaisStatus['idealizacao'] ?></div>
            </div>
        </div>
    </section>

    <!-- SEÇÃO 3: Posts da Semana -->
    <section>
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
            <div>
                <h2 class="text-xs font-bold uppercase tracking-[0.14em]">
                    Posts da Semana — <?= e($inicioSemana->format('d/m')) ?> a <?= e($fimSemana->format('d/m/Y')) ?>
                </h2>
                <p class="mt-0.5 text-xs texto-suave">Clique em qualquer item para abrir o Preview Mobile ou aprovar</p>
            </div>
            <span class="num-tabular text-xs font-semibold texto-suave"><?= count($postsDaSemana) ?> post(s)</span>
        </div>

        <?php if (empty($postsDaSemana)): ?>
            <div class="border border-dashed borda-media sup-card py-12 text-center">
                <p class="text-sm font-semibold">Nenhum post agendado para esta semana</p>
                <p class="mt-1 text-xs texto-suave">Selecione uma empresa nas abas acima para planejar o mês.</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-3">
                <?php foreach ($postsDaSemana as $post): ?>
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

                            <div class="mt-auto flex flex-wrap items-center gap-1.5 pt-2">
                                <span class="px-2 py-0.5 text-[10px] font-semibold <?= e($cAppr['class']) ?>">Copy: <?= e($cAppr['label']) ?></span>
                                <span class="px-2 py-0.5 text-[10px] font-semibold <?= e($iAppr['class']) ?>">Arte: <?= e($iAppr['label']) ?></span>
                            </div>
                        </div>

                        <div onclick="event.stopPropagation()" class="flex items-center justify-between gap-2 border-t borda-fina sup-base px-4 py-2.5 text-[11px]">
                            <button type="button"
                                    data-copy="<?= e((string) $post['copy']) ?>"
                                    onclick="App.copyExact(this.dataset.copy)"
                                    class="inline-flex items-center gap-1.5 font-semibold uppercase tracking-[0.06em] underline underline-offset-4 hover:text-[#D92B2B]">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="9" y="9" width="13" height="13"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/></svg>
                                <span>Copiar Copy</span>
                            </button>
                            <?php if ($qtdImgs > 0): ?>
                                <a href="<?= e(BASE_URL) ?>/download.php?<?= $qtdImgs === 1 ? 'image_id=' . (int) $primeiraImg['id'] : 'post_id=' . (int) $post['id'] . '&all=1' ?>"
                                   class="inline-flex items-center gap-1 font-semibold uppercase tracking-[0.06em] texto-sec hover:texto-principal">
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
                                    <span><?= $qtdImgs > 1 ? "{$qtdImgs} .zip" : 'Baixar' ?></span>
                                </a>
                            <?php else: ?>
                                <span class="texto-suave">Sem mídia</span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
