<?php
/**
 * Página de Importação de Planilha CSV em Lote (Modo Claro e Escuro).
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$currentUser = requireAuth();
$companies = getAllCompanies();
$systemSettings = getSystemSettings();

$empresaPreSelecionada = isset($_GET['company_id']) ? (int) $_GET['company_id'] : 0;

$activePage = 'importar';
$pageTitle = 'Importar CSV';
$pageSubtitle = 'Crie os posts do mês em lote a partir de uma planilha';

require_once __DIR__ . '/includes/header.php';
?>

<?php if (!canCreatePosts($currentUser)): ?>
    <div class="border-l-2 border-[#D92B2B] sup-card px-5 py-4 text-sm">
        <strong>Acesso restrito:</strong> Apenas o perfil <strong>Social Media</strong> pode importar planilhas CSV e criar postagens.
    </div>
<?php else: ?>
    <div id="csvResultAlert"></div>

    <div class="space-y-8">
        <section class="border borda-fina sup-card p-5 sm:p-7">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3 border-b borda-fina pb-4">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-[0.14em]">01. Enviar Arquivo CSV</h2>
                    <p class="mt-1 text-xs texto-suave">Aceita ponto e vírgula (<code>;</code> — padrão Excel Brasil) ou vírgula (<code>,</code>).</p>
                </div>
                <a href="<?= e(BASE_URL) ?>/api/csv_template.php"
                   class="btn-contorno inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
                    <span>Baixar Modelo (.csv)</span>
                </a>
            </div>

            <form onsubmit="CsvImporter.preview(event)" class="space-y-5">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="csvFileInput">Arquivo CSV *</label>
                        <input type="file" id="csvFileInput" accept=".csv,text/csv" required
                               class="campo-editorial w-full px-3 py-2 text-xs file:mr-3 file:border-0 file:bg-[#111111] dark:file:bg-[#F2F1ED] file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-white dark:file:text-[#111111]">
                    </div>

                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="csvDefaultCompany">Empresa padrão (opcional)</label>
                        <select id="csvDefaultCompany" class="campo-editorial w-full px-3 py-2 text-sm">
                            <option value="0">— Usar coluna "Empresa" do CSV —</option>
                            <?php foreach ($companies as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= $empresaPreSelecionada === (int) $c['id'] ? 'selected' : '' ?>>
                                    <?= e($c['name']) ?> (<?= e($c['instagram_handle']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="csvDefaultMonth">Mês padrão (se enviar só o dia)</label>
                        <input type="month" id="csvDefaultMonth" value="<?= e(date('Y-m')) ?>" class="campo-editorial num-tabular w-full px-3 py-2 text-sm">
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-4 border-t borda-fina pt-4">
                    <p class="max-w-2xl text-xs leading-relaxed texto-suave">
                        <strong class="texto-principal">Colunas aceitas:</strong> <code>Titulo</code> (obrigatório), <code>Empresa</code>, <code>Tipo</code>, <code>Data</code>, <code>Hora</code>, <code>Campanha</code> e <code>Copy</code>. Linhas sem copy entram em <strong>Idealização</strong>.
                    </p>
                    <button type="submit" class="btn-primario px-5 py-2.5 text-xs font-semibold uppercase tracking-[0.1em]">
                        Pré-visualizar
                    </button>
                </div>
            </form>
        </section>

        <!-- Etapa 2: Pré-visualização -->
        <section id="csvPreviewPanel" class="hidden border borda-fina sup-card">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b borda-fina px-5 py-4 sm:px-6">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-[0.14em]">02. Pré-visualização</h2>
                    <div id="csvPreviewSummary" class="mt-0.5 text-xs texto-suave"></div>
                </div>
                <button type="button" id="btnCommitCsv" onclick="CsvImporter.commit()"
                        class="btn-primario px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em] disabled:opacity-40">
                    Confirmar Importação
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-neutral-900/15 dark:divide-neutral-100/15 text-left">
                    <thead class="sup-base">
                        <tr class="text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">
                            <th class="px-4 py-3">Linha</th>
                            <th class="px-4 py-3">Título / Tema</th>
                            <th class="px-4 py-3">Empresa</th>
                            <th class="px-4 py-3">Tipo</th>
                            <th class="px-4 py-3">Data e Hora</th>
                            <th class="px-4 py-3">Campanha</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Copy</th>
                        </tr>
                    </thead>
                    <tbody id="csvPreviewBody" class="divide-y divide-neutral-900/10 dark:divide-neutral-100/10 sup-card"></tbody>
                </table>
            </div>
        </section>
    </div>

    <script src="<?= e(BASE_URL) ?>/assets/js/importer.js"></script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
