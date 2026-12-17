/**
 * Módulo de Planilhas & Sync:
 * - SyncHub: alterna entre as 3 abas (Importar CSV, Google Sheets, Exportar CSV)
 * - CsvImporter: importação Anual/Mensal via arquivo CSV com pré-visualização e gravação direta
 * - GoogleSheetsSync: salva link, pré-visualiza, sincroniza Sheets -> Banco e envia Banco -> Sheets
 */

window.SyncHub = (function () {
    function trocarAba(aba) {
        const mapa = {
            csv: { btn: 'syncTabBtnCsv', pane: 'syncPaneCsv' },
            sheets: { btn: 'syncTabBtnSheets', pane: 'syncPaneSheets' },
            export: { btn: 'syncTabBtnExport', pane: 'syncPaneExport' },
        };
        Object.keys(mapa).forEach(chave => {
            const ativo = chave === aba;
            const btn = document.getElementById(mapa[chave].btn);
            const pane = document.getElementById(mapa[chave].pane);
            if (pane) pane.classList.toggle('hidden', !ativo);
            if (btn) {
                btn.className = ativo
                    ? 'shrink-0 border-b-2 border-[#111111] dark:border-[#F2F1ED] pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] texto-principal'
                    : 'shrink-0 border-b-2 border-transparent pb-2.5 text-xs font-semibold uppercase tracking-[0.12em] texto-suave hover:texto-principal';
            }
        });
        document.getElementById('csvPreviewPanel')?.classList.add('hidden');
    }
    return { trocarAba };
})();

window.CsvImporter = (function () {
    let linhasAnalisadas = [];
    let origemAtual = 'csv'; // 'csv' | 'sheets'

    const cfg = () => window.APP_CONFIG || {};
    const base = () => cfg().baseUrl || '';

    /** Alterna entre modo Planejamento Anual (padrão) e Planejamento Mensal. */
    function setPlanScope(escopo) {
        const ehMensal = escopo === 'mensal';
        const campo = document.getElementById('csvPlanScope');
        if (campo) campo.value = ehMensal ? 'mensal' : 'anual';

        const btnA = document.getElementById('btnScopeAnual');
        const btnM = document.getElementById('btnScopeMensal');
        const ativoCls = 'bg-[#111111] text-white dark:bg-[#F2F1ED] dark:text-[#111111] px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]';
        const inativoCls = 'sup-card texto-suave hover:texto-principal px-4 py-2 text-xs font-semibold uppercase tracking-[0.08em]';
        if (btnA) btnA.className = !ehMensal ? ativoCls : inativoCls;
        if (btnM) btnM.className = ehMensal ? ativoCls : inativoCls;

        document.getElementById('csvYearGroup')?.classList.toggle('hidden', ehMensal);
        document.getElementById('csvMonthGroup')?.classList.toggle('hidden', !ehMensal);
    }

    function montarFormBase(modo) {
        const campoArquivo = document.getElementById('csvFileInput');
        if (!campoArquivo || !campoArquivo.files || !campoArquivo.files.length) {
            App.toast('Selecione um arquivo .csv primeiro.', 'erro');
            return null;
        }
        const fd = new FormData();
        fd.append('csrf_token', cfg().csrfToken);
        fd.append('mode', modo);
        fd.append('csv_file', campoArquivo.files[0]);
        fd.append('plan_scope', document.getElementById('csvPlanScope')?.value || 'anual');
        fd.append('default_company_id', document.getElementById('csvDefaultCompany')?.value || '0');
        fd.append('default_year', document.getElementById('csvDefaultYear')?.value || String(new Date().getFullYear()));
        fd.append('default_month', document.getElementById('csvDefaultMonth')?.value || '');
        fd.append('upsert_existing', document.getElementById('csvUpsertExisting')?.checked ? '1' : '0');
        return fd;
    }

    async function preview(e) {
        if (e) e.preventDefault();
        const fd = montarFormBase('preview');
        if (!fd) return;

        try {
            const res = await fetch(`${base()}/api/import_csv.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao ler o arquivo CSV.', 'erro');
                return;
            }
            origemAtual = 'csv';
            renderizarPrevia(data, 'Pré-visualização — Arquivo CSV');
        } catch (err) {
            App.toast('Erro de comunicação ao processar o CSV.', 'erro');
        }
    }

    function renderizarPrevia(data, tituloCabecalho = 'Pré-visualização') {
        linhasAnalisadas = data.rows || [];
        const painel = document.getElementById('csvPreviewPanel');
        const heading = document.getElementById('csvPreviewHeading');
        const resumo = document.getElementById('csvPreviewSummary');
        const corpo = document.getElementById('csvPreviewBody');
        const btnConfirmar = document.getElementById('btnCommitCsv');

        if (heading) heading.textContent = tituloCabecalho;
        painel.classList.remove('hidden');

        resumo.innerHTML = `
            <strong class="texto-principal">${data.total}</strong> linha(s) lida(s) •
            <span class="font-semibold text-emerald-700 dark:text-emerald-400">${data.to_create ?? data.valid} nova(s)</span> •
            <span class="font-semibold text-blue-700 dark:text-blue-400">${data.to_update ?? 0} atualização(ões)</span> •
            <span class="font-semibold ${data.errors ? 'text-red-600 dark:text-red-400' : 'texto-suave'}">${data.errors} erro(s)</span>
        `;

        btnConfirmar.disabled = (data.valid ?? 0) <= 0;

        corpo.innerHTML = linhasAnalisadas.map(r => {
            const st = App.statusInfo(r.status);
            const tagAcao = r.error
                ? '<span class="border border-red-700/35 bg-red-500/10 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-red-700 dark:text-red-300">Erro</span>'
                : (r.action === 'update'
                    ? '<span class="border border-blue-700/30 bg-blue-500/10 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-blue-700 dark:text-blue-300">Atualizar</span>'
                    : '<span class="border border-emerald-700/30 bg-emerald-500/10 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-emerald-700 dark:text-emerald-300">Novo</span>');

            return `
                <tr class="${r.error ? 'bg-red-500/10' : 'hover:sup-base'}">
                    <td class="num-tabular whitespace-nowrap px-4 py-3 text-xs texto-suave">#${r.line}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-xs">${tagAcao}</td>
                    <td class="px-4 py-3 text-xs">
                        <div class="font-semibold texto-principal">${App.escapeHtml(r.title || '—')}</div>
                        ${r.external_ref ? `<div class="text-[10px] texto-suave">Cód: ${App.escapeHtml(r.external_ref)}</div>` : ''}
                        ${r.error ? `<div class="mt-1 text-[11px] font-medium text-red-600 dark:text-red-400">${App.escapeHtml(r.error)}</div>` : ''}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-xs texto-sec">${App.escapeHtml(r.company_name)}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-xs">
                        <span class="border borda-fina sup-sutil px-2 py-0.5 text-[11px] font-medium">${r.post_type === 'carrossel' ? 'Carrossel' : 'Estático'}</span>
                    </td>
                    <td class="num-tabular whitespace-nowrap px-4 py-3 text-xs texto-sec">${App.escapeHtml(App.formatDateBr(r.scheduled_at))}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-xs font-medium">${r.campaign ? App.escapeHtml(r.campaign) : '<span class="texto-suave">—</span>'}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-xs">
                        <span class="inline-flex px-2 py-0.5 text-[10px] font-semibold uppercase ${st.badge}">${st.label}</span>
                    </td>
                    <td class="max-w-[220px] truncate px-4 py-3 text-xs texto-suave">${App.escapeHtml((r.copy || '').replace(/\n/g, ' '))}</td>
                </tr>
            `;
        }).join('');
        painel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    async function commit() {
        const validas = linhasAnalisadas.filter(r => !r.error);
        if (!validas.length) {
            App.toast('Não há linhas válidas para gravar.', 'erro');
            return;
        }

        const btn = document.getElementById('btnCommitCsv');
        btn.disabled = true;
        btn.textContent = 'Gravando...';

        const fd = new FormData();
        fd.append('csrf_token', cfg().csrfToken);
        fd.append('mode', 'commit');
        fd.append('upsert_existing', (origemAtual === 'sheets' || document.getElementById('csvUpsertExisting')?.checked) ? '1' : '0');
        fd.append('rows_json', JSON.stringify(validas));

        try {
            const res = await fetch(`${base()}/api/import_csv.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao gravar posts.', 'erro');
                return;
            }
            App.toast(data.message || 'Posts gravados no banco!', 'sucesso');
            exibirAlertaResultado(data.message || 'Importação concluída!');
            if (window.AutoSheetsSync) AutoSheetsSync.notifyLocalChange();
            linhasAnalisadas = [];
            document.getElementById('csvPreviewPanel').classList.add('hidden');
            const fInput = document.getElementById('csvFileInput');
            if (fInput) fInput.value = '';
        } catch (err) {
            App.toast('Falha ao gravar posts no banco.', 'erro');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Confirmar Gravação no Banco';
        }
    }

    async function importDirect() {
        const fd = montarFormBase('direct');
        if (!fd) return;

        const btn = document.getElementById('btnDirectImportCsv');
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Importando...';
        }

        try {
            const res = await fetch(`${base()}/api/import_csv.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao importar CSV.', 'erro');
                return;
            }
            App.toast(data.message || 'Posts gravados no banco!', 'sucesso');
            exibirAlertaResultado(data.message || 'Posts gravados no banco de dados!');
            if (window.AutoSheetsSync) AutoSheetsSync.notifyLocalChange();
            document.getElementById('csvPreviewPanel').classList.add('hidden');
            const fInput = document.getElementById('csvFileInput');
            if (fInput) fInput.value = '';
        } catch (err) {
            App.toast('Falha ao conectar ao servidor.', 'erro');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.textContent = 'Importar Direto p/ Banco';
            }
        }
    }

    function exibirAlertaResultado(mensagem) {
        const box = document.getElementById('csvResultAlert');
        if (!box) return;
        box.innerHTML = `
            <div class="flex items-start justify-between gap-3 border-l-2 border-emerald-700 sup-card px-4 py-3 text-sm">
                <div>
                    <strong>Concluído:</strong> ${App.escapeHtml(mensagem)}
                    Acesse o Dashboard ou o Planner da empresa nas abas acima (inclusive no modo <strong>Lista</strong> para edição rápida).
                </div>
                <button type="button" onclick="this.closest('#csvResultAlert').innerHTML=''" class="texto-suave hover:texto-principal text-xs font-bold" title="Fechar">✕</button>
            </div>
        `;
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function exibirAlertaErro(mensagem) {
        const box = document.getElementById('csvResultAlert');
        if (!box) return;
        box.innerHTML = `
            <div class="flex items-start justify-between gap-3 border-l-2 border-[#D92B2B] bg-red-500/10 px-4 py-3 text-sm text-red-900 dark:text-red-200">
                <div>
                    <strong class="uppercase tracking-[0.06em] text-xs block mb-0.5">Atenção — Não foi possível concluir</strong>
                    <span>${App.escapeHtml(mensagem)}</span>
                </div>
                <button type="button" onclick="this.closest('#csvResultAlert').innerHTML=''" class="shrink-0 text-xs font-bold opacity-70 hover:opacity-100" title="Fechar">✕</button>
            </div>
        `;
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function limparAlertas() {
        const box = document.getElementById('csvResultAlert');
        if (box) box.innerHTML = '';
    }

    function receberPreviaExterna(data, titulo) {
        origemAtual = 'sheets';
        limparAlertas();
        renderizarPrevia(data, titulo);
    }

    return { setPlanScope, preview, commit, importDirect, receberPreviaExterna, exibirAlertaResultado, exibirAlertaErro, limparAlertas };
})();

window.GoogleSheetsSync = (function () {
    const cfg = () => window.APP_CONFIG || {};
    const base = () => cfg().baseUrl || '';

    function montarDados(acao) {
        const fd = new FormData();
        fd.append('csrf_token', cfg().csrfToken);
        fd.append('action', acao);
        fd.append('gsheets_url', (document.getElementById('gsUrlInput')?.value || '').trim());
        fd.append('gsheets_webhook_url', (document.getElementById('gsWebhookInput')?.value || '').trim());
        fd.append('gsheets_default_company', document.getElementById('gsDefaultCompany')?.value || '0');
        fd.append('gsheets_default_year', document.getElementById('gsDefaultYear')?.value || String(new Date().getFullYear()));
        fd.append('gsheets_auto_sync', document.getElementById('gsAutoSyncInput')?.checked ? '1' : '0');
        fd.append('gsheets_sync_interval', document.getElementById('gsSyncIntervalInput')?.value || '15');
        fd.append('gsheets_sync_deletes', document.getElementById('gsSyncDeletesInput')?.checked ? '1' : '0');
        return fd;
    }

    function atualizarStatusDirecoes(autoAtivo, intervalo, temPull, temPush) {
        const pullDot = document.getElementById('gsDirPullDot');
        const pullTxt = document.getElementById('gsDirPullText');
        const pushDot = document.getElementById('gsDirPushDot');
        const pushTxt = document.getElementById('gsDirPushText');

        if (pullDot) pullDot.className = `h-2 w-2 shrink-0 rounded-full ${(autoAtivo && temPull) ? 'bg-emerald-600' : 'bg-neutral-400'}`;
        if (pullTxt) {
            pullTxt.textContent = (autoAtivo && temPull)
                ? `Ativo (a cada ${intervalo}s e ao voltar para a aba)`
                : (temPull ? 'Pronto — ative e salve acima' : 'Cole o link da planilha acima');
        }

        if (pushDot) pushDot.className = `h-2 w-2 shrink-0 rounded-full ${(autoAtivo && temPush) ? 'bg-emerald-600' : 'bg-neutral-400'}`;
        if (pushTxt) {
            pushTxt.textContent = (autoAtivo && temPush)
                ? 'Ativo (envio automático imediato ao salvar/editar/excluir)'
                : (temPush ? 'Pronto — ative e salve acima' : 'Configure o Webhook Apps Script abaixo');
        }
        const avisoHook = document.getElementById('gsWebhookMissingNotice');
        if (avisoHook) avisoHook.classList.toggle('hidden', Boolean(temPush));
    }

    async function chamarApi(acao) {
        const res = await fetch(`${base()}/api/google_sheets.php`, { method: 'POST', body: montarDados(acao) });
        const texto = await res.text();
        try {
            return JSON.parse(texto);
        } catch (e) {
            return { ok: false, error: `Resposta inesperada do servidor (HTTP ${res.status}). Verifique se o WAMP/PHP está ativo.` };
        }
    }

    async function saveConfig() {
        CsvImporter.limparAlertas();
        try {
            const data = await chamarApi('save_config');
            if (!data.ok) {
                const msg = data.error || 'Erro ao salvar configuração.';
                App.toast(msg, 'erro');
                CsvImporter.exibirAlertaErro(msg);
                return;
            }
            App.toast(data.message || 'Configuração salva!', 'sucesso');
            CsvImporter.exibirAlertaResultado(data.message || 'Configuração salva!');
            atualizarStatusDirecoes(data.auto_sync, data.interval, data.has_pull, data.has_push);
            if (window.AutoSheetsSync) {
                AutoSheetsSync.applyConfig({
                    autoSync: Boolean(data.auto_sync),
                    interval: Number(data.interval) || 15,
                    hasPull: Boolean(data.has_pull),
                    hasPush: Boolean(data.has_push),
                });
                if (data.auto_sync && data.has_pull) {
                    AutoSheetsSync.syncNow();
                }
            }
        } catch (err) {
            const msg = 'Falha ao salvar configuração no servidor.';
            App.toast(msg, 'erro');
            CsvImporter.exibirAlertaErro(msg);
        }
    }

    async function previewPull() {
        const url = (document.getElementById('gsUrlInput')?.value || '').trim();
        if (!url) {
            const msg = 'Cole o link da planilha do Google Sheets no campo acima antes de pré-visualizar.';
            App.toast(msg, 'erro');
            CsvImporter.exibirAlertaErro(msg);
            return;
        }
        CsvImporter.limparAlertas();
        const btn = document.getElementById('btnGsPreview');
        if (btn) { btn.disabled = true; btn.textContent = 'Lendo planilha...'; }
        try {
            const data = await chamarApi('preview_pull');
            if (!data.ok) {
                const msg = data.error || 'Não foi possível ler a planilha online.';
                App.toast(msg, 'erro');
                CsvImporter.exibirAlertaErro(msg);
                return;
            }
            CsvImporter.receberPreviaExterna(data, 'Pré-visualização — Google Sheets Online');
        } catch (err) {
            const msg = 'Falha ao conectar ao Google Sheets.';
            App.toast(msg, 'erro');
            CsvImporter.exibirAlertaErro(msg);
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'Pré-visualizar'; }
        }
    }

    async function pullNow() {
        const url = (document.getElementById('gsUrlInput')?.value || '').trim();
        if (!url) {
            const msg = 'Cole o link da planilha do Google Sheets no campo acima antes de sincronizar.';
            App.toast(msg, 'erro');
            CsvImporter.exibirAlertaErro(msg);
            return;
        }
        CsvImporter.limparAlertas();
        const btn = document.getElementById('btnGsPull');
        if (btn) { btn.disabled = true; btn.textContent = 'Sincronizando...'; }
        try {
            const data = await chamarApi('pull');
            if (!data.ok) {
                const msg = data.error || 'Erro na sincronização.';
                App.toast(msg, 'erro');
                CsvImporter.exibirAlertaErro(msg);
                return;
            }
            App.toast(data.message || 'Sincronizado!', 'sucesso');
            CsvImporter.exibirAlertaResultado(data.message);
            const badge = document.getElementById('gsLastSyncBadge');
            if (badge && data.last_sync) badge.textContent = `Última sync: ${data.last_sync}`;
            document.getElementById('csvPreviewPanel')?.classList.add('hidden');
        } catch (err) {
            const msg = 'Falha ao sincronizar com Google Sheets.';
            App.toast(msg, 'erro');
            CsvImporter.exibirAlertaErro(msg);
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'Puxar Agora (Sheets → Banco)'; }
        }
    }

    async function pushNow() {
        const webhook = (document.getElementById('gsWebhookInput')?.value || '').trim();
        if (!webhook) {
            const msg = 'Para enviar do Banco para o Google Sheets, informe primeiro a URL do Webhook Apps Script no campo "Webhook Apps Script" (veja o passo a passo abaixo).';
            App.toast(msg, 'erro');
            CsvImporter.exibirAlertaErro(msg);
            return;
        }
        CsvImporter.limparAlertas();
        const btn = document.getElementById('btnGsPush');
        if (btn) { btn.disabled = true; btn.textContent = 'Enviando...'; }
        try {
            const data = await chamarApi('push');
            if (!data.ok) {
                const msg = data.error || 'Erro ao enviar para o Google Sheets.';
                App.toast(msg, 'erro');
                CsvImporter.exibirAlertaErro(msg);
                return;
            }
            App.toast(data.message || 'Enviado!', 'sucesso');
            CsvImporter.exibirAlertaResultado(data.message);
            const badge = document.getElementById('gsLastSyncBadge');
            if (badge && data.last_sync) badge.textContent = `Última sync: ${data.last_sync}`;
        } catch (err) {
            const msg = 'Falha ao enviar para o Google Sheets.';
            App.toast(msg, 'erro');
            CsvImporter.exibirAlertaErro(msg);
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'Enviar Agora (Banco → Sheets)'; }
        }
    }

    return { saveConfig, previewPull, pullNow, pushNow };
})();
