/**
 * Módulo de Importação de Planilha CSV (Pré-visualização + Gravação em Lote)
 */

window.CsvImporter = (function () {
    let linhasAnalisadas = [];

    const cfg = () => window.APP_CONFIG || {};
    const base = () => cfg().baseUrl || '';

    /** Envia o arquivo CSV para leitura e validação prévia no servidor. */
    async function preview(e) {
        if (e) e.preventDefault();
        const campoArquivo = document.getElementById('csvFileInput');
        if (!campoArquivo || !campoArquivo.files || !campoArquivo.files.length) {
            App.toast('Selecione um arquivo .csv primeiro.', 'erro');
            return;
        }

        const fd = new FormData();
        fd.append('csrf_token', cfg().csrfToken);
        fd.append('mode', 'preview');
        fd.append('csv_file', campoArquivo.files[0]);
        fd.append('default_company_id', document.getElementById('csvDefaultCompany')?.value || '0');
        fd.append('default_month', document.getElementById('csvDefaultMonth')?.value || '');

        try {
            const res = await fetch(`${base()}/api/import_csv.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao ler o arquivo CSV.', 'erro');
                return;
            }
            linhasAnalisadas = data.rows || [];
            renderizarPrevia(data);
        } catch (err) {
            App.toast('Erro de comunicação ao processar o CSV.', 'erro');
        }
    }

    /** Exibe a tabela de pré-visualização destacando eventuais erros por linha. */
    function renderizarPrevia(data) {
        const painel = document.getElementById('csvPreviewPanel');
        const resumo = document.getElementById('csvPreviewSummary');
        const corpo = document.getElementById('csvPreviewBody');
        const btnConfirmar = document.getElementById('btnCommitCsv');

        painel.classList.remove('hidden');
        resumo.innerHTML = `
            <strong class="texto-principal">${data.total}</strong> linha(s) lida(s) (delimitador <code class="sup-sutil px-1 py-0.5 text-xs">${App.escapeHtml(data.delimiter)}</code>) •
            <span class="font-semibold text-emerald-700 dark:text-emerald-400">${data.valid} válida(s)</span> •
            <span class="font-semibold ${data.errors ? 'text-red-600 dark:text-red-400' : 'texto-suave'}">${data.errors} com erro</span>
        `;

        btnConfirmar.disabled = data.valid <= 0;

        corpo.innerHTML = linhasAnalisadas.map(r => {
            const st = App.statusInfo(r.status);
            return `
                <tr class="${r.error ? 'bg-red-500/10' : 'hover:sup-base'}">
                    <td class="num-tabular whitespace-nowrap px-4 py-3 text-xs texto-suave">#${r.line}</td>
                    <td class="px-4 py-3 text-xs">
                        <div class="font-semibold texto-principal">${App.escapeHtml(r.title || '—')}</div>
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
                    <td class="max-w-[240px] truncate px-4 py-3 text-xs texto-suave">${App.escapeHtml((r.copy || '').replace(/\n/g, ' '))}</td>
                </tr>
            `;
        }).join('');
    }

    /** Confirma e grava todas as linhas válidas no banco de dados. */
    async function commit() {
        const validas = linhasAnalisadas.filter(r => !r.error);
        if (!validas.length) {
            App.toast('Não há linhas válidas para importar.', 'erro');
            return;
        }

        const btn = document.getElementById('btnCommitCsv');
        btn.disabled = true;
        btn.textContent = 'Importando...';

        const fd = new FormData();
        fd.append('csrf_token', cfg().csrfToken);
        fd.append('mode', 'commit');
        fd.append('rows_json', JSON.stringify(validas));

        try {
            const res = await fetch(`${base()}/api/import_csv.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao importar posts.', 'erro');
                btn.disabled = false;
                btn.textContent = 'Confirmar Importação';
                return;
            }
            App.toast(data.message || 'Posts importados!', 'sucesso');
            document.getElementById('csvResultAlert').innerHTML = `
                <div class="mb-5 border-l-2 border-emerald-700 sup-card px-4 py-3 text-sm">
                    <strong>Importação concluída:</strong> ${data.created} post(s) criado(s) com sucesso.
                    Selecione a empresa nas abas acima para abrir o Planner e anexar as artes.
                </div>
            `;
            linhasAnalisadas = [];
            document.getElementById('csvPreviewPanel').classList.add('hidden');
            document.getElementById('csvFileInput').value = '';
        } catch (err) {
            App.toast('Falha ao gravar posts importados.', 'erro');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Confirmar Importação';
        }
    }

    /** Envia o CSV e grava diretamente todas as linhas válidas no banco de dados. */
    async function importDirect() {
        const campoArquivo = document.getElementById('csvFileInput');
        if (!campoArquivo || !campoArquivo.files || !campoArquivo.files.length) {
            App.toast('Selecione um arquivo .csv primeiro.', 'erro');
            return;
        }

        const btn = document.getElementById('btnDirectImportCsv');
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Importando...';
        }

        const fd = new FormData();
        fd.append('csrf_token', cfg().csrfToken);
        fd.append('mode', 'direct');
        fd.append('csv_file', campoArquivo.files[0]);
        fd.append('default_company_id', document.getElementById('csvDefaultCompany')?.value || '0');
        fd.append('default_month', document.getElementById('csvDefaultMonth')?.value || '');

        try {
            const res = await fetch(`${base()}/api/import_csv.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao importar CSV.', 'erro');
                return;
            }
            App.toast(data.message || 'Posts gravados no banco!', 'sucesso');
            document.getElementById('csvResultAlert').innerHTML = `
                <div class="mb-5 border-l-2 border-emerald-700 sup-card px-4 py-3 text-sm">
                    <strong>Importação concluída:</strong> ${data.created} post(s) adicionado(s) ao banco de dados.
                    ${data.skipped ? `(${data.skipped} linha(s) ignorada(s) por falta de título ou empresa). ` : ''}
                    Acesse o Dashboard ou o Planner da empresa nas abas acima para conferir.
                </div>
            `;
            document.getElementById('csvPreviewPanel').classList.add('hidden');
            campoArquivo.value = '';
        } catch (err) {
            App.toast('Falha ao conectar ao servidor.', 'erro');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.textContent = 'Importar Direto p/ Banco';
            }
        }
    }

    return { preview, commit, importDirect };
})();
