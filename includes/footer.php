    </main>
</div>

<!-- =========================================================================
     Modal Global Minimalista (Modo Claro/Escuro) + Mockup Celular Fixo com
     Transição Suave de Slides
     ========================================================================= -->
<div id="postModalBackdrop" role="dialog" aria-modal="true" aria-labelledby="postModalTitle"
     class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-0 backdrop-blur-[2px] sm:p-4 lg:p-6">
    <div class="flex h-full w-full flex-col overflow-hidden border-neutral-900/25 dark:border-neutral-100/20 sup-base sm:h-auto sm:max-h-[92vh] sm:max-w-6xl sm:border">

        <!-- Cabeçalho do Modal -->
        <div class="flex flex-wrap items-center justify-between gap-3 border-b borda-fina sup-card px-4 py-3.5 sm:px-6">
            <div class="flex min-w-0 flex-wrap items-center gap-2.5">
                <h2 id="postModalTitle" class="truncate text-base font-bold tracking-tight sm:text-lg">Postagem</h2>
                <span id="postModalStatusBadge" class="inline-flex items-center px-2 py-0.5 text-[11px] font-semibold uppercase tracking-[0.06em] border borda-fina sup-sutil texto-sec">Idealização</span>
                <span id="postModalCampaignPill" class="hidden border-l-2 border-[#D92B2B] pl-2 text-[11px] font-semibold uppercase tracking-[0.08em]"></span>
            </div>

            <div class="flex items-center gap-2">
                <button type="button" onclick="PostModal.copyExactText()" title="Copia a copy preservando quebras de linha e emojis"
                        class="btn-sutil inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="9" y="9" width="13" height="13"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/></svg>
                    <span class="hidden sm:inline">Copiar Copy</span>
                    <span class="sm:hidden">Copy</span>
                </button>

                <a href="#" id="btnDownloadAllMedia"
                   class="btn-sutil hidden items-center gap-1.5 px-3 py-1.5 text-xs font-semibold">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
                    <span id="btnDownloadAllLabel">Baixar</span>
                </a>

                <button type="button" onclick="PostModal.close()" aria-label="Fechar janela"
                        class="btn-sutil inline-flex h-8 w-8 items-center justify-center">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
        </div>

        <!-- Abas internas no Celular e Tablet (< lg) -->
        <div class="flex border-b borda-fina sup-card px-4 lg:hidden">
            <button type="button" id="tabBtnDetalhes" onclick="PostModal.alternarAbaMobile('detalhes')"
                    class="flex-1 border-b-2 border-[#111111] dark:border-[#F2F1ED] py-2.5 text-xs font-semibold uppercase tracking-[0.08em]">
                Detalhes &amp; Aprovação
            </button>
            <button type="button" id="tabBtnPreview" onclick="PostModal.alternarAbaMobile('preview')"
                    class="flex-1 border-b-2 border-transparent py-2.5 text-xs font-semibold uppercase tracking-[0.08em] texto-suave">
                Preview Celular
            </button>
        </div>

        <!-- Corpo Dividido -->
        <div class="grid flex-1 grid-cols-1 overflow-y-auto lg:grid-cols-[minmax(0,1fr)_370px] lg:overflow-hidden">

            <!-- COLUNA ESQUERDA -->
            <div id="modalColunaDetalhes" class="space-y-6 sup-card p-4 sm:p-6 lg:overflow-y-auto lg:border-r lg:borda-fina">
                <?php if (canCreatePosts($currentUser)): ?>
                <form id="postForm" onsubmit="PostModal.save(event)" class="space-y-4">
                    <input type="hidden" name="id" id="pfId" value="">
                    <input type="hidden" name="save_mode" id="pfSaveMode" value="auto">

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="pfCompany">Empresa *</label>
                            <select id="pfCompany" name="company_id" required onchange="PostModal.syncPreview()"
                                    class="campo-editorial w-full px-3 py-2 text-sm">
                                <?php foreach ($companies as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?> (<?= e($c['instagram_handle']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="pfType">Tipo de Post *</label>
                            <select id="pfType" name="post_type" onchange="PostModal.syncPreview()"
                                    class="campo-editorial w-full px-3 py-2 text-sm">
                                <option value="estatico">Estático (1 imagem)</option>
                                <option value="carrossel">Carrossel (vários slides)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="pfTitle">
                            Título / Tema * <span class="font-normal normal-case tracking-normal">(suficiente para Idealização)</span>
                        </label>
                        <input type="text" id="pfTitle" name="title" required placeholder="Ex: Lançamento Coleção Luz de Verão" oninput="PostModal.syncPreview()"
                               class="campo-editorial w-full px-3 py-2 text-sm">
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="pfDate">Data</label>
                            <input type="date" id="pfDate" name="scheduled_date" onchange="PostModal.syncPreview()"
                                   class="campo-editorial num-tabular w-full px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="pfTime">Horário</label>
                            <input type="time" id="pfTime" name="scheduled_time" value="18:00" onchange="PostModal.syncPreview()"
                                   class="campo-editorial num-tabular w-full px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="pfCampaign">Campanha</label>
                            <input type="text" id="pfCampaign" name="campaign" placeholder="Ex: CAMPANHA LUMBRELLA" oninput="PostModal.syncPreview()"
                                   class="campo-editorial w-full px-3 py-2 text-sm">
                        </div>
                    </div>

                    <div>
                        <div class="mb-1.5 flex items-center justify-between">
                            <label class="text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave" for="pfCopy">Copy / Legenda</label>
                            <span id="pfCopyCount" class="num-tabular text-[11px] texto-suave">0 caracteres</span>
                        </div>
                        <textarea id="pfCopy" name="copy" rows="5" oninput="PostModal.syncPreview()"
                                  placeholder="Escreva a legenda exatamente como será publicada (quebras de linha e emojis preservados)..."
                                  class="campo-editorial w-full px-3 py-2.5 text-sm leading-relaxed"></textarea>
                    </div>

                    <!-- Área de Envio + Reordenação de Imagens -->
                    <div>
                        <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                            <label class="text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave">Imagem(ns) do Post</label>
                            <span id="pfReorderHint" class="hidden text-[11px] font-medium text-[#D92B2B]">
                                Arraste as miniaturas ou use as setas para alterar a ordem
                            </span>
                        </div>
                        <div id="pfDropzone" onclick="document.getElementById('pfImagesInput').click()"
                             class="cursor-pointer border border-dashed borda-media sup-base px-4 py-5 text-center transition hover:border-current">
                            <div class="flex items-center justify-center gap-2 text-xs font-semibold uppercase tracking-[0.08em]">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 16V4"/><path d="M7 9l5-5 5 5"/><path d="M4 20h16"/></svg>
                                <span>Clique ou arraste imagens aqui</span>
                            </div>
                            <div class="mt-1 text-xs texto-suave">1080×1350 (4:5), 1080×1080 ou outros formatos • JPG, PNG, WEBP, GIF ou SVG</div>
                            <input type="file" id="pfImagesInput" accept="image/*" multiple class="hidden" onchange="PostModal.handleFilesSelected(this.files)">
                        </div>
                        <div id="pfThumbs" class="mt-3 grid grid-cols-2 gap-2.5 sm:grid-cols-3 md:grid-cols-4"></div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t borda-fina pt-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" id="btnDeletePost" onclick="PostModal.removePost()"
                                    class="hidden items-center gap-1.5 border border-red-700/40 px-3 py-2 text-xs font-semibold uppercase tracking-[0.06em] text-red-600 dark:text-red-400 transition hover:bg-red-700 hover:text-white">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                <span>Excluir</span>
                            </button>
                            <button type="button" id="btnDuplicatePost" onclick="PostModal.duplicatePost()"
                                    class="btn-sutil hidden items-center gap-1.5 px-3 py-2 text-xs font-semibold uppercase tracking-[0.06em]">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="9" y="9" width="13" height="13"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/></svg>
                                <span>Duplicar</span>
                            </button>
                        </div>
                        <div class="ml-auto flex flex-wrap gap-2">
                            <button type="button" onclick="PostModal.submitWithMode('idealizacao')"
                                    class="btn-sutil px-4 py-2 text-xs font-semibold uppercase tracking-[0.06em]">
                                Salvar Idealização
                            </button>
                            <button type="button" onclick="PostModal.submitWithMode('aprovacao')"
                                    class="btn-primario px-4 py-2 text-xs font-semibold uppercase tracking-[0.06em]">
                                Enviar p/ Aprovação
                            </button>
                        </div>
                    </div>
                </form>
                <?php else: ?>
                <!-- Visão somente leitura para Gestor e Admin -->
                <div id="readonlyPostView" class="space-y-5">
                    <div class="grid grid-cols-2 gap-4 border-y borda-fina py-3.5 text-xs sm:grid-cols-4">
                        <div><span class="block text-[10px] uppercase tracking-[0.12em] texto-suave">Empresa</span><strong id="roCompany" class="mt-1 block font-semibold">—</strong></div>
                        <div><span class="block text-[10px] uppercase tracking-[0.12em] texto-suave">Tipo</span><strong id="roType" class="mt-1 block font-semibold">—</strong></div>
                        <div><span class="block text-[10px] uppercase tracking-[0.12em] texto-suave">Agendamento</span><strong id="roDate" class="num-tabular mt-1 block font-semibold">—</strong></div>
                        <div><span class="block text-[10px] uppercase tracking-[0.12em] texto-suave">Campanha</span><strong id="roCampaign" class="mt-1 block font-semibold">Nenhuma</strong></div>
                    </div>

                    <div>
                        <div class="mb-1.5 flex items-center justify-between">
                            <span class="text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave">Copy (Formatação Original)</span>
                            <button type="button" onclick="PostModal.copyExactText()" class="inline-flex items-center gap-1 text-xs font-semibold underline underline-offset-4 hover:text-[#D92B2B]">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="9" y="9" width="13" height="13"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/></svg>
                                <span>Copiar texto exato</span>
                            </button>
                        </div>
                        <div id="roCopy" class="max-h-56 overflow-y-auto whitespace-pre-wrap break-words border borda-fina sup-base p-3.5 text-sm leading-relaxed"></div>
                    </div>

                    <div>
                        <span class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave">Arquivos de Imagem</span>
                        <div id="roImages" class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 md:grid-cols-4"></div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Aprovação de Copy e Imagens + Comentários -->
                <div id="approvalSection" class="hidden space-y-5 border-t borda-fina pt-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-xs font-bold uppercase tracking-[0.12em]">Aprovação de Copy e Imagens</h3>
                        <?php if (canApprovePosts($currentUser)): ?>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" onclick="PostModal.approveAll(true)"
                                    class="btn-primario inline-flex items-center gap-1.5 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-[0.06em]">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                                <span>Aprovar (A Agendar)</span>
                            </button>
                            <select id="gestorStatusSelect" onchange="PostModal.changeStatus(this.value)"
                                    class="campo-editorial px-2.5 py-1.5 text-xs font-semibold">
                                <option value="idealizacao">Idealização</option>
                                <option value="aguardando_aprovacao">Em Aprovação</option>
                                <option value="ajustes">Ajustes</option>
                                <option value="aprovado">Aprovado</option>
                                <option value="a_agendar">A Agendar</option>
                                <option value="agendado">Agendado</option>
                                <option value="planejado">Planejado</option>
                                <option value="publicado">Publicado</option>
                            </select>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="grid grid-cols-1 divide-y divide-neutral-900/15 dark:divide-neutral-100/15 border-y borda-fina sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                        <!-- Aprovação Copy -->
                        <div class="py-4 sm:pr-4">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold uppercase tracking-[0.08em]">Copy / Legenda</span>
                                <span id="apprCopyBadge" class="inline-flex border borda-fina sup-sutil px-2 py-0.5 text-[10px] font-semibold uppercase">Pendente</span>
                            </div>
                            <p id="apprCopyFeedback" class="mb-3 min-h-[18px] text-xs texto-suave"></p>
                            <?php if (canApprovePosts($currentUser)): ?>
                                <textarea id="gestorCopyNote" rows="2" placeholder="Observação ou ajuste necessário na copy..."
                                          class="campo-editorial mb-2 w-full px-2.5 py-2 text-xs"></textarea>
                                <div class="grid grid-cols-2 gap-2">
                                    <button type="button" onclick="PostModal.reviewPart('copy', 'aprovado')" class="inline-flex items-center justify-center gap-1 border border-emerald-700 bg-emerald-700 py-1.5 text-[11px] font-semibold uppercase tracking-[0.05em] text-white hover:bg-emerald-800">
                                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
                                        <span>Aprovar</span>
                                    </button>
                                    <button type="button" onclick="PostModal.reviewPart('copy', 'alteracao_solicitada')" class="inline-flex items-center justify-center gap-1 border border-red-700/40 py-1.5 text-[11px] font-semibold uppercase tracking-[0.05em] text-red-600 dark:text-red-400 hover:bg-red-700 hover:text-white">
                                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                        <span>Ajustar</span>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Aprovação Arte -->
                        <div class="py-4 sm:pl-4">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold uppercase tracking-[0.08em]">Imagem(ns) / Arte</span>
                                <span id="apprImgBadge" class="inline-flex border borda-fina sup-sutil px-2 py-0.5 text-[10px] font-semibold uppercase">Pendente</span>
                            </div>
                            <p id="apprImgFeedback" class="mb-3 min-h-[18px] text-xs texto-suave"></p>
                            <?php if (canApprovePosts($currentUser)): ?>
                                <textarea id="gestorImgNote" rows="2" placeholder="Observação ou ajuste necessário na imagem..."
                                          class="campo-editorial mb-2 w-full px-2.5 py-2 text-xs"></textarea>
                                <div class="grid grid-cols-2 gap-2">
                                    <button type="button" onclick="PostModal.reviewPart('image', 'aprovado')" class="inline-flex items-center justify-center gap-1 border border-emerald-700 bg-emerald-700 py-1.5 text-[11px] font-semibold uppercase tracking-[0.05em] text-white hover:bg-emerald-800">
                                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
                                        <span>Aprovar</span>
                                    </button>
                                    <button type="button" onclick="PostModal.reviewPart('image', 'alteracao_solicitada')" class="inline-flex items-center justify-center gap-1 border border-red-700/40 py-1.5 text-[11px] font-semibold uppercase tracking-[0.05em] text-red-600 dark:text-red-400 hover:bg-red-700 hover:text-white">
                                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                        <span>Ajustar</span>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Programação Oficial nas Redes Sociais (Liberada após Copy + Arte aprovadas) -->
                    <div id="officialPublishBox" class="border-t borda-fina pt-5">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <svg class="h-3.5 w-3.5 text-[#D92B2B]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                                <h4 class="text-xs font-bold uppercase tracking-[0.12em]">Programação Oficial nas Redes</h4>
                            </div>
                            <span id="officialPublishBadge" class="inline-flex border borda-fina sup-sutil px-2 py-0.5 text-[10px] font-semibold uppercase tracking-[0.06em] texto-suave">Bloqueado</span>
                        </div>

                        <!-- Estado Bloqueado (enquanto faltar aprovação da Copy ou da Arte) -->
                        <div id="officialPublishLocked" class="border border-dashed borda-media sup-base p-4">
                            <div class="flex items-start gap-2.5">
                                <svg class="mt-0.5 h-4 w-4 shrink-0 texto-suave" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="4" y="11" width="16" height="10"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                                <div class="space-y-2 text-xs">
                                    <p class="texto-sec">Liberada automaticamente após todas as aprovações concluídas (Copy e Imagem).</p>
                                    <div class="flex flex-wrap gap-4 text-[11px]">
                                        <span id="gateCopyStatus" class="inline-flex items-center gap-1.5 font-semibold texto-suave"></span>
                                        <span id="gateImgStatus" class="inline-flex items-center gap-1.5 font-semibold texto-suave"></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Estado Liberado (Copy + Arte aprovadas) -->
                        <div id="officialPublishUnlocked" class="hidden space-y-3.5">
                            <!-- Seleção das 3 Redes (faixa contínua 1px, sem bento) -->
                            <div class="grid grid-cols-1 divide-y divide-neutral-900/15 dark:divide-neutral-100/15 border borda-fina sup-card sm:grid-cols-3 sm:divide-x sm:divide-y-0">
                                <!-- Instagram -->
                                <label class="flex cursor-pointer flex-col justify-between gap-2.5 p-3.5 transition hover:sup-base">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="inline-flex items-center gap-2 text-xs font-semibold">
                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="0.8" fill="currentColor"/></svg>
                                            <span>Instagram</span>
                                        </span>
                                        <input type="checkbox" id="netCheckInstagram" value="instagram" onchange="PostModal.atualizarSelecaoRedes()" class="h-4 w-4 accent-[#111111] dark:accent-[#F2F1ED]">
                                    </div>
                                    <div class="flex items-center justify-between text-[10px]">
                                        <span class="texto-suave">Feed / Carrossel</span>
                                        <span id="netStatusInstagram" class="font-semibold texto-suave">Disponível</span>
                                    </div>
                                </label>

                                <!-- Facebook -->
                                <label class="flex cursor-pointer flex-col justify-between gap-2.5 p-3.5 transition hover:sup-base">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="inline-flex items-center gap-2 text-xs font-semibold">
                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M15 3h-3a4 4 0 0 0-4 4v3H5v4h3v7h4v-7h3l1-4h-4V7a1 1 0 0 1 1-1h2V3z"/></svg>
                                            <span>Facebook</span>
                                        </span>
                                        <input type="checkbox" id="netCheckFacebook" value="facebook" onchange="PostModal.atualizarSelecaoRedes()" class="h-4 w-4 accent-[#111111] dark:accent-[#F2F1ED]">
                                    </div>
                                    <div class="flex items-center justify-between text-[10px]">
                                        <span class="texto-suave">Página Oficial</span>
                                        <span id="netStatusFacebook" class="font-semibold texto-suave">Disponível</span>
                                    </div>
                                </label>

                                <!-- LinkedIn -->
                                <label class="flex cursor-pointer flex-col justify-between gap-2.5 p-3.5 transition hover:sup-base">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="inline-flex items-center gap-2 text-xs font-semibold">
                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="8" y1="11" x2="8" y2="16"/><line x1="8" y1="8" x2="8.01" y2="8"/><path d="M12 16v-5m0 2a2 2 0 0 1 4 0v3"/></svg>
                                            <span>LinkedIn</span>
                                        </span>
                                        <input type="checkbox" id="netCheckLinkedin" value="linkedin" onchange="PostModal.atualizarSelecaoRedes()" class="h-4 w-4 accent-[#111111] dark:accent-[#F2F1ED]">
                                    </div>
                                    <div class="flex items-center justify-between text-[10px]">
                                        <span class="texto-suave">Company Page</span>
                                        <span id="netStatusLinkedin" class="font-semibold texto-suave">Disponível</span>
                                    </div>
                                </label>
                            </div>

                            <!-- Aviso de agendamento + ações -->
                            <div class="flex flex-wrap items-center justify-between gap-3 border-l-2 border-neutral-900/25 dark:border-neutral-100/25 pl-3 text-[11px] texto-suave">
                                <div id="officialPublishDateInfo"></div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <button type="button" id="btnCancelOfficialPublish" onclick="PostModal.cancelOfficialSchedule()"
                                            class="hidden border border-red-700/35 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-[0.06em] text-red-600 dark:text-red-400 hover:bg-red-700 hover:text-white">
                                        Cancelar
                                    </button>
                                    <button type="button" id="btnConfirmOfficialPublish" onclick="PostModal.scheduleOfficialPublish()"
                                            class="btn-primario inline-flex items-center gap-1.5 px-3.5 py-1.5 text-[11px] font-semibold uppercase tracking-[0.08em] disabled:opacity-40">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                                        <span>Programar Oficialmente</span>
                                    </button>
                                </div>
                            </div>

                            <p class="text-[10.5px] texto-suave">
                                Modo preparação: o agendamento oficial fica salvo no Planner e as funções de envio para Instagram, Facebook e LinkedIn já estão estruturadas para conexão futura das APIs.
                            </p>
                        </div>
                    </div>

                    <!-- Histórico de Comunicação -->
                    <div>
                        <label class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.1em] texto-suave">Comunicação &amp; Histórico</label>
                        <div id="postCommentsList" class="mb-2.5 max-h-40 space-y-2 overflow-y-auto pr-1"></div>
                        <div class="flex gap-2">
                            <input type="text" id="newCommentInput" placeholder="Escreva um recado ou resposta..."
                                   onkeydown="if(event.key==='Enter'){event.preventDefault();PostModal.sendComment();}"
                                   class="campo-editorial flex-1 px-3 py-2 text-xs sm:text-sm">
                            <button type="button" onclick="PostModal.sendComment()"
                                    class="btn-contorno px-4 py-2 text-xs font-semibold uppercase tracking-[0.06em]">
                                Enviar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- COLUNA DIREITA: MOCKUP DO CELULAR COM ALTURA FIXA E SLIDE SUAVE -->
            <div id="modalColunaPreview" class="hidden flex-col items-center justify-start gap-3 sup-sutil px-4 py-5 lg:flex lg:overflow-y-auto">
                <div class="flex flex-col items-center gap-1 text-center">
                    <span class="inline-flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-[0.14em] texto-suave">
                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="6" y="2" width="12" height="20" rx="2"/><line x1="11" y1="18" x2="13" y2="18"/></svg>
                        <span>Preview Mobile • Instagram</span>
                    </span>
                    <div class="flex flex-wrap items-center justify-center gap-2 text-[11px] texto-sec">
                        <span id="igPreviewTypeLabel" class="font-semibold texto-principal">Post Estático</span>
                        <span class="texto-suave">/</span>
                        <span id="igFormatBadge" class="num-tabular">1080×1350 • 4:5</span>
                    </div>
                </div>

                <!-- Moldura Fixa do Smartphone -->
                <div class="celular-moldura">
                    <div class="celular-tela">
                        <!-- Barra de Status iOS -->
                        <div class="grid shrink-0 grid-cols-3 items-center sup-card px-5 pb-1.5 pt-2.5 text-[10px] font-bold">
                            <span class="num-tabular">9:41</span>
                            <div class="mx-auto h-3.5 w-16 rounded-full bg-black"></div>
                            <div class="flex items-center justify-end gap-1">
                                <svg class="h-2.5 w-2.5" viewBox="0 0 24 24" fill="currentColor"><rect x="2" y="14" width="3" height="7" rx="1"/><rect x="7" y="10" width="3" height="11" rx="1"/><rect x="12" y="6" width="3" height="15" rx="1"/><rect x="17" y="2" width="3" height="19" rx="1"/></svg>
                                <svg class="h-3 w-4" viewBox="0 0 28 14" fill="none"><rect x="1" y="1" width="22" height="12" rx="3" stroke="currentColor" stroke-width="1.8"/><rect x="3.5" y="3.5" width="15" height="7" rx="1.2" fill="currentColor"/><rect x="24.5" y="4.5" width="2" height="5" rx="1" fill="currentColor"/></svg>
                            </div>
                        </div>

                        <!-- Barra Superior Instagram -->
                        <div class="grid shrink-0 grid-cols-3 items-center border-b borda-fina px-3.5 py-2">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><polyline points="15 18 9 12 15 6"/></svg>
                            <span class="text-center text-[11px] font-bold tracking-tight">Publicações</span>
                            <span></span>
                        </div>

                        <!-- Feed Rolável Interno -->
                        <div class="celular-feed-scroll">
                            <!-- Cabeçalho do Post -->
                            <div class="flex items-center justify-between gap-2 px-3 py-2">
                                <div class="flex min-w-0 items-center gap-2">
                                    <div class="ig-anel-story h-8 w-8 shrink-0">
                                        <div id="igAvatarBox" class="h-full w-full overflow-hidden rounded-full sup-card p-[1.5px]"></div>
                                    </div>
                                    <div class="min-w-0 leading-tight">
                                        <div id="igHandle" class="truncate text-[11.5px] font-bold">empresa</div>
                                        <div id="igSubline" class="truncate text-[9.5px] texto-suave">Instagram</div>
                                    </div>
                                </div>
                                <svg class="h-4 w-4 texto-suave" viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/></svg>
                            </div>

                            <!-- Palco da Mídia com Trilho Horizontal Suave -->
                            <div id="igMediaStage" class="ig-palco-midia"></div>

                            <!-- Ações do Instagram -->
                            <div class="grid grid-cols-3 items-center px-3 pb-1.5 pt-2">
                                <div class="flex items-center gap-2.5">
                                    <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                                    <svg class="h-[17px] w-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                                    <svg class="h-[17px] w-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                                </div>
                                <div id="igCarouselDots" class="flex items-center justify-center gap-1"></div>
                                <div class="flex justify-end">
                                    <svg class="h-[17px] w-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                                </div>
                            </div>

                            <!-- Legenda -->
                            <div class="px-3 pb-4 text-[11px] leading-relaxed">
                                <div class="mb-1 font-bold">Curtido por 128 pessoas</div>
                                <div class="break-words"><strong id="igCaptionHandle" class="font-bold">empresa</strong><span id="igCaptionBody" class="whitespace-pre-wrap"></span></div>
                                <div id="igDateFoot" class="num-tabular mt-1.5 text-[9px] font-medium uppercase tracking-wide texto-suave">SEM AGENDAMENTO</div>
                            </div>
                        </div>

                        <!-- Indicador Inferior iOS -->
                        <div class="flex shrink-0 justify-center border-t borda-fina sup-card py-2">
                            <div class="h-1 w-24 rounded-full bg-current opacity-40"></div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Container de Notificações Toast -->
<div id="toastContainer" class="pointer-events-none fixed bottom-4 right-4 z-[60] flex flex-col gap-2"></div>

<script src="<?= e(BASE_URL) ?>/assets/js/app.js?v=<?= (int) @filemtime(BASE_PATH . '/assets/js/app.js') ?>"></script>
<script src="<?= e(BASE_URL) ?>/assets/js/planner.js?v=<?= (int) @filemtime(BASE_PATH . '/assets/js/planner.js') ?>"></script>
</body>
</html>
