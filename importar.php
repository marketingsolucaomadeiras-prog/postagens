<?php
/**
 * Central de Planilhas & Sincronização (3 Abas Internas):
 * 1. Importar CSV (Planejamento Anual como padrão + opção de Planejamento Mensal)
 * 2. Google Sheets Online (Sincronização com planilha online + Modelo completo + Apps Script)
 * 3. Exportar CSV (com filtro por Empresa, Mês e Ano)
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$currentUser = requireAuth();
$companies = getAllCompanies();
$systemSettings = getSystemSettings();

$empresaPreSelecionada = isset($_GET['company_id']) ? (int) $_GET['company_id'] : 0;
$mesesPt = monthNamesPt();
$anoAtual = (int) date('Y');
$mesAtual = (int) date('n');

$podeImportar = canCreatePosts($currentUser);
$podeSyncSheets = canCreatePosts($currentUser) || canManageSystem($currentUser);

$abaInicial = trim((string) ($_GET['tab'] ?? ($podeImportar ? 'csv' : ($podeSyncSheets ? 'sheets' : 'export'))));
if (!in_array($abaInicial, ['csv', 'sheets', 'export'], true)) {
    $abaInicial = 'csv';
}

$gsUrl = (string) ($systemSettings['gsheets_url'] ?? '');
$gsWebhook = (string) ($systemSettings['gsheets_webhook_url'] ?? '');
$gsComp = (int) ($systemSettings['gsheets_default_company'] ?? 0);
$gsYear = (int) ($systemSettings['gsheets_default_year'] ?? $anoAtual);
$gsLastSync = (string) ($systemSettings['gsheets_last_sync'] ?? '');
$gsAutoSync = ($systemSettings['gsheets_auto_sync'] ?? '0') === '1';
$gsInterval = (int) ($systemSettings['gsheets_sync_interval'] ?? 15);
if (!in_array($gsInterval, [10, 15, 30, 60], true)) {
    $gsInterval = 15;
}
$gsSyncDeletes = ($systemSettings['gsheets_sync_deletes'] ?? '0') === '1';

$emp1 = $companies[0]['name'] ?? 'Lumbrella Studio';
$emp2 = $companies[1]['name'] ?? 'Solaris Café';

$appsScriptCodigo = <<<'JS'
/**
 * Google Apps Script — Sincronização Bidirecional em Tempo Real (Banco <-> Google Sheets)
 * Preserva a ordem das suas colunas, formatação do cabeçalho e filtros da planilha!
 *
 * Como instalar (1 minuto):
 * 1. Na sua planilha Google Sheets, clique em Extensões > Apps Script.
 * 2. Apague o conteúdo padrão, cole este código e clique em Salvar.
 * 3. Clique em Implantar > Nova implantação > Tipo: App da Web.
 * 4. "Executar como": Eu  |  "Quem pode acessar": Qualquer pessoa.
 * 5. Autorize o script, copie a URL gerada (termina em /exec) e cole no campo "Webhook Apps Script" do Planner.
 */
function doPost(e) {
  var ss = SpreadsheetApp.getActiveSpreadsheet();
  var payload = JSON.parse((e && e.postData && e.postData.contents) ? e.postData.contents : '{}');
  var posts = payload.posts || [];

  // Encontra a aba exata pelo gid (ou usa a primeira aba)
  var sheet = ss.getSheets()[0];
  if (payload.gid !== null && payload.gid !== undefined && String(payload.gid) !== '') {
    var sheets = ss.getSheets();
    for (var i = 0; i < sheets.length; i++) {
      if (String(sheets[i].getSheetId()) === String(payload.gid)) {
        sheet = sheets[i];
        break;
      }
    }
  }

  var padrao = ['Codigo', 'ID', 'Titulo', 'Empresa', 'Tipo', 'Mes', 'Data', 'Hora', 'Campanha', 'Status', 'Copy'];
  var lastCol = Math.max(sheet.getLastColumn(), 1);
  var cabAtual = sheet.getLastRow() >= 1 ? sheet.getRange(1, 1, 1, lastCol).getValues()[0] : [];
  var temCabecalho = cabAtual.some(function(c) { return String(c || '').trim() !== ''; });

  if (!temCabecalho) {
    cabAtual = padrao;
    sheet.getRange(1, 1, 1, cabAtual.length).setValues([cabAtual]).setFontWeight('bold');
  }

  // Mapeia cada coluna existente na linha 1 para o campo correspondente do Planner
  function norm(s) {
    return String(s || '').toLowerCase()
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]+/g, '');
  }
  function campoParaColuna(nomeCol) {
    var n = norm(nomeCol);
    if (!n) return null;
    if (n.indexOf('codigo') >= 0 || n.indexOf('chave') >= 0 || n.indexOf('ref') >= 0 || n === 'cod') return 'Codigo';
    if (n === 'id') return 'ID';
    if (n.indexOf('titulo') >= 0 || n.indexOf('tema') >= 0 || n === 'post' || n === 'title' || n.indexOf('pauta') >= 0) return 'Titulo';
    if (n.indexOf('empresa') >= 0 || n.indexOf('cliente') >= 0 || n.indexOf('marca') >= 0 || n === 'company') return 'Empresa';
    if (n.indexOf('tipo') >= 0 || n.indexOf('formato') >= 0 || n === 'type') return 'Tipo';
    if (n === 'mes' || n === 'month') return 'Mes';
    if (n.indexOf('data') >= 0 || n === 'dia' || n === 'date') return 'Data';
    if (n.indexOf('hora') >= 0 || n.indexOf('horario') >= 0 || n === 'time') return 'Hora';
    if (n.indexOf('campanha') >= 0 || n.indexOf('campaign') >= 0) return 'Campanha';
    if (n === 'status' || n === 'estado' || n === 'categoria' || n === 'situacao') return 'Status';
    if (n === 'copy' || n.indexOf('legenda') >= 0 || n.indexOf('texto') >= 0 || n.indexOf('caption') >= 0) return 'Copy';
    return null;
  }

  var mapaCols = cabAtual.map(campoParaColuna);
  var numCols = cabAtual.length;

  // Limpa apenas os dados a partir da linha 2 (mantendo linha 1, cores, larguras e filtros!)
  var lastRow = sheet.getLastRow();
  if (lastRow > 1) {
    sheet.getRange(2, 1, lastRow - 1, numCols).clearContent();
  }

  if (posts.length > 0) {
    var rows = posts.map(function(p) {
      return mapaCols.map(function(campo) {
        return campo ? String(p[campo] !== undefined && p[campo] !== null ? p[campo] : '') : '';
      });
    });

    // Mantém colunas de Data e Hora em formato texto (@) para evitar distorção de fuso
    for (var c = 0; c < mapaCols.length; c++) {
      if (mapaCols[c] === 'Data' || mapaCols[c] === 'Hora') {
        sheet.getRange(2, c + 1, rows.length, 1).setNumberFormat('@');
      }
    }
    sheet.getRange(2, 1, rows.length, numCols).setValues(rows);
  }

  return ContentService
    .createTextOutput(JSON.stringify({ ok: true, total: posts.length }))
    .setMimeType(ContentService.MimeType.JSON);
}
JS;

$activePage = 'importar';
$pageTitle = 'Planilhas & Sync';
$pageSubtitle = 'Importação Anual/Mensal via CSV, sincronização online com Google Sheets e exportação';

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-7">
    <!-- Abas Internas -->
    <div class="ocultar-scroll flex gap-6 overflow-x-auto border-b borda-fina">
        <button type="button" id="syncTabBtnCsv" onclick="SyncHub.trocarAba('csv')"
                class="shrink-0 border-b-2 pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] <?= $abaInicial === 'csv' ? 'border-[#111111] dark:border-[#F2F1ED] texto-principal' : 'border-transparent texto-suave hover:texto-principal' ?>">
            Importar CSV (Anual / Mensal)
        </button>
        <button type="button" id="syncTabBtnSheets" onclick="SyncHub.trocarAba('sheets')"
                class="shrink-0 border-b-2 pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] <?= $abaInicial === 'sheets' ? 'border-[#111111] dark:border-[#F2F1ED] texto-principal' : 'border-transparent texto-suave hover:texto-principal' ?>">
            Google Sheets (Online)
        </button>
        <button type="button" id="syncTabBtnExport" onclick="SyncHub.trocarAba('export')"
                class="shrink-0 border-b-2 pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] <?= $abaInicial === 'export' ? 'border-[#111111] dark:border-[#F2F1ED] texto-principal' : 'border-transparent texto-suave hover:texto-principal' ?>">
            Exportar CSV
        </button>
    </div>

    <div id="csvResultAlert"></div>

    <!-- =====================================================================
         ABA 1: IMPORTAR CSV (PLANEJAMENTO ANUAL PADRÃO + OPÇÃO MENSAL)
         ===================================================================== -->
    <div id="syncPaneCsv" class="space-y-7 <?= $abaInicial === 'csv' ? '' : 'hidden' ?>">
        <?php if (!$podeImportar): ?>
            <div class="border-l-2 border-[#D92B2B] sup-card px-5 py-4 text-sm">
                <strong>Acesso restrito:</strong> Apenas o perfil <strong>Social Media</strong> pode importar planilhas CSV. Você pode usar a aba <strong>Exportar CSV</strong><?= $podeSyncSheets ? ' ou <strong>Google Sheets</strong>' : '' ?>.
            </div>
        <?php else: ?>
            <section class="border borda-fina sup-card p-5 sm:p-7">
                <div class="mb-5 flex flex-wrap items-center justify-between gap-3 border-b borda-fina pb-4">
                    <div>
                        <h2 class="text-xs font-bold uppercase tracking-[0.14em]">Importação de Planilha CSV para o Banco</h2>
                        <p class="mt-1 text-xs texto-suave">Por padrão importa o <strong>Planejamento Anual inteiro</strong>; você também pode alternar para <strong>Planejamento Mensal</strong>.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="<?= e(BASE_URL) ?>/api/csv_template.php?tipo=anual"
                           class="btn-contorno inline-flex items-center gap-1.5 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-[0.08em]">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
                            <span>Modelo Anual (.csv)</span>
                        </a>
                        <a href="<?= e(BASE_URL) ?>/api/csv_template.php?tipo=mensal"
                           class="btn-sutil inline-flex items-center gap-1.5 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-[0.08em]">
                            <span>Modelo Mensal (.csv)</span>
                        </a>
                    </div>
                </div>

                <form onsubmit="CsvImporter.preview(event)" class="space-y-5">
                    <!-- Seletor Anual (Padrão) vs Mensal -->
                    <div class="flex flex-wrap items-center justify-between gap-4 border-b borda-fina pb-4">
                        <div class="inline-flex border borda-media sup-base">
                            <button type="button" id="btnScopeAnual" onclick="CsvImporter.setPlanScope('anual')"
                                    class="bg-[#111111] text-white dark:bg-[#F2F1ED] dark:text-[#111111] px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                                Planejamento Anual
                            </button>
                            <button type="button" id="btnScopeMensal" onclick="CsvImporter.setPlanScope('mensal')"
                                    class="sup-card texto-suave hover:texto-principal px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                                Planejamento Mensal
                            </button>
                        </div>
                        <input type="hidden" id="csvPlanScope" value="anual">

                        <label class="inline-flex cursor-pointer items-center gap-2 text-xs texto-sec">
                            <input type="checkbox" id="csvUpsertExisting" checked class="h-4 w-4 accent-[#111111] dark:accent-[#F2F1ED]">
                            <span>Atualizar posts já existentes (evitar duplicatas por Código/ID ou Título+Data)</span>
                        </label>
                    </div>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="csvFileInput">Arquivo CSV *</label>
                            <input type="file" id="csvFileInput" accept=".csv,text/csv" required
                                   class="campo-editorial w-full px-3 py-2 text-xs file:mr-3 file:border-0 file:bg-[#111111] dark:file:bg-[#F2F1ED] file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-white dark:file:text-[#111111]">
                        </div>

                        <div>
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="csvDefaultCompany">Empresa padrão (se vazio no CSV)</label>
                            <select id="csvDefaultCompany" class="campo-editorial w-full px-3 py-2 text-sm">
                                <option value="0">— Usar coluna "Empresa" do CSV —</option>
                                <?php foreach ($companies as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>" <?= $empresaPreSelecionada === (int) $c['id'] ? 'selected' : '' ?>>
                                        <?= e($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Campo Ano (Planejamento Anual) -->
                        <div id="csvYearGroup">
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="csvDefaultYear">Ano de referência (p/ datas DD/MM)</label>
                            <input type="number" id="csvDefaultYear" min="2020" max="2050" value="<?= $anoAtual ?>" class="campo-editorial num-tabular w-full px-3 py-2 text-sm">
                        </div>

                        <!-- Campo Mês (Planejamento Mensal) -->
                        <div id="csvMonthGroup" class="hidden">
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="csvDefaultMonth">Mês do Planejamento</label>
                            <input type="month" id="csvDefaultMonth" value="<?= e(date('Y-m')) ?>" class="campo-editorial num-tabular w-full px-3 py-2 text-sm">
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-4 border-t borda-fina pt-4">
                        <p class="max-w-2xl text-xs leading-relaxed texto-suave">
                            <strong class="texto-principal">Colunas aceitas:</strong> <code>Codigo</code> (opcional), <code>Titulo</code> (obrigatório), <code>Empresa</code>, <code>Tipo</code>, <code>Mes</code>, <code>Data</code>, <code>Hora</code>, <code>Campanha</code>, <code>Status</code> e <code>Copy</code>.
                        </p>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="submit" class="btn-sutil px-4 py-2.5 text-xs font-semibold uppercase tracking-[0.1em]">
                                Pré-visualizar
                            </button>
                            <button type="button" id="btnDirectImportCsv" onclick="CsvImporter.importDirect()"
                                    class="btn-primario px-5 py-2.5 text-xs font-semibold uppercase tracking-[0.1em]">
                                Importar Direto p/ Banco
                            </button>
                        </div>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </div>

    <!-- =====================================================================
         ABA 2: GOOGLE SHEETS (SINCRONIZAÇÃO ONLINE + MODELO COMPLETO)
         ===================================================================== -->
    <div id="syncPaneSheets" class="space-y-8 <?= $abaInicial === 'sheets' ? '' : 'hidden' ?>">
        <?php if (!$podeSyncSheets): ?>
            <div class="border-l-2 border-[#D92B2B] sup-card px-5 py-4 text-sm">
                <strong>Acesso restrito:</strong> Apenas <strong>Social Media</strong> ou <strong>Administrador</strong> podem sincronizar a planilha do Google Sheets.
            </div>
        <?php else: ?>
            <!-- Painel de Conexão & Sincronização -->
            <section class="border borda-fina sup-card p-5 sm:p-7">
                <div class="mb-5 flex flex-wrap items-center justify-between gap-3 border-b borda-fina pb-4">
                    <div>
                        <h2 class="text-xs font-bold uppercase tracking-[0.14em]">Sincronização com Google Sheets</h2>
                        <p class="mt-1 text-xs texto-suave">Conecte uma planilha online do Google Sheets para importar e atualizar o planejamento anual automaticamente no banco.</p>
                    </div>
                    <span id="gsLastSyncBadge" class="num-tabular text-xs texto-suave">
                        <?= $gsLastSync !== '' ? 'Última sync: ' . e($gsLastSync) : 'Ainda não sincronizado' ?>
                    </span>
                </div>

                <div class="space-y-4">
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
                        <div class="lg:col-span-6">
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="gsUrlInput">
                                Link da Planilha Google Sheets * <span class="font-normal normal-case tracking-normal">(compartilhada como "Qualquer pessoa com o link pode ver")</span>
                            </label>
                            <input type="url" id="gsUrlInput" value="<?= e($gsUrl) ?>"
                                   placeholder="https://docs.google.com/spreadsheets/d/SEU_ID/edit#gid=0"
                                   class="campo-editorial w-full px-3 py-2 text-sm">
                        </div>

                        <div class="lg:col-span-3">
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="gsDefaultCompany">Empresa padrão</label>
                            <select id="gsDefaultCompany" class="campo-editorial w-full px-3 py-2 text-sm">
                                <option value="0">— Coluna "Empresa" da planilha —</option>
                                <?php foreach ($companies as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>" <?= $gsComp === (int) $c['id'] ? 'selected' : '' ?>>
                                        <?= e($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="lg:col-span-3">
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="gsDefaultYear">Ano de referência</label>
                            <input type="number" id="gsDefaultYear" min="2020" max="2050" value="<?= $gsYear ?>" class="campo-editorial num-tabular w-full px-3 py-2 text-sm">
                        </div>
                    </div>

                    <!-- Campo para envio bidirecional automático (Banco -> Google Sheets) -->
                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="gsWebhookInput">
                            Webhook Apps Script <span class="font-normal normal-case tracking-normal">(necessário para sincronizar automaticamente <strong>Banco → Google Sheets</strong>)</span>
                        </label>
                        <input type="url" id="gsWebhookInput" value="<?= e($gsWebhook) ?>"
                               placeholder="https://script.google.com/macros/s/.../exec"
                               class="campo-editorial w-full px-3 py-2 text-sm">
                    </div>

                    <!-- Painel de Sincronização Automática em Tempo Real (Bidirecional) -->
                    <div class="border borda-fina sup-base p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label class="inline-flex cursor-pointer items-center gap-2.5 text-xs font-semibold uppercase tracking-[0.08em]">
                                <input type="checkbox" id="gsAutoSyncInput" <?= $gsAutoSync ? 'checked' : '' ?>
                                       class="h-4 w-4 accent-[#111111] dark:accent-[#F2F1ED]">
                                <span>Ativar Sincronização Automática em Tempo Real (Bidirecional)</span>
                            </label>

                            <div class="flex items-center gap-2">
                                <label class="text-[11px] uppercase tracking-[0.08em] texto-suave" for="gsSyncIntervalInput">Verificar a cada:</label>
                                <select id="gsSyncIntervalInput" class="campo-editorial num-tabular px-2.5 py-1 text-xs font-semibold">
                                    <option value="10" <?= $gsInterval === 10 ? 'selected' : '' ?>>10 seg</option>
                                    <option value="15" <?= $gsInterval === 15 ? 'selected' : '' ?>>15 seg (Recomendado)</option>
                                    <option value="30" <?= $gsInterval === 30 ? 'selected' : '' ?>>30 seg</option>
                                    <option value="60" <?= $gsInterval === 60 ? 'selected' : '' ?>>60 seg</option>
                                </select>
                            </div>
                        </div>

                        <label class="inline-flex cursor-pointer items-center gap-2 text-xs texto-sec">
                            <input type="checkbox" id="gsSyncDeletesInput" <?= $gsSyncDeletes ? 'checked' : '' ?>
                                   class="h-3.5 w-3.5 accent-[#111111] dark:accent-[#F2F1ED]">
                            <span>Espelhar exclusões da planilha no banco (remove do Planner se uma linha vinculada for apagada no Google Sheets)</span>
                        </label>

                        <div class="grid grid-cols-1 gap-2 border-t borda-fina pt-3 text-[11px] sm:grid-cols-2">
                            <div class="flex items-center gap-2">
                                <span id="gsDirPullDot" class="h-2 w-2 shrink-0 rounded-full <?= ($gsAutoSync && $gsUrl !== '') ? 'bg-emerald-600' : 'bg-neutral-400' ?>"></span>
                                <span class="texto-sec">
                                    <strong class="texto-principal">Planilha → Banco:</strong>
                                    <span id="gsDirPullText"><?= ($gsAutoSync && $gsUrl !== '') ? "Ativo (a cada {$gsInterval}s e ao voltar para a aba)" : ($gsUrl !== '' ? 'Pronto — ative e salve acima' : 'Cole o link da planilha acima') ?></span>
                                </span>
                            </div>
                            <div class="flex items-center gap-2">
                                <span id="gsDirPushDot" class="h-2 w-2 shrink-0 rounded-full <?= ($gsAutoSync && $gsWebhook !== '') ? 'bg-emerald-600' : 'bg-neutral-400' ?>"></span>
                                <span class="texto-sec">
                                    <strong class="texto-principal">Banco → Planilha:</strong>
                                    <span id="gsDirPushText"><?= ($gsAutoSync && $gsWebhook !== '') ? 'Ativo (envio automático imediato ao salvar/editar/excluir)' : ($gsWebhook !== '' ? 'Pronto — ative e salve acima' : 'Configure o Webhook Apps Script abaixo') ?></span>
                                </span>
                            </div>
                        </div>

                        <?php if ($gsWebhook === ''): ?>
                            <div id="gsWebhookMissingNotice" class="flex flex-wrap items-center justify-between gap-2 border-l-2 border-amber-600 bg-amber-500/10 px-3 py-2 text-[11px] text-amber-950 dark:text-amber-200">
                                <span>
                                    <strong>Atenção (Banco → Planilha):</strong> O link comum do Google Sheets permite apenas <em>leitura</em>. Para que alterações feitas no Planner atualizem a planilha automaticamente, cole o <strong>Webhook Apps Script</strong> no campo acima.
                                </span>
                                <button type="button"
                                        onclick="const d = document.getElementById('appsScriptDetails'); if (d) { d.open = true; d.scrollIntoView({behavior:'smooth', block:'center'}); }"
                                        class="btn-sutil shrink-0 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-[0.06em]">
                                    Ver Passo a Passo
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t borda-fina pt-4">
                        <button type="button" onclick="GoogleSheetsSync.saveConfig()"
                                class="btn-primario px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                            Salvar Configuração
                        </button>

                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" id="btnGsPreview" onclick="GoogleSheetsSync.previewPull()"
                                    class="btn-sutil px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                                Pré-visualizar
                            </button>
                            <button type="button" id="btnGsPull" onclick="GoogleSheetsSync.pullNow()"
                                    class="btn-sutil px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                                Puxar Agora (Sheets → Banco)
                            </button>
                            <button type="button" id="btnGsPush" onclick="GoogleSheetsSync.pushNow()"
                                    class="btn-contorno px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                                Enviar Agora (Banco → Sheets)
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- MODELO VISUAL DA PLANILHA GOOGLE SHEETS + PASSO A PASSO -->
            <section class="border borda-fina sup-card p-5 sm:p-7 space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b borda-fina pb-4">
                    <div>
                        <h2 class="text-xs font-bold uppercase tracking-[0.14em]">Modelo da Planilha Google Sheets</h2>
                        <p class="mt-1 text-xs texto-suave">Monte sua planilha exatamente com estas colunas na linha 1 (ou baixe o arquivo pronto e importe no Google Sheets em <em>Arquivo → Importar</em>).</p>
                    </div>
                    <a href="<?= e(BASE_URL) ?>/api/csv_template.php?tipo=sheets"
                       class="btn-contorno inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
                        <span>Baixar Modelo Google Sheets (.csv)</span>
                    </a>
                </div>

                <!-- Tabela Exemplo Real da Estrutura -->
                <div class="overflow-x-auto border borda-fina">
                    <table class="min-w-[880px] w-full divide-y divide-neutral-900/15 dark:divide-neutral-100/15 text-left text-xs">
                        <thead class="sup-base text-[10px] font-bold uppercase tracking-[0.1em] texto-suave">
                            <tr>
                                <th class="px-3 py-2.5">Codigo</th>
                                <th class="px-3 py-2.5">Titulo *</th>
                                <th class="px-3 py-2.5">Empresa *</th>
                                <th class="px-3 py-2.5">Tipo</th>
                                <th class="px-3 py-2.5">Data</th>
                                <th class="px-3 py-2.5">Hora</th>
                                <th class="px-3 py-2.5">Campanha</th>
                                <th class="px-3 py-2.5">Status</th>
                                <th class="px-3 py-2.5">Copy</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-900/10 dark:divide-neutral-100/10 sup-card">
                            <tr>
                                <td class="num-tabular px-3 py-2 font-semibold">PLN-01</td>
                                <td class="px-3 py-2 font-semibold">Lançamento Coleção Verão</td>
                                <td class="px-3 py-2"><?= e($emp1) ?></td>
                                <td class="px-3 py-2">Carrossel</td>
                                <td class="num-tabular px-3 py-2">15/01/<?= $anoAtual ?></td>
                                <td class="num-tabular px-3 py-2">18:00</td>
                                <td class="px-3 py-2">CAMPANHA LUMBRELLA</td>
                                <td class="px-3 py-2">A Agendar</td>
                                <td class="max-w-[200px] truncate px-3 py-2 texto-suave">Deslize para ver a nova linha...</td>
                            </tr>
                            <tr>
                                <td class="num-tabular px-3 py-2 font-semibold">PLN-02</td>
                                <td class="px-3 py-2 font-semibold">Bastidores do Estúdio</td>
                                <td class="px-3 py-2"><?= e($emp1) ?></td>
                                <td class="px-3 py-2">Estático</td>
                                <td class="num-tabular px-3 py-2">22/02/<?= $anoAtual ?></td>
                                <td class="num-tabular px-3 py-2">11:30</td>
                                <td class="px-3 py-2">CAMPANHA LUMBRELLA</td>
                                <td class="px-3 py-2">Idealização</td>
                                <td class="px-3 py-2 texto-suave">(vazio = Idealização)</td>
                            </tr>
                            <tr>
                                <td class="num-tabular px-3 py-2 font-semibold">PLN-03</td>
                                <td class="px-3 py-2 font-semibold">Guia de Extração Especial</td>
                                <td class="px-3 py-2"><?= e($emp2) ?></td>
                                <td class="px-3 py-2">Carrossel</td>
                                <td class="num-tabular px-3 py-2">10/03/<?= $anoAtual ?></td>
                                <td class="num-tabular px-3 py-2">09:00</td>
                                <td class="px-3 py-2">CAFÉ DA ESTAÇÃO</td>
                                <td class="px-3 py-2">Agendado</td>
                                <td class="max-w-[200px] truncate px-3 py-2 texto-suave">V60 ou Prensa Francesa?</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Explicação enxuta em 3 colunas (sem bento) -->
                <div class="grid grid-cols-1 divide-y divide-neutral-900/10 dark:divide-neutral-100/10 border-y borda-fina sm:grid-cols-3 sm:divide-x sm:divide-y-0 text-xs">
                    <div class="py-3.5 sm:pr-4">
                        <strong class="block text-[11px] uppercase tracking-[0.08em]">1. Prepare no Google Sheets</strong>
                        <p class="mt-1 texto-suave">Use a coluna <code>Codigo</code> (ex.: <code>PLN-01</code>) para que futuras sincronizações atualizem a linha existente sem criar duplicatas.</p>
                    </div>
                    <div class="py-3.5 sm:px-4">
                        <strong class="block text-[11px] uppercase tracking-[0.08em]">2. Libere o acesso por link</strong>
                        <p class="mt-1 texto-suave">Clique em <em>Compartilhar</em> no Google Sheets e escolha <strong>"Qualquer pessoa com o link pode ver"</strong> (ou <em>Publicar na Web como CSV</em>).</p>
                    </div>
                    <div class="py-3.5 sm:pl-4">
                        <strong class="block text-[11px] uppercase tracking-[0.08em]">3. Sincronize com 1 clique</strong>
                        <p class="mt-1 texto-suave">Cole a URL acima e clique em <strong>Sincronizar (Sheets → Banco)</strong>. Valores aceitos em <code>Status</code>: Idealização, Em Aprovação, Ajustes, Aprovado, A Agendar, Agendado, Planejado, Publicado.</p>
                    </div>
                </div>

                <!-- Código Apps Script para envio automático Banco -> Google Sheets -->
                <details id="appsScriptDetails" class="border borda-fina sup-base p-4" <?= $gsWebhook === '' ? 'open' : '' ?>>
                    <summary class="cursor-pointer text-xs font-semibold uppercase tracking-[0.1em]">
                        Passo a passo: Código do Google Apps Script para sincronização Banco → Google Sheets
                    </summary>
                    <div class="mt-3 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs texto-suave">Cole em <em>Extensões → Apps Script</em> na sua planilha e publique como App da Web para habilitar o botão <strong>Enviar (Banco → Sheets)</strong>.</p>
                            <button type="button" onclick="App.copyExact(document.getElementById('appsScriptPre').textContent)"
                                    class="btn-sutil shrink-0 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.06em]">
                                Copiar Script
                            </button>
                        </div>
                        <pre id="appsScriptPre" class="max-h-60 overflow-auto border borda-fina sup-card p-3 text-[11px] leading-relaxed"><?= e($appsScriptCodigo) ?></pre>
                    </div>
                </details>
            </section>
        <?php endif; ?>
    </div>

    <!-- =====================================================================
         ABA 3: EXPORTAR CSV (FILTRADO POR EMPRESA, MÊS E ANO)
         ===================================================================== -->
    <div id="syncPaneExport" class="<?= $abaInicial === 'export' ? '' : 'hidden' ?>">
        <section class="border borda-fina sup-card p-5 sm:p-7">
            <div class="mb-5 border-b borda-fina pb-4">
                <h2 class="text-xs font-bold uppercase tracking-[0.14em]">Exportar Planilha de Posts Registrados (.csv)</h2>
                <p class="mt-1 text-xs texto-suave">Exporte todo o planejamento anual ou filtre por mês e empresa. A planilha já sai com a coluna <code>Mes</code> para filtro rápido no Excel.</p>
            </div>

            <form method="GET" action="<?= e(BASE_URL) ?>/api/export_csv.php" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave" for="expEmpresa">Empresa</label>
                    <select id="expEmpresa" name="company_id" class="campo-editorial w-full px-3 py-2 text-xs font-medium">
                        <option value="">Todas as empresas</option>
                        <?php foreach ($companies as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= $empresaPreSelecionada === (int) $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave" for="expMes">Mês</label>
                    <select id="expMes" name="month" class="campo-editorial w-full px-3 py-2 text-xs font-medium">
                        <option value="">Todos os meses (Anual)</option>
                        <?php foreach ($mesesPt as $numMes => $nomeMes): ?>
                            <option value="<?= $numMes ?>"><?= e($nomeMes) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave" for="expAno">Ano</label>
                    <select id="expAno" name="year" class="campo-editorial num-tabular w-full px-3 py-2 text-xs font-medium">
                        <option value="">Todos os anos</option>
                        <?php for ($y = $anoAtual - 1; $y <= $anoAtual + 3; $y++): ?>
                            <option value="<?= $y ?>" <?= $y === $anoAtual ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                    <input type="hidden" name="filter_year" value="1">
                </div>

                <div class="flex items-end">
                    <button type="submit" class="btn-primario inline-flex w-full items-center justify-center gap-1.5 py-2 text-xs font-semibold uppercase tracking-[0.08em]">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
                        <span>Exportar Planilha</span>
                    </button>
                </div>
            </form>
        </section>
    </div>

    <!-- PAINEL COMPARTILHADO DE PRÉ-VISUALIZAÇÃO (CSV LOCAL OU GOOGLE SHEETS) -->
    <section id="csvPreviewPanel" class="hidden border borda-fina sup-card">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b borda-fina px-5 py-4 sm:px-6">
            <div>
                <h2 id="csvPreviewHeading" class="text-xs font-bold uppercase tracking-[0.14em]">Pré-visualização</h2>
                <div id="csvPreviewSummary" class="mt-0.5 text-xs texto-suave"></div>
            </div>
            <button type="button" id="btnCommitCsv" onclick="CsvImporter.commit()"
                    class="btn-primario px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em] disabled:opacity-40">
                Confirmar Gravação no Banco
            </button>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-neutral-900/15 dark:divide-neutral-100/15 text-left">
                <thead class="sup-base">
                    <tr class="text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">
                        <th class="px-4 py-3">Linha</th>
                        <th class="px-4 py-3">Ação</th>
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

<script src="<?= e(BASE_URL) ?>/assets/js/importer.js?v=<?= (int) @filemtime(BASE_PATH . '/assets/js/importer.js') ?>"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
