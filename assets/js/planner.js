/**
 * Módulo Principal do Modal de Postagem (Mockup Instagram + Reordenação de Imagens + Aprovação)
 * e do Calendário Planner (Visão Anual, Mensal e Semanal).
 */

window.PostModal = (function () {
    // Estado interno do modal aberto no momento
    let postAtual = null;
    let listaMidia = [];          // Lista unificada: [{ uid, kind: 'existing'|'new', id?, file_path?, file?, previewUrl, name }]
    let idsRemovidos = [];        // IDs de imagens já salvas que foram removidas nesta edição
    let indiceCarrossel = 0;      // Índice da imagem exibida no mockup do celular
    let chaveTrilhoAtual = '';    // Assinatura da lista de mídia para deslizar suavemente sem recriar o DOM
    let indiceArrasto = null;     // Índice da miniatura sendo arrastada para reordenação
    let toqueInicioX = null;      // Controle de gesto de deslizar (swipe) no carrossel em celulares/tablets
    let contadorUid = 1;

    const cfg = () => window.APP_CONFIG || {};
    const base = () => cfg().baseUrl || '';

    function obterFundoModal() {
        return document.getElementById('postModalBackdrop');
    }

    /** Limpa a lista de imagens em memória e libera URLs temporárias de pré-visualização. */
    function limparEstadoMidia() {
        listaMidia.forEach(item => {
            if (item.kind === 'new' && item.previewUrl) {
                URL.revokeObjectURL(item.previewUrl);
            }
        });
        listaMidia = [];
        idsRemovidos = [];
        indiceCarrossel = 0;
        chaveTrilhoAtual = '';
        indiceArrasto = null;
        const input = document.getElementById('pfImagesInput');
        if (input) input.value = '';
    }

    /**
     * Alterna entre as abas "Detalhes" e "Preview Celular" em telas menores (celular e tablet).
     */
    function alternarAbaMobile(aba) {
        const colEsq = document.getElementById('modalColunaDetalhes');
        const colDir = document.getElementById('modalColunaPreview');
        const btnDet = document.getElementById('tabBtnDetalhes');
        const btnPre = document.getElementById('tabBtnPreview');
        if (!colEsq || !colDir) return;

        const mostrarPreview = aba === 'preview';
        colEsq.classList.toggle('hidden', mostrarPreview);
        colEsq.classList.toggle('lg:block', true);
        colDir.classList.toggle('hidden', !mostrarPreview);
        colDir.classList.toggle('lg:flex', true);

        if (btnDet && btnPre) {
            btnDet.className = mostrarPreview
                ? 'flex-1 border-b-2 border-transparent py-2.5 text-xs font-semibold uppercase tracking-[0.08em] texto-suave transition'
                : 'flex-1 border-b-2 border-[#111111] dark:border-[#F2F1ED] py-2.5 text-xs font-semibold uppercase tracking-[0.08em] texto-principal transition';
            btnPre.className = mostrarPreview
                ? 'flex-1 border-b-2 border-[#111111] dark:border-[#F2F1ED] py-2.5 text-xs font-semibold uppercase tracking-[0.08em] texto-principal transition'
                : 'flex-1 border-b-2 border-transparent py-2.5 text-xs font-semibold uppercase tracking-[0.08em] texto-suave transition';
        }

        if (mostrarPreview) {
            ajustarFormatoSlideAtivo();
        }
    }

    /** Abre o modal em modo de criação de uma nova postagem (exclusivo Social Media). */
    function openNew(empresaId, dataInicial = '') {
        if (!cfg().user || !cfg().user.canCreate) {
            App.toast('Apenas o perfil Social Media pode criar novas postagens.', 'erro');
            return;
        }
        limparEstadoMidia();
        postAtual = null;

        document.getElementById('postModalTitle').textContent = 'Nova Postagem';
        const st = App.statusInfo('idealizacao');
        const badge = document.getElementById('postModalStatusBadge');
        badge.className = `inline-flex items-center px-2 py-0.5 text-[11px] font-semibold uppercase tracking-[0.06em] ${st.badge}`;
        badge.textContent = st.label;

        document.getElementById('postModalCampaignPill').classList.add('hidden');
        document.getElementById('btnDownloadAllMedia').classList.add('hidden');
        document.getElementById('approvalSection').classList.add('hidden');
        document.getElementById('btnDeletePost').classList.add('hidden');
        document.getElementById('btnDeletePost').classList.remove('inline-flex');
        const btnDup = document.getElementById('btnDuplicatePost');
        if (btnDup) { btnDup.classList.add('hidden'); btnDup.classList.remove('inline-flex'); }

        document.getElementById('pfId').value = '';
        document.getElementById('pfCompany').value = String(empresaId || (cfg().companies[0]?.id ?? 1));
        document.getElementById('pfType').value = 'estatico';
        document.getElementById('pfTitle').value = '';
        document.getElementById('pfDate').value = dataInicial || '';
        document.getElementById('pfTime').value = '18:00';
        document.getElementById('pfCampaign').value = '';
        document.getElementById('pfCopy').value = '';

        alternarAbaMobile('detalhes');
        renderizarMiniaturas();
        syncPreview();
        abrirDialogo();
        setTimeout(() => document.getElementById('pfTitle')?.focus(), 60);
    }

    /** Busca um post no servidor pelo ID e abre o modal com todos os dados e comentários. */
    async function openById(postId) {
        try {
            const res = await fetch(`${base()}/api/posts.php?id=${encodeURIComponent(postId)}`);
            const data = await res.json();
            if (!data.ok || !data.post) {
                App.toast(data.error || 'Erro ao carregar postagem.', 'erro');
                return;
            }
            preencherPostExistente(data.post);
            alternarAbaMobile('detalhes');
            abrirDialogo();
        } catch (err) {
            App.toast('Falha ao carregar detalhes da postagem.', 'erro');
        }
    }

    function abrirDialogo() {
        const bd = obterFundoModal();
        if (!bd) return;
        bd.classList.remove('hidden');
        bd.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    }

    /** Preenche o modal com os dados de uma postagem existente (Social Media, Gestor ou Admin). */
    function preencherPostExistente(post) {
        limparEstadoMidia();
        postAtual = post;
        indiceCarrossel = 0;

        // Carrega imagens já salvas na lista unificada de mídia
        listaMidia = (post.images || []).map(img => ({
            uid: `ext_${contadorUid++}`,
            kind: 'existing',
            id: Number(img.id),
            file_path: img.file_path,
            previewUrl: App.assetUrl(img.file_path),
            name: img.original_name || 'imagem',
        }));

        document.getElementById('postModalTitle').textContent = post.title || 'Postagem';
        const st = App.statusInfo(post.status);
        const badge = document.getElementById('postModalStatusBadge');
        badge.className = `inline-flex items-center px-2 py-0.5 text-[11px] font-semibold uppercase tracking-[0.06em] ${st.badge}`;
        badge.textContent = st.label;

        const campPill = document.getElementById('postModalCampaignPill');
        if (post.campaign) {
            campPill.textContent = post.campaign;
            campPill.classList.remove('hidden');
        } else {
            campPill.classList.add('hidden');
        }

        // Botão rápido de download (1 imagem ou pacote ZIP para carrossel)
        const dlBtn = document.getElementById('btnDownloadAllMedia');
        const dlLabel = document.getElementById('btnDownloadAllLabel');
        const salvas = listaMidia.filter(i => i.kind === 'existing');
        if (salvas.length > 0) {
            dlBtn.classList.remove('hidden');
            dlBtn.classList.add('inline-flex');
            if (salvas.length === 1) {
                dlBtn.href = `${base()}/download.php?image_id=${salvas[0].id}`;
                dlLabel.textContent = 'Baixar imagem';
            } else {
                dlBtn.href = `${base()}/download.php?post_id=${post.id}&all=1`;
                dlLabel.textContent = `Baixar (${salvas.length} .zip)`;
            }
        } else {
            dlBtn.classList.add('hidden');
            dlBtn.classList.remove('inline-flex');
        }

        if (cfg().user && cfg().user.canCreate) {
            document.getElementById('pfId').value = String(post.id);
            document.getElementById('pfCompany').value = String(post.company_id);
            document.getElementById('pfType').value = post.post_type || 'estatico';
            document.getElementById('pfTitle').value = post.title || '';
            document.getElementById('pfCampaign').value = post.campaign || '';
            document.getElementById('pfCopy').value = post.copy || '';
            if (post.scheduled_at) {
                const partes = String(post.scheduled_at).split(/[ T]/);
                document.getElementById('pfDate').value = partes[0] || '';
                document.getElementById('pfTime').value = (partes[1] || '18:00').slice(0, 5);
            } else {
                document.getElementById('pfDate').value = '';
                document.getElementById('pfTime').value = '18:00';
            }
            document.getElementById('btnDeletePost').classList.remove('hidden');
            document.getElementById('btnDeletePost').classList.add('inline-flex');
            const btnDup = document.getElementById('btnDuplicatePost');
            if (btnDup) { btnDup.classList.remove('hidden'); btnDup.classList.add('inline-flex'); }
            renderizarMiniaturas();
        } else {
            document.getElementById('roCompany').textContent = `${post.company_name} (${post.instagram_handle})`;
            document.getElementById('roType').textContent = post.post_type === 'carrossel' ? 'Carrossel' : 'Estático';
            document.getElementById('roDate').textContent = App.formatDateBr(post.scheduled_at);
            document.getElementById('roCampaign').textContent = post.campaign || 'Nenhuma';
            const copyBox = document.getElementById('roCopy');
            copyBox.textContent = post.copy ? post.copy : '(Sem copy preenchida — post em Idealização)';
            renderizarGaleriaSomenteLeitura();
        }

        // Exibe seção de Aprovação e Histórico de Comunicação
        document.getElementById('approvalSection').classList.remove('hidden');
        renderizarEstadoAprovacao(post);
        syncPreview();
    }

    /** Renderiza status individuais de Copy e Arte, retornos e lista de comentários. */
    function renderizarEstadoAprovacao(post) {
        const cAppr = App.approvalInfo(post.copy_status);
        const iAppr = App.approvalInfo(post.image_status);

        const cBadge = document.getElementById('apprCopyBadge');
        cBadge.className = `inline-flex items-center px-2 py-0.5 text-[10px] font-semibold uppercase ${cAppr.cls}`;
        cBadge.textContent = cAppr.label;

        const iBadge = document.getElementById('apprImgBadge');
        iBadge.className = `inline-flex items-center px-2 py-0.5 text-[10px] font-semibold uppercase ${iAppr.cls}`;
        iBadge.textContent = iAppr.label;

        document.getElementById('apprCopyFeedback').textContent =
            post.copy_feedback || 'Sem observações registradas para a copy.';
        document.getElementById('apprImgFeedback').textContent =
            post.image_feedback || 'Sem observações registradas para a imagem.';

        const statusSel = document.getElementById('gestorStatusSelect');
        if (statusSel) statusSel.value = post.status;

        const cNote = document.getElementById('gestorCopyNote');
        const iNote = document.getElementById('gestorImgNote');
        if (cNote) cNote.value = '';
        if (iNote) iNote.value = '';

        // Renderiza o estado da Programação Oficial (liberada após Copy + Arte aprovadas)
        renderizarProgramacaoOficial(post);

        // Histórico de comentários
        const lista = document.getElementById('postCommentsList');
        const comentarios = post.comments || [];
        if (!comentarios.length) {
            lista.innerHTML = '<p class="py-2 text-xs texto-suave">Nenhum comentário ainda. Use o campo abaixo para alinhar ajustes entre Social Media e Gestor.</p>';
        } else {
            lista.innerHTML = comentarios.map(cm => {
                const bgCard = cm.action_type === 'aprovacao'
                    ? 'border-l-2 border-emerald-700 bg-emerald-50/50 dark:bg-emerald-950/30'
                    : cm.action_type === 'ajuste'
                        ? 'border-l-2 border-[#D92B2B] bg-red-50/50 dark:bg-red-950/30'
                        : 'border-l-2 border-neutral-900/25 dark:border-neutral-100/25 sup-base';
                const tagAlvo = cm.target_type && cm.target_type !== 'geral'
                    ? `<span class="ml-1.5 border borda-fina sup-card px-1.5 py-0.5 text-[9px] font-semibold uppercase texto-sec">${App.escapeHtml(cm.target_type)}</span>`
                    : '';
                return `
                    <div class="px-3 py-2 text-xs ${bgCard}">
                        <div class="mb-1 flex items-center justify-between gap-2 text-[11px] texto-suave">
                            <div><strong class="font-semibold texto-principal">${App.escapeHtml(cm.user_name || 'Sistema')}</strong>${tagAlvo}</div>
                            <span class="num-tabular">${App.escapeHtml(App.formatDateBr(cm.created_at))}</span>
                        </div>
                        <div class="whitespace-pre-wrap texto-sec">${App.escapeHtml(cm.message)}</div>
                    </div>
                `;
            }).join('');
            lista.scrollTop = lista.scrollHeight;
        }
    }

    /**
     * Renderiza as miniaturas editáveis com suporte a:
     * - Arrastar e soltar (drag & drop) entre QUALQUER imagem (nova ou já salva)
     * - Botões ← e → para reordenar facilmente em celulares e tablets
     * - Pré-visualizar clicando na miniatura, baixar ou remover
     */
    function renderizarMiniaturas() {
        const container = document.getElementById('pfThumbs');
        const dica = document.getElementById('pfReorderHint');
        if (!container) return;

        if (dica) {
            dica.classList.toggle('hidden', listaMidia.length < 2);
        }

        if (!listaMidia.length) {
            container.innerHTML = '';
            return;
        }

        container.innerHTML = listaMidia.map((item, idx) => {
            const ativo = idx === indiceCarrossel
                ? 'border-[#111111] dark:border-[#F2F1ED] ring-1 ring-[#111111] dark:ring-[#F2F1ED]'
                : 'borda-fina';
            const seloNovo = item.kind === 'new'
                ? '<span class="bg-[#D92B2B] px-1 py-0.5 text-[9px] font-semibold uppercase text-white">Novo</span>'
                : '';
            return `
                <div class="miniatura-arrastavel group relative flex flex-col overflow-hidden border sup-card transition ${ativo}"
                     draggable="true"
                     data-idx="${idx}"
                     ondragstart="PostModal.iniciarArrasto(event, ${idx})"
                     ondragover="PostModal.sobreArrasto(event)"
                     ondragleave="PostModal.sairArrasto(event)"
                     ondrop="PostModal.soltarArrasto(event, ${idx})"
                     ondragend="PostModal.finalizarArrasto(event)">
                    <div class="relative aspect-square w-full cursor-pointer overflow-hidden sup-sutil" onclick="PostModal.goToSlide(${idx})">
                        <img src="${App.escapeHtml(item.previewUrl)}" alt="${App.escapeHtml(item.name)}" class="h-full w-full object-cover">
                        <div class="absolute left-1.5 top-1.5 flex items-center gap-1">
                            <span class="num-tabular sup-card px-1.5 py-0.5 text-[10px] font-bold">0${idx + 1}</span>
                            ${seloNovo}
                        </div>
                        <span class="absolute right-1.5 top-1.5 cursor-grab bg-[var(--superficie)]/90 p-0.5 texto-suave" title="Arraste para reordenar">
                            <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-1 border-t borda-fina sup-base px-1.5 py-1">
                        <div class="flex items-center gap-0.5">
                            <button type="button"
                                    class="p-1 texto-principal hover:sup-sutil disabled:opacity-25"
                                    ${idx === 0 ? 'disabled' : ''}
                                    title="Mover para antes"
                                    onclick="PostModal.moverMidia(${idx}, -1)">
                                <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
                            </button>
                            <button type="button"
                                    class="p-1 texto-principal hover:sup-sutil disabled:opacity-25"
                                    ${idx === listaMidia.length - 1 ? 'disabled' : ''}
                                    title="Mover para depois"
                                    onclick="PostModal.moverMidia(${idx}, 1)">
                                <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
                            </button>
                        </div>
                        <div class="flex items-center gap-0.5">
                            ${item.kind === 'existing'
                                ? `<a href="${base()}/download.php?image_id=${item.id}" class="p-1 texto-suave hover:texto-principal" title="Baixar imagem"><svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg></a>`
                                : ''}
                            <button type="button"
                                    class="p-1 text-red-600 dark:text-red-400 hover:bg-red-500/10"
                                    title="Remover imagem"
                                    onclick="PostModal.removerMidia(${idx})">
                                <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                            </button>
                        </div>
                    </div>
                </div>
            `;
        }).join('');
    }

    /** Renderiza galeria de imagens para perfis somente leitura (Gestor e Admin). */
    function renderizarGaleriaSomenteLeitura() {
        const container = document.getElementById('roImages');
        if (!container) return;
        if (!listaMidia.length) {
            container.innerHTML = '<p class="text-xs text-slate-400">Nenhuma imagem anexada ainda.</p>';
            return;
        }
        container.innerHTML = listaMidia.map((item, idx) => `
            <div class="overflow-hidden border borda-fina sup-card">
                <div class="relative aspect-square cursor-pointer sup-sutil" onclick="PostModal.goToSlide(${idx})">
                    <img src="${App.escapeHtml(item.previewUrl)}" alt="${App.escapeHtml(item.name)}" class="h-full w-full object-cover">
                    <span class="num-tabular absolute left-1.5 top-1.5 sup-card px-1.5 py-0.5 text-[10px] font-bold">0${idx + 1}</span>
                </div>
                <div class="flex items-center justify-between border-t borda-fina sup-base px-2 py-1.5">
                    <span class="text-[11px] texto-suave">Slide ${idx + 1}</span>
                    <a href="${base()}/download.php?image_id=${item.id}" class="inline-flex items-center gap-1 text-[11px] font-semibold underline underline-offset-2 hover:text-[#D92B2B]">
                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
                        <span>Baixar</span>
                    </a>
                </div>
            </div>
        `).join('');
    }

    /** Adiciona novas imagens selecionadas pelo usuário à lista unificada. */
    function handleFilesSelected(arquivos) {
        const lista = Array.from(arquivos || []);
        lista.forEach(arquivo => {
            if (!arquivo.type.startsWith('image/')) return;
            listaMidia.push({
                uid: `new_${contadorUid++}`,
                kind: 'new',
                file: arquivo,
                previewUrl: URL.createObjectURL(arquivo),
                name: arquivo.name,
            });
        });

        const campoTipo = document.getElementById('pfType');
        if (campoTipo && listaMidia.length > 1) {
            campoTipo.value = 'carrossel';
        }
        renderizarMiniaturas();
        syncPreview();
    }

    /** Move uma imagem (nova ou existente) para esquerda (-1) ou direita (+1). */
    function moverMidia(indice, deslocamento) {
        const destino = indice + deslocamento;
        if (destino < 0 || destino >= listaMidia.length) return;

        const [movido] = listaMidia.splice(indice, 1);
        listaMidia.splice(destino, 0, movido);

        // Mantém o mockup acompanhando a imagem movida
        indiceCarrossel = destino;
        renderizarMiniaturas();
        syncPreview();
    }

    /** Eventos de arrastar e soltar (drag & drop) nas miniaturas. */
    function iniciarArrasto(evento, idx) {
        indiceArrasto = idx;
        evento.dataTransfer.effectAllowed = 'move';
        evento.currentTarget.classList.add('arrastando');
    }

    function sobreArrasto(evento) {
        evento.preventDefault();
        evento.dataTransfer.dropEffect = 'move';
        evento.currentTarget.classList.add('alvo-soltura');
    }

    function sairArrasto(evento) {
        evento.currentTarget.classList.remove('alvo-soltura');
    }

    function soltarArrasto(evento, destinoIdx) {
        evento.preventDefault();
        evento.currentTarget.classList.remove('alvo-soltura');
        if (indiceArrasto === null || indiceArrasto === destinoIdx) return;

        const [movido] = listaMidia.splice(indiceArrasto, 1);
        listaMidia.splice(destinoIdx, 0, movido);
        indiceCarrossel = destinoIdx;
        indiceArrasto = null;

        renderizarMiniaturas();
        syncPreview();
    }

    function finalizarArrasto(evento) {
        evento.currentTarget.classList.remove('arrastando');
        document.querySelectorAll('.alvo-soltura').forEach(el => el.classList.remove('alvo-soltura'));
        indiceArrasto = null;
    }

    /** Remove uma imagem da lista (registrando exclusão no banco se já existia). */
    function removerMidia(idx) {
        const [removido] = listaMidia.splice(idx, 1);
        if (removido) {
            if (removido.kind === 'existing' && removido.id) {
                idsRemovidos.push(removido.id);
            } else if (removido.kind === 'new' && removido.previewUrl) {
                URL.revokeObjectURL(removido.previewUrl);
            }
        }
        if (indiceCarrossel >= listaMidia.length) {
            indiceCarrossel = Math.max(0, listaMidia.length - 1);
        }
        renderizarMiniaturas();
        syncPreview();
    }

    /**
     * Ajusta suavemente a altura do palco para a imagem atualmente em foco no trilho.
     * Como a moldura do celular tem altura fixa (604px), o aparelho nunca estica.
     */
    function ajustarFormatoSlideAtivo() {
        const imgAtiva = document.querySelector(`.ig-slide-img[data-slide-idx="${indiceCarrossel}"]`);
        if (imgAtiva && imgAtiva.complete && imgAtiva.naturalWidth > 0) {
            ajustarFormatoImagemPreview(imgAtiva);
        }
    }

    function ajustarFormatoImagemPreview(imgEl) {
        const palco = document.getElementById('igMediaStage');
        const infoFormato = document.getElementById('igFormatBadge');
        if (!palco || !imgEl) return;

        // Só aplica a altura quando for o slide ativo (evita saltos durante pré-carga de slides vizinhos)
        const slideIdx = Number(imgEl.dataset.slideIdx ?? indiceCarrossel);
        if (slideIdx !== indiceCarrossel) return;

        const w = imgEl.naturalWidth || 1080;
        const h = imgEl.naturalHeight || 1350;
        if (!w || !h) return;

        const larguraTela = palco.clientWidth || 282;
        const alturaProporcional = Math.round(larguraTela * (h / w));
        const alturaLimitada = Math.max(150, Math.min(360, alturaProporcional));
        palco.style.height = `${alturaLimitada}px`;

        if (infoFormato) {
            infoFormato.textContent = `${w}×${h} • ${App.descreverProporcao(w, h)}`;
            infoFormato.classList.remove('hidden');
        }
    }

    /** Atualiza posição do trilho horizontal, setas, contador e pontos sem recriar as imagens. */
    function atualizarPosicaoTrilho(ehCarrossel) {
        const trilho = document.getElementById('igSlideTrack');
        if (trilho) {
            trilho.style.transform = `translate3d(-${indiceCarrossel * 100}%, 0, 0)`;
        }

        const contador = document.getElementById('igSlideCounter');
        const btnPrev = document.getElementById('igBtnPrev');
        const btnNext = document.getElementById('igBtnNext');
        const mostrarControles = ehCarrossel && listaMidia.length > 1;

        if (contador) {
            contador.textContent = `${indiceCarrossel + 1}/${listaMidia.length}`;
            contador.classList.toggle('hidden', !mostrarControles);
        }
        if (btnPrev) {
            btnPrev.classList.toggle('hidden', !(mostrarControles && indiceCarrossel > 0));
        }
        if (btnNext) {
            btnNext.classList.toggle('hidden', !(mostrarControles && indiceCarrossel < listaMidia.length - 1));
        }

        const bolinhas = document.getElementById('igCarouselDots');
        if (bolinhas) {
            if (mostrarControles) {
                bolinhas.innerHTML = listaMidia.map((_, idx) => {
                    const ativo = idx === indiceCarrossel;
                    return `<button type="button" aria-label="Ir ao slide ${idx + 1}" onclick="PostModal.goToSlide(${idx})" class="rounded-full transition-all duration-200 ${ativo ? 'h-1.5 w-3 bg-[#111111] dark:bg-[#F2F1ED]' : 'h-1.5 w-1.5 bg-neutral-300 dark:bg-neutral-600 hover:bg-neutral-400'}"></button>`;
                }).join('');
            } else {
                bolinhas.innerHTML = '';
            }
        }

        ajustarFormatoSlideAtivo();
    }

    /** Atualiza todo o mockup do Instagram em tempo real (cabeçalho, imagem, carrossel e legenda). */
    function syncPreview() {
        const podeEditar = cfg().user && cfg().user.canCreate;
        const empresaId = podeEditar
            ? document.getElementById('pfCompany')?.value
            : postAtual?.company_id;
        const tipoPost = podeEditar
            ? document.getElementById('pfType')?.value
            : (postAtual?.post_type || 'estatico');
        const titulo = podeEditar
            ? document.getElementById('pfTitle')?.value
            : (postAtual?.title || '');
        const campanha = podeEditar
            ? document.getElementById('pfCampaign')?.value
            : (postAtual?.campaign || '');
        const copy = podeEditar
            ? (document.getElementById('pfCopy')?.value || '')
            : (postAtual?.copy || '');
        const dataVal = podeEditar
            ? document.getElementById('pfDate')?.value
            : (postAtual?.scheduled_at ? String(postAtual.scheduled_at).slice(0, 10) : '');
        const horaVal = podeEditar
            ? document.getElementById('pfTime')?.value
            : (postAtual?.scheduled_at ? String(postAtual.scheduled_at).slice(11, 16) : '');

        const contador = document.getElementById('pfCopyCount');
        if (contador) contador.textContent = `${copy.length} caracteres`;

        const emp = App.getCompany(empresaId);
        const arrobaLimpo = (emp ? emp.instagram_handle : '@empresa').replace(/^@/, '');

        document.getElementById('igHandle').textContent = arrobaLimpo;
        document.getElementById('igCaptionHandle').textContent = arrobaLimpo;
        document.getElementById('igSubline').textContent = campanha ? campanha : (emp ? emp.name : 'Instagram');

        // Avatar da empresa no cabeçalho do post
        const avatarBox = document.getElementById('igAvatarBox');
        if (emp && emp.logo_path) {
            avatarBox.innerHTML = `<img src="${App.escapeHtml(App.assetUrl(emp.logo_path))}" alt="${App.escapeHtml(emp.name)}" class="h-full w-full rounded-full object-cover">`;
        } else {
            const inicial = (emp?.name || 'E').charAt(0).toUpperCase();
            avatarBox.innerHTML = `<div class="flex h-full w-full items-center justify-center rounded-full text-xs font-bold text-white" style="background:${App.escapeHtml(emp?.primary_color || '#2563EB')};">${inicial}</div>`;
        }

        const ehCarrossel = tipoPost === 'carrossel' || listaMidia.length > 1;
        document.getElementById('igPreviewTypeLabel').textContent = ehCarrossel
            ? `Carrossel • ${listaMidia.length} slide${listaMidia.length === 1 ? '' : 's'}`
            : 'Post Estático';

        if (indiceCarrossel >= listaMidia.length) indiceCarrossel = 0;

        const palco = document.getElementById('igMediaStage');
        const bolinhas = document.getElementById('igCarouselDots');
        const infoFormato = document.getElementById('igFormatBadge');

        if (!listaMidia.length) {
            chaveTrilhoAtual = '';
            palco.style.height = '320px';
            if (infoFormato) {
                infoFormato.textContent = 'Padrão 1080×1350 • 4:5';
                infoFormato.classList.remove('hidden');
            }
            palco.innerHTML = `
                <div class="flex h-full flex-col items-center justify-center px-6 text-center texto-suave">
                    <div class="mb-2 flex h-11 w-11 items-center justify-center border borda-fina sup-card">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                    </div>
                    <p class="text-xs font-semibold texto-principal">${App.escapeHtml(titulo || 'Idealização do Post')}</p>
                    <p class="mt-1 text-[11px] leading-snug texto-suave">${ehCarrossel ? 'Envie 2 ou mais artes para navegar no carrossel' : 'A imagem se ajusta proporcionalmente na tela'}</p>
                </div>
            `;
            bolinhas.innerHTML = '';
        } else {
            // Só reconstrói o trilho quando a lista de imagens realmente muda (mantendo a transição suave!)
            const novaChave = listaMidia.map(m => m.uid).join('|');
            if (chaveTrilhoAtual !== novaChave || !document.getElementById('igSlideTrack')) {
                chaveTrilhoAtual = novaChave;
                const slidesHtml = listaMidia.map((item, idx) => `
                    <div class="ig-slide-item">
                        <img class="ig-slide-img"
                             data-slide-idx="${idx}"
                             src="${App.escapeHtml(item.previewUrl)}"
                             alt="${App.escapeHtml(item.name)}"
                             onload="PostModal.ajustarFormatoImagemPreview(this)">
                    </div>
                `).join('');

                palco.innerHTML = `
                    <div id="igSlideTrack" class="ig-trilho-slides">${slidesHtml}</div>
                    <span id="igSlideCounter" class="num-tabular pointer-events-none absolute right-2.5 top-2.5 hidden rounded-full bg-black/70 px-2.5 py-0.5 text-[10px] font-semibold text-white backdrop-blur-xs">1/1</span>
                    <button type="button" id="igBtnPrev" onclick="PostModal.stepSlide(-1)" aria-label="Slide anterior"
                            class="absolute left-2 top-1/2 hidden h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-[#111111] shadow-sm transition hover:bg-white flex">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
                    </button>
                    <button type="button" id="igBtnNext" onclick="PostModal.stepSlide(1)" aria-label="Próximo slide"
                            class="absolute right-2 top-1/2 hidden h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-[#111111] shadow-sm transition hover:bg-white flex">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
                    </button>
                `;
            }

            atualizarPosicaoTrilho(ehCarrossel);
        }

        // Legenda com formatação exata preservada
        const corpoLegenda = document.getElementById('igCaptionBody');
        if (copy.trim() !== '') {
            corpoLegenda.innerHTML = ' ' + App.formatarLegendaInstagram(copy);
        } else {
            corpoLegenda.innerHTML = ' <span class="italic text-slate-400">A legenda aparecerá aqui exatamente como escrita...</span>';
        }

        // Rodapé de data
        const rodapeData = document.getElementById('igDateFoot');
        if (dataVal) {
            const d = dataVal.split('-');
            rodapeData.textContent = `PROGRAMADO PARA ${d[2]}/${d[1]}/${d[0]} ÀS ${horaVal || '12:00'}`;
        } else {
            rodapeData.textContent = 'SEM DATA DEFINIDA • IDEALIZAÇÃO';
        }
    }

    function stepSlide(deslocamento) {
        if (!listaMidia.length) return;
        indiceCarrossel = Math.max(0, Math.min(listaMidia.length - 1, indiceCarrossel + deslocamento));
        if (cfg().user && cfg().user.canCreate) renderizarMiniaturas();
        syncPreview();
    }

    function goToSlide(idx) {
        if (idx >= 0 && idx < listaMidia.length) {
            indiceCarrossel = idx;
            if (cfg().user && cfg().user.canCreate) renderizarMiniaturas();
            syncPreview();
        }
    }

    function copyExactText() {
        const podeEditar = cfg().user && cfg().user.canCreate;
        const texto = podeEditar
            ? (document.getElementById('pfCopy')?.value ?? '')
            : (postAtual?.copy ?? '');
        App.copyExact(texto);
    }

    function submitWithMode(modo) {
        document.getElementById('pfSaveMode').value = modo;
        document.getElementById('postForm').requestSubmit();
    }

    /** Envia o formulário de criação/edição junto com a ordem exata de todas as imagens. */
    async function save(e) {
        e.preventDefault();
        const postId = document.getElementById('pfId').value;
        const fd = new FormData();

        fd.append('csrf_token', cfg().csrfToken);
        fd.append('action', postId ? 'update' : 'create');
        if (postId) fd.append('id', postId);
        fd.append('company_id', document.getElementById('pfCompany').value);
        fd.append('post_type', document.getElementById('pfType').value);
        fd.append('title', document.getElementById('pfTitle').value);
        fd.append('scheduled_date', document.getElementById('pfDate').value);
        fd.append('scheduled_time', document.getElementById('pfTime').value);
        fd.append('campaign', document.getElementById('pfCampaign').value);
        fd.append('copy', document.getElementById('pfCopy').value);
        fd.append('save_mode', document.getElementById('pfSaveMode').value || 'auto');

        if (idsRemovidos.length) {
            fd.append('remove_image_ids', idsRemovidos.join(','));
        }

        // Constrói o mapa unificado de ordem (mantendo novas e antigas na posição exata escolhida)
        const mapaOrdem = [];
        let indiceNovo = 0;
        listaMidia.forEach(item => {
            if (item.kind === 'existing') {
                mapaOrdem.push({ kind: 'existing', id: item.id });
            } else if (item.kind === 'new' && item.file) {
                mapaOrdem.push({ kind: 'new', new_index: indiceNovo });
                fd.append('images[]', item.file, item.name);
                indiceNovo++;
            }
        });
        fd.append('media_layout', JSON.stringify(mapaOrdem));

        try {
            const res = await fetch(`${base()}/api/posts.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao salvar postagem.', 'erro');
                return;
            }
            App.toast(data.message || 'Salvo com sucesso!', 'sucesso');
            preencherPostExistente(data.post);
            atualizarTelaFundo();
        } catch (err) {
            App.toast('Falha de comunicação ao salvar postagem.', 'erro');
        }
    }

    async function removePost() {
        if (!postAtual) return;
        const ok = await deleteById(postAtual.id, postAtual.title);
        if (ok) close();
    }

    /** Exclui uma postagem pelo ID (usado no Modal, Dashboard e Visão Lista). */
    async function deleteById(postId, titulo = '') {
        const msg = titulo
            ? `Deseja realmente excluir o post "${titulo}"?`
            : 'Deseja realmente excluir esta postagem?';
        if (!confirm(msg)) return false;

        const fd = new FormData();
        fd.append('csrf_token', cfg().csrfToken);
        fd.append('action', 'delete');
        fd.append('id', String(postId));

        try {
            const res = await fetch(`${base()}/api/posts.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Não foi possível excluir.', 'erro');
                return false;
            }
            App.toast(data.message || 'Postagem excluída.', 'sucesso');
            atualizarTelaFundo();
            return true;
        } catch (err) {
            App.toast('Erro ao excluir postagem.', 'erro');
            return false;
        }
    }

    /** Duplica a postagem aberta no modal. */
    async function duplicatePost() {
        if (!postAtual) return;
        const criado = await duplicateById(postAtual.id, false);
        if (criado) {
            preencherPostExistente(criado);
        }
    }

    /** Duplica qualquer postagem pelo ID (usado no Modal, Dashboard e Visão Lista). */
    async function duplicateById(postId, recarregar = true) {
        const fd = new FormData();
        fd.append('csrf_token', cfg().csrfToken);
        fd.append('action', 'duplicate');
        fd.append('id', String(postId));

        try {
            const res = await fetch(`${base()}/api/posts.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Não foi possível duplicar.', 'erro');
                return null;
            }
            App.toast(data.message || 'Postagem duplicada!', 'sucesso');
            if (recarregar) atualizarTelaFundo();
            else {
                if (window.PlannerBoard && typeof window.PlannerBoard.reload === 'function') window.PlannerBoard.reload();
                if (window.AutoSheetsSync) AutoSheetsSync.notifyLocalChange();
            }
            return data.post || null;
        } catch (err) {
            App.toast('Erro ao duplicar postagem.', 'erro');
            return null;
        }
    }

    /** Aprova ou solicita ajuste na Copy ou na Imagem (exclusivo Gestor). */
    async function reviewPart(parte, decisao) {
        if (!postAtual) return;
        const campoNota = parte === 'copy'
            ? document.getElementById('gestorCopyNote')
            : document.getElementById('gestorImgNote');
        const retorno = (campoNota?.value || '').trim();

        if (decisao === 'alteracao_solicitada' && !retorno) {
            App.toast('Informe o que precisa ser ajustado antes de solicitar alteração.', 'erro');
            campoNota?.focus();
            return;
        }

        await enviarRequisicaoAprovacao({
            csrf_token: cfg().csrfToken,
            action: parte === 'copy' ? 'review_copy' : 'review_image',
            post_id: postAtual.id,
            decision: decisao,
            feedback: retorno,
        });
    }

    async function approveAll(marcarPlanejado) {
        if (!postAtual) return;
        await enviarRequisicaoAprovacao({
            csrf_token: cfg().csrfToken,
            action: 'approve_all',
            post_id: postAtual.id,
            mark_planned: marcarPlanejado ? 1 : 0,
        });
    }

    async function changeStatus(novoStatus) {
        if (!postAtual) return;
        await enviarRequisicaoAprovacao({
            csrf_token: cfg().csrfToken,
            action: 'set_status',
            post_id: postAtual.id,
            status: novoStatus,
        });
    }

    async function sendComment() {
        if (!postAtual) return;
        const input = document.getElementById('newCommentInput');
        const mensagem = (input?.value || '').trim();
        if (!mensagem) return;

        const ok = await enviarRequisicaoAprovacao({
            csrf_token: cfg().csrfToken,
            action: 'comment',
            post_id: postAtual.id,
            target_type: 'geral',
            message: mensagem,
        });
        if (ok && input) input.value = '';
    }

    /**
     * Controla a seção de Programação Oficial nas Redes (Instagram, Facebook e LinkedIn).
     * Só libera a interação quando Copy e Arte estiverem ambas com status "aprovado".
     */
    function renderizarProgramacaoOficial(post) {
        const badge = document.getElementById('officialPublishBadge');
        const boxBloq = document.getElementById('officialPublishLocked');
        const boxLib = document.getElementById('officialPublishUnlocked');
        if (!badge || !boxBloq || !boxLib) return;

        const copyOk = post.copy_status === 'aprovado';
        const imgOk = post.image_status === 'aprovado';
        const liberado = copyOk && imgOk;

        const gateCopy = document.getElementById('gateCopyStatus');
        const gateImg = document.getElementById('gateImgStatus');
        if (gateCopy) {
            gateCopy.innerHTML = copyOk
                ? '<span class="text-emerald-600 dark:text-emerald-400">●</span> Copy aprovada'
                : '<span class="texto-suave">○</span> Copy pendente';
        }
        if (gateImg) {
            gateImg.innerHTML = imgOk
                ? '<span class="text-emerald-600 dark:text-emerald-400">●</span> Arte aprovada'
                : '<span class="texto-suave">○</span> Arte pendente';
        }

        boxBloq.classList.toggle('hidden', liberado);
        boxLib.classList.toggle('hidden', !liberado);

        if (!liberado) {
            badge.textContent = 'Aguardando Aprovações';
            badge.className = 'inline-flex border borda-fina sup-sutil px-2 py-0.5 text-[10px] font-semibold uppercase tracking-[0.06em] texto-suave';
            return;
        }

        const targets = post.publish_targets_parsed || {};
        const mapaRedes = [
            { key: 'instagram', checkId: 'netCheckInstagram', statusId: 'netStatusInstagram' },
            { key: 'facebook', checkId: 'netCheckFacebook', statusId: 'netStatusFacebook' },
            { key: 'linkedin', checkId: 'netCheckLinkedin', statusId: 'netStatusLinkedin' },
        ];

        let totalProgramadas = 0;
        mapaRedes.forEach(r => {
            const info = targets[r.key] || {};
            const programada = Boolean(info.enabled);
            if (programada) totalProgramadas++;

            const chk = document.getElementById(r.checkId);
            const stEl = document.getElementById(r.statusId);
            if (chk) {
                // Se nenhuma rede foi programada ainda, deixa Instagram pré-marcado por conveniência
                chk.checked = post.official_scheduled_at ? programada : (r.key === 'instagram');
            }
            if (stEl) {
                if (programada) {
                    stEl.textContent = info.status === 'integrado' ? 'Agendado na API' : 'Programado';
                    stEl.className = 'font-semibold text-emerald-700 dark:text-emerald-400';
                } else {
                    stEl.textContent = 'Disponível';
                    stEl.className = 'font-semibold texto-suave';
                }
            }
        });

        const temAgendamento = Boolean(post.official_scheduled_at) && totalProgramadas > 0;
        if (temAgendamento) {
            badge.textContent = `Programado (${totalProgramadas} rede${totalProgramadas === 1 ? '' : 's'})`;
            badge.className = 'inline-flex border border-emerald-700/30 bg-emerald-50 text-emerald-900 dark:border-emerald-400/30 dark:bg-emerald-950/60 dark:text-emerald-200 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-[0.06em]';
        } else {
            badge.textContent = 'Liberado';
            badge.className = 'inline-flex border border-blue-700/30 bg-blue-50 text-blue-900 dark:border-blue-400/30 dark:bg-blue-950/60 dark:text-blue-200 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-[0.06em]';
        }

        const dateInfo = document.getElementById('officialPublishDateInfo');
        const btnConfirm = document.getElementById('btnConfirmOfficialPublish');
        const btnCancel = document.getElementById('btnCancelOfficialPublish');

        if (dateInfo) {
            if (!post.scheduled_at) {
                dateInfo.innerHTML = '<span class="font-semibold text-[#D92B2B]">Defina data e hora do post antes de programar oficialmente.</span>';
            } else if (temAgendamento) {
                dateInfo.innerHTML = `Programado para <strong class="num-tabular texto-principal">${App.escapeHtml(App.formatDateBr(post.scheduled_at))}</strong>`;
            } else {
                dateInfo.innerHTML = `Agendamento previsto: <strong class="num-tabular texto-principal">${App.escapeHtml(App.formatDateBr(post.scheduled_at))}</strong>`;
            }
        }

        if (btnConfirm) {
            btnConfirm.disabled = !post.scheduled_at;
        }
        if (btnCancel) {
            btnCancel.classList.toggle('hidden', !temAgendamento);
        }
    }

    /** Atualiza visual de seleção quando o usuário marca/desmarca redes. */
    function atualizarSelecaoRedes() {
        const redes = ['Instagram', 'Facebook', 'Linkedin'];
        const algumaMarcada = redes.some(r => document.getElementById(`netCheck${r}`)?.checked);
        const btn = document.getElementById('btnConfirmOfficialPublish');
        if (btn && postAtual && postAtual.scheduled_at) {
            btn.disabled = !algumaMarcada;
        }
    }

    /** Registra a programação oficial nas redes selecionadas via api/schedule_publish.php. */
    async function scheduleOfficialPublish() {
        if (!postAtual) return;
        const redes = [];
        if (document.getElementById('netCheckInstagram')?.checked) redes.push('instagram');
        if (document.getElementById('netCheckFacebook')?.checked) redes.push('facebook');
        if (document.getElementById('netCheckLinkedin')?.checked) redes.push('linkedin');

        if (!redes.length) {
            App.toast('Selecione pelo menos uma rede social.', 'erro');
            return;
        }

        try {
            const res = await fetch(`${base()}/api/schedule_publish.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    csrf_token: cfg().csrfToken,
                    action: 'schedule',
                    post_id: postAtual.id,
                    networks: redes,
                }),
            });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Não foi possível programar a publicação.', 'erro');
                return;
            }
            App.toast(data.message || 'Programação oficial registrada!', 'sucesso');
            if (data.post) preencherPostExistente(data.post);
            atualizarTelaFundo();
        } catch (err) {
            App.toast('Falha ao conectar ao servidor.', 'erro');
        }
    }

    /** Cancela a programação oficial salva no post. */
    async function cancelOfficialSchedule() {
        if (!postAtual || !confirm('Deseja cancelar a programação oficial deste post?')) return;
        try {
            const res = await fetch(`${base()}/api/schedule_publish.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    csrf_token: cfg().csrfToken,
                    action: 'cancel',
                    post_id: postAtual.id,
                }),
            });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao cancelar programação.', 'erro');
                return;
            }
            App.toast(data.message || 'Programação cancelada.', 'sucesso');
            if (data.post) preencherPostExistente(data.post);
            atualizarTelaFundo();
        } catch (err) {
            App.toast('Falha ao conectar ao servidor.', 'erro');
        }
    }

    async function enviarRequisicaoAprovacao(payload) {
        try {
            const res = await fetch(`${base()}/api/approvals.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao processar ação.', 'erro');
                return false;
            }
            App.toast(data.message || 'Atualizado!', 'sucesso');
            if (data.post) preencherPostExistente(data.post);
            atualizarTelaFundo();
            return true;
        } catch (err) {
            App.toast('Falha ao conectar ao servidor.', 'erro');
            return false;
        }
    }

    function atualizarTelaFundo() {
        if (window.AutoSheetsSync) {
            AutoSheetsSync.notifyLocalChange();
        }
        if (window.PlannerBoard && typeof window.PlannerBoard.reload === 'function') {
            window.PlannerBoard.reload();
        } else if (window.DASHBOARD_AUTO_RELOAD) {
            setTimeout(() => window.location.reload(), 700);
        }
    }

    function close() {
        const bd = obterFundoModal();
        if (bd) {
            bd.classList.add('hidden');
            bd.classList.remove('flex');
        }
        document.body.classList.remove('overflow-hidden');
        limparEstadoMidia();
        if (window.AutoSheetsSync) {
            AutoSheetsSync.onModalClosed();
        }
    }

    // Inicializa arrastar arquivos na área de envio, swipe no carrossel e fechamento por ESC
    document.addEventListener('DOMContentLoaded', () => {
        const areaEnvio = document.getElementById('pfDropzone');
        if (areaEnvio) {
            ['dragenter', 'dragover'].forEach(ev => areaEnvio.addEventListener(ev, e => {
                e.preventDefault();
                areaEnvio.classList.add('border-blue-500', 'bg-blue-50/60');
            }));
            ['dragleave', 'drop'].forEach(ev => areaEnvio.addEventListener(ev, e => {
                e.preventDefault();
                areaEnvio.classList.remove('border-blue-500', 'bg-blue-50/60');
            }));
            areaEnvio.addEventListener('drop', e => {
                if (e.dataTransfer?.files?.length) {
                    handleFilesSelected(e.dataTransfer.files);
                }
            });
        }

        // Gesto de deslizar (touch swipe) no carrossel do celular
        const palco = document.getElementById('igMediaStage');
        if (palco) {
            palco.addEventListener('touchstart', e => {
                toqueInicioX = e.changedTouches[0]?.clientX ?? null;
            }, { passive: true });
            palco.addEventListener('touchend', e => {
                if (toqueInicioX === null) return;
                const fimX = e.changedTouches[0]?.clientX ?? toqueInicioX;
                const diff = toqueInicioX - fimX;
                if (Math.abs(diff) > 36) {
                    stepSlide(diff > 0 ? 1 : -1);
                }
                toqueInicioX = null;
            }, { passive: true });
        }

        const bd = obterFundoModal();
        if (bd) {
            bd.addEventListener('click', e => {
                if (e.target === bd) close();
            });
        }
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && bd && !bd.classList.contains('hidden')) close();
        });
    });

    return {
        openNew,
        openById,
        close,
        alternarAbaMobile,
        handleFilesSelected,
        moverMidia,
        removerMidia,
        iniciarArrasto,
        sobreArrasto,
        sairArrasto,
        soltarArrasto,
        finalizarArrasto,
        ajustarFormatoImagemPreview,
        syncPreview,
        stepSlide,
        goToSlide,
        copyExactText,
        submitWithMode,
        save,
        removePost,
        deleteById,
        duplicatePost,
        duplicateById,
        reviewPart,
        approveAll,
        changeStatus,
        sendComment,
        atualizarSelecaoRedes,
        scheduleOfficialPublish,
        cancelOfficialSchedule,
    };
})();

/**
 * Calendário do Planner (Estilo Meta Business Suite) — Visão Anual, Mensal e Semanal Responsiva.
 */
window.PlannerBoard = (function () {
    const MESES_PT = [
        'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
        'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
    ];
    const MESES_CURTO = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    const DIAS_SEMANA = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

    let estado = {
        empresaId: 0,
        mesAniversario: 0,
        diaAniversario: 0,
        anoFundacao: 0,
        visao: 'month', // 'month' | 'week' | 'list'
        escopoLista: 'month', // 'month' | 'year' (usado quando visao === 'list')
        ano: new Date().getFullYear(),
        mes: new Date().getMonth() + 1,
        inicioSemana: null,
        filtroStatus: 'all',
        filtroAprovacao: 'all',
        filtroTipo: 'all',
        filtroCampanha: '',
        filtroBusca: '',
        posts: [],
        contagemMensal: {},
    };
    let timerFiltro = null;

    const pad2 = n => String(n).padStart(2, '0');
    const paraIso = d => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;

    function domingoDaSemana(dataObj) {
        const d = new Date(dataObj.getFullYear(), dataObj.getMonth(), dataObj.getDate());
        d.setDate(d.getDate() - d.getDay());
        return d;
    }

    function init(opcoes) {
        estado.empresaId = Number(opcoes.companyId);
        estado.ano = Number(opcoes.year || new Date().getFullYear());
        estado.mes = Number(opcoes.month || (new Date().getMonth() + 1));
        estado.visao = ['week', 'month', 'list'].includes(opcoes.view) ? opcoes.view : 'month';
        estado.mesAniversario = Number(opcoes.birthdayMonth || 0);
        estado.diaAniversario = Number(opcoes.birthdayDay || 0);
        estado.anoFundacao = Number(opcoes.foundedYear || 0);

        const agora = new Date();
        if (agora.getFullYear() === estado.ano && (agora.getMonth() + 1) === estado.mes) {
            estado.inicioSemana = domingoDaSemana(agora);
        } else {
            estado.inicioSemana = domingoDaSemana(new Date(estado.ano, estado.mes - 1, 1));
        }

        renderizarBarraAnual();
        sincronizarControles();
        reload();
    }

    function sincronizarControles() {
        const btnM = document.getElementById('btnViewMonth');
        const btnW = document.getElementById('btnViewWeek');
        const btnL = document.getElementById('btnViewList');
        const ativoCls = 'bg-[#111111] text-white dark:bg-[#F2F1ED] dark:text-[#111111] px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.06em] transition';
        const inativoCls = 'sup-card texto-suave hover:texto-principal px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.06em] transition';

        if (btnM) btnM.className = estado.visao === 'month' ? ativoCls : inativoCls;
        if (btnW) btnW.className = estado.visao === 'week' ? ativoCls : inativoCls;
        if (btnL) btnL.className = estado.visao === 'list' ? ativoCls : inativoCls;

        // Mostra alternador Mês / Ano Todo apenas na visão Lista
        const boxEscopo = document.getElementById('listScopeToggle');
        const btnLM = document.getElementById('btnListScopeMonth');
        const btnLY = document.getElementById('btnListScopeYear');
        if (boxEscopo) {
            boxEscopo.classList.toggle('hidden', estado.visao !== 'list');
            boxEscopo.classList.toggle('inline-flex', estado.visao === 'list');
        }
        const escAtivo = 'bg-[#111111] text-white dark:bg-[#F2F1ED] dark:text-[#111111] px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-[0.06em]';
        const escInativo = 'sup-card texto-suave hover:texto-principal px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-[0.06em]';
        if (btnLM) btnLM.className = estado.escopoLista === 'month' ? escAtivo : escInativo;
        if (btnLY) btnLY.className = estado.escopoLista === 'year' ? escAtivo : escInativo;

        const anoEl = document.getElementById('plannerYearDisplay');
        if (anoEl) anoEl.textContent = String(estado.ano);

        const periodoEl = document.getElementById('plannerPeriodTitle');
        if (periodoEl) {
            if (estado.visao === 'list' && estado.escopoLista === 'year') {
                periodoEl.textContent = `Planejamento Anual — ${estado.ano}`;
            } else if (estado.visao === 'month' || estado.visao === 'list') {
                periodoEl.textContent = `${MESES_PT[estado.mes - 1]} de ${estado.ano}`;
            } else {
                const ini = estado.inicioSemana;
                const fim = new Date(ini.getFullYear(), ini.getMonth(), ini.getDate() + 6);
                periodoEl.textContent = `${pad2(ini.getDate())}/${pad2(ini.getMonth() + 1)} – ${pad2(fim.getDate())}/${pad2(fim.getMonth() + 1)}/${fim.getFullYear()}`;
            }
        }

        // Mantém os links de exportação sincronizados com o mês e ano selecionados no Planner
        const base = (window.APP_CONFIG && window.APP_CONFIG.baseUrl) || '';
        const btnExpMes = document.getElementById('plannerExportMonthBtn');
        const lblExpMes = document.getElementById('plannerExportMonthLabel');
        const btnExpAno = document.getElementById('plannerExportYearBtn');
        if (btnExpMes) {
            btnExpMes.href = `${base}/api/export_csv.php?company_id=${estado.empresaId}&year=${estado.ano}&month=${estado.mes}`;
        }
        if (lblExpMes) {
            lblExpMes.textContent = `Exportar ${MESES_CURTO[estado.mes - 1]}/${estado.ano}`;
        }
        if (btnExpAno) {
            btnExpAno.href = `${base}/api/export_csv.php?company_id=${estado.empresaId}&year=${estado.ano}&filter_year=1`;
        }
    }

    function setView(visao) {
        estado.visao = visao;
        if (visao === 'week') {
            const agora = new Date();
            estado.inicioSemana = (agora.getFullYear() === estado.ano && (agora.getMonth() + 1) === estado.mes)
                ? domingoDaSemana(agora)
                : domingoDaSemana(new Date(estado.ano, estado.mes - 1, 1));
        }
        sincronizarControles();
        reload();
    }

    function setListScope(escopo) {
        estado.escopoLista = escopo === 'year' ? 'year' : 'month';
        sincronizarControles();
        reload();
    }

    function setMonth(mes) {
        estado.mes = mes;
        if (estado.visao === 'list') {
            estado.escopoLista = 'month';
        }
        estado.inicioSemana = domingoDaSemana(new Date(estado.ano, estado.mes - 1, 1));
        renderizarBarraAnual();
        sincronizarControles();
        reload();
    }

    function changeYear(delta) {
        estado.ano += delta;
        estado.inicioSemana = domingoDaSemana(new Date(estado.ano, estado.mes - 1, 1));
        renderizarBarraAnual();
        sincronizarControles();
        reload();
    }

    function navigate(delta) {
        if (estado.visao === 'month') {
            let m = estado.mes + delta;
            let y = estado.ano;
            if (m < 1) { m = 12; y--; }
            if (m > 12) { m = 1; y++; }
            estado.mes = m;
            estado.ano = y;
        } else {
            const prox = new Date(estado.inicioSemana.getFullYear(), estado.inicioSemana.getMonth(), estado.inicioSemana.getDate() + (delta * 7));
            estado.inicioSemana = prox;
            estado.ano = prox.getFullYear();
            estado.mes = prox.getMonth() + 1;
        }
        renderizarBarraAnual();
        sincronizarControles();
        reload();
    }

    function goToday() {
        const agora = new Date();
        estado.ano = agora.getFullYear();
        estado.mes = agora.getMonth() + 1;
        estado.inicioSemana = domingoDaSemana(agora);
        renderizarBarraAnual();
        sincronizarControles();
        reload();
    }

    function applyFilters() {
        estado.filtroStatus = document.getElementById('filterStatus')?.value || 'all';
        estado.filtroAprovacao = document.getElementById('filterApproval')?.value || 'all';
        estado.filtroTipo = document.getElementById('filterType')?.value || 'all';
        estado.filtroCampanha = (document.getElementById('filterCampaign')?.value || '').trim();
        estado.filtroBusca = (document.getElementById('filterSearch')?.value || '').trim();
        atualizarBotaoLimparFiltros();
        reload();
    }

    function applyFiltersDebounced() {
        clearTimeout(timerFiltro);
        timerFiltro = setTimeout(applyFilters, 220);
    }

    function clearFilters() {
        const setVal = (id, val) => { const el = document.getElementById(id); if (el) el.value = val; };
        setVal('filterStatus', 'all');
        setVal('filterApproval', 'all');
        setVal('filterType', 'all');
        setVal('filterCampaign', '');
        setVal('filterSearch', '');
        applyFilters();
    }

    function atualizarBotaoLimparFiltros() {
        const btn = document.getElementById('btnLimparFiltrosPlanner');
        if (!btn) return;
        const temFiltro = estado.filtroStatus !== 'all'
            || estado.filtroAprovacao !== 'all'
            || estado.filtroTipo !== 'all'
            || estado.filtroCampanha !== ''
            || estado.filtroBusca !== '';
        btn.classList.toggle('hidden', !temFiltro);
    }

    /** Renderiza a barra anual de 12 meses (rolável horizontalmente no celular). */
    function renderizarBarraAnual() {
        const bar = document.getElementById('annualMonthsBar');
        if (!bar) return;

        bar.innerHTML = MESES_CURTO.map((nome, idx) => {
            const m = idx + 1;
            const qtd = estado.contagemMensal[m] || 0;
            const ehNiver = m === estado.mesAniversario;
            const ativo = m === estado.mes;
            const cls = ativo
                ? 'bg-[#111111] text-white dark:bg-[#F2F1ED] dark:text-[#111111]'
                : 'sup-card texto-sec hover:sup-sutil hover:texto-principal';
            return `
                <button type="button" onclick="PlannerBoard.setMonth(${m})"
                        class="flex min-w-[68px] flex-col items-center justify-center border-r borda-fina last:border-r-0 px-2 py-2.5 text-center transition ${cls}">
                    <span class="flex items-center gap-1 text-xs font-semibold uppercase tracking-[0.06em]">${nome}${ehNiver ? '<span class="inline-block h-1.5 w-1.5 bg-[#D92B2B]"></span>' : ''}</span>
                    <span class="num-tabular mt-0.5 text-[10px] opacity-65">${qtd}</span>
                </button>
            `;
        }).join('');
    }

    /** Busca posts da empresa para o intervalo visível na API. */
    async function reload() {
        const base = (window.APP_CONFIG && window.APP_CONFIG.baseUrl) || '';
        const params = new URLSearchParams();
        params.set('company_id', String(estado.empresaId));
        params.set('year', String(estado.ano));
        params.set('include_unscheduled', '1');

        if (estado.visao === 'month') {
            const primeiro = new Date(estado.ano, estado.mes - 1, 1);
            const ini = domingoDaSemana(primeiro);
            const fim = new Date(ini.getFullYear(), ini.getMonth(), ini.getDate() + 41);
            params.set('start', paraIso(ini));
            params.set('end', paraIso(fim));
        } else if (estado.visao === 'week') {
            const fim = new Date(estado.inicioSemana.getFullYear(), estado.inicioSemana.getMonth(), estado.inicioSemana.getDate() + 6);
            params.set('start', paraIso(estado.inicioSemana));
            params.set('end', paraIso(fim));
        } else if (estado.visao === 'list') {
            if (estado.escopoLista === 'year') {
                params.set('scope', 'year');
            } else {
                params.set('month', String(estado.mes));
            }
        }

        if (estado.filtroStatus && estado.filtroStatus !== 'all') {
            params.set('status', estado.filtroStatus);
        }
        if (estado.filtroAprovacao && estado.filtroAprovacao !== 'all') {
            params.set('approval', estado.filtroAprovacao);
        }
        if (estado.filtroTipo && estado.filtroTipo !== 'all') {
            params.set('post_type', estado.filtroTipo);
        }
        if (estado.filtroCampanha) {
            params.set('campaign', estado.filtroCampanha);
        }
        if (estado.filtroBusca) {
            params.set('q', estado.filtroBusca);
        }

        try {
            const res = await fetch(`${base}/api/posts.php?${params.toString()}`);
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao carregar calendário.', 'erro');
                return;
            }
            estado.posts = data.posts || [];
            estado.contagemMensal = data.monthly_counts || {};
            const dl = document.getElementById('plannerCampaignSuggestions');
            if (dl && Array.isArray(data.campaigns)) {
                dl.innerHTML = data.campaigns.map(c => `<option value="${App.escapeHtml(c)}"></option>`).join('');
            }
            renderizarBarraAnual();
            renderizarCalendario();
            renderizarBandejaSemData();
        } catch (err) {
            App.toast('Falha ao carregar posts do Planner.', 'erro');
        }
    }

    function agruparPorData() {
        const porData = {};
        const semData = [];
        estado.posts.forEach(post => {
            if (!post.scheduled_at) {
                semData.push(post);
                return;
            }
            const chave = String(post.scheduled_at).slice(0, 10);
            if (!porData[chave]) porData[chave] = [];
            porData[chave].push(post);
        });
        return { porData, semData };
    }

    /** Renderiza o calendário Mensal ou Semanal com design limpo e rolagem responsiva. */
    function renderizarCalendario() {
        const container = document.getElementById('plannerCalendarContainer');
        if (!container) return;

        const { porData } = agruparPorData();
        const hojeIso = paraIso(new Date());
        const podeCriar = window.APP_CONFIG?.user?.canCreate;
        const podeAprovar = window.APP_CONFIG?.user?.canApprove;

        // =====================================================================
        // VISÃO EM LISTA COM CRUD COMPLETO (CRIAR RÁPIDO, EDITAR, DUPLICAR, EXCLUIR E LOTE)
        // =====================================================================
        if (estado.visao === 'list') {
            const opcoesStatus = [
                ['idealizacao', 'Idealização'],
                ['aguardando_aprovacao', 'Em Aprovação'],
                ['ajustes', 'Ajustes'],
                ['aprovado', 'Aprovado'],
                ['a_agendar', 'A Agendar'],
                ['agendado', 'Agendado'],
                ['planejado', 'Planejado'],
                ['publicado', 'Publicado'],
            ];

            const barraCriarLista = podeCriar ? `
                <form onsubmit="PlannerBoard.quickCreateFromList(event)" class="grid grid-cols-1 gap-2 border-b borda-fina sup-base p-3 sm:grid-cols-2 lg:grid-cols-12">
                    <div class="flex gap-1.5 lg:col-span-3">
                        <input type="date" id="lst_new_date" class="campo-editorial num-tabular flex-1 px-2 py-1.5 text-xs" title="Data (opcional)">
                        <input type="time" id="lst_new_time" value="18:00" class="campo-editorial num-tabular w-20 px-1.5 py-1.5 text-xs" title="Horário">
                    </div>
                    <input type="text" id="lst_new_title" required placeholder="Novo post rápido (Título/Tema)..." class="campo-editorial px-2.5 py-1.5 text-xs lg:col-span-4">
                    <select id="lst_new_type" class="campo-editorial px-2 py-1.5 text-xs lg:col-span-2">
                        <option value="estatico">Estático</option>
                        <option value="carrossel">Carrossel</option>
                    </select>
                    <input type="text" id="lst_new_camp" placeholder="Campanha (opcional)" class="campo-editorial px-2.5 py-1.5 text-xs lg:col-span-2">
                    <button type="submit" class="btn-primario px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.06em] lg:col-span-1">+ Criar</button>
                </form>
                <div id="listBulkBar" class="hidden items-center justify-between gap-2 border-b borda-fina bg-red-500/10 px-4 py-2 text-xs">
                    <span id="listBulkCount" class="font-semibold">0 selecionado(s)</span>
                    <button type="button" onclick="PlannerBoard.bulkDeleteSelected()"
                            class="border border-red-700 bg-red-700 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.06em] text-white hover:bg-red-800">
                        Excluir Selecionados
                    </button>
                </div>
            ` : '';

            if (!estado.posts.length) {
                container.innerHTML = `
                    <div class="border borda-fina sup-card">
                        ${barraCriarLista}
                        <div class="py-12 text-center">
                            <p class="text-sm font-semibold">Nenhum post encontrado neste período</p>
                            <p class="mt-1 text-xs texto-suave">Adicione um post rápido acima ou altere para "Ano Todo".</p>
                        </div>
                    </div>
                `;
                return;
            }

            const linhasHtml = estado.posts.map(post => {
                const st = App.statusInfo(post.status);
                const cAppr = App.approvalInfo(post.copy_status);
                const iAppr = App.approvalInfo(post.image_status);
                const dataVal = post.scheduled_at ? String(post.scheduled_at).slice(0, 10) : '';
                const horaVal = post.scheduled_at ? String(post.scheduled_at).slice(11, 16) : '';
                const miniatura = post.images && post.images[0]
                    ? `<img src="${App.escapeHtml(App.assetUrl(post.images[0].file_path))}" alt="" class="h-8 w-8 shrink-0 object-cover sup-sutil cursor-pointer" onclick="PostModal.openById(${post.id})">`
                    : `<div onclick="PostModal.openById(${post.id})" class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center border borda-fina sup-base text-[10px] texto-suave">—</div>`;

                if (podeCriar) {
                    return `
                        <tr class="hover:sup-base">
                            <td class="px-3 py-2.5 text-center">
                                <input type="checkbox" class="lst-row-check h-3.5 w-3.5 accent-[#111111]" value="${post.id}" onchange="PlannerBoard.updateBulkSelection()">
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5">
                                <div class="flex items-center gap-1.5">
                                    <input type="date" id="lst_date_${post.id}" value="${App.escapeHtml(dataVal)}" class="campo-editorial num-tabular px-2 py-1 text-xs">
                                    <input type="time" id="lst_time_${post.id}" value="${App.escapeHtml(horaVal)}" class="campo-editorial num-tabular w-20 px-1.5 py-1 text-xs">
                                </div>
                            </td>
                            <td class="min-w-[220px] px-3 py-2.5">
                                <div class="flex items-center gap-2.5">
                                    ${miniatura}
                                    <input type="text" id="lst_title_${post.id}" value="${App.escapeHtml(post.title)}" class="campo-editorial w-full px-2.5 py-1 text-xs font-medium">
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5">
                                <select id="lst_type_${post.id}" class="campo-editorial px-2 py-1 text-xs">
                                    <option value="estatico" ${post.post_type === 'estatico' ? 'selected' : ''}>Estático</option>
                                    <option value="carrossel" ${post.post_type === 'carrossel' ? 'selected' : ''}>Carrossel</option>
                                </select>
                            </td>
                            <td class="min-w-[140px] px-3 py-2.5">
                                <input type="text" id="lst_camp_${post.id}" value="${App.escapeHtml(post.campaign || '')}" placeholder="—" class="campo-editorial w-full px-2 py-1 text-xs">
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5">
                                <span class="inline-flex px-2 py-0.5 text-[10px] font-semibold uppercase ${st.badge}">${st.label}</span>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5">
                                <div class="flex items-center gap-1 text-[10px]">
                                    <span class="px-1.5 py-0.5 font-semibold ${cAppr.cls}">C: ${cAppr.label}</span>
                                    <span class="px-1.5 py-0.5 font-semibold ${iAppr.cls}">A: ${iAppr.label}</span>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5">
                                <div class="flex items-center gap-1">
                                    <button type="button" onclick="PlannerBoard.saveListRow(${post.id})" class="btn-primario px-2.5 py-1 text-[11px] font-semibold uppercase tracking-[0.05em]">Salvar</button>
                                    <button type="button" onclick="PostModal.openById(${post.id})" class="btn-sutil px-2 py-1 text-[11px] font-semibold" title="Abrir modal completo">Abrir</button>
                                    <button type="button" onclick="PostModal.duplicateById(${post.id})" class="btn-sutil p-1.5" title="Duplicar post">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="8" y="8" width="12" height="12"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/></svg>
                                    </button>
                                    <button type="button" data-title="${App.escapeHtml(post.title)}" onclick="PostModal.deleteById(${post.id}, this.dataset.title)" class="border border-red-700/30 p-1.5 text-red-600 dark:text-red-400 hover:bg-red-700 hover:text-white" title="Excluir post">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    `;
                }

                // Visão Lista para Gestor (troca rápida de Status) e outros perfis
                const celulaStatus = podeAprovar
                    ? `<select onchange="PlannerBoard.quickChangeStatus(${post.id}, this.value)" class="campo-editorial px-2 py-1 text-xs font-semibold">
                            ${opcoesStatus.map(([val, lbl]) => `<option value="${val}" ${post.status === val ? 'selected' : ''}>${lbl}</option>`).join('')}
                       </select>`
                    : `<span class="inline-flex px-2 py-0.5 text-[10px] font-semibold uppercase ${st.badge}">${st.label}</span>`;

                return `
                    <tr class="hover:sup-base">
                        <td class="num-tabular whitespace-nowrap px-3 py-2.5 text-xs texto-sec">${App.escapeHtml(App.formatDateBr(post.scheduled_at))}</td>
                        <td class="min-w-[220px] px-3 py-2.5">
                            <div class="flex items-center gap-2.5">
                                ${miniatura}
                                <button type="button" onclick="PostModal.openById(${post.id})" class="text-left text-xs font-semibold hover:underline">${App.escapeHtml(post.title)}</button>
                            </div>
                        </td>
                        <td class="whitespace-nowrap px-3 py-2.5 text-xs texto-sec">${post.post_type === 'carrossel' ? `Carrossel (${post.images?.length || 0})` : 'Estático'}</td>
                        <td class="whitespace-nowrap px-3 py-2.5 text-xs texto-sec">${post.campaign ? App.escapeHtml(post.campaign) : '<span class="texto-suave">—</span>'}</td>
                        <td class="whitespace-nowrap px-3 py-2.5">${celulaStatus}</td>
                        <td class="whitespace-nowrap px-3 py-2.5">
                            <div class="flex items-center gap-1 text-[10px]">
                                <span class="px-1.5 py-0.5 font-semibold ${cAppr.cls}">C: ${cAppr.label}</span>
                                <span class="px-1.5 py-0.5 font-semibold ${iAppr.cls}">A: ${iAppr.label}</span>
                            </div>
                        </td>
                        <td class="whitespace-nowrap px-3 py-2.5">
                            <button type="button" onclick="PostModal.openById(${post.id})" class="btn-sutil px-2.5 py-1 text-[11px] font-semibold">
                                ${podeAprovar ? 'Revisar' : 'Abrir'}
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');

            container.innerHTML = `
                <div class="overflow-x-auto border borda-fina sup-card">
                    ${barraCriarLista}
                    <table class="min-w-[980px] w-full divide-y divide-neutral-900/15 dark:divide-neutral-100/15 text-left">
                        <thead class="sup-base text-[10px] font-semibold uppercase tracking-[0.12em] texto-suave">
                            <tr>
                                ${podeCriar ? '<th class="w-9 px-3 py-3 text-center"><input type="checkbox" id="lstCheckAll" class="h-3.5 w-3.5 accent-[#111111]" onchange="PlannerBoard.toggleSelectAllList(this.checked)"></th>' : ''}
                                <th class="px-3 py-3">Data e Hora</th>
                                <th class="px-3 py-3">Título / Tema</th>
                                <th class="px-3 py-3">Formato</th>
                                <th class="px-3 py-3">Campanha</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Aprovação</th>
                                <th class="px-3 py-3">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-900/10 dark:divide-neutral-100/10 sup-card">
                            ${linhasHtml}
                        </tbody>
                    </table>
                </div>
            `;
            return;
        }

        if (estado.visao === 'month') {
            const primeiro = new Date(estado.ano, estado.mes - 1, 1);
            const inicio = domingoDaSemana(primeiro);
            const celulas = [];

            for (let i = 0; i < 42; i++) {
                const d = new Date(inicio.getFullYear(), inicio.getMonth(), inicio.getDate() + i);
                const iso = paraIso(d);
                const outroMes = (d.getMonth() + 1) !== estado.mes;
                const ehHoje = iso === hojeIso;
                const postsDia = porData[iso] || [];
                const ehNiver = (d.getMonth() + 1) === estado.mesAniversario && d.getDate() === estado.diaAniversario;
                const idade = Math.max(0, d.getFullYear() - estado.anoFundacao);

                const btnAdd = podeCriar
                    ? `<button type="button" title="Novo post em ${pad2(d.getDate())}/${pad2(d.getMonth() + 1)}"
                               onclick="PostModal.openNew(${estado.empresaId}, '${iso}')"
                               class="flex h-5 w-5 items-center justify-center border borda-fina sup-card texto-sec opacity-100 transition hover:bg-[#111111] hover:text-white dark:hover:bg-[#F2F1ED] dark:hover:text-[#111111] lg:opacity-0 lg:group-hover:opacity-100">
                               <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                           </button>`
                    : '';

                const tagNiver = ehNiver
                    ? `<div class="border-l-2 border-[#D92B2B] bg-red-500/10 px-1.5 py-0.5 text-[10px] font-semibold">Aniversário • ${idade} ano${idade === 1 ? '' : 's'}</div>`
                    : '';

                const cardsDia = postsDia.map(post => {
                    const st = App.statusInfo(post.status);
                    const miniatura = post.images && post.images[0]
                        ? `<img src="${App.escapeHtml(App.assetUrl(post.images[0].file_path))}" alt="" class="h-6 w-6 shrink-0 object-cover sup-sutil">`
                        : '';
                    return `
                        <button type="button" onclick="PostModal.openById(${post.id})"
                                class="w-full border borda-fina sup-card p-1.5 text-left transition hover:borda-media"
                                style="border-left: 3px solid ${st.color};">
                            <div class="flex items-center gap-1.5">
                                ${miniatura}
                                <span class="line-clamp-2 text-[11px] font-semibold leading-tight texto-principal">${App.escapeHtml(post.title)}</span>
                            </div>
                            <div class="mt-1 flex items-center justify-between text-[10px] texto-suave">
                                <span class="num-tabular">${App.formatTime(post.scheduled_at)}</span>
                                <span class="font-semibold" style="color:${st.color};">${st.label}</span>
                            </div>
                        </button>
                    `;
                }).join('');

                celulas.push(`
                    <div class="group flex min-h-[134px] flex-col gap-1.5 border-b border-r borda-fina p-2 ${outroMes ? 'sup-base opacity-60' : 'sup-card'}">
                        <div class="flex items-center justify-between">
                            <span class="num-tabular inline-flex h-6 w-6 items-center justify-center text-xs font-semibold ${ehHoje ? 'bg-[#D92B2B] text-white' : 'texto-sec'}">${d.getDate()}</span>
                            ${btnAdd}
                        </div>
                        ${tagNiver}
                        ${cardsDia}
                    </div>
                `);
            }

            container.innerHTML = `
                <div class="overflow-x-auto border borda-fina sup-card">
                    <div class="min-w-[780px]">
                        <div class="grid grid-cols-7 border-b borda-fina sup-base">
                            ${DIAS_SEMANA.map(w => `<div class="border-r borda-fina last:border-r-0 py-2.5 text-center text-[10px] font-semibold uppercase tracking-[0.14em] texto-suave">${w}</div>`).join('')}
                        </div>
                        <div class="grid grid-cols-7 [&>*:nth-child(7n)]:border-r-0">${celulas.join('')}</div>
                    </div>
                </div>
            `;
        } else {
            // Visão Semanal (estilo Meta Ads Planner — empilha no celular e abre em 7 colunas no desktop)
            const colunas = [];
            for (let i = 0; i < 7; i++) {
                const d = new Date(estado.inicioSemana.getFullYear(), estado.inicioSemana.getMonth(), estado.inicioSemana.getDate() + i);
                const iso = paraIso(d);
                const ehHoje = iso === hojeIso;
                const postsDia = porData[iso] || [];
                const ehNiver = (d.getMonth() + 1) === estado.mesAniversario && d.getDate() === estado.diaAniversario;
                const idade = Math.max(0, d.getFullYear() - estado.anoFundacao);

                const btnAdd = podeCriar
                    ? `<button type="button" title="Novo post neste dia" onclick="PostModal.openNew(${estado.empresaId}, '${iso}')"
                               class="flex h-6 w-6 items-center justify-center border borda-fina sup-card texto-principal transition hover:bg-[#D92B2B] hover:border-[#D92B2B] hover:text-white">
                               <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                           </button>`
                    : '';

                const tagNiver = ehNiver
                    ? `<div class="border-l-2 border-[#D92B2B] bg-red-500/10 px-2 py-1 text-[10px] font-semibold">Aniversário (${idade} anos)</div>`
                    : '';

                const cards = postsDia.length ? postsDia.map(post => {
                    const st = App.statusInfo(post.status);
                    const cOk = post.copy_status === 'aprovado' ? 'text-emerald-600 dark:text-emerald-400' : post.copy_status === 'alteracao_solicitada' ? 'text-[#D92B2B]' : 'texto-suave';
                    const iOk = post.image_status === 'aprovado' ? 'text-emerald-600 dark:text-emerald-400' : post.image_status === 'alteracao_solicitada' ? 'text-[#D92B2B]' : 'texto-suave';
                    const imgHtml = post.images && post.images[0]
                        ? `<div class="aspect-[4/5] w-full overflow-hidden border-b borda-fina sup-sutil"><img src="${App.escapeHtml(App.assetUrl(post.images[0].file_path))}" alt="" class="h-full w-full object-cover"></div>`
                        : `<div class="flex h-20 items-center justify-center border-b border-dashed borda-fina sup-base px-2 text-center text-[10px] texto-suave">${st.label}</div>`;

                    const redesAtivas = [];
                    const targets = post.publish_targets_parsed || {};
                    if (targets.instagram?.enabled) redesAtivas.push('IG');
                    if (targets.facebook?.enabled) redesAtivas.push('FB');
                    if (targets.linkedin?.enabled) redesAtivas.push('IN');
                    const seloRedes = redesAtivas.length
                        ? `<div class="text-[9px] font-bold uppercase tracking-[0.08em] texto-suave">Programado: ${redesAtivas.join(' · ')}</div>`
                        : '';

                    return `
                        <button type="button" onclick="PostModal.openById(${post.id})"
                                class="w-full overflow-hidden border borda-fina sup-card text-left transition hover:borda-media">
                            ${imgHtml}
                            <div class="space-y-1.5 p-2.5">
                                <div class="flex items-center justify-between text-[10px]">
                                    <span class="num-tabular font-bold texto-principal">${App.formatTime(post.scheduled_at)}</span>
                                    <span class="uppercase tracking-[0.05em] texto-suave">
                                        ${post.post_type === 'carrossel' ? `Carrossel (${post.images?.length || 0})` : 'Estático'}
                                    </span>
                                </div>
                                <div class="line-clamp-2 text-xs font-semibold leading-snug texto-principal">${App.escapeHtml(post.title)}</div>
                                ${post.campaign ? `<div class="truncate border-l-2 border-[#D92B2B] pl-1.5 text-[9px] font-semibold uppercase tracking-[0.06em] texto-sec">${App.escapeHtml(post.campaign)}</div>` : ''}
                                ${seloRedes}
                                <div class="flex items-center justify-between pt-1">
                                    <span class="inline-flex items-center px-1.5 py-0.5 text-[9px] font-semibold uppercase ${st.badge}">${st.label}</span>
                                    <span class="text-[10px] font-bold">
                                        <span class="${cOk}">C</span>·<span class="${iOk}">A</span>
                                    </span>
                                </div>
                            </div>
                        </button>
                    `;
                }).join('') : `<div class="py-8 text-center text-[11px] texto-suave">—</div>`;

                colunas.push(`
                    <div class="flex min-h-[240px] flex-col border-b borda-fina sup-card lg:min-h-[440px] lg:border-b-0">
                        <div class="flex items-center justify-between border-b borda-fina px-3 py-2.5 ${ehHoje ? 'bg-[#111111] text-white dark:bg-[#F2F1ED] dark:text-[#111111]' : 'sup-base texto-principal'}">
                            <div>
                                <div class="text-[10px] font-semibold uppercase tracking-[0.12em] opacity-65">${DIAS_SEMANA[d.getDay()]}</div>
                                <div class="num-tabular text-sm font-bold">${pad2(d.getDate())}/${pad2(d.getMonth() + 1)}</div>
                            </div>
                            ${btnAdd}
                        </div>
                        <div class="flex flex-1 flex-col gap-2.5 p-2.5">
                            ${tagNiver}
                            ${cards}
                        </div>
                    </div>
                `);
            }

            container.innerHTML = `<div class="grid grid-cols-1 border borda-fina sup-card sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-7 lg:divide-x lg:divide-neutral-900/15 dark:lg:divide-neutral-100/15">${colunas.join('')}</div>`;
        }
    }

    /** Mostra posts sem data definida (em Idealização) abaixo do calendário. */
    /** Cria um novo post em Idealização diretamente pela linha superior da Visão Lista. */
    async function quickCreateFromList(e) {
        e.preventDefault();
        const cfg = window.APP_CONFIG || {};
        const titulo = (document.getElementById('lst_new_title')?.value || '').trim();
        if (!titulo) return;

        const fd = new FormData();
        fd.append('csrf_token', cfg.csrfToken);
        fd.append('action', 'create');
        fd.append('company_id', String(estado.empresaId));
        fd.append('title', titulo);
        fd.append('scheduled_date', document.getElementById('lst_new_date')?.value || '');
        fd.append('scheduled_time', document.getElementById('lst_new_time')?.value || '18:00');
        fd.append('post_type', document.getElementById('lst_new_type')?.value || 'estatico');
        fd.append('campaign', document.getElementById('lst_new_camp')?.value || '');
        fd.append('save_mode', 'idealizacao');

        try {
            const res = await fetch(`${cfg.baseUrl}/api/posts.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao criar post.', 'erro');
                return;
            }
            App.toast('Post criado em Idealização!', 'sucesso');
            if (window.AutoSheetsSync) AutoSheetsSync.notifyLocalChange();
            reload();
        } catch (err) {
            App.toast('Falha ao criar post.', 'erro');
        }
    }

    function toggleSelectAllList(marcado) {
        document.querySelectorAll('.lst-row-check').forEach(chk => { chk.checked = marcado; });
        updateBulkSelection();
    }

    function updateBulkSelection() {
        const selecionados = Array.from(document.querySelectorAll('.lst-row-check:checked'));
        const bar = document.getElementById('listBulkBar');
        const lbl = document.getElementById('listBulkCount');
        if (!bar) return;
        bar.classList.toggle('hidden', selecionados.length === 0);
        bar.classList.toggle('flex', selecionados.length > 0);
        if (lbl) lbl.textContent = `${selecionados.length} post(s) selecionado(s)`;
    }

    async function bulkDeleteSelected() {
        const ids = Array.from(document.querySelectorAll('.lst-row-check:checked')).map(c => c.value);
        if (!ids.length) return;
        if (!confirm(`Deseja realmente excluir ${ids.length} post(s) selecionado(s)?`)) return;

        const cfg = window.APP_CONFIG || {};
        const fd = new FormData();
        fd.append('csrf_token', cfg.csrfToken);
        fd.append('action', 'bulk_delete');
        fd.append('ids', ids.join(','));

        try {
            const res = await fetch(`${cfg.baseUrl}/api/posts.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao excluir posts.', 'erro');
                return;
            }
            App.toast(data.message || 'Posts excluídos!', 'sucesso');
            if (window.AutoSheetsSync) AutoSheetsSync.notifyLocalChange();
            reload();
        } catch (err) {
            App.toast('Falha ao excluir posts.', 'erro');
        }
    }

    /** Salva edição rápida feita diretamente na linha da Visão Lista (Social Media). */
    async function saveListRow(postId) {
        const cfg = window.APP_CONFIG || {};
        const fd = new FormData();
        fd.append('csrf_token', cfg.csrfToken);
        fd.append('action', 'quick_update');
        fd.append('id', String(postId));
        fd.append('title', document.getElementById(`lst_title_${postId}`)?.value || '');
        fd.append('scheduled_date', document.getElementById(`lst_date_${postId}`)?.value || '');
        fd.append('scheduled_time', document.getElementById(`lst_time_${postId}`)?.value || '');
        fd.append('post_type', document.getElementById(`lst_type_${postId}`)?.value || 'estatico');
        fd.append('campaign', document.getElementById(`lst_camp_${postId}`)?.value || '');

        try {
            const res = await fetch(`${cfg.baseUrl}/api/posts.php`, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao salvar linha.', 'erro');
                return;
            }
            App.toast(data.message || 'Alterações salvas!', 'sucesso');
            if (window.AutoSheetsSync) AutoSheetsSync.notifyLocalChange();
            reload();
        } catch (err) {
            App.toast('Falha ao salvar linha.', 'erro');
        }
    }

    /** Altera status diretamente na linha da Visão Lista (Gestor). */
    async function quickChangeStatus(postId, novoStatus) {
        const cfg = window.APP_CONFIG || {};
        try {
            const res = await fetch(`${cfg.baseUrl}/api/approvals.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    csrf_token: cfg.csrfToken,
                    action: 'set_status',
                    post_id: postId,
                    status: novoStatus,
                }),
            });
            const data = await res.json();
            if (!data.ok) {
                App.toast(data.error || 'Erro ao atualizar status.', 'erro');
                return;
            }
            App.toast(data.message || 'Status atualizado!', 'sucesso');
            if (window.AutoSheetsSync) AutoSheetsSync.notifyLocalChange();
            reload();
        } catch (err) {
            App.toast('Falha ao atualizar status.', 'erro');
        }
    }

    function renderizarBandejaSemData() {
        const bandeja = document.getElementById('unscheduledTray');
        const lista = document.getElementById('unscheduledList');
        if (!bandeja || !lista) return;

        // Na visão Lista os posts sem data já aparecem diretamente na tabela
        if (estado.visao === 'list') {
            bandeja.classList.add('hidden');
            return;
        }

        const { semData } = agruparPorData();
        if (!semData.length) {
            bandeja.classList.add('hidden');
            return;
        }
        bandeja.classList.remove('hidden');
        lista.innerHTML = semData.map(post => {
            const st = App.statusInfo(post.status);
            return `
                <button type="button" onclick="PostModal.openById(${post.id})"
                        class="flex min-w-[220px] flex-col gap-1 border borda-fina sup-card px-3.5 py-2.5 text-left transition hover:borda-media"
                        style="border-left: 3px solid ${st.color};">
                    <span class="text-xs font-semibold texto-principal">${App.escapeHtml(post.title)}</span>
                    <div class="flex items-center justify-between gap-2 text-[11px] texto-suave">
                        <span>${post.post_type === 'carrossel' ? 'Carrossel' : 'Estático'}</span>
                        <span class="font-semibold" style="color:${st.color};">${st.label}</span>
                    </div>
                </button>
            `;
        }).join('');
    }

    return {
        init,
        setView,
        setListScope,
        setMonth,
        changeYear,
        navigate,
        goToday,
        applyFilters,
        applyFiltersDebounced,
        clearFilters,
        saveListRow,
        quickCreateFromList,
        toggleSelectAllList,
        updateBulkSelection,
        bulkDeleteSelected,
        quickChangeStatus,
        reload,
    };
})();
